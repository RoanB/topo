<?php
/**
 * Topo_Proposal_Storage
 *
 * Local staging storage for front proposals. Uploaded bytes stay on the web
 * host below store/proposals (outside webroot, never on the NAS) until an
 * admin approves or rejects the proposal. Paths are always resolved below the
 * configured storage root.
 *
 * @author Roan Buysse <roan@buysse.io>
 */

class Topo_Proposal_Storage {

	/**
	 * Default storage quota in bytes (2 GB)
	 *
	 * @var int $default_max_bytes
	 */
	public const DEFAULT_MAX_BYTES = 2147483648;

	/**
	 * Configured storage root, created on demand
	 *
	 * @access public
	 * @return string $root
	 * @throws \Exception When the directory cannot be created
	 */
	public static function root(): string {
		$configured = trim((string) self::config_value('proposal_storage_path', ''));
		if ($configured !== '') {
			$root = $configured;
		} else {
			$root = dirname(__DIR__, 4) . '/store/proposals';
		}

		self::ensure_directory($root);

		return $root;
	}

	/**
	 * Maximum total bytes allowed in proposal storage
	 *
	 * @access public
	 * @return int $bytes
	 */
	public static function max_bytes(): int {
		$configured = (int) self::config_value('proposal_storage_max_bytes', 0);
		if ($configured > 0) {
			return $configured;
		}

		return self::DEFAULT_MAX_BYTES;
	}

	/**
	 * Maximum pending upload proposals allowed per cave
	 *
	 * @access public
	 * @return int $count
	 */
	public static function max_pending_per_cave(): int {
		$configured = (int) self::config_value('proposal_max_pending_per_cave', 0);
		if ($configured > 0) {
			return $configured;
		}

		return 10;
	}

	/**
	 * Record a request in a file-backed rate limit bucket
	 *
	 * Keeps anonymous share-page submissions throttled across sessions.
	 * Returns false when the bucket already holds $max requests in $window_seconds.
	 *
	 * @access public
	 * @param string $bucket Client identifier (IP address)
	 * @param int $max_requests
	 * @param int $window_seconds
	 * @return bool $allowed
	 */
	public static function record_rate_limit(string $bucket, int $max_requests, int $window_seconds): bool {
		try {
			$root = self::root();
			$directory = dirname($root) . '/proposal-throttle';
			self::ensure_directory($directory);
		} catch (\Exception $e) {
			return true;
		}

		$file = $directory . '/' . hash('sha256', $bucket) . '.json';
		$handle = @fopen($file, 'c+');
		if ($handle === false) {
			return true;
		}

		try {
			if (flock($handle, LOCK_EX) === false) {
				return true;
			}
			$raw = stream_get_contents($handle);
			$times = is_string($raw) && trim($raw) !== '' ? json_decode($raw, true) : [];
			if (is_array($times) === false) {
				$times = [];
			}
			$cutoff = time() - $window_seconds;
			$active = [];
			foreach ($times as $time) {
				if ((int) $time > $cutoff) {
					$active[] = (int) $time;
				}
			}
			if (count($active) >= $max_requests) {
				flock($handle, LOCK_UN);
				return false;
			}
			$active[] = time();
			ftruncate($handle, 0);
			rewind($handle);
			fwrite($handle, json_encode($active));
			fflush($handle);
			flock($handle, LOCK_UN);
		} finally {
			@fclose($handle);
		}

		return true;
	}

	/**
	 * Generate a UUID v4 for a new proposal row
	 *
	 * @access public
	 * @return string $uuid
	 */
	public static function generate_uuid(): string {
		$bytes = random_bytes(16);
		$bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
		$bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

		return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
	}

	/**
	 * Store one uploaded file under the proposal uuid
	 *
	 * @access public
	 * @param string $proposal_uuid
	 * @param string $local_path Temporary upload path
	 * @param string $extension Validated lowercase extension
	 * @return string $relative_path Path relative to the storage root
	 * @throws \Exception On storage failure
	 */
	public static function store_file(string $proposal_uuid, string $local_path, string $extension): string {
		$extension = strtolower((string) preg_replace('/[^a-z0-9]/', '', $extension));
		$directory = self::proposal_directory($proposal_uuid);
		if (file_exists($directory) === false) {
			self::ensure_directory($directory);
		} elseif (is_dir($directory) === false) {
			throw new \Exception('Proposal storage directory is not a directory');
		}

		$name = bin2hex(random_bytes(16));
		if ($extension !== '') {
			$name .= '.' . $extension;
		}
		$relative_path = $proposal_uuid . '/' . $name;
		$target = self::resolve_path(self::root(), $relative_path);

		if (copy($local_path, $target) === false) {
			throw new \Exception('Could not store the proposal file locally');
		}
		@chmod($target, 0600);

		return $relative_path;
	}

	/**
	 * Absolute path of one stored proposal file
	 *
	 * @access public
	 * @param string $local_path Path relative to the storage root
	 * @return string $absolute_path
	 */
	public static function absolute_path(string $local_path): string {
		return self::resolve_path(self::root(), $local_path);
	}

	/**
	 * Resolve and validate a relative proposal path below a storage root
	 *
	 * @access public
	 * @param string $root
	 * @param string $local_path
	 * @return string $absolute_path
	 * @throws \InvalidArgumentException On traversal or unsafe characters
	 */
	public static function resolve_path(string $root, string $local_path): string {
		$local_path = str_replace('\\', '/', trim($local_path));
		if ($local_path === '' || str_starts_with($local_path, '/') === true || str_contains($local_path, '..') === true) {
			throw new \InvalidArgumentException('Invalid proposal storage path');
		}
		if (preg_match('/[\x00-\x1F\x7F]/', $local_path) === 1) {
			throw new \InvalidArgumentException('Invalid proposal storage path');
		}

		foreach (explode('/', $local_path) as $segment) {
			if ($segment === '' || $segment === '.' || $segment === '..') {
				throw new \InvalidArgumentException('Invalid proposal storage path');
			}
		}

		$root = rtrim($root, '/');
		$absolute = $root . '/' . $local_path;
		if (str_starts_with($absolute, $root . '/') === false) {
			throw new \InvalidArgumentException('Proposal storage path escapes the root');
		}

		return $absolute;
	}

	/**
	 * Delete the staged bytes of one proposal
	 *
	 * @access public
	 * @param string $proposal_uuid
	 * @param ?string $local_path
	 * @return void
	 */
	public static function delete_bytes(string $proposal_uuid, ?string $local_path): void {
		try {
			$root = self::root();
		} catch (\Exception $e) {
			// Storage unavailable: the orphan sweep will catch leftover files.
			return;
		}

		if ($local_path !== null && trim($local_path) !== '') {
			try {
				$absolute = self::resolve_path($root, $local_path);
				if (is_file($absolute) === true) {
					@unlink($absolute);
				}
			} catch (\InvalidArgumentException $e) {
				// Refuse unsafe paths; the sweep only deletes inside the root.
			}
		}

		try {
			$directory = self::resolve_path($root, $proposal_uuid);
			if (is_dir($directory) === true) {
				$entries = @scandir($directory);
				if (is_array($entries) === true && count(array_diff($entries, [ '.', '..' ])) === 0) {
					@rmdir($directory);
				}
			}
		} catch (\InvalidArgumentException $e) {
			// Invalid uuid: nothing safe to remove.
		}
	}

	/**
	 * Total bytes currently stored below the proposal root
	 *
	 * @access public
	 * @return int $bytes
	 */
	public static function usage_bytes(): int {
		try {
			$root = self::root();
		} catch (\Exception $e) {
			return 0;
		}

		$total = 0;
		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
			\RecursiveIteratorIterator::LEAVES_ONLY
		);
		foreach ($iterator as $file) {
			if ($file->isFile() === true) {
				$total += (int) $file->getSize();
			}
		}

		return $total;
	}

	/**
	 * Remove files and directories not referenced by any active proposal
	 *
	 * @access public
	 * @param array<int,array{uuid:string,local_path:?string}> $active_rows
	 * @return array $report removed_files, removed_directories
	 */
	public static function sweep_orphans(array $active_rows): array {
		$report = [ 'removed_files' => 0, 'removed_directories' => 0 ];
		try {
			$root = self::root();
		} catch (\Exception $e) {
			return $report;
		}

		$keep = [];
		foreach ($active_rows as $row) {
			$uuid = (string) ($row['uuid'] ?? '');
			$local_path = $row['local_path'] ?? null;
			if ($uuid === '' || $local_path === null || trim((string) $local_path) === '') {
				continue;
			}
			$keep[str_replace('\\', '/', trim((string) $local_path))] = true;
		}

		$directories = @scandir($root);
		if (is_array($directories) === false) {
			return $report;
		}

		foreach ($directories as $directory) {
			if ($directory === '.' || $directory === '..') {
				continue;
			}
			$directory_path = $root . '/' . $directory;
			if (is_dir($directory_path) === false) {
				continue;
			}
			$files = @scandir($directory_path);
			if (is_array($files) === false) {
				continue;
			}
			foreach ($files as $file) {
				if ($file === '.' || $file === '..') {
					continue;
				}
				$file_path = $directory_path . '/' . $file;
				$relative = $directory . '/' . $file;
				if (is_file($file_path) === true && isset($keep[$relative]) === false) {
					if (@unlink($file_path) === true) {
						$report['removed_files']++;
					}
				}
			}
			$remaining = @scandir($directory_path);
			if (is_array($remaining) === true && count(array_diff($remaining, [ '.', '..' ])) === 0) {
				if (@rmdir($directory_path) === true) {
					$report['removed_directories']++;
				}
			}
		}

		return $report;
	}

	/**
	 * Directory for one proposal uuid below the root
	 *
	 * @access private
	 * @param string $proposal_uuid
	 * @return string $directory
	 * @throws \InvalidArgumentException On an unsafe uuid
	 */
	private static function proposal_directory(string $proposal_uuid): string {
		$proposal_uuid = trim($proposal_uuid);
		if (preg_match('/^[a-f0-9-]{36}$/', $proposal_uuid) !== 1) {
			throw new \InvalidArgumentException('Invalid proposal uuid');
		}

		return self::resolve_path(self::root(), $proposal_uuid);
	}

	/**
	 * Ensure a directory exists with private permissions
	 *
	 * @access private
	 * @param string $directory
	 * @return void
	 * @throws \Exception When the directory cannot be created
	 */
	private static function ensure_directory(string $directory): void {
		if (is_dir($directory) === true) {
			return;
		}
		if (@mkdir($directory, 0700, true) === false && is_dir($directory) === false) {
			throw new \Exception('Could not create the proposal storage directory');
		}
		@chmod($directory, 0700);
	}

	/**
	 * Read a config value from the application or global config
	 *
	 * @access private
	 * @param string $key
	 * @param mixed $default
	 * @return mixed $value
	 */
	private static function config_value(string $key, $default = null) {
		$config = null;
		try {
			$config = \Skeleton\Core\Application::get()->config;
		} catch (\Throwable $e) {
			// No web application in context (CLI/tests): try global config.
		}
		if ($config === null) {
			try {
				$config = \Skeleton\Core\Config::get();
			} catch (\Throwable $e) {
				return $default;
			}
		}
		if ($config === null || isset($config->$key) === false) {
			return $default;
		}

		return $config->$key;
	}
}
