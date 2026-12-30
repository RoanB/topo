<?php
/**
 * Topo_Filestation_Client
 *
 * Thin client for Synology DSM's FileStation web API. The topos area never
 * touches a mount point: listings, downloads and the upload pipeline go
 * through this client.
 *
 * Read operations use the restricted tool account. Upload operations use the
 * optional write account (upload_account/upload_password) when configured,
 * falling back to the read account.
 *
 * @author Roan Buysse <roan@buysse.io>
 */

class Topo_Filestation_Client implements Topo_Nas_Client {

	/**
	 * DSM base url, e.g. https://ds.buysse.io
	 *
	 * @var string $base_url
	 */
	private string $base_url;

	/**
	 * DSM read account
	 *
	 * @var string $account
	 */
	private string $account;

	/**
	 * DSM read password
	 *
	 * @var string $password
	 */
	private string $password;

	/**
	 * DSM write account
	 *
	 * @var string $upload_account
	 */
	private string $upload_account;

	/**
	 * DSM write password
	 *
	 * @var string $upload_password
	 */
	private string $upload_password;

	/**
	 * Root folder on the NAS the index is built from
	 *
	 * @var string $folder_path
	 */
	private string $folder_path = '';

	/**
	 * Read session id
	 *
	 * @var string $sid
	 */
	private string $sid = '';

	/**
	 * Write session id
	 *
	 * @var string $upload_sid
	 */
	private string $upload_sid = '';

	/**
	 * Open a client on the given settings
	 *
	 * @access public
	 * @param array $settings The 'nas' config block
	 * @throws \Exception When the configuration is missing
	 */
	public function __construct(array $settings) {
		$this->base_url = rtrim((string) ($settings['base_url'] ?? ''), '/');
		$this->account = (string) ($settings['account'] ?? '');
		$this->password = (string) ($settings['password'] ?? '');
		$this->upload_account = (string) ($settings['upload_account'] ?? '');
		$this->upload_password = (string) ($settings['upload_password'] ?? '');
		$this->folder_path = self::share_alias((string) ($settings['folder_path'] ?? ''));

		if ($this->upload_account === '') {
			$this->upload_account = $this->account;
			$this->upload_password = $this->password;
		}

		if ($this->base_url === '' || $this->account === '' || $this->password === '') {
			throw new \Exception('NAS configuration missing (config environment: nas base_url / account / password)');
		}
	}

	/**
	 * The configured NAS root folder
	 *
	 * @access public
	 * @return string $folder_path
	 */
	public function get_folder_path(): string {
		return $this->folder_path;
	}

	/**
	 * Normalize a volume path to the share-alias form
	 *
	 * @access public
	 * @param string $path
	 * @return string $alias
	 */
	public static function share_alias(string $path): string {
		$path = '/' . ltrim($path, '/');

		return preg_replace('#^/volume\d+/#', '/', $path) ?? $path;
	}

	/**
	 * Authenticate and open a read session
	 *
	 * @access public
	 * @return string $sid
	 */
	public function login(): string {
		if ($this->sid !== '') {
			return $this->sid;
		}

		$this->sid = $this->authenticate($this->account, $this->password);

		return $this->sid;
	}

	/**
	 * Authenticate and open a write session
	 *
	 * @access private
	 * @return string $sid
	 */
	private function upload_login(): string {
		if ($this->upload_sid !== '') {
			return $this->upload_sid;
		}

		if ($this->upload_account === $this->account && $this->upload_password === $this->password) {
			$this->upload_sid = $this->login();

			return $this->upload_sid;
		}

		$this->upload_sid = $this->authenticate($this->upload_account, $this->upload_password);

		return $this->upload_sid;
	}

	/**
	 * Authenticate one account
	 *
	 * @access private
	 * @param string $account
	 * @param string $password
	 * @return string $sid
	 */
	private function authenticate(string $account, string $password): string {
		$response = $this->request('api=SYNO.API.Auth&version=6&method=login&format=sid', [
			'account' => $account,
			'passwd' => $password,
			'session' => 'FileStation',
		], '');

		if (isset($response['sid']) === false || $response['sid'] === '') {
			throw new \Exception('FileStation login did not return a session id');
		}

		return (string) $response['sid'];
	}

	/**
	 * Close the session
	 *
	 * @access public
	 */
	public function logout(): void {
		if ($this->sid === '') {
			return;
		}

		$this->request('api=SYNO.API.Auth&version=6&method=logout&session=FileStation', [], $this->sid);
		$this->sid = '';
	}

	/**
	 * List one folder of the topos share
	 *
	 * @access public
	 * @param string $path Absolute NAS path
	 * @return array Entries: name, path, is_dir, size, modified (Y-m-d H:i:s)
	 * @throws \Exception On API failure
	 */
	public function list_folder(string $path): array {
		$this->login();

		$body = [
			'api' => 'SYNO.FileStation.List',
			'version' => '2',
			'method' => 'list',
			'folder_path' => self::share_alias($path),
			'additional' => '["size", "mtime"]',
		];

		$response = $this->request('api=SYNO.FileStation.List&version=2&method=list', $body, $this->sid);
		$entries = [];

		foreach ($response['files'] ?? [] as $file) {
			$is_dir = false;
			if (isset($file['isdir']) === true) {
				$is_dir = (bool) $file['isdir'];
			} elseif (isset($file['additional']['type']) === true) {
				$is_dir = (string) $file['additional']['type'] === 'dir';
			}

			$modified = null;
			if (isset($file['additional']['mtime']) === true) {
				$modified = date('Y-m-d H:i:s', (int) $file['additional']['mtime']);
			}

			$entries[] = [
				'name' => basename((string) $file['path']),
				'path' => self::share_alias((string) $file['path']),
				'is_dir' => $is_dir,
				'size' => (int) ($file['additional']['size'] ?? 0),
				'modified' => $modified,
			];
		}

		return $entries;
	}

	/**
	 * Fetch one file to a local destination, streaming
	 *
	 * @access public
	 * @param string $path Absolute NAS path of the file
	 * @param string $destination Local file path to write to
	 * @param ?Topo_Transfer_Guard $guard Transfer limits, default stall-only
	 * @throws \Exception On transport failure or refusal
	 * @throws Topo_Transfer_Timeout When the guard abandoned the transfer
	 */
	public function fetch_to_file(string $path, string $destination, ?Topo_Transfer_Guard $guard = null): void {
		$this->login();

		$guard = $guard ?? new Topo_Transfer_Guard();

		$query = http_build_query([
			'api' => 'SYNO.FileStation.Download',
			'version' => '2',
			'method' => 'download',
			'_sid' => $this->sid,
			'mode' => 'open',
			'path' => self::share_alias($path),
		]);

		$handle = curl_init($this->base_url . '/webapi/entry.cgi?' . $query);
		if ($handle === false) {
			throw new \Exception('FileStation download could not be opened');
		}

		$directory_handle = fopen($destination, 'wb');
		if ($directory_handle === false) {
			throw new \Exception('Could not open ' . $destination . ' for writing');
		}

		$this->apply_tls($handle);
		curl_setopt($handle, CURLOPT_TIMEOUT, 0);
		curl_setopt($handle, CURLOPT_CONNECTTIMEOUT, 30);
		curl_setopt($handle, CURLOPT_FILE, $directory_handle);
		curl_setopt($handle, CURLOPT_LOW_SPEED_LIMIT, 1024);
		curl_setopt($handle, CURLOPT_LOW_SPEED_TIME, 30);
		curl_setopt($handle, CURLOPT_NOPROGRESS, false);
		curl_setopt($handle, CURLOPT_PROGRESSFUNCTION, function ($handle, $download_size, $downloaded, $upload_size, $uploaded) use ($guard): int {
			return $guard->tick((int) $downloaded) === true ? 1 : 0;
		});

		$success = curl_exec($handle);
		$error = curl_error($handle);
		$error_number = curl_errno($handle);
		$status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
		fclose($directory_handle);

		if ($error_number === CURLE_ABORTED_BY_CALLBACK) {
			@unlink($destination);
			throw new Topo_Transfer_Timeout('download aborted: ' . $guard->get_reason());
		}

		if ($success === false || $status !== 200) {
			@unlink($destination);
			if ($status === 404 || $status === 502) {
				throw new Topo_File_Missing('FileStation download failed (' . $status . ')');
			}
			throw new \Exception('FileStation download failed (' . $status . ') ' . $error);
		}
	}

	/**
	 * Create a folder on the NAS recursively
	 *
	 * @access public
	 * @param string $remote_path Absolute target folder path
	 * @throws \Exception On API failure
	 */
	public function create_folder(string $remote_path): void {
		$remote_path = self::share_alias($remote_path);
		$segments = array_values(array_filter(explode('/', trim($remote_path, '/')), function ($segment) {
			return $segment !== '';
		}));

		if (count($segments) === 0) {
			return;
		}

		$this->upload_login();

		// FileStation shares live directly under /<share>. The bare / root is
		// not listable through FileStation (error 401) and shares cannot be
		// created with CreateFolder, so start at the share and only create
		// the folders below it.
		$current = '/' . array_shift($segments);
		foreach ($segments as $segment) {
			$parent = $current;
			$target = rtrim($parent, '/') . '/' . $segment;

			// Idempotent: skip folders that already exist.
			try {
				$entries = $this->list_folder($parent);
				$exists = false;
				foreach ($entries as $entry) {
					if ($entry['name'] === $segment && $entry['is_dir'] === true) {
						$exists = true;
						break;
					}
				}
				if ($exists === true) {
					$current = $target;
					continue;
				}
			} catch (\Exception $e) {
				// Parent not listable: fall through and let CreateFolder report.
			}

			try {
				$this->request('api=SYNO.FileStation.CreateFolder&version=2&method=create', [
					'folder_path' => $parent,
					'name' => $segment,
					'force_parent' => 'true',
				], $this->upload_sid);
			} catch (\Exception $e) {
				// The folder may have appeared concurrently: verify it exists.
				$entries = $this->list_folder($parent);
				$exists = false;
				foreach ($entries as $entry) {
					if ($entry['name'] === $segment && $entry['is_dir'] === true) {
						$exists = true;
						break;
					}
				}
				if ($exists === false) {
					throw $e;
				}
			}

			$current = $target;
		}
	}

	/**
	 * Upload one local file to an exact remote path
	 *
	 * @access public
	 * @param string $local_path Local file to upload
	 * @param string $remote_path Absolute destination file path
	 * @throws \Exception On API failure
	 */
	public function upload_file(string $local_path, string $remote_path): void {
		if (is_file($local_path) === false) {
			throw new \Exception('Local upload file does not exist');
		}

		$remote_path = self::share_alias($remote_path);
		$folder = dirname($remote_path);
		$name = basename($remote_path);

		$this->upload_login();

		$url = $this->base_url . '/webapi/entry.cgi?api=SYNO.FileStation.Upload&version=2&method=upload&_sid=' . urlencode($this->upload_sid);
		$handle = curl_init($url);
		if ($handle === false) {
			throw new \Exception('FileStation upload could not be opened');
		}

		$this->apply_tls($handle);
		curl_setopt($handle, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($handle, CURLOPT_POST, true);
		curl_setopt($handle, CURLOPT_POSTFIELDS, [
			'path' => $folder,
			'overwrite' => 'false',
			'create_parents' => 'true',
			'file' => new \CURLFile($local_path, '', $name),
		]);
		curl_setopt($handle, CURLOPT_TIMEOUT, 900);

		$content = curl_exec($handle);
		$error = curl_error($handle);
		$status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);

		if ($content === false || $status !== 200) {
			throw new \Exception('FileStation upload failed (' . $status . ') ' . $error);
		}

		$this->assert_success($content, 'SYNO.FileStation.Upload');
	}

	/**
	 * Rename (publish) one remote file within its folder
	 *
	 * @access public
	 * @param string $from Existing absolute remote path
	 * @param string $to New absolute remote path in the same folder
	 * @throws \Exception On API failure
	 */
	public function rename_file(string $from, string $to): void {
		$from = self::share_alias($from);
		$to = self::share_alias($to);

		if (dirname($from) !== dirname($to)) {
			throw new \Exception('FileStation rename must stay within the same folder');
		}

		$this->upload_login();

		$this->request('api=SYNO.FileStation.Rename&version=2&method=rename', [
			'path' => $from,
			'name' => basename($to),
		], $this->upload_sid);
	}

	/**
	 * Delete one remote file
	 *
	 * @access public
	 * @param string $remote_path Absolute remote file path
	 * @throws \Exception On API failure
	 */
	public function delete_file(string $remote_path): void {
		$this->upload_login();

		$this->request('api=SYNO.FileStation.Delete&version=2&method=delete', [
			'path' => self::share_alias($remote_path),
		], $this->upload_sid);
	}

	/**
	 * Perform one entry.cgi API call
	 *
	 * @access private
	 * @param string $query The api/version/method part of the url
	 * @param array $parameters Posted parameters
	 * @param string $sid Session id to attach (empty for auth calls)
	 * @return array $response
	 * @throws \Exception On transport failure, bad credentials or API error
	 */
	private function request(string $query, array $parameters = [], string $sid = ''): array {
		$url = $this->base_url . '/webapi/entry.cgi?' . $query;
		if ($sid !== '') {
			$url .= '&_sid=' . urlencode($sid);
		}

		$handle = curl_init($url);
		if ($handle === false) {
			throw new \Exception('FileStation request could not be opened');
		}

		$this->apply_tls($handle);
		curl_setopt($handle, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($handle, CURLOPT_POST, true);
		curl_setopt($handle, CURLOPT_POSTFIELDS, http_build_query($parameters));
		curl_setopt($handle, CURLOPT_TIMEOUT, 60);

		$content = curl_exec($handle);
		$error = curl_error($handle);
		$status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);

		if ($content === false || $status !== 200) {
			throw new \Exception('FileStation request failed (' . $status . ') ' . $error);
		}

		return $this->assert_success((string) $content, strtok($query, '&'));
	}

	/**
	 * Validate a JSON API reply and return its data
	 *
	 * @access private
	 * @param string $content
	 * @param string $query
	 * @return array $data
	 */
	private function assert_success(string $content, string $query): array {
		$response = json_decode($content, true);
		if (is_array($response) === false || isset($response['success']) === false) {
			throw new \Exception('FileStation answered something that is not an API reply');
		}

		if ($response['success'] !== true) {
			$code = (string) ($response['error']['code'] ?? '?');
			throw new \Exception('FileStation API error ' . $code . ' on ' . $query);
		}

		return (array) ($response['data'] ?? []);
	}

	/**
	 * Apply the TLS options shared by every call
	 *
	 * @access private
	 * @param \CurlHandle $handle
	 */
	private function apply_tls($handle): void {
		curl_setopt($handle, CURLOPT_USERAGENT, 'buysse.io-topo');
		curl_setopt($handle, CURLOPT_FOLLOWLOCATION, false);
		curl_setopt($handle, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
		curl_setopt($handle, CURLOPT_TIMEOUT, 60);
	}
}
