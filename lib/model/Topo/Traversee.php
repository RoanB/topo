<?php
/**
 * Topo_Traversee
 *
 * A through-trip link between two caves (entrances): you can enter one
 * side and come out the other. One row per unordered cave pair (the
 * smaller id is always stored first); soft-archived so a link can be
 * restored. Links are managed by hand from the cave detail page.
 *
 * @author Roan Buysse <roan@buysse.be>
 */

use Skeleton\Database\Database;

class Topo_Traversee {
	use \Skeleton\Object\Model;
	use \Skeleton\Object\Uuid;
	use \Skeleton\Object\Get;
	use \Skeleton\Object\Save;
	use \Skeleton\Object\Delete;

	/**
	 * Link two caves as a traversée
	 *
	 * Idempotent: an archived pair is restored, the unique key would
	 * refuse a second row for the same pair. The caller must ensure the
	 * two caves differ and are active.
	 *
	 * @access public
	 * @param int $cave_a_id
	 * @param int $cave_b_id
	 * @return Topo_Traversee $link
	 */
	public static function link(int $cave_a_id, int $cave_b_id): self {
		if ($cave_a_id === $cave_b_id) {
			throw new \Exception('A cave cannot be linked to itself');
		}

		$first = min($cave_a_id, $cave_b_id);
		$second = max($cave_a_id, $cave_b_id);

		$database = Database::get();
		$id = $database->get_one(
			'SELECT id FROM topo_traversee
			WHERE cave_a_id = ?
			AND cave_b_id = ?',
			[ $first, $second ]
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
		$link->cave_a_id = $first;
		$link->cave_b_id = $second;
		$link->save();

		return $link;
	}

	/**
	 * Unlink two caves (soft delete)
	 *
	 * @access public
	 * @param int $cave_a_id
	 * @param int $cave_b_id
	 */
	public static function unlink(int $cave_a_id, int $cave_b_id): void {
		$first = min($cave_a_id, $cave_b_id);
		$second = max($cave_a_id, $cave_b_id);

		$database = Database::get();
		$id = $database->get_one(
			'SELECT id FROM topo_traversee
			WHERE cave_a_id = ?
			AND cave_b_id = ?
			AND archived IS NULL',
			[ $first, $second ]
		);

		if ($id === null) {
			return;
		}

		$link = self::get_by_id((int) $id);
		$link->archived = date('Y-m-d H:i:s');
		$link->save();
	}

	/**
	 * Whether two caves are actively linked as a traversée
	 *
	 * @access public
	 * @param int $cave_a_id
	 * @param int $cave_b_id
	 * @return bool $linked
	 */
	public static function is_linked(int $cave_a_id, int $cave_b_id): bool {
		$first = min($cave_a_id, $cave_b_id);
		$second = max($cave_a_id, $cave_b_id);

		$database = Database::get();
		$count = $database->get_one(
			'SELECT COUNT(*) FROM topo_traversee
			WHERE cave_a_id = ?
			AND cave_b_id = ?
			AND archived IS NULL',
			[ $first, $second ]
		);

		return (int) $count > 0;
	}

	/**
	 * The ids of the caves linked to one cave as a traversée
	 *
	 * Active links only, distinct, excluding the cave itself.
	 *
	 * @access public
	 * @param int $cave_id
	 * @return array<int> $cave_ids
	 */
	public static function get_linked_cave_ids(int $cave_id): array {
		$database = Database::get();
		$ids = $database->get_column(
			'SELECT CASE WHEN cave_a_id = ? THEN cave_b_id ELSE cave_a_id END
			FROM topo_traversee
			WHERE archived IS NULL
			AND (cave_a_id = ? OR cave_b_id = ?)',
			[ $cave_id, $cave_id, $cave_id ]
		);

		return array_values(array_unique(array_map('intval', $ids)));
	}

	/**
	 * The ids of the active caves that are part of at least one traversée
	 *
	 * @access public
	 * @return array<int> $cave_ids
	 */
	public static function get_caves_with_traversee_ids(): array {
		$database = Database::get();
		$ids = $database->get_column(
			'SELECT cave_a_id FROM topo_traversee WHERE archived IS NULL
			UNION
			SELECT cave_b_id FROM topo_traversee WHERE archived IS NULL'
		);

		return array_values(array_unique(array_map('intval', $ids)));
	}

	/**
	 * The ids of the active caves that are part of NO traversée
	 *
	 * @access public
	 * @return array<int> $cave_ids
	 */
	public static function get_caves_without_traversee_ids(): array {
		$database = Database::get();
		$all = $database->get_column('SELECT id FROM topo_cave WHERE archived IS NULL');
		$with_set = array_flip(self::get_caves_with_traversee_ids());

		$result = [];
		foreach ($all as $id) {
			if (isset($with_set[(int) $id]) === false) {
				$result[] = (int) $id;
			}
		}

		return $result;
	}
}
