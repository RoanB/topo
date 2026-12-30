<?php
/**
 * Archive duplicate caves that share a normalized name
 *
 * The first Grottocenter import ran before the CSV matching learned to
 * dedupe by normalized name, so a few hundred caves exist twice: the
 * GeoJSON row (with entrance id and coordinates) and the CSV row with
 * a slightly different city spelling. This script archives the CSV
 * twin: within each normalized-name group the row that carries a
 * grottocenter_id survives (oldest id breaks a tie), the rest archive.
 * Archived rows stay in the database (soft delete), so nothing is
 * lost.
 *
 * Usage:
 *   php util/bin/topos_dedupe_caves.php            # preview
 *   php util/bin/topos_dedupe_caves.php --execute  # archive
 *
 * @author Roan Buysse <roan@buysse.be>
 */

require_once __DIR__ . '/../../lib/base/Bootstrap.php';
Bootstrap::boot();

use Skeleton\Database\Database;

$arguments = $argv;
array_shift($arguments);
$execute = in_array('--execute', $arguments, true);

$caves = [];
foreach (Database::get()->get_all('SELECT id, name, grottocenter_id, created FROM topo_cave WHERE archived IS NULL ORDER BY id', []) as $row) {
	$normalized = Topo_Match::normalize((string) $row['name']);
	if ($normalized === '') {
		continue;
	}

	$caves[$normalized][] = $row;
}

$kept = count($caves);
$archived = 0;

foreach ($caves as $rows) {
	if (count($rows) < 2) {
		continue;
	}

	$grottocenter_rows = [];
	$manual_rows = [];
	foreach ($rows as $row) {
		if ($row['grottocenter_id'] !== null) {
			$grottocenter_rows[] = $row;
		} else {
			$manual_rows[] = $row;
		}
	}

	// Grottocenter rows are never archived: caves can legitimately
	// share one name across cities, so the identical normalized name
	// is only strong enough to retire the CSV-section twin of a
	// catalogue row that carries the entrance id and coordinates. A
	// group without any Grottocenter row (manually created caves, the
	// rows only the CSV knows) keeps all its members.
	if (count($grottocenter_rows) === 0) {
		continue;
	}

	foreach ($manual_rows as $row) {
		$archived++;
		if ($execute === true) {
			$cave = \Topo_Cave::get_by_id((int) $row['id']);
			$cave->archive();
		}
	}
}

echo 'Groups with at least one row: ' . $kept . PHP_EOL;
echo 'Duplicates ' . ($execute === true ? 'archived' : 'to archive') . ': ' . $archived . PHP_EOL;

if ($execute === false) {
	echo PHP_EOL . 'Preview only. Re-run with --execute to archive these rows.' . PHP_EOL;
}
