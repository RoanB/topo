#!/usr/bin/env php
<?php
/**
 * Copy the curated topo dataset from the tools database
 *
 * Usage:
 *   php util/bin/topo_copy_from_tools.php            # dry run (default)
 *   php util/bin/topo_copy_from_tools.php --execute  # write
 *   php util/bin/topo_copy_from_tools.php --source-database='mysqli://...'
 *
 * The source DSN comes from the gitignored config key source_database or the
 * explicit --source-database flag; it is never hardcoded. The source database
 * is only ever read. Existing destination rows are skipped, so a rerun is
 * idempotent. Primary keys, uuid, relative_path, sha256, display filenames,
 * favorite flags, descriptions, notes, rigging, refusals, links and magic
 * columns are preserved.
 *
 * @author Roan Buysse <roan@buysse.io>
 */

require_once __DIR__ . '/../../lib/base/Bootstrap.php';
Bootstrap::boot();

use Skeleton\Database\Database;
use Skeleton\Database\Migration;
use Skeleton\Database\Migration\Runner;

$arguments = array_slice($argv, 1);
$execute = in_array('--execute', $arguments, true);

$source_dsn = '';
foreach ($arguments as $argument) {
	if (str_starts_with($argument, '--source-database=') === true) {
		$source_dsn = substr($argument, strlen('--source-database='));
	}
}

if ($source_dsn === '') {
	$config = \Skeleton\Core\Config::get();
	if (isset($config->source_database) === true) {
		$source_dsn = (string) $config->source_database;
	}
}

if ($source_dsn === '') {
	fwrite(STDERR, "No source DSN configured: set source_database in config/environment.php or pass --source-database=...\n");
	exit(1);
}

$source = Database::get($source_dsn);
$target = Database::get();

$tables = [
	'topo_cave' => [
		'id', 'uuid', 'grottocenter_id', 'name', 'location', 'country',
		'latitude', 'longitude', 'depth_m', 'length_m', 'data_quality',
		'grottocenter_url', 'description', 'description_fr', 'description_nl',
		'notes', 'validated', 'created', 'updated', 'archived',
	],
	'topo_file' => [
		'id', 'uuid', 'topo_cave_id', 'relative_path', 'filename', 'mime_type',
		'size_bytes', 'sha256', 'nas_modified', 'favorite', 'created', 'updated', 'archived',
	],
	'topo_file_cave' => [
		'id', 'uuid', 'topo_file_id', 'topo_cave_id', 'created', 'updated', 'archived',
	],
	'topo_link_archive' => [
		'id', 'uuid', 'topo_file_id', 'topo_cave_id', 'created', 'updated', 'archived',
	],
	'topo_rigging_list' => [
		'id', 'uuid', 'topo_cave_id', 'name', 'name_fr', 'name_nl', 'created', 'updated', 'archived',
	],
	'topo_rigging_item' => [
		'id', 'uuid', 'topo_rigging_list_id', 'sort_order',
		'section', 'section_fr', 'section_nl',
		'title', 'title_fr', 'title_nl', 'rope_length',
		'material', 'material_fr', 'material_nl',
		'note', 'note_fr', 'note_nl', 'created', 'updated', 'archived',
	],
	'topo_traversee' => [
		'id', 'uuid', 'cave_a_id', 'cave_b_id', 'created', 'updated', 'archived',
	],
];

echo ($execute === true ? 'EXECUTING' : 'DRY RUN (pass --execute to write)') . " copy from tools to topo\n\n";

foreach ($tables as $table => $columns) {
	$source_columns = [];
	foreach ($source->get_columns($table) as $column) {
		$source_columns[(string) $column] = true;
	}

	$selected_columns = [];
	foreach ($columns as $column) {
		if (isset($source_columns[$column]) === true) {
			$selected_columns[] = $column;
		}
	}

	if (count($selected_columns) === 0) {
		echo str_pad($table, 22) . " missing in source\n";
		continue;
	}

	$column_sql = '`' . implode('`, `', $selected_columns) . '`';
	$source_count = (int) $source->get_one('SELECT COUNT(*) FROM `' . $table . '`');
	$target_count_before = (int) $target->get_one('SELECT COUNT(*) FROM `' . $table . '`');

	$copied = 0;
	$skipped = 0;

	if ($execute === true) {
		$rows = $source->get_all('SELECT ' . $column_sql . ' FROM `' . $table . '` ORDER BY `id` ASC');

		$target->transaction_begin();
		try {
			foreach ($rows as $row) {
				$exists = $target->get_one('SELECT id FROM `' . $table . '` WHERE id = ?', [ (int) $row['id'] ]);
				if ($exists !== null) {
					$skipped++;
					continue;
				}

				$values = [];
				foreach ($selected_columns as $column) {
					$values[] = $row[$column];
				}

				$placeholders = implode(', ', array_fill(0, count($selected_columns), '?'));
				$target->query(
					'INSERT INTO `' . $table . '` (' . $column_sql . ') VALUES (' . $placeholders . ')',
					$values
				);
				$copied++;
			}
		} catch (\Exception $e) {
			$target->transaction_rollback();
			fwrite(STDERR, 'Copy failed on ' . $table . ': ' . $e->getMessage() . "\n");
			exit(1);
		}
		$target->transaction_commit();
	} else {
		$existing_ids = $target->get_column('SELECT id FROM `' . $table . '`');
		$existing_set = array_flip(array_map('intval', $existing_ids));
		foreach ($source->get_column('SELECT id FROM `' . $table . '`') as $id) {
			if (isset($existing_set[(int) $id]) === true) {
				$skipped++;
			} else {
				$copied++;
			}
		}
	}

	$target_count_after = (int) $target->get_one('SELECT COUNT(*) FROM `' . $table . '`');
	$source_uuid = (int) $source->get_one('SELECT COUNT(*) FROM `' . $table . '` WHERE uuid IS NOT NULL AND uuid <> ?', [ '' ]);
	$target_uuid = (int) $target->get_one('SELECT COUNT(*) FROM `' . $table . '` WHERE uuid IS NOT NULL AND uuid <> ?', [ '' ]);

	$summary = str_pad($table, 22)
		. ' source=' . $source_count
		. ' target=' . $target_count_before . '->' . $target_count_after
		. ' ' . ($execute === true ? 'copied' : 'to copy') . '=' . $copied
		. ' skipped=' . $skipped
		. ' uuid=' . $source_uuid . '/' . $target_uuid;

	if ($table === 'topo_file') {
		$source_sha = (int) $source->get_one('SELECT COUNT(*) FROM `topo_file` WHERE sha256 IS NOT NULL AND sha256 <> ?', [ '' ]);
		$target_sha = (int) $target->get_one('SELECT COUNT(*) FROM `topo_file` WHERE sha256 IS NOT NULL AND sha256 <> ?', [ '' ]);
		$summary .= ' sha256=' . $source_sha . '/' . $target_sha;
	}

	echo $summary . "\n";
}

if ($execute === true) {
	// Align db_version with the latest project migration.
	$migrations = Migration::get_all();
	$latest = null;
	foreach ($migrations['project'] ?? [] as $migration) {
		$version = $migration->get_version();
		if ($latest === null || $version > $latest) {
			$latest = $version;
		}
	}

	if ($latest !== null) {
		Runner::set_version('project', $latest);
		echo "\ndb_version set to " . $latest->format('Y-m-d H:i:s') . "\n";
	}
}

echo "\nSource uuid counts are shown before target counts (source/target).\n";
