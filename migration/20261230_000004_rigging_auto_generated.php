<?php
/**
 * Rigging list auto-generated flag
 *
 * Named rigging lists can be marked as generated automatically from the
 * available topo sources. The admin form toggles the flag per list; the front
 * detail and share pages show a warning label with an explanation when it is
 * set.
 *
 * @author Roan Buysse <roan@buysse.io>
 */

use Skeleton\Database\Database;

class Migration_20261230_000004_Rigging_Auto_Generated extends \Skeleton\Database\Migration {

	/**
	 * Up
	 *
	 * @access public
	 */
	public function up(): void {
		$database = Database::get();

		$exists = $database->get_one(
			"SHOW COLUMNS FROM `topo_rigging_list` LIKE 'auto_generated'"
		);
		if (!empty($exists)) {
			return;
		}

		$database->query(
			'ALTER TABLE `topo_rigging_list`
			ADD COLUMN `auto_generated` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0 AFTER `name_nl`'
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
			"SHOW COLUMNS FROM `topo_rigging_list` LIKE 'auto_generated'"
		);
		if (empty($exists)) {
			return;
		}

		$database->query(
			'ALTER TABLE `topo_rigging_list` DROP COLUMN `auto_generated`'
		);
	}
}
