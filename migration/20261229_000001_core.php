<?php
/**
 * Core user schema
 *
 * Minimal admin accounts (email, hashed password, admin flag, password reset
 * token) matching the sgraffitobelgium layout. No language table is created:
 * the UI is English-only and served from an in-memory Language class.
 *
 * @author Roan Buysse <roan@buysse.io>
 */

use Skeleton\Database\Database;

class Migration_20261229_000001_Core extends \Skeleton\Database\Migration {

	/**
	 * Up
	 *
	 * @access public
	 */
	public function up(): void {
		$database = Database::get();

		$database->query('
			CREATE TABLE IF NOT EXISTS `user` (
				`id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
				`uuid` CHAR(36) DEFAULT NULL,
				`email` VARCHAR(255) NOT NULL COLLATE utf8mb4_unicode_ci,
				`password` VARCHAR(255) NOT NULL,
				`firstname` VARCHAR(255) NOT NULL DEFAULT \'\' COLLATE utf8mb4_unicode_ci,
				`lastname` VARCHAR(255) NOT NULL DEFAULT \'\' COLLATE utf8mb4_unicode_ci,
				`admin` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
				`reset_token` VARCHAR(255) DEFAULT NULL,
				`reset_expires` DATETIME DEFAULT NULL,
				`created` DATETIME NOT NULL,
				`updated` DATETIME DEFAULT NULL,
				`archived` DATETIME DEFAULT NULL,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uuid` (`uuid`),
				UNIQUE KEY `email` (`email`)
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
		$database->query('DROP TABLE IF EXISTS `user`');
	}
}
