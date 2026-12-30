<?php
/**
 * Topo_Rigging_List
 *
 * One named rigging list of a cave ("Central Part", "Number One", …,
 * one per path/route). Every list stays editable: the detail page's
 * picker selects any list by name and its rows can be updated at any
 * time — there is no version numbering and nothing that freezes an
 * older list. The rows live in Topo_Rigging_Item.
 *
 * @author Roan Buysse <roan@buysse.be>
 */

use Skeleton\Database\Database;

class Topo_Rigging_List {
	use \Skeleton\Object\Model;
	use \Skeleton\Object\Uuid;
	use \Skeleton\Object\Get;
	use \Skeleton\Object\Save;
	use \Skeleton\Object\Delete;
	use \Skeleton\Pager\Page;

	/**
	 * Archive a rigging list (soft delete)
	 *
	 * The list leaves the picker and every display; its rows stay in
	 * the database untouched (the list is the unit, the rows are only
	 * reached through it), so nothing is lost by a delete.
	 *
	 * @access public
	 */
	public function archive(): void {
		$this->archived = date('Y-m-d H:i:s');
		$this->save();
	}

	/**
	 * All rigging lists of a cave, human-verified lists first
	 *
	 * Lists without the auto_generated flag always sort before lists marked
	 * as generated automatically, so curated routes stay visible on top in
	 * the admin picker and on the front detail and share pages.
	 *
	 * @access public
	 * @param int $topo_cave_id
	 * @return array<Topo_Rigging_List> $lists
	 */
	public static function get_all_by_cave(int $topo_cave_id): array {
		$database = Database::get();
		$ids = $database->get_column(
			'SELECT id FROM topo_rigging_list
			WHERE topo_cave_id = ?
			AND archived IS NULL
			ORDER BY auto_generated ASC, name ASC',
			[ $topo_cave_id ]
		);

		return self::get_by_ids($ids);
	}

	/**
	 * One list of a cave, only when it belongs to it
	 *
	 * @access public
	 * @param int $topo_cave_id
	 * @param int $list_id
	 * @return ?Topo_Rigging_List $list
	 */
	public static function get_by_cave_and_id(int $topo_cave_id, int $list_id): ?self {
		try {
			$list = self::get_by_id($list_id);
		} catch (\Exception $e) {
			return null;
		}

		if ($list->id === null || $list->archived !== null || (int) $list->topo_cave_id !== $topo_cave_id) {
			return null;
		}

		return $list;
	}

	/**
	 * The ordered rows of this list
	 *
	 * @access public
	 * @return array<Topo_Rigging_Item> $items
	 */
	public function get_items(): array {
		return \Topo_Rigging_Item::get_by_list((int) $this->id);
	}

	/**
	 * Create a new list of this cave as a verbatim copy of this one
	 *
	 * The rows are copied in the same order with the same values, so a
	 * new variant of an existing path starts from what is rigged. The
	 * caller supplies the name (unique per cave).
	 *
	 * @access public
	 * @param string $name
	 * @return Topo_Rigging_List $new_list
	 */
	public function duplicate(string $name): self {
		$new_list = new self();
		$new_list->topo_cave_id = $this->topo_cave_id;
		$new_list->name = $name;
		$new_list->name_fr = $this->name_fr;
		$new_list->name_nl = $this->name_nl;
		$new_list->auto_generated = (int) ($this->auto_generated ?? 0);
		$new_list->save();

		$items = $this->get_items();
		$sort_order = 0;
		foreach ($items as $item) {
			$new_item = new \Topo_Rigging_Item();
			$new_item->topo_rigging_list_id = $new_list->id;
			$new_item->sort_order = $sort_order++;
			$new_item->section = $item->section;
			$new_item->section_fr = $item->section_fr;
			$new_item->section_nl = $item->section_nl;
			$new_item->title = $item->title;
			$new_item->title_fr = $item->title_fr;
			$new_item->title_nl = $item->title_nl;
			$new_item->rope_length = $item->rope_length;
			$new_item->material = $item->material;
			$new_item->material_fr = $item->material_fr;
			$new_item->material_nl = $item->material_nl;
			$new_item->note = $item->note;
			$new_item->note_fr = $item->note_fr;
			$new_item->note_nl = $item->note_nl;
			$new_item->save();
		}

		return $new_list;
	}

	/**
	 * Replace the rows of this list with a posted rigging table
	 *
	 * The rows arrive as an ordered array (the form's row order is the
	 * truth); they are stored with their position as sort_order. The
	 * delete + insert runs in one transaction: a failure halfway never
	 * leaves the list with half its rows.
	 *
	 * @access public
	 * @param array $rows Each entry: section, title, rope_length, material, note
	 * @return int $count The number of rows stored
	 */
	public function set_items(array $rows): int {
		$database = Database::get();

		$database->transaction_begin();
		try {
			$database->query(
				'DELETE FROM topo_rigging_item WHERE topo_rigging_list_id = ?',
				[ $this->id ]
			);

			$count = 0;
			foreach (array_values($rows) as $sort_order => $row) {
				$item = new \Topo_Rigging_Item();
				$item->topo_rigging_list_id = $this->id;
				$item->sort_order = $sort_order;
				$item->section = trim((string) ($row['section'] ?? ''));
				$item->section_fr = trim((string) ($row['section_fr'] ?? ''));
				$item->section_nl = trim((string) ($row['section_nl'] ?? ''));
				$item->title = trim((string) ($row['title'] ?? ''));
				$item->title_fr = trim((string) ($row['title_fr'] ?? ''));
				$item->title_nl = trim((string) ($row['title_nl'] ?? ''));
				$item->rope_length = trim((string) ($row['rope_length'] ?? ''));
				$item->material = trim((string) ($row['material'] ?? ''));
				$item->material_fr = trim((string) ($row['material_fr'] ?? ''));
				$item->material_nl = trim((string) ($row['material_nl'] ?? ''));
				$item->note = trim((string) ($row['note'] ?? ''));
				$item->note_fr = trim((string) ($row['note_fr'] ?? ''));
				$item->note_nl = trim((string) ($row['note_nl'] ?? ''));
				$item->save();
				$count++;
			}
		} catch (\Exception $e) {
			$database->transaction_rollback();
			throw $e;
		}

		$database->transaction_commit();

		return $count;
	}

	/**
	 * Whether this list is marked as generated automatically
	 *
	 * Missing column-safe so a deployment that has not run the migration yet
	 * keeps rendering existing lists without a warning.
	 *
	 * @access public
	 * @return bool $auto_generated
	 */
	public function is_auto_generated(): bool {
		return (int) ($this->auto_generated ?? 0) === 1;
	}

	/**
	 * List name for the requested content language with fallback
	 *
	 * @access public
	 * @param string $language en|nl|fr
	 * @return string $name
	 */
	public function get_name_for_language(string $language = 'en'): string {
		$fields = [ 'en' => 'name', 'nl' => 'name_nl', 'fr' => 'name_fr' ];
		if (isset($fields[$language]) === false) {
			$language = 'en';
		}
		foreach (array_values(array_unique([ $language, 'en', 'nl', 'fr' ])) as $code) {
			$field = $fields[$code];
			$value = $this->$field;
			if ($value !== null && trim((string) $value) !== '') {
				return (string) $value;
			}
		}

		return (string) $this->name;
	}

}
