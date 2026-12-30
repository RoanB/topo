<?php
/**
 * Topo_Upload_Path
 *
 * Builds and sanitizes the NAS destination path for an uploaded topo:
 *
 *   <root>/<Country>/<Province>/<Cave display name>/<filename>
 *
 * Country uses Topo_Match's canonical folder spelling, province falls back to
 * the commune and then to the configured holding folder ("nog te sorteren").
 * Every segment is sanitized; traversal outside the configured root is
 * rejected before any NAS write.
 *
 * @author Roan Buysse <roan@buysse.io>
 */

class Topo_Upload_Path {

	/**
	 * Maximum length of one folder or file segment
	 *
	 * @var int $max_segment_length
	 */
	public const MAX_SEGMENT_LENGTH = 120;

	/**
	 * Default holding folder for unknown country/province
	 *
	 * @var string $default_unsorted
	 */
	public const DEFAULT_UNSORTED = 'nog te sorteren';

	/**
	 * Sanitize one path segment
	 *
	 * Strips path separators, traversal sequences, control and reserved
	 * characters; collapses whitespace; trims dots and spaces; limits the
	 * length. Throws when nothing usable remains.
	 *
	 * @access public
	 * @param string $value
	 * @return string $segment
	 * @throws \InvalidArgumentException When the cleaned segment is empty
	 */
	public static function sanitize_segment(string $value): string {
		$value = (string) preg_replace('/[\x00-\x1F\x7F]/u', ' ', $value);
		$value = str_replace([ '/', '\\' ], ' ', $value);

		while (str_contains($value, '..') === true) {
			$value = str_replace('..', '', $value);
		}

		$value = str_replace([ '<', '>', ':', '"', '|', '?', '*' ], ' ', $value);
		$value = (string) preg_replace('/\s+/u', ' ', $value);
		$value = trim($value, " .\t\n\r\0\x0B");

		if (mb_strlen($value, 'UTF-8') > self::MAX_SEGMENT_LENGTH) {
			$value = mb_substr($value, 0, self::MAX_SEGMENT_LENGTH, 'UTF-8');
			$value = trim($value, " .\t\n\r\0\x0B");
		}

		if ($value === '' || $value === '.' || $value === '..') {
			throw new \InvalidArgumentException('Empty or invalid path segment');
		}

		return $value;
	}

	/**
	 * Sanitize a filename while preserving its extension
	 *
	 * @access public
	 * @param string $filename
	 * @param int $max_length
	 * @return string $filename
	 * @throws \InvalidArgumentException When the cleaned filename is empty
	 */
	public static function sanitize_filename(string $filename, int $max_length = self::MAX_SEGMENT_LENGTH): string {
		$filename = basename(str_replace('\\', '/', $filename));
		$extension = strtolower((string) pathinfo($filename, PATHINFO_EXTENSION));
		$extension = (string) preg_replace('/[^a-z0-9]/', '', $extension);

		$base = $extension === '' ? $filename : substr($filename, 0, -(strlen($extension) + 1));
		$base = self::sanitize_segment($base);

		if ($extension === '') {
			return self::limit_filename($base, $max_length);
		}

		return self::limit_filename($base . '.' . $extension, $max_length);
	}

	/**
	 * Build the display filename for an uploaded file
	 *
	 * Without label/source/year the sanitized original basename is kept.
	 * With any of them supplied the curated form is used:
	 * "<Cave display name> - <label> (<source>, <year>).<ext>".
	 *
	 * @access public
	 * @param string $original_filename
	 * @param string $cave_name
	 * @param array $options label, source, year
	 * @return string $filename
	 * @throws \InvalidArgumentException When the result is empty
	 */
	public static function build_filename(string $original_filename, string $cave_name, array $options = []): string {
		$label = trim((string) ($options['label'] ?? ''));
		$source = trim((string) ($options['source'] ?? ''));
		$year = trim((string) ($options['year'] ?? ''));

		if ($label === '' && $source === '' && $year === '') {
			return self::sanitize_filename($original_filename);
		}

		$extension = strtolower((string) pathinfo(basename($original_filename), PATHINFO_EXTENSION));
		$extension = (string) preg_replace('/[^a-z0-9]/', '', $extension);
		if ($extension === '') {
			throw new \InvalidArgumentException('Missing file extension');
		}

		$base = self::sanitize_segment($cave_name);
		if ($label !== '') {
			$clean_label = self::clean_optional_part($label);
			if ($clean_label !== '') {
				$base .= ' - ' . $clean_label;
			}
		}

		$details = [];
		$clean_source = self::clean_optional_part($source);
		if ($clean_source !== '') {
			$details[] = $clean_source;
		}
		$clean_year = self::clean_optional_part($year);
		if ($clean_year !== '') {
			$details[] = $clean_year;
		}
		if (count($details) > 0) {
			$base .= ' (' . implode(', ', $details) . ')';
		}

		return self::limit_filename($base . '.' . $extension, self::MAX_SEGMENT_LENGTH);
	}

	/**
	 * Append a (copy N) suffix before the extension, within the length limit
	 *
	 * @access public
	 * @param string $filename
	 * @param int $copy_number 2 for the first copy
	 * @return string $filename
	 */
	public static function with_copy_suffix(string $filename, int $copy_number): string {
		$extension = (string) pathinfo($filename, PATHINFO_EXTENSION);
		$base = $extension === '' ? $filename : substr($filename, 0, -(strlen($extension) + 1));
		$suffix = ' (copy ' . max(2, $copy_number) . ')';
		$tail = $extension === '' ? $suffix : $suffix . '.' . $extension;

		$available = self::MAX_SEGMENT_LENGTH - mb_strlen($tail, 'UTF-8');
		if ($available < 1) {
			$available = 1;
		}
		$base = trim(mb_substr($base, 0, $available, 'UTF-8'), ' .');

		return $base . $tail;
	}

	/**
	 * Build the relative path below the NAS root
	 *
	 * @access public
	 * @param string $country Raw cave country value
	 * @param ?string $province Raw province value
	 * @param string $location Raw commune value
	 * @param string $cave_name Raw cave name
	 * @param string $filename Already built filename
	 * @param string $unsorted Holding folder for unknown country/province
	 * @return string $relative_path
	 */
	public static function build_relative_path(string $country, ?string $province, string $location, string $cave_name, string $filename, string $unsorted = self::DEFAULT_UNSORTED): string {
		$country_folder = self::sanitize_segment(Topo_Match::country_folder($country, $unsorted));

		$province_value = trim((string) ($province ?? ''));
		if ($province_value === '') {
			$province_value = trim($location);
		}
		if ($province_value === '') {
			$province_value = $unsorted;
		}

		$segments = [
			$country_folder,
			self::sanitize_segment($province_value),
			self::sanitize_segment($cave_name),
			self::sanitize_filename($filename),
		];

		$relative_path = implode('/', $segments);
		self::assert_safe_relative_path($relative_path);

		return $relative_path;
	}

	/**
	 * Resolve relative and absolute paths for a cave upload
	 *
	 * @access public
	 * @param string $root Configured NAS root folder
	 * @param Topo_Cave $cave
	 * @param string $filename
	 * @param string $unsorted
	 * @return array relative_path, remote_path, folder_relative, folder_remote
	 */
	public static function resolve(string $root, Topo_Cave $cave, string $filename, string $unsorted = self::DEFAULT_UNSORTED): array {
		$relative_path = self::build_relative_path(
			(string) $cave->country,
			$cave->province === null ? null : (string) $cave->province,
			(string) $cave->location,
			(string) $cave->name,
			$filename,
			$unsorted
		);

		$folder_relative = dirname($relative_path);
		if ($folder_relative === '.') {
			$folder_relative = '';
		}

		$remote_path = self::remote_path($root, $relative_path);
		$folder_remote = self::remote_path($root, $folder_relative);

		return [
			'filename' => basename($relative_path),
			'relative_path' => $relative_path,
			'remote_path' => $remote_path,
			'folder_relative' => $folder_relative,
			'folder_remote' => $folder_remote,
		];
	}

	/**
	 * Resolve a filename inside an explicit folder below the root
	 *
	 * Used when the upload targets a folder that already holds files for
	 * the cave instead of the auto-generated Country/Province/Cave folder.
	 *
	 * @access public
	 * @param string $root
	 * @param string $folder_relative Folder path below the root
	 * @param string $filename
	 * @return array relative_path, remote_path, folder_relative, folder_remote
	 * @throws \InvalidArgumentException On an unsafe folder or filename
	 */
	public static function resolve_in_folder(string $root, string $folder_relative, string $filename): array {
		$folder_relative = trim(str_replace('\\', '/', $folder_relative), '/');
		$relative_path = $folder_relative . '/' . ltrim($filename, '/');

		self::assert_safe_relative_path($relative_path);

		$remote_path = self::remote_path($root, $relative_path);
		$folder_remote = self::remote_path($root, $folder_relative);

		return [
			'filename' => basename($relative_path),
			'relative_path' => $relative_path,
			'remote_path' => $remote_path,
			'folder_relative' => $folder_relative,
			'folder_remote' => $folder_remote,
		];
	}

	/**
	 * Join root and relative path, rejecting traversal outside the root
	 *
	 * @access public
	 * @param string $root
	 * @param string $relative_path
	 * @return string $remote_path
	 * @throws \InvalidArgumentException On an unsafe path
	 */
	public static function remote_path(string $root, string $relative_path): string {
		$root = '/' . trim(str_replace('\\', '/', $root), '/');
		if (str_contains($root, '..') === true) {
			throw new \InvalidArgumentException('Unsafe NAS root path');
		}

		self::assert_safe_relative_path($relative_path);

		$remote_path = rtrim($root, '/') . '/' . ltrim($relative_path, '/');
		if (str_starts_with($remote_path, rtrim($root, '/') . '/') === false || str_contains($remote_path, '..') === true) {
			throw new \InvalidArgumentException('Path escapes the configured NAS root');
		}

		return $remote_path;
	}

	/**
	 * Assert a relative path is safe and stays inside its root
	 *
	 * @access public
	 * @param string $relative_path
	 * @return void
	 * @throws \InvalidArgumentException On traversal or unsafe characters
	 */
	public static function assert_safe_relative_path(string $relative_path): void {
		if ($relative_path === '' || str_starts_with($relative_path, '/') === true) {
			throw new \InvalidArgumentException('Relative path must be non-empty and relative');
		}

		if (str_contains($relative_path, '\\') === true || str_contains($relative_path, '..') === true) {
			throw new \InvalidArgumentException('Path traversal is not allowed');
		}

		if (preg_match('/[\x00-\x1F\x7F]/', $relative_path) === 1) {
			throw new \InvalidArgumentException('Control characters are not allowed');
		}

		foreach (explode('/', $relative_path) as $segment) {
			if ($segment === '' || $segment === '.' || $segment === '..') {
				throw new \InvalidArgumentException('Invalid path segment');
			}
		}
	}

	/**
	 * Limit a filename length while preserving its extension
	 *
	 * @access private
	 * @param string $filename
	 * @param int $max_length
	 * @return string $filename
	 */
	private static function limit_filename(string $filename, int $max_length): string {
		if (mb_strlen($filename, 'UTF-8') <= $max_length) {
			return $filename;
		}

		$extension = (string) pathinfo($filename, PATHINFO_EXTENSION);
		$suffix = $extension === '' ? '' : '.' . $extension;
		$available = $max_length - mb_strlen($suffix, 'UTF-8');
		$base = trim(mb_substr($filename, 0, max(1, $available), 'UTF-8'), ' .');

		return $base . $suffix;
	}

	/**
	 * Sanitize an optional filename part, returning empty when nothing remains
	 *
	 * @access private
	 * @param string $value
	 * @return string $cleaned
	 */
	private static function clean_optional_part(string $value): string {
		try {
			return self::sanitize_segment($value);
		} catch (\InvalidArgumentException $e) {
			return '';
		}
	}
}
