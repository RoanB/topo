<?php
/**
 * Proposed changes queue (front to admin review)
 *
 * Stores front proposals (topo upload or cave edit) until an admin approves
 * or rejects them. Uploaded bytes live on the web host in local proposal
 * storage; the NAS is only written on approval.
 *
 * @author Roan Buysse <roan@buysse.io>
 */

use Skeleton\Database\Database;

class Migration_20261230_000005_Topo_Proposal extends \Skeleton\Database\Migration {

	/**
	 * Up
	 *
	 * @access public
	 */
	public function up(): void {
		$database = Database::get();

		$database->query('
			CREATE TABLE IF NOT EXISTS `topo_proposal` (
				`id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
				`uuid` CHAR(36) DEFAULT NULL,
				`topo_cave_id` INT(11) UNSIGNED NOT NULL,
				`type` VARCHAR(32) NOT NULL,
				`status` VARCHAR(16) NOT NULL DEFAULT \'pending\',
				`summary` VARCHAR(255) NOT NULL DEFAULT \'\',
				`payload` MEDIUMTEXT NOT NULL,
				`local_path` VARCHAR(255) DEFAULT NULL,
				`original_filename` VARCHAR(255) DEFAULT NULL,
				`mime_type` VARCHAR(100) DEFAULT NULL,
				`size_bytes` BIGINT(20) UNSIGNED DEFAULT NULL,
				`sha256` CHAR(64) DEFAULT NULL,
				`submitted_name` VARCHAR(120) NOT NULL DEFAULT \'\',
				`submitted_contact` VARCHAR(255) NOT NULL DEFAULT \'\',
				`note` TEXT DEFAULT NULL,
				`reviewed_by` INT(11) UNSIGNED DEFAULT NULL,
				`reviewed_at` DATETIME DEFAULT NULL,
				`decision_note` TEXT DEFAULT NULL,
				`resulting_topo_file_id` INT(11) UNSIGNED DEFAULT NULL,
				`created` DATETIME NOT NULL,
				`updated` DATETIME DEFAULT NULL,
				`archived` DATETIME DEFAULT NULL,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uuid` (`uuid`),
				KEY `type_status` (`type`, `status`),
				KEY `status_archived` (`status`, `archived`),
				KEY `topo_cave_id_status` (`topo_cave_id`, `status`),
				KEY `sha256` (`sha256`),
				KEY `reviewed_by` (`reviewed_by`),
				KEY `resulting_topo_file_id` (`resulting_topo_file_id`),
				CONSTRAINT `topo_proposal_cave_ibfk` FOREIGN KEY (`topo_cave_id`) REFERENCES `topo_cave` (`id`),
				CONSTRAINT `topo_proposal_reviewed_by_ibfk` FOREIGN KEY (`reviewed_by`) REFERENCES `user` (`id`),
				CONSTRAINT `topo_proposal_file_ibfk` FOREIGN KEY (`resulting_topo_file_id`) REFERENCES `topo_file` (`id`)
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

		$database->query('DROP TABLE IF EXISTS `topo_proposal`');
	}
}
