<?php
/**
 * Topo_Link_Archive
 *
 * One archived cave↔file association: when a file is unlinked from a
 * cave on the detail page, the pair is recorded here so the scanner's
 * NULL-fill and the settings re-link sweep never put it back
 * (REQ-305). The file itself stays indexed and unassigned — only the
 * association is refused, other caves may still claim the file.
 *
 * Rows are control records, not data: restoring a link deletes the row
 * outright (a soft delete would sit on the unique (file, cave) key and
 * block the next archive of the same pair).
 *
 * @author Roan Buysse <roan@buysse.be>
 */

use Skeleton\Database\Database;

class Topo_Link_Archive {
	use \Skeleton\Object\Model;
	use \Skeleton\Object\Uuid;
	use \Skeleton\Object\Get;
	use \Skeleton\Object\Save;
	use \Skeleton\Object\Delete;

	/**
	 * Refuse the association of one file with one cave
	 *
	 * Idempotent: archiving an already-archived pair keeps the original
	 * row (and its moment) untouched.
	 *
	 * @access public
	 * @param int $topo_file_id
	 * @param int $topo_cave_id
	 */
	public static function archive(int $topo_file_id, int $topo_cave_id): void {
		if (self::is_archived($topo_file_id, $topo_cave_id) === true) {
			return;
		}

		$link_archive = new self();
		$link_archive->topo_file_id = $topo_file_id;
		$link_archive->topo_cave_id = $topo_cave_id;
		$link_archive->save();
	}

	/**
	 * Lift the refusal of one file for one cave
	 *
	 * @access public
	 * @param int $topo_file_id
	 * @param int $topo_cave_id
	 */
	public static function remove(int $topo_file_id, int $topo_cave_id): void {
		$link_archive = self::get_by_file_cave($topo_file_id, $topo_cave_id);
		if ($link_archive === null) {
			return;
		}

		$link_archive->delete();
	}

	/**
	 * Whether a pair is refused
	 *
	 * @access public
	 * @param int $topo_file_id
	 * @param int $topo_cave_id
	 * @return bool $archived
	 */
	public static function is_archived(int $topo_file_id, int $topo_cave_id): bool {
		return self::get_by_file_cave($topo_file_id, $topo_cave_id) !== null;
	}

	/**
	 * The refusal row of one (file, cave) pair
	 *
	 * @access public
	 * @param int $topo_file_id
	 * @param int $topo_cave_id
	 * @return ?Topo_Link_Archive $link_archive
	 */
	public static function get_by_file_cave(int $topo_file_id, int $topo_cave_id): ?self {
		$database = Database::get();
		$id = $database->get_one(
			'SELECT id FROM topo_link_archive
			WHERE topo_file_id = ?
			AND topo_cave_id = ?',
			[ $topo_file_id, $topo_cave_id ]
		);

		if ($id === null) {
			return null;
		}

		return self::get_by_id((int) $id);
	}

	/**
	 * The refusal rows of one cave, most recent first
	 *
	 * @access public
	 * @param int $topo_cave_id
	 * @return array<Topo_Link_Archive> $link_archives
	 */
	public static function get_by_cave(int $topo_cave_id): array {
		$database = Database::get();
		$ids = $database->get_column(
			'SELECT id FROM topo_link_archive
			WHERE topo_cave_id = ?
			ORDER BY created DESC, id DESC',
			[ $topo_cave_id ]
		);

		return self::get_by_ids($ids);
	}

	/**
	 * The ids of the files refused by one cave
	 *
	 * The suggestion pool subtracts these, so a file you unlinked from
	 * this cave never proposes itself here again (REQ-305).
	 *
	 * @access public
	 * @param int $topo_cave_id
	 * @return array<int> $file_ids
	 */
	public static function get_archived_file_ids(int $topo_cave_id): array {
		$database = Database::get();

		return array_map('intval', $database->get_column(
			'SELECT topo_file_id FROM topo_link_archive WHERE topo_cave_id = ?',
			[ $topo_cave_id ]
		));
	}
}
