<?php
/**
 * Country table
 *
 * Imported ISO country list (code, name, European flag) matching the shared
 * country table used by the other projects. The admin cave form uses it for
 * the country selector; the cave itself keeps the display string
 * ("BE - België").
 *
 * @author Roan Buysse <roan@buysse.io>
 */

use Skeleton\Database\Database;

class Migration_20261230_000003_Country extends \Skeleton\Database\Migration {

	/**
	 * Up
	 *
	 * @access public
	 */
	public function up(): void {
		$database = Database::get();

		$database->query('
			CREATE TABLE IF NOT EXISTS `country` (
				`id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
				`code` VARCHAR(2) NOT NULL,
				`name` VARCHAR(64) NOT NULL,
				`european` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
				`created` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
				`updated` DATETIME DEFAULT NULL,
				`archived` DATETIME DEFAULT NULL,
				PRIMARY KEY (`id`),
				UNIQUE KEY `code` (`code`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
		');

		$existing = (int) $database->get_one('SELECT COUNT(*) FROM `country`');
		if ($existing > 0) {
			return;
		}

		$countries = require dirname(__FILE__) . '/assets/countries.php';
		foreach ($countries as $row) {
			$database->query(
				'INSERT INTO `country` (`code`, `name`, `european`, `created`) VALUES (?, ?, ?, NOW())',
				[ (string) $row[0], (string) $row[1], (int) $row[2] ]
			);
		}
	}

	/**
	 * Down
	 *
	 * @access public
	 */
	public function down(): void {
		$database = Database::get();
		$database->query('DROP TABLE IF EXISTS `country`');
	}
}
