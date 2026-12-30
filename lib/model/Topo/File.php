<?php
/**
 * Topo_File
 *
 * One file of the NAS topos folder, indexed in place: the tool stores
 * only metadata (path relative to the NAS root, size, mime type, sha256,
 * NAS modification timestamp) and streams the original from the NAS on
 * demand. relative_path is the stable identity — the unique key that
 * makes an incremental scan cheap and safe. topo_cave_id links a file to
 * its cave; files link without a cave stay in the review queue until
 * matched or assigned by hand.
 *
 * @author Roan Buysse <roan@buysse.be>
 */

use Skeleton\Database\Database;

class Topo_File {
	use \Skeleton\Object\Model;
	use \Skeleton\Object\Uuid;
	use \Skeleton\Object\Get;
	use \Skeleton\Object\Save;
	use \Skeleton\Object\Delete;
	use \Skeleton\Pager\Page;

	/**
	 * Archive a file row (soft delete)
	 *
	 * @access public
	 */
	public function archive(): void {
		$this->archived = date('Y-m-d H:i:s');
		$this->save();
	}

	/**
	 * Restore an archived file row
	 *
	 * @access public
	 */
	public function restore(): void {
		$this->archived = null;
		$this->save();
	}

	/**
	 * Get a file by its path relative to the NAS root
	 *
	 * @access public
	 * @param string $relative_path
	 * @return ?Topo_File $file
	 */
	public static function get_by_relative_path(string $relative_path): ?self {
		$database = Database::get();
		$id = $database->get_one(
			'SELECT id FROM topo_file WHERE relative_path = ?',
			[ $relative_path ]
		);

		if ($id === null) {
			return null;
		}

		return self::get_by_id((int) $id);
	}

	/**
	 * Does another active row carry the same content hash
	 *
	 * The duplicate check behind REQ-306: it is what tells a retired spare
	 * copy from a file that genuinely left the library and came back. It
	 * reads the `sha256` index, so it stays cheap enough to ask per file
	 * during a scan. Zero-byte rows never count as a twin — the fifteen
	 * empty files in the library share the hash of the empty string
	 * without being copies of one another.
	 *
	 * @access public
	 * @param int $topo_file_id The row to exclude: the copy being judged
	 * @param string $sha256
	 * @return bool $twin
	 */
	public static function has_active_twin(int $topo_file_id, string $sha256): bool {
		$database = Database::get();
		$id = $database->get_one(
			'SELECT id FROM topo_file
			WHERE sha256 = ?
			AND id <> ?
			AND archived IS NULL
			AND size_bytes > 0
			LIMIT 1',
			[ $sha256, $topo_file_id ]
		);

		return $id !== null;
	}

	/**
	 * Count the unassigned active files
	 *
	 * The size of the review queue: files the scanner could not match to
	 * a cave. Counted, never fetched whole — the queue is listed through
	 * a pager and a full materialisation blew the memory limit.
	 *
	 * @access public
	 * @return int $count
	 */
	public static function count_unassigned(): int {		$database = Database::get();
		$count = $database->get_one(
			'SELECT COUNT(*) FROM topo_file
			WHERE archived IS NULL
			AND topo_cave_id IS NULL'
		);

		return (int) $count;
	}

	/**
	 * Get the library's holding folders with their unassigned counts
	 *
	 * The second path segment is the folder under the library root
	 * ("Speleo - Topo's/Belgie/…"): a country or a holding folder
	 * ("nog te sorteren"). The review queue's country filter picks
	 * from this list, so only folders that actually carry unassigned
	 * files appear.
	 *
	 * @access public
	 * @return array Array of [folder, count] rows
	 */
	public static function get_folder_counts(): array {
		$database = Database::get();

		return $database->get_all(
			'SELECT SUBSTRING_INDEX(SUBSTRING_INDEX(relative_path, "/", 2), "/", -1) AS folder,
			COUNT(*) AS count
			FROM topo_file
			WHERE archived IS NULL
			AND topo_cave_id IS NULL
			GROUP BY folder
			ORDER BY folder'
		);
	}

	/**
	 * The root folder every relative path starts with
	 *
	 * The country filter anchors its LIKE to this prefix so a deeper
	 * folder of the same name can never widen the filter. One value
	 * exists for the whole index today; answers null when the index
	 * ever holds mixed roots — the caller then falls back to an
	 * unanchored condition.
	 *
	 * @access public
	 * @return ?string $root_folder
	 */
	public static function get_root_folder(): ?string {
		$database = Database::get();
		$roots = $database->get_column(
			'SELECT DISTINCT SUBSTRING_INDEX(relative_path, "/", 1) FROM topo_file'
		);

		if (count($roots) !== 1) {
			return null;
		}

		return (string) $roots[0];
	}

	/**
	 * Get the cave this file belongs to
	 *
	 * @access public
	 * @return ?Topo_Cave $cave
	 */
	public function get_cave(): ?Topo_Cave {
		if ($this->topo_cave_id === null) {
			return null;
		}

		try {
			return Topo_Cave::get_by_id((int) $this->topo_cave_id);
		} catch (\Exception $e) {
			return null;
		}
	}

	/**
	 * Can this file be shown in the in-page lightbox
	 *
	 * The single source of truth for the viewable-type allowlist: PDFs
	 * and images, the two families a browser can render inline. Every
	 * other mime type is download-only (REQ-509). The three file-list
	 * templates and the browser-side viewer all use this rule, so the
	 * eye affordance never appears for a file the lightbox cannot show.
	 *
	 * @access public
	 * @return bool $viewable
	 */
	public function is_viewable(): bool {
		$mime_type = strtolower(trim((string) $this->mime_type));

		if (str_starts_with($mime_type, 'image/') === true) {
			return true;
		}

		return str_starts_with($mime_type, 'application/pdf') === true;
	}

	/**
	 * Get the active files of one cave, favorites first
	 *
	 * The merged list: primary files plus the files additionally linked
	 * to the cave (topo_file_cave, REQ-508) — see
	 * Topo_Cave::get_files(). The starred file (topo_file.favorite,
	 * REQ-507) leads the list, then filename order.
	 *
	 * @access public
	 * @param int $topo_cave_id
	 * @return array<Topo_File> $files
	 */
	public static function get_by_cave(int $topo_cave_id): array {
		$database = Database::get();
		$ids = $database->get_column(
			'SELECT f.id FROM topo_file f
			WHERE f.archived IS NULL
			AND (
				f.topo_cave_id = ?
				OR EXISTS (
					SELECT 1 FROM topo_file_cave fc
					WHERE fc.topo_file_id = f.id
					AND fc.topo_cave_id = ?
					AND fc.archived IS NULL
				)
			)
			ORDER BY f.favorite DESC, f.filename',
			[ $topo_cave_id, $topo_cave_id ]
		);

		return self::get_by_ids($ids);
	}

	/**
	 * Distinct folders that hold files linked to one cave
	 *
	 * Files linked through topo_file.topo_cave_id and the additional
	 * topo_file_cave links both count. The key is the folder relative to
	 * the NAS root, the value the number of active files in it.
	 *
	 * @access public
	 * @param int $topo_cave_id
	 * @return array<string,int> $folders
	 */
	public static function get_folder_counts_by_cave(int $topo_cave_id): array {
		$database = Database::get();
		$paths = $database->get_column(
			'SELECT f.relative_path FROM topo_file f
			WHERE f.archived IS NULL
			AND (
				f.topo_cave_id = ?
				OR EXISTS (
					SELECT 1 FROM topo_file_cave fc
					WHERE fc.topo_file_id = f.id
					AND fc.topo_cave_id = ?
					AND fc.archived IS NULL
				)
			)',
			[ $topo_cave_id, $topo_cave_id ]
		);

		$folders = [];
		foreach ($paths as $path) {
			$folder = dirname(str_replace('\\', '/', (string) $path));
			if ($folder === '.' || $folder === '/' || $folder === '') {
				continue;
			}
			if (isset($folders[$folder]) === false) {
				$folders[$folder] = 0;
			}
			$folders[$folder]++;
		}

		ksort($folders);

		return $folders;
	}

	/**
	 * Count the active files in the index
	 *
	 * @access public
	 * @return int $count
	 */
	public static function count_active(): int {
		$database = Database::get();
		$count = $database->get_one('SELECT COUNT(*) FROM topo_file WHERE archived IS NULL');

		return (int) $count;
	}
}
