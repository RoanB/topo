#!/usr/bin/env php
<?php
/**
 * Patch the skeleton-file migration for MySQL 8 on fresh databases
 *
 * tigron/skeleton-file v2.0.11 ships a migration using MariaDB-only
 * `ALTER TABLE ... DROP IF EXISTS` syntax, which MySQL 8 rejects. This small
 * post-install compatibility patch turns it into the standard MySQL statement
 * before the first migrate:up run. It is idempotent and does not touch any
 * other package file.
 *
 * Run automatically by composer post-install-cmd / post-update-cmd.
 *
 * @author Roan Buysse <roan@buysse.io>
 */

$file = __DIR__ . '/../../lib/external/packages/tigron/skeleton-file/migration/20250123_134200_drop_unique_name.php';

if (file_exists($file) === false) {
	echo "skeleton-file migration not installed; nothing to patch\n";
	exit(0);
}

$contents = (string) file_get_contents($file);
$patched = str_replace(
	[
		'ALTER TABLE `file` DROP IF EXISTS `unique_name`;',
		'ALTER TABLE `file` DROP COLUMN IF EXISTS `unique_name`;',
	],
	'ALTER TABLE `file` DROP COLUMN `unique_name`;',
	$contents
);

if ($patched !== $contents) {
	file_put_contents($file, $patched);
	echo "Patched skeleton-file migration for MySQL 8\n";
} else {
	echo "skeleton-file migration already compatible\n";
}
