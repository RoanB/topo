<?php
/**
 * Topo_Upload
 *
 * Server-side upload pipeline: validates the file, resolves and sanitizes the
 * NAS destination, rejects duplicate content for the same cave, publishes the
 * file atomically (upload to a temp name then rename) and indexes the
 * resulting row through Topo_Scanner::index_file().
 *
 * @author Roan Buysse <roan@buysse.io>
 */

use Skeleton\Database\Database;

class Topo_Upload {

	/**
	 * Default maximum upload size (100 MB)
	 *
	 * @var int $default_max_bytes
	 */
	public const DEFAULT_MAX_BYTES = 104857600;

	/**
	 * Allowed extensions mapped to their accepted finfo MIME types
	 *
	 * @var array<string, array<string>>
	 */
	public const ALLOWED_TYPES = [
		'pdf' => [ 'application/pdf' ],
		'jpg' => [ 'image/jpeg', 'image/pjpeg' ],
		'jpeg' => [ 'image/jpeg', 'image/pjpeg' ],
		'png' => [ 'image/png', 'image/x-png' ],
		'webp' => [ 'image/webp' ],
		'tif' => [ 'image/tiff' ],
		'tiff' => [ 'image/tiff' ],
		'gif' => [ 'image/gif' ],
	];

	/**
	 * Upload one file for a cave
	 *
	 * @access public
	 * @param Topo_Cave $cave
	 * @param string $local_path Local path of the uploaded bytes
	 * @param string $original_filename Original upload name
	 * @param array $options label, source, year, favorite, uploaded_by, client
	 * @return array status uploaded|duplicate, file, relative_path, remote_path, filename
	 * @throws \Exception On validation or transport failure (nothing left behind)
	 */
	public static function upload(Topo_Cave $cave, string $local_path, string $original_filename, array $options = []): array {
		if (is_file($local_path) === false || is_readable($local_path) === false) {
			throw new \Exception('The upload file could not be read');
		}

		$max_bytes = (int) ($options['max_bytes'] ?? self::max_bytes());
		$filename = Topo_Upload_Path::build_filename($original_filename, (string) $cave->name, $options);
		$temp_local = tempnam(sys_get_temp_dir(), 'topo-upload-');
		if ($temp_local === false) {
			throw new \Exception('Could not create a temporary upload file');
		}

		$client = $options['client'] ?? Topo_Nas::create();
		$publish_remote = null;
		$temp_remote = null;

		try {
			// Keep the uploaded bytes in our own temp file outside the webroot
			// and validate that exact copy.
			if (copy($local_path, $temp_local) === false) {
				throw new \Exception('Could not stage the upload file');
			}

			$validated = self::validate_file($temp_local, $original_filename, $max_bytes);
			$sha256 = hash_file('sha256', $temp_local);
			if ($sha256 === false) {
				throw new \Exception('Could not hash the upload file');
			}

			$existing = self::find_duplicate($cave, $sha256);
			if ($existing !== null) {
				return [
					'status' => 'duplicate',
					'duplicate' => true,
					'file' => $existing,
					'filename' => (string) $existing->filename,
					'relative_path' => (string) $existing->relative_path,
					'remote_path' => null,
				];
			}

			$root = $client->get_folder_path();
			$resolved = self::resolve_destination(
				$cave,
				$root,
				$filename,
				(string) ($options['destination_folder'] ?? '')
			);

			// Create the parent folder first, then make the target name unique
			// when the share already holds a file with that name.
			$client->create_folder($resolved['folder_remote']);
			$existing_names = [];
			foreach ($client->list_folder($resolved['folder_remote']) as $entry) {
				if ($entry['is_dir'] === false) {
					$existing_names[(string) $entry['name']] = true;
				}
			}

			$copy_number = 2;
			while (isset($existing_names[$filename]) === true) {
				$filename = Topo_Upload_Path::with_copy_suffix($resolved['filename'], $copy_number);
				$copy_number++;
			}

			$resolved = Topo_Upload_Path::resolve_in_folder($root, $resolved['folder_relative'], $filename);
			$final_remote = $resolved['remote_path'];
			$temp_remote = $final_remote . '.uploading-' . bin2hex(random_bytes(4));

			$client->upload_file($temp_local, $temp_remote);
			$client->rename_file($temp_remote, $final_remote);
			$temp_remote = null;
			$publish_remote = $final_remote;

			$scanner = new Topo_Scanner($client);
			$file = $scanner->index_file($resolved['relative_path'], [
				'source' => 'upload',
				'uploaded_by' => $options['uploaded_by'] ?? null,
				'topo_cave_id' => (int) $cave->id,
				'favorite' => !empty($options['favorite']),
			], $temp_local);

			$publish_remote = null;

			return [
				'status' => 'uploaded',
				'duplicate' => false,
				'file' => $file,
				'filename' => $filename,
				'relative_path' => $resolved['relative_path'],
				'remote_path' => $final_remote,
			];
		} catch (\Exception $e) {
			if ($temp_remote !== null) {
				try {
					$client->delete_file($temp_remote);
				} catch (\Exception $cleanup_error) {
					// The original failure is the one worth reporting.
				}
			}
			if ($publish_remote !== null) {
				try {
					$client->delete_file($publish_remote);
				} catch (\Exception $cleanup_error) {
					// Leave no half-written published file for the next scan.
				}
			}

			throw $e;
		} finally {
			@unlink($temp_local);
		}
	}

	/**
	 * Destination folders the uploader can target for a cave
	 *
	 * The auto-generated Country/Province/Cave folder is always first.
	 * When the cave already has linked files, each distinct folder that
	 * holds one of them is offered as an extra choice so a new topo can
	 * land beside the existing ones.
	 *
	 * @access public
	 * @param Topo_Cave $cave
	 * @param string $root Configured NAS root folder
	 * @return array<int,array> folder_relative, remote_path, existing_count, is_suggested
	 */
	public static function destination_options(Topo_Cave $cave, string $root): array {
		$unsorted = self::unsorted_folder();
		$suggested = Topo_Upload_Path::resolve($root, $cave, 'placeholder.pdf', $unsorted)['folder_relative'];
		$existing = Topo_File::get_folder_counts_by_cave((int) $cave->id);

		$options = [
			[
				'folder_relative' => $suggested,
				'remote_path' => Topo_Upload_Path::remote_path($root, $suggested),
				'existing_count' => (int) ($existing[$suggested] ?? 0),
				'is_suggested' => true,
			],
		];

		foreach ($existing as $folder => $count) {
			if ($folder === $suggested) {
				continue;
			}
			$options[] = [
				'folder_relative' => $folder,
				'remote_path' => Topo_Upload_Path::remote_path($root, (string) $folder),
				'existing_count' => (int) $count,
				'is_suggested' => false,
			];
		}

		return $options;
	}

	/**
	 * Resolve one upload destination against the cave's allowed folders
	 *
	 * An empty destination picks the auto-generated folder; a non-empty
	 * one must be the suggested folder or an existing folder holding a
	 * file linked to the cave.
	 *
	 * @access public
	 * @param Topo_Cave $cave
	 * @param string $root
	 * @param string $filename Already built filename
	 * @param string $destination_folder Requested relative folder
	 * @return array relative_path, remote_path, folder_relative, folder_remote
	 * @throws \InvalidArgumentException When the folder is not allowed
	 */
	public static function resolve_destination(Topo_Cave $cave, string $root, string $filename, string $destination_folder = ''): array {
		$options = self::destination_options($cave, $root);
		$selected = (string) $options[0]['folder_relative'];
		$requested = trim(str_replace('\\', '/', $destination_folder), '/');

		if ($requested !== '') {
			$allowed = false;
			foreach ($options as $option) {
				if ((string) $option['folder_relative'] === $requested) {
					$allowed = true;
					break;
				}
			}
			if ($allowed === false) {
				throw new \InvalidArgumentException('Destination folder is not allowed for this cave');
			}
			$selected = $requested;
		}

		return Topo_Upload_Path::resolve_in_folder($root, $selected, $filename);
	}

	/**
	 * Validate a local file against the allowlist and size limits
	 *
	 * @access public
	 * @param string $local_path
	 * @param string $original_filename
	 * @param int $max_bytes
	 * @return array size, mime_type, extension
	 * @throws \Exception On rejection
	 */
	public static function validate_file(string $local_path, string $original_filename, int $max_bytes = self::DEFAULT_MAX_BYTES): array {
		$size = filesize($local_path);
		if ($size === false || $size <= 0) {
			throw new \Exception('Empty files are not allowed');
		}

		if ($size > $max_bytes) {
			throw new \Exception('The file exceeds the maximum upload size');
		}

		$extension = strtolower((string) pathinfo($original_filename, PATHINFO_EXTENSION));
		if (isset(self::ALLOWED_TYPES[$extension]) === false) {
			throw new \Exception('This file type is not allowed');
		}

		$finfo = new \finfo(FILEINFO_MIME_TYPE);
		$mime_type = (string) $finfo->file($local_path);
		if (in_array($mime_type, self::ALLOWED_TYPES[$extension], true) === false) {
			throw new \Exception('The file content does not match an allowed type');
		}

		return [
			'size' => (int) $size,
			'mime_type' => $mime_type,
			'extension' => $extension,
		];
	}

	/**
	 * Link an existing file row to a cave instead of uploading a duplicate
	 *
	 * @access public
	 * @param Topo_Cave $cave
	 * @param int $file_id
	 * @return Topo_File $file
	 * @throws \Exception When the file row is unknown or archived
	 */
	public static function link_existing(Topo_Cave $cave, int $file_id): Topo_File {
		try {
			$file = Topo_File::get_by_id($file_id);
		} catch (\Exception $e) {
			throw new \Exception('The existing file row was not found');
		}

		if ($file->id === null || $file->archived !== null) {
			throw new \Exception('The existing file row is not active');
		}

		if ((int) ($file->topo_cave_id ?? 0) === (int) $cave->id) {
			return $file;
		}

		if ($file->topo_cave_id === null) {
			$file->topo_cave_id = $cave->id;
			$file->save();
		} else {
			Topo_File_Cave::link((int) $file->id, (int) $cave->id);
		}

		Topo_Link_Archive::remove((int) $file->id, (int) $cave->id);

		return $file;
	}

	/**
	 * Find an active file with the same content already linked to the cave
	 *
	 * @access private
	 * @param Topo_Cave $cave
	 * @param string $sha256
	 * @return ?Topo_File $file
	 */
	public static function find_duplicate(Topo_Cave $cave, string $sha256): ?Topo_File {
		$database = Database::get();
		$id = $database->get_one(
			'SELECT f.id FROM topo_file f
			WHERE f.archived IS NULL
			AND f.sha256 = ?
			AND f.size_bytes > 0
			AND (
				f.topo_cave_id = ?
				OR EXISTS (
					SELECT 1 FROM topo_file_cave fc
					WHERE fc.topo_file_id = f.id
					AND fc.topo_cave_id = ?
					AND fc.archived IS NULL
				)
			)
			LIMIT 1',
			[ $sha256, (int) $cave->id, (int) $cave->id ]
		);

		if ($id === null) {
			return null;
		}

		try {
			return Topo_File::get_by_id((int) $id);
		} catch (\Exception $e) {
			return null;
		}
	}

	/**
	 * Maximum upload size from config
	 *
	 * @access public
	 * @return int $bytes
	 */
	public static function max_bytes(): int {
		$settings = Topo_Nas::settings();
		if (isset($settings['max_upload_bytes']) === true && (int) $settings['max_upload_bytes'] > 0) {
			return (int) $settings['max_upload_bytes'];
		}

		return self::DEFAULT_MAX_BYTES;
	}

	/**
	 * Configured unsorted/holding folder name
	 *
	 * @access public
	 * @return string $folder
	 */
	public static function unsorted_folder(): string {
		$settings = Topo_Nas::settings();
		if (isset($settings['unsorted_folder']) === true && trim((string) $settings['unsorted_folder']) !== '') {
			return trim((string) $settings['unsorted_folder']);
		}

		return Topo_Upload_Path::DEFAULT_UNSORTED;
	}
}
