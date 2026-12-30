<?php
/**
 * Topo_File_Cave
 *
 * An additional (file, cave) link: one topo can document a system that
 * spans several caves — the Belgian Cave Guide fiche of the
 * Chawresse-Veronika system, the Wéron-Dellieux synthesis plan — and
 * should be visible on every cave it covers. The file's primary cave
 * stays in topo_file.topo_cave_id (the scanner's column: the matcher
 * fills it, the review queue works on it, manual assignments survive
 * re-scans); the rows here are the additional links, set by hand only
 * and never touched by the scan.
 *
 * Unlinking soft-archives the row and linking again restores it, so
 * the unique (topo_file_id, topo_cave_id) key never blocks a re-link.
 *
 * @author Roan Buysse <roan@buysse.be>
 */

use Skeleton\Database\Database;

class Topo_File_Cave {
	use \Skeleton\Object\Model;
	use \Skeleton\Object\Uuid;
	use \Skeleton\Object\Get;
	use \Skeleton\Object\Save;
	use \Skeleton\Object\Delete;

	/**
	 * Link a file to an additional cave
	 *
	 * Creates the pair, or restores an archived one — the unique key
	 * would refuse a second row for the same pair. The caller checks
	 * that the cave is not the file's primary cave.
	 *
	 * @access public
	 * @param int $topo_file_id
	 * @param int $topo_cave_id
	 * @return Topo_File_Cave $link
	 */
	public static function link(int $topo_file_id, int $topo_cave_id): self {
		$database = Database::get();
		$id = $database->get_one(
			'SELECT id FROM topo_file_cave
			WHERE topo_file_id = ?
			AND topo_cave_id = ?',
			[ $topo_file_id, $topo_cave_id ]
		);

		if ($id !== null) {
			$link = self::get_by_id((int) $id);
			if ($link->archived !== null) {
				$link->archived = null;
				$link->save();
			}

			return $link;
		}

		$link = new self();
		$link->topo_file_id = $topo_file_id;
		$link->topo_cave_id = $topo_cave_id;
		$link->save();

		return $link;
	}

	/**
	 * Unlink a file from an additional cave (soft delete)
	 *
	 * @access public
	 * @param int $topo_file_id
	 * @param int $topo_cave_id
	 */
	public static function unlink(int $topo_file_id, int $topo_cave_id): void {
		$database = Database::get();
		$id = $database->get_one(
			'SELECT id FROM topo_file_cave
			WHERE topo_file_id = ?
			AND topo_cave_id = ?
			AND archived IS NULL',
			[ $topo_file_id, $topo_cave_id ]
		);

		if ($id === null) {
			return;
		}

		$link = self::get_by_id((int) $id);
		$link->archived = date('Y-m-d H:i:s');
		$link->save();
	}

	/**
	 * Is the (file, cave) pair actively linked?
	 *
	 * @access public
	 * @param int $topo_file_id
	 * @param int $topo_cave_id
	 * @return bool $linked
	 */
	public static function is_linked(int $topo_file_id, int $topo_cave_id): bool {
		$database = Database::get();
		$count = $database->get_one(
			'SELECT COUNT(*) FROM topo_file_cave
			WHERE topo_file_id = ?
			AND topo_cave_id = ?
			AND archived IS NULL',
			[ $topo_file_id, $topo_cave_id ]
		);

		return (int) $count > 0;
	}

	/**
	 * The ids of the additional caves of one file
	 *
	 * Active links only. The file's primary cave is never among them
	 * (the link actions refuse that pair), but a stale manual row is
	 * filtered out here as well.
	 *
	 * @access public
	 * @param int $topo_file_id
	 * @return array<int> $cave_ids
	 */
	public static function get_cave_ids_by_file(int $topo_file_id): array {
		$database = Database::get();

		return array_map('intval', $database->get_column(
			'SELECT fc.topo_cave_id FROM topo_file_cave fc
			JOIN topo_cave c ON c.id = fc.topo_cave_id
			WHERE fc.topo_file_id = ?
			AND fc.archived IS NULL
			AND c.archived IS NULL
			AND c.id <> COALESCE(
				(SELECT f.topo_cave_id FROM topo_file f WHERE f.id = ?),
				0
			)
			ORDER BY c.name',
			[ $topo_file_id, $topo_file_id ]
		));
	}

	/**
	 * The ids of the files additionally linked to one cave
	 *
	 * Active links to active files. The cave's primary files are not
	 * part of this list — the caller merges both sides.
	 *
	 * @access public
	 * @param int $topo_cave_id
	 * @return array<int> $file_ids
	 */
	public static function get_file_ids_by_cave(int $topo_cave_id): array {
		$database = Database::get();

		return array_map('intval', $database->get_column(
			'SELECT fc.topo_file_id FROM topo_file_cave fc
			JOIN topo_file f ON f.id = fc.topo_file_id
			WHERE fc.topo_cave_id = ?
			AND fc.archived IS NULL
			AND f.archived IS NULL
			AND f.topo_cave_id <> ?
			ORDER BY f.favorite DESC, f.filename',
			[ $topo_cave_id, $topo_cave_id ]
		));
	}
}
