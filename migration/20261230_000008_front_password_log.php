<?php
/**
 * Front password usage logging
 *
 * Adds last_used_at to front_password and a front_password_log table that
 * records every successful front login with the matched password, time, IP
 * and user agent.
 *
 * @author Roan Buysse <roan@buysse.io>
 */

use Skeleton\Database\Database;

class Migration_20261230_000008_Front_Password_Log extends \Skeleton\Database\Migration {

	/**
	 * Up
	 *
	 * @access public
	 */
	public function up(): void {
		$database = Database::get();

		$exists = $database->get_one(
			"SHOW COLUMNS FROM `front_password` LIKE 'last_used_at'"
		);
		if (empty($exists)) {
			$database->query(
				'ALTER TABLE `front_password`
				ADD COLUMN `last_used_at` DATETIME DEFAULT NULL AFTER `created_by`'
			);
		}

		$database->query('
			CREATE TABLE IF NOT EXISTS `front_password_log` (
				`id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
				`uuid` CHAR(36) DEFAULT NULL,
				`front_password_id` INT(11) UNSIGNED DEFAULT NULL,
				`action` VARCHAR(16) NOT NULL DEFAULT \'login\',
				`ip_address` VARCHAR(45) NOT NULL DEFAULT \'\',
				`user_agent` VARCHAR(255) NOT NULL DEFAULT \'\',
				`created` DATETIME NOT NULL,
				`updated` DATETIME DEFAULT NULL,
				`archived` DATETIME DEFAULT NULL,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uuid` (`uuid`),
				KEY `front_password_id` (`front_password_id`),
				KEY `created` (`created`),
				KEY `archived` (`archived`),
				CONSTRAINT `front_password_log_password_ibfk` FOREIGN KEY (`front_password_id`) REFERENCES `front_password` (`id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
		');
	}

	/**
	 * Down
	 *
	 * @access public
	 */
	public function down(): void {
		$database = Database::get();

		$database->query('DROP TABLE IF EXISTS `front_password_log`');

		$exists = $database->get_one(
			"SHOW COLUMNS FROM `front_password` LIKE 'last_used_at'"
		);
		if (empty($exists) === false) {
			$database->query(
				'ALTER TABLE `front_password` DROP COLUMN `last_used_at`'
			);
		}
	}
}
