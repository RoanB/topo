<?php
/**
 * Topo_Webdav_Client
 *
 * WebDAV transport for the topos area: DSM's WebDAV Server package serves
 * shared folders over HTTPS with plain shared-folder ACLs. Listings are
 * Depth-1 PROPFIND requests, downloads plain GETs; uploads use MKCOL, PUT and
 * MOVE with HTTP basic auth. Optional separate write credentials are used
 * when configured (upload_account/upload_password).
 *
 * @author Roan Buysse <roan@buysse.io>
 */

class Topo_Webdav_Client implements Topo_Nas_Client {

	/**
	 * WebDAV base url, e.g. https://dav.buysse.io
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
	 * Open a client on the given settings
	 *
	 * @access public
	 * @param array $settings The 'nas' config block
	 * @throws \Exception When the configuration is missing
	 */
	public function __construct(array $settings) {
		$this->base_url = rtrim((string) ($settings['webdav_base_url'] ?? ''), '/');
		$this->account = (string) ($settings['account'] ?? '');
		$this->password = (string) ($settings['password'] ?? '');
		$this->upload_account = (string) ($settings['upload_account'] ?? '');
		$this->upload_password = (string) ($settings['upload_password'] ?? '');
		$this->folder_path = rtrim((string) ($settings['folder_path'] ?? ''), '/');

		if ($this->upload_account === '') {
			$this->upload_account = $this->account;
			$this->upload_password = $this->password;
		}

		if ($this->base_url === '' || $this->account === '' || $this->password === '') {
			throw new \Exception('NAS configuration missing (config environment: nas webdav_base_url / account / password)');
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
	 * Open a session (stateless transport validates credentials)
	 *
	 * @access public
	 * @return string $session_id
	 */
	public function login(): string {
		$this->propfind($this->server_path($this->folder_path), 0);

		return '';
	}

	/**
	 * Close the session
	 *
	 * @access public
	 */
	public function logout(): void {
	}

	/**
	 * List one folder of the NAS tree
	 *
	 * @access public
	 * @param string $path Volume-style absolute path
	 * @return array Entries
	 * @throws \Exception On transport failure
	 */
	public function list_folder(string $path): array {
		$document = $this->propfind($this->server_path($path), 1);

		$entries = [];
		$folder_prefix = $this->server_path($path);

		$responses = $document->xpath('//d:response');

		foreach ($responses as $response) {
			$href_nodes = $response->xpath('d:href');
			$href = (string) reset($href_nodes);
			$server_path = $this->href_to_server_path($href);
			if ($server_path === null || $server_path === $folder_prefix || $server_path . '/' === $folder_prefix . '/') {
				continue;
			}

			$is_dir = count($response->xpath('d:propstat/d:prop/d:resourcetype/d:collection')) > 0;
			$name = rawurldecode(basename($server_path));

			$size = 0;
			$size_nodes = $response->xpath('d:propstat/d:prop/d:getcontentlength');
			if ($size_nodes !== false && count($size_nodes) > 0) {
				$size = (int) (string) $size_nodes[0];
			}

			$modified = null;
			$modified_nodes = $response->xpath('d:propstat/d:prop/d:getlastmodified');
			if ($modified_nodes !== false && count($modified_nodes) > 0) {
				$time = strtotime((string) $modified_nodes[0]);
				if ($time !== false) {
					$modified = date('Y-m-d H:i:s', $time);
				}
			}

			$entries[] = [
				'name' => $name,
				'path' => $this->volume_path($server_path),
				'is_dir' => $is_dir,
				'size' => $size,
				'modified' => $modified,
			];
		}

		return $entries;
	}

	/**
	 * Fetch one file to a local destination, streaming
	 *
	 * @access public
	 * @param string $path Volume-style absolute path
	 * @param string $destination Local file path to write to
	 * @param ?Topo_Transfer_Guard $guard Transfer limits
	 * @throws \Exception On transport failure or refusal
	 * @throws Topo_Transfer_Timeout When the guard abandoned the transfer
	 */
	public function fetch_to_file(string $path, string $destination, ?Topo_Transfer_Guard $guard = null): void {
		$guard = $guard ?? new Topo_Transfer_Guard();

		$handle = curl_init($this->base_url . '/' . ltrim($this->encode_path($this->server_path($path)), '/'));
		if ($handle === false) {
			throw new \Exception('WebDAV download could not be opened');
		}

		$file_handle = fopen($destination, 'wb');
		if ($file_handle === false) {
			throw new \Exception('Could not open ' . $destination . ' for writing');
		}

		curl_setopt($handle, CURLOPT_FILE, $file_handle);
		curl_setopt($handle, CURLOPT_USERPWD, $this->account . ':' . $this->password);
		curl_setopt($handle, CURLOPT_FOLLOWLOCATION, false);
		curl_setopt($handle, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
		curl_setopt($handle, CURLOPT_CONNECTTIMEOUT, 30);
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
		fclose($file_handle);

		if ($error_number === CURLE_ABORTED_BY_CALLBACK) {
			@unlink($destination);
			throw new Topo_Transfer_Timeout('download aborted: ' . $guard->get_reason());
		}

		if ($success === false || $status !== 200) {
			@unlink($destination);
			if ($status === 404) {
				throw new Topo_File_Missing('WebDAV download failed (' . $status . ')');
			}
			throw new \Exception('WebDAV download failed (' . $status . ') ' . $error);
		}
	}

	/**
	 * Create a folder on the NAS recursively using MKCOL
	 *
	 * @access public
	 * @param string $remote_path Absolute target folder path
	 * @throws \Exception On transport failure
	 */
	public function create_folder(string $remote_path): void {
		$segments = array_values(array_filter(explode('/', trim($this->server_path($remote_path), '/')), function ($segment) {
			return $segment !== '';
		}));

		$current = '';
		foreach ($segments as $segment) {
			$current .= '/' . $segment;
			$this->dav_write_request('MKCOL', $current, null, '');
		}
	}

	/**
	 * Upload one local file to an exact remote path using PUT
	 *
	 * @access public
	 * @param string $local_path Local file to upload
	 * @param string $remote_path Absolute destination file path
	 * @throws \Exception On transport failure
	 */
	public function upload_file(string $local_path, string $remote_path): void {
		if (is_file($local_path) === false) {
			throw new \Exception('Local upload file does not exist');
		}

		$file_handle = fopen($local_path, 'rb');
		if ($file_handle === false) {
			throw new \Exception('Could not open local upload file');
		}

		try {
			$this->dav_write_request('PUT', $this->server_path($remote_path), $file_handle, 'application/octet-stream', filesize($local_path));
		} finally {
			fclose($file_handle);
		}
	}

	/**
	 * Rename (publish) one remote file within its folder using MOVE
	 *
	 * @access public
	 * @param string $from Existing absolute remote path
	 * @param string $to New absolute remote path in the same folder
	 * @throws \Exception On transport failure
	 */
	public function rename_file(string $from, string $to): void {
		$from_server = $this->server_path($from);
		$to_server = $this->server_path($to);

		if (dirname($from_server) !== dirname($to_server)) {
			throw new \Exception('WebDAV move must stay within the same folder');
		}

		// With WebDAV, uploading directly to a temporary name and moving it
		// into place keeps the destination atomic.
		$source_url = $this->base_url . '/' . ltrim($this->encode_path($from_server), '/');
		$destination_url = $this->base_url . '/' . ltrim($this->encode_path($to_server), '/');

		$handle = curl_init($source_url);
		if ($handle === false) {
			throw new \Exception('WebDAV move could not be opened');
		}

		curl_setopt($handle, CURLOPT_USERPWD, $this->upload_account . ':' . $this->upload_password);
		curl_setopt($handle, CURLOPT_CUSTOMREQUEST, 'MOVE');
		curl_setopt($handle, CURLOPT_HTTPHEADER, [
			'Destination: ' . $destination_url,
			'Overwrite: T',
		]);
		curl_setopt($handle, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($handle, CURLOPT_FOLLOWLOCATION, false);
		curl_setopt($handle, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
		curl_setopt($handle, CURLOPT_TIMEOUT, 60);

		$content = curl_exec($handle);
		$error = curl_error($handle);
		$status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);

		if ($content === false || ($status !== 201 && $status !== 204 && $status !== 200)) {
			throw new \Exception('WebDAV move failed (' . $status . ') ' . $error);
		}
	}

	/**
	 * Delete one remote file
	 *
	 * @access public
	 * @param string $remote_path Absolute remote file path
	 * @throws \Exception On transport failure
	 */
	public function delete_file(string $remote_path): void {
		$url = $this->base_url . '/' . ltrim($this->encode_path($this->server_path($remote_path)), '/');
		$handle = curl_init($url);
		if ($handle === false) {
			throw new \Exception('WebDAV delete could not be opened');
		}

		curl_setopt($handle, CURLOPT_USERPWD, $this->upload_account . ':' . $this->upload_password);
		curl_setopt($handle, CURLOPT_CUSTOMREQUEST, 'DELETE');
		curl_setopt($handle, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($handle, CURLOPT_FOLLOWLOCATION, false);
		curl_setopt($handle, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
		curl_setopt($handle, CURLOPT_TIMEOUT, 60);

		$content = curl_exec($handle);
		$error = curl_error($handle);
		$status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);

		if ($content === false || ($status !== 200 && $status !== 204 && $status !== 404)) {
			throw new \Exception('WebDAV delete failed (' . $status . ') ' . $error);
		}
	}

	/**
	 * Perform one write request (MKCOL/PUT) with the upload account
	 *
	 * @access private
	 * @param string $method
	 * @param string $server_path
	 * @param mixed $body_stream
	 * @param string $content_type
	 * @param int $content_length
	 * @return void
	 * @throws \Exception On transport failure
	 */
	private function dav_write_request(string $method, string $server_path, $body_stream = null, string $content_type = '', int $content_length = 0): void {
		$url = $this->base_url . '/' . ltrim($this->encode_path($server_path), '/');
		$handle = curl_init($url);
		if ($handle === false) {
			throw new \Exception('WebDAV request could not be opened');
		}

		curl_setopt($handle, CURLOPT_USERPWD, $this->upload_account . ':' . $this->upload_password);
		curl_setopt($handle, CURLOPT_CUSTOMREQUEST, $method);
		curl_setopt($handle, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($handle, CURLOPT_FOLLOWLOCATION, false);
		curl_setopt($handle, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
		curl_setopt($handle, CURLOPT_TIMEOUT, 900);

		if ($method === 'PUT' && $body_stream !== null) {
			curl_setopt($handle, CURLOPT_UPLOAD, true);
			curl_setopt($handle, CURLOPT_INFILE, $body_stream);
			curl_setopt($handle, CURLOPT_INFILESIZE, $content_length);
			if ($content_type !== '') {
				curl_setopt($handle, CURLOPT_HTTPHEADER, [ 'Content-Type: ' . $content_type ]);
			}
		}

		$content = curl_exec($handle);
		$error = curl_error($handle);
		$status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);

		// MKCOL on an existing folder answers 405 (some servers 301); that is
		// the idempotent case the caller expects.
		if ($method === 'MKCOL' && ($status === 405 || $status === 301)) {
			return;
		}

		if ($method === 'PUT' && ($status === 200 || $status === 201 || $status === 204)) {
			return;
		}

		if ($content === false || $status < 200 || $status >= 300) {
			throw new \Exception('WebDAV ' . $method . ' failed (' . $status . ') ' . $error);
		}
	}

	/**
	 * Perform one PROPFIND and parse the reply
	 *
	 * @access private
	 * @param string $server_path WebDAV-tree path
	 * @param int $depth 0 = node itself, 1 = node plus children
	 * @return \SimpleXMLElement
	 * @throws \Exception On transport failure or permission denial
	 */
	private function propfind(string $server_path, int $depth): \SimpleXMLElement {
		$handle = curl_init($this->base_url . '/' . ltrim($this->encode_path($server_path), '/'));
		if ($handle === false) {
			throw new \Exception('WebDAV request could not be opened');
		}

		curl_setopt($handle, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($handle, CURLOPT_USERPWD, $this->account . ':' . $this->password);
		curl_setopt($handle, CURLOPT_CUSTOMREQUEST, 'PROPFIND');
		curl_setopt($handle, CURLOPT_HTTPHEADER, [
			'Depth: ' . $depth,
			'Content-Type: application/xml; charset=utf-8',
		]);
		curl_setopt($handle, CURLOPT_POSTFIELDS, '<?xml version="1.0" encoding="utf-8"?><d:propfind xmlns:d="DAV:"><d:prop><d:getcontentlength/><d:getlastmodified/><d:resourcetype/></d:prop></d:propfind>');
		curl_setopt($handle, CURLOPT_FOLLOWLOCATION, false);
		curl_setopt($handle, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
		curl_setopt($handle, CURLOPT_TIMEOUT, 60);

		$content = curl_exec($handle);
		$error = curl_error($handle);
		$status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);

		if ($content === false || $status >= 400) {
			throw new \Exception('WebDAV request failed (' . $status . ') ' . $error);
		}

		$document = simplexml_load_string((string) $content);
		if ($document === false) {
			throw new \Exception('WebDAV answered something that is not XML');
		}

		$document->registerXPathNamespace('d', 'DAV:');

		return $document;
	}

	/**
	 * Translate the configured volume path to the WebDAV tree path
	 *
	 * @access private
	 * @param string $path Volume-style path
	 * @return string $server_path
	 */
	private function server_path(string $path): string {
		$path = '/' . ltrim($path, '/');

		return preg_replace('#^/volume\d+/#', '/', $path) ?? $path;
	}

	/**
	 * Translate a WebDAV tree path back to the volume style
	 *
	 * @access private
	 * @param string $server_path
	 * @return string $volume_path
	 */
	private function volume_path(string $server_path): string {
		if (preg_match('#^/volume\d+/#', $server_path) === 1) {
			return $server_path;
		}

		return '/volume1' . $server_path;
	}

	/**
	 * Percent-encode each path segment while keeping the slashes
	 *
	 * @access private
	 * @param string $path
	 * @return string $encoded
	 */
	private function encode_path(string $path): string {
		$segments = explode('/', $path);
		foreach ($segments as $index => $segment) {
			$segments[$index] = rawurlencode($segment);
		}

		return implode('/', $segments);
	}

	/**
	 * The server path of a multistatus href entry
	 *
	 * @access private
	 * @param string $href
	 * @return ?string $server_path
	 */
	private function href_to_server_path(string $href): ?string {
		$path = parse_url($href, PHP_URL_PATH);
		if ($path === null || $path === false) {
			return null;
		}

		$path = rawurldecode((string) $path);

		$share = $this->root_share_name();
		if ($share !== null) {
			$position = strpos($path, '/' . $share . '/');
			if ($position !== false) {
				return '/' . substr($path, $position + 1);
			}
		}

		return '/' . ltrim($path, '/');
	}

	/**
	 * The share name the configured folder lives on
	 *
	 * @access private
	 * @return ?string $share
	 */
	private function root_share_name(): ?string {
		$server_path = $this->server_path($this->folder_path);
		$segments = explode('/', ltrim($server_path, '/'));
		$share = trim((string) ($segments[0] ?? ''));

		if ($share === '') {
			return null;
		}

		return $share;
	}
}
