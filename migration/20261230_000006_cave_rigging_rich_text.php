<?php
/**
 * Rich text rigging field on topo_cave
 *
 * Adds the free-form rich text rigging field used by front edit proposals
 * (and editable from the admin cave form). Structured rigging lists stay
 * unchanged next to it.
 *
 * @author Roan Buysse <roan@buysse.io>
 */

use Skeleton\Database\Database;

class Migration_20261230_000006_Cave_Rigging_Rich_Text extends \Skeleton\Database\Migration {

	/**
	 * Up
	 *
	 * @access public
	 */
	public function up(): void {
		$database = Database::get();

		$exists = $database->get_one(
			"SHOW COLUMNS FROM `topo_cave` LIKE 'rigging'"
		);
		if (!empty($exists)) {
			return;
		}

		$database->query(
			'ALTER TABLE `topo_cave`
			ADD COLUMN `rigging` MEDIUMTEXT DEFAULT NULL AFTER `description_nl`'
		);
	}

	/**
	 * Down
	 *
	 * @access public
	 */
	public function down(): void {
		$database = Database::get();

		$exists = $database->get_one(
			"SHOW COLUMNS FROM `topo_cave` LIKE 'rigging'"
		);
		if (empty($exists)) {
			return;
		}

		$database->query(
			'ALTER TABLE `topo_cave` DROP COLUMN `rigging`'
		);
	}
}
