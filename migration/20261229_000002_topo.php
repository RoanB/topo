<?php
/**
 * Topo / grotto index schema
 *
 * The eight consolidated topo_* tables from the tools project, with the
 * four logical extensions required by this application (topo_cave.province,
 * elevation_m, validated_by/validated_at, topo_file.source/uploaded_by).
 *
 * @author Roan Buysse <roan@buysse.io>
 */

use Skeleton\Database\Database;

class Migration_20261229_000002_Topo extends \Skeleton\Database\Migration {

	/**
	 * Up
	 *
	 * @access public
	 */
	public function up(): void {
		$database = Database::get();

		$database->query('
			CREATE TABLE IF NOT EXISTS `topo_cave` (
				`id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
				`uuid` CHAR(36) DEFAULT NULL,
				`grottocenter_id` INT(11) UNSIGNED DEFAULT NULL,
				`name` VARCHAR(255) NOT NULL,
				`location` VARCHAR(255) NOT NULL DEFAULT \'\',
				`country` VARCHAR(100) NOT NULL DEFAULT \'\',
				`province` VARCHAR(100) DEFAULT NULL,
				`latitude` DECIMAL(10,6) DEFAULT NULL,
				`longitude` DECIMAL(10,6) DEFAULT NULL,
				`elevation_m` INT(11) DEFAULT NULL,
				`depth_m` INT(11) DEFAULT NULL,
				`length_m` INT(11) DEFAULT NULL,
				`data_quality` INT(11) DEFAULT NULL,
				`grottocenter_url` VARCHAR(255) DEFAULT NULL,
				`description` MEDIUMTEXT DEFAULT NULL,
				`description_fr` TEXT DEFAULT NULL,
				`description_nl` TEXT DEFAULT NULL,
				`notes` MEDIUMTEXT DEFAULT NULL,
				`validated` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
				`validated_by` INT(11) UNSIGNED DEFAULT NULL,
				`validated_at` DATETIME DEFAULT NULL,
				`created` DATETIME NOT NULL,
				`updated` DATETIME DEFAULT NULL,
				`archived` DATETIME DEFAULT NULL,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uuid` (`uuid`),
				UNIQUE KEY `grottocenter_id` (`grottocenter_id`),
				KEY `name` (`name`),
				KEY `validated` (`validated`),
				KEY `validated_by` (`validated_by`),
				CONSTRAINT `topo_cave_validated_by_ibfk` FOREIGN KEY (`validated_by`) REFERENCES `user` (`id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
		');

		$database->query('
			CREATE TABLE IF NOT EXISTS `topo_file` (
				`id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
				`uuid` CHAR(36) DEFAULT NULL,
				`topo_cave_id` INT(11) UNSIGNED DEFAULT NULL,
				`relative_path` VARCHAR(255) NOT NULL,
				`filename` VARCHAR(255) NOT NULL,
				`mime_type` VARCHAR(100) NOT NULL DEFAULT \'application/octet-stream\',
				`size_bytes` BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
				`sha256` CHAR(64) DEFAULT NULL,
				`nas_modified` DATETIME DEFAULT NULL,
				`favorite` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
				`source` VARCHAR(16) NOT NULL DEFAULT \'nas\',
				`uploaded_by` INT(11) UNSIGNED DEFAULT NULL,
				`created` DATETIME NOT NULL,
				`updated` DATETIME DEFAULT NULL,
				`archived` DATETIME DEFAULT NULL,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uuid` (`uuid`),
				UNIQUE KEY `relative_path` (`relative_path`),
				KEY `topo_cave_id` (`topo_cave_id`),
				KEY `sha256` (`sha256`),
				KEY `source` (`source`),
				KEY `uploaded_by` (`uploaded_by`),
				CONSTRAINT `topo_file_cave_ibfk_1` FOREIGN KEY (`topo_cave_id`) REFERENCES `topo_cave` (`id`),
				CONSTRAINT `topo_file_uploaded_by_ibfk` FOREIGN KEY (`uploaded_by`) REFERENCES `user` (`id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
		');

		$database->query('
			CREATE TABLE IF NOT EXISTS `topo_file_cave` (
				`id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
				`uuid` CHAR(36) DEFAULT NULL,
				`topo_file_id` INT(11) UNSIGNED NOT NULL,
				`topo_cave_id` INT(11) UNSIGNED NOT NULL,
				`created` DATETIME NOT NULL,
				`updated` DATETIME DEFAULT NULL,
				`archived` DATETIME DEFAULT NULL,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uuid` (`uuid`),
				UNIQUE KEY `topo_file_id_topo_cave_id` (`topo_file_id`, `topo_cave_id`),
				KEY `topo_cave_id` (`topo_cave_id`),
				CONSTRAINT `topo_file_cave_link_file_ibfk` FOREIGN KEY (`topo_file_id`) REFERENCES `topo_file` (`id`),
				CONSTRAINT `topo_file_cave_link_cave_ibfk` FOREIGN KEY (`topo_cave_id`) REFERENCES `topo_cave` (`id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
		');

		$database->query('
			CREATE TABLE IF NOT EXISTS `topo_link_archive` (
				`id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
				`uuid` CHAR(36) DEFAULT NULL,
				`topo_file_id` INT(11) UNSIGNED NOT NULL,
				`topo_cave_id` INT(11) UNSIGNED NOT NULL,
				`created` DATETIME NOT NULL,
				`updated` DATETIME DEFAULT NULL,
				`archived` DATETIME DEFAULT NULL,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uuid` (`uuid`),
				UNIQUE KEY `topo_file_id_topo_cave_id` (`topo_file_id`, `topo_cave_id`),
				KEY `topo_cave_id` (`topo_cave_id`),
				CONSTRAINT `topo_link_archive_file_ibfk` FOREIGN KEY (`topo_file_id`) REFERENCES `topo_file` (`id`),
				CONSTRAINT `topo_link_archive_cave_ibfk` FOREIGN KEY (`topo_cave_id`) REFERENCES `topo_cave` (`id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
		');

		$database->query('
			CREATE TABLE IF NOT EXISTS `topo_rigging_list` (
				`id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
				`uuid` CHAR(36) DEFAULT NULL,
				`topo_cave_id` INT(11) UNSIGNED NOT NULL,
				`name` VARCHAR(255) NOT NULL DEFAULT \'\',
				`name_fr` VARCHAR(255) DEFAULT NULL,
				`name_nl` VARCHAR(255) DEFAULT NULL,
				`created` DATETIME NOT NULL,
				`updated` DATETIME DEFAULT NULL,
				`archived` DATETIME DEFAULT NULL,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uuid` (`uuid`),
				UNIQUE KEY `topo_cave_id_name` (`topo_cave_id`, `name`),
				KEY `topo_cave_id` (`topo_cave_id`),
				CONSTRAINT `topo_rigging_list_cave_ibfk` FOREIGN KEY (`topo_cave_id`) REFERENCES `topo_cave` (`id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
		');

		$database->query('
			CREATE TABLE IF NOT EXISTS `topo_rigging_item` (
				`id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
				`uuid` CHAR(36) DEFAULT NULL,
				`topo_rigging_list_id` INT(11) UNSIGNED NOT NULL,
				`sort_order` INT(11) UNSIGNED NOT NULL DEFAULT 0,
				`section` VARCHAR(255) NOT NULL DEFAULT \'\',
				`section_fr` VARCHAR(255) DEFAULT NULL,
				`section_nl` VARCHAR(255) DEFAULT NULL,
				`title` VARCHAR(255) NOT NULL DEFAULT \'\',
				`title_fr` VARCHAR(255) DEFAULT NULL,
				`title_nl` VARCHAR(255) DEFAULT NULL,
				`rope_length` VARCHAR(255) NOT NULL DEFAULT \'\',
				`material` VARCHAR(255) NOT NULL DEFAULT \'\',
				`material_fr` VARCHAR(255) DEFAULT NULL,
				`material_nl` VARCHAR(255) DEFAULT NULL,
				`note` TEXT DEFAULT NULL,
				`note_fr` TEXT DEFAULT NULL,
				`note_nl` TEXT DEFAULT NULL,
				`created` DATETIME NOT NULL,
				`updated` DATETIME DEFAULT NULL,
				`archived` DATETIME DEFAULT NULL,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uuid` (`uuid`),
				KEY `topo_rigging_list_id` (`topo_rigging_list_id`),
				CONSTRAINT `topo_rigging_item_list_ibfk` FOREIGN KEY (`topo_rigging_list_id`) REFERENCES `topo_rigging_list` (`id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
		');

		$database->query('
			CREATE TABLE IF NOT EXISTS `topo_traversee` (
				`id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
				`uuid` CHAR(36) DEFAULT NULL,
				`cave_a_id` INT(11) UNSIGNED NOT NULL,
				`cave_b_id` INT(11) UNSIGNED NOT NULL,
				`created` DATETIME NOT NULL,
				`updated` DATETIME DEFAULT NULL,
				`archived` DATETIME DEFAULT NULL,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uuid` (`uuid`),
				UNIQUE KEY `cave_a_id_cave_b_id` (`cave_a_id`, `cave_b_id`),
				KEY `cave_b_id` (`cave_b_id`),
				CONSTRAINT `topo_traversee_a_ibfk` FOREIGN KEY (`cave_a_id`) REFERENCES `topo_cave` (`id`),
				CONSTRAINT `topo_traversee_b_ibfk` FOREIGN KEY (`cave_b_id`) REFERENCES `topo_cave` (`id`)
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
		$database->query('DROP TABLE IF EXISTS `topo_traversee`');
		$database->query('DROP TABLE IF EXISTS `topo_rigging_item`');
		$database->query('DROP TABLE IF EXISTS `topo_rigging_list`');
		$database->query('DROP TABLE IF EXISTS `topo_link_archive`');
		$database->query('DROP TABLE IF EXISTS `topo_file_cave`');
		$database->query('DROP TABLE IF EXISTS `topo_file`');
		$database->query('DROP TABLE IF EXISTS `topo_cave`');
	}
}
