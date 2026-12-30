<?php
/**
 * Front interface passwords
 *
 * Replaces the single config hash with multiple admin-managed front
 * passwords, each with a description. The existing config hash is imported
 * as the first active password so visitors keep using the same password.
 *
 * @author Roan Buysse <roan@buysse.io>
 */

use Skeleton\Database\Database;

class Migration_20261230_000007_Front_Password extends \Skeleton\Database\Migration {

	/**
	 * Up
	 *
	 * @access public
	 */
	public function up(): void {
		$database = Database::get();

		$database->query('
			CREATE TABLE IF NOT EXISTS `front_password` (
				`id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
				`uuid` CHAR(36) DEFAULT NULL,
				`description` VARCHAR(255) NOT NULL DEFAULT \'\',
				`password_hash` VARCHAR(255) NOT NULL,
				`created_by` INT(11) UNSIGNED DEFAULT NULL,
				`created` DATETIME NOT NULL,
				`updated` DATETIME DEFAULT NULL,
				`archived` DATETIME DEFAULT NULL,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uuid` (`uuid`),
				KEY `archived` (`archived`),
				KEY `created_by` (`created_by`),
				CONSTRAINT `front_password_created_by_ibfk` FOREIGN KEY (`created_by`) REFERENCES `user` (`id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
		');

		// Import the legacy shared password once so existing visitors keep access.
		$existing = $database->get_one('SELECT COUNT(*) FROM front_password');
		if ((int) $existing > 0) {
			return;
		}

		$config_hash = '';
		try {
			$config = \Skeleton\Core\Config::get();
			if (isset($config->front_password_hash) === true) {
				$config_hash = trim((string) $config->front_password_hash);
			}
		} catch (\Throwable $e) {
			$config_hash = '';
		}
		if ($config_hash === '') {
			return;
		}

		$bytes = random_bytes(16);
		$bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
		$bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
		$uuid = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));

		$database->query(
			'INSERT INTO front_password (uuid, description, password_hash, created_by, created)
			VALUES (?, ?, ?, NULL, ?)',
			[ $uuid, 'Initial password (imported from configuration)', $config_hash, date('Y-m-d H:i:s') ]
		);
	}

	/**
	 * Down
	 *
	 * @access public
	 */
	public function down(): void {
		$database = Database::get();

		$database->query('DROP TABLE IF EXISTS `front_password`');
	}
}
