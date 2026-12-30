#!/usr/bin/env php
<?php
/**
 * Inspect proposed changes and sweep orphaned staged files
 *
 * Lists proposals by status and reports local proposal storage usage.
 * With --sweep the script removes staged files and directories not
 * referenced by any active proposal row; dry-run by default, pass
 * --execute to actually delete orphaned bytes.
 *
 * Usage:
 *   php util/bin/topos_proposals.php
 *   php util/bin/topos_proposals.php --status=pending
 *   php util/bin/topos_proposals.php --sweep [--execute]
 *
 * @author Roan Buysse <roan@buysse.io>
 */

require_once __DIR__ . '/../../lib/base/Bootstrap.php';
Bootstrap::boot();

$arguments = $argv;
array_shift($arguments);

$status = 'pending';
$sweep = false;
$execute = false;
foreach ($arguments as $argument) {
	if (str_starts_with($argument, '--status=') === true) {
		$status = substr($argument, strlen('--status='));
	} elseif ($argument === '--sweep') {
		$sweep = true;
	} elseif ($argument === '--execute') {
		$execute = true;
	}
}

if (in_array($status, [ 'pending', 'approved', 'rejected', 'all' ], true) === false) {
	echo 'Invalid status: ' . $status . PHP_EOL;
	exit(1);
}

$database = Skeleton\Database\Database::get();

try {
	$storage_root = Topo_Proposal_Storage::root();
} catch (\Throwable $e) {
	$storage_root = '(unavailable: ' . $e->getMessage() . ')';
}

echo 'Proposal storage: ' . $storage_root . PHP_EOL;
echo 'Storage bytes: ' . Topo_Proposal_Storage::usage_bytes() . ' / ' . Topo_Proposal_Storage::max_bytes() . PHP_EOL;

if ($sweep === true) {
	$rows = $database->get_all(
		'SELECT uuid, local_path FROM topo_proposal WHERE archived IS NULL'
	);
	if ($execute === false) {
		$would_keep = 0;
		foreach ($rows as $row) {
			if (($row['local_path'] ?? null) !== null && trim((string) $row['local_path']) !== '') {
				$would_keep++;
			}
		}
		echo 'Sweep dry-run: active proposals with staged files: ' . $would_keep . '. Pass --execute to remove orphaned files.' . PHP_EOL;
		exit(0);
	}
	$report = Topo_Proposal_Storage::sweep_orphans($rows);
	echo 'Sweep removed files: ' . $report['removed_files'] . ', directories: ' . $report['removed_directories'] . PHP_EOL;
}

$query = 'SELECT p.id, p.type, p.status, p.summary, p.topo_cave_id, p.created, p.local_path, p.original_filename, c.name AS cave_name
	FROM topo_proposal p
	LEFT JOIN topo_cave c ON c.id = p.topo_cave_id
	WHERE p.archived IS NULL';
$params = [];
if ($status !== 'all') {
	$query .= ' AND p.status = ?';
	$params[] = $status;
}
$query .= ' ORDER BY p.created DESC';

$rows = $database->get_all($query, $params);
echo 'Proposals (' . $status . '): ' . count($rows) . PHP_EOL;
foreach ($rows as $row) {
	echo sprintf(
		'#%d %s %s cave=%s %s %s%s',
		(int) $row['id'],
		(string) $row['type'],
		(string) $row['status'],
		(string) (($row['cave_name'] ?? '') !== '' ? $row['cave_name'] : '#' . $row['topo_cave_id']),
		(string) $row['created'],
		(string) $row['summary'],
		($row['local_path'] ?? '') !== '' ? ' [staged ' . $row['local_path'] . ']' : ''
	) . PHP_EOL;
}
