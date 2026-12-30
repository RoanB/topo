<?php
/**
 * Topo_Rigging_Item
 *
 * One row of a cave's rigging list: the pitch (its name, its depth),
 * the rope length needed for it, the anchoring material required
 * (S = spits, BR = broches, An = amarrages forés) and a free note. The
 * rows of one list are ordered by sort_order; a list's rows are only
 * edited through Topo_Rigging_List::set_items().
 *
 * @author Roan Buysse <roan@buysse.be>
 */

use Skeleton\Database\Database;

class Topo_Rigging_Item {
	use \Skeleton\Object\Model;
	use \Skeleton\Object\Uuid;
	use \Skeleton\Object\Get;
	use \Skeleton\Object\Save;
	use \Skeleton\Object\Delete;
	use \Skeleton\Pager\Page;

	/**
	 * The ordered rows of one rigging list
	 *
	 * @access public
	 * @param int $topo_rigging_list_id
	 * @return array<Topo_Rigging_Item> $items
	 */
	public static function get_by_list(int $topo_rigging_list_id): array {
		$database = Database::get();
		$ids = $database->get_column(
			'SELECT id FROM topo_rigging_item
			WHERE topo_rigging_list_id = ?
			AND archived IS NULL
			ORDER BY sort_order ASC',
			[ $topo_rigging_list_id ]
		);

		return self::get_by_ids($ids);
	}

	/**
	 * Remove every row of one rigging list
	 *
	 * Rows carry no identity worth keeping (the list is the unit the
	 * user knows), so a re-save replaces them with a hard delete; the
	 * list row itself stays.
	 *
	 * @access public
	 * @param int $topo_rigging_list_id
	 */
	public static function delete_by_list(int $topo_rigging_list_id): void {
		$database = Database::get();
		$database->query(
			'DELETE FROM topo_rigging_item WHERE topo_rigging_list_id = ?',
			[ $topo_rigging_list_id ]
		);
	}

	/**
	 * Localized value of a rigging text field with fallback
	 *
	 * @access public
	 * @param string $field section|title|material|note
	 * @param string $language en|nl|fr
	 * @return string $value
	 */
	public function get_text_for_language(string $field, string $language = 'en'): string {
		if (in_array($field, [ 'section', 'title', 'material', 'note' ], true) === false) {
			return '';
		}
		if (in_array($language, [ 'en', 'nl', 'fr' ], true) === false) {
			$language = 'en';
		}
		foreach (array_values(array_unique([ $language, 'en', 'nl', 'fr' ])) as $code) {
			$property = $code === 'en' ? $field : $field . '_' . $code;
			$value = $this->$property;
			if ($value !== null && trim((string) $value) !== '') {
				return (string) $value;
			}
		}

		return '';
	}

}
