<?php
/**
 * Unlink and retire duplicate topo files
 *
 * The NAS library holds the same document many times: the Finder twins
 * ("file.pdf", "file (exemplaar).pdf", "file_1.pdf"), the page assets of
 * one split scan, and whole mirrored trees from a re-copy
 * ("Belgie/Belgie/Namen/…" beside "Belgie/Namen/…" ). The content hash
 * catches every shape of it — sha256 is computed at index time — and
 * whenever two identical files carry the same cave link, that cave shows
 * the same topo twice.
 *
 * This script walks every group of active files sharing a non-empty
 * sha256 and judges each (cave, content) pair the cave reaches with two
 * or more copies: one copy stays, the rest are removed.
 *   - the pair is refused (Topo_Link_Archive, REQ-305), so the scan's
 *     NULL-fill and the re-link sweep can never bring it back;
 *   - the link goes with it: the primary column for a `topo_file` copy,
 *     the soft-archived row for a `topo_file_cave` copy;
 *   - a copy that ends up with no link to any cave is archived as well
 *     (soft delete), which also clears it out of the review queue.
 *
 * The copy that stays is the one a curator would pick: the favorite
 * (REQ-507) first — a star is an explicit human choice and outranks every
 * path argument — then the path that is not a mirrored tree, then the
 * stored display name without a copy marker (that name is the curated
 * verdict: the quality pass renames in the database only), then the NAS
 * filename without one, then the shallowest and shortest path, then the
 * oldest row.
 *
 * One file on two caves is not a duplicate: a topo of a system that spans
 * both may legitimately show on each, so only pairs where the *same* cave
 * reaches the same content twice are judged. Such cross-cave groups are
 * reported and listed, never touched.
 *
 * The review queue holds the other half of the accident: identical copies
 * that carry no cave link at all. `--spares` retires those too — every
 * unlinked copy of a content another active copy already serves is
 * archived, and where a content has no linked copy at all one
 * representative stays in the queue under the same survivor ranking, so
 * the document remains findable and assignable while its duplicates
 * disappear. That only holds if the scan leaves it alone: an archived row
 * whose path is still on the NAS, with the same size and timestamp and an
 * active twin, stays retired instead of being restored
 * (`Topo_Scanner::is_retired_spare()`, REQ-306).
 *
 * Empty files are ignored: zero-byte rows all share the hash of the empty
 * string without being copies of one another.
 *
 * Every write is planned before it happens and planned first into an undo
 * log, so a run is reversible in full: the log lists each refusal, each
 * cleared link and each archived row as it was found, and `--revert` walks
 * that list backwards. The log is written before the transaction commits —
 * a crash leaves the list in place, and every inverse step is guarded
 * against the state it finds, so reverting a run that never applied is
 * simply a no-op.
 *
 * Usage:
 *   php util/bin/topos_unlink_duplicates.php                      # preview
 *   php util/bin/topos_unlink_duplicates.php --execute            # write + undo log
 *   php util/bin/topos_unlink_duplicates.php --spares             # also retire spare copies
 *   php util/bin/topos_unlink_duplicates.php --spares --execute   # and write that
 *   php util/bin/topos_unlink_duplicates.php --no-archive         # unlink only
 *   php util/bin/topos_unlink_duplicates.php --undo=tmp/my.jsonl  # chosen log path
 *   php util/bin/topos_unlink_duplicates.php --revert=tmp/x.jsonl # preview the undo
 *   php util/bin/topos_unlink_duplicates.php --revert=tmp/x.jsonl --execute
 *
 * @author Roan Buysse <roan@buysse.be>
 */

require_once __DIR__ . '/../../lib/base/Bootstrap.php';
Bootstrap::boot();

use Skeleton\Database\Database;

$arguments = $argv;
array_shift($arguments);
$execute = in_array('--execute', $arguments, true);
$archive_twins = in_array('--no-archive', $arguments, true) === false;
$retire_spares = in_array('--spares', $arguments, true);

$revert_path = null;
$undo_path = null;
foreach ($arguments as $argument) {
	if (str_starts_with($argument, '--revert=') === true) {
		$revert_path = substr($argument, strlen('--revert='));
	}

	if (str_starts_with($argument, '--undo=') === true) {
		$undo_path = substr($argument, strlen('--undo='));
	}
}

/**
 * The sub-select listing every content hash the index holds twice or more
 *
 * Zero-byte files are excluded: their shared hash is that of the empty
 * string and says nothing about the file being a copy.
 *
 * @access private
 * @param string $placeholder The prepared-statement marker for the empty hash
 * @return string $sql
 */
function duplicate_group_sql(string $placeholder): string {
	return 'SELECT sha256 FROM topo_file
		WHERE archived IS NULL
		AND sha256 IS NOT NULL
		AND size_bytes > 0
		AND sha256 <> ' . $placeholder . '
		GROUP BY sha256 HAVING COUNT(*) > 1';
}

/**
 * Does the path repeat a folder directly after itself
 *
 * "Belgie/Belgie/Namen" is the mirrored twin of "Belgie/Namen": a re-copy
 * of the tree that kept the content and doubled one segment. The copy
 * that is not the mirror is the one to keep.
 *
 * @access private
 * @param string $relative_path
 * @return bool $mirrored
 */
function duplicate_mirrored_tree(string $relative_path): bool {
	$previous = null;

	foreach (explode('/', $relative_path) as $segment) {
		if ($previous !== null && strcasecmp($previous, $segment) === 0) {
			return true;
		}

		$previous = $segment;
	}

	return false;
}

/**
 * Does one name carry a copy marker
 *
 * The library's markers are the numbered Finder twin ("plan_1.jpg") and
 * the copy words Dutch, French and English speakers left in the names.
 *
 * @access private
 * @param string $name
 * @return bool $marked
 */
function duplicate_name_marker(string $name): bool {
	$stem = pathinfo($name, PATHINFO_FILENAME);

	if (preg_match('/_\d+$/u', $stem) === 1) {
		return true;
	}

	return preg_match('/\b(exemplaar|kopie|copy|duplicaat|duplicate)\b/iu', $name) === 1;
}

/**
 * Rank one copy for keeping: the lowest score wins the slot
 *
 * Every step is evidence a human already gave. The star says which file
 * of the cave is the good one; a mirrored tree is the re-copied folder;
 * then the **stored display name**, which is the curated verdict — the
 * quality pass renames a file in the database only, so "(copy 2)" in
 * `filename` says what its author considered the spare; then the same
 * marker in the NAS filename, which is weaker: a twin kept its "_1" on
 * the share while the curator already gave it a clean name; then the
 * shallower and shorter path; then the oldest row.
 *
 * Display name and NAS name stay separate criteria for that reason:
 * merged into one, a "_1" that only the path carries would outvote a
 * "(copy 2)" that only the curated name carries, and the keeper would
 * lose to the spare.
 *
 * @access private
 * @param array $copy
 * @return array<int> $score
 */
function duplicate_keep_score(array $copy): array {
	$relative_path = (string) $copy['relative_path'];

	return [
		(int) $copy['favorite'] === 1 ? 0 : 1,
		duplicate_mirrored_tree($relative_path) === true ? 1 : 0,
		duplicate_name_marker((string) $copy['filename']) === true ? 1 : 0,
		duplicate_name_marker(basename($relative_path)) === true ? 1 : 0,
		count(explode('/', $relative_path)),
		strlen($relative_path),
		(int) $copy['id'],
	];
}

/**
 * The criteria the survivor beats every other copy on, in order
 *
 * A criterion only counts when the survivor wins it against all the
 * losers at once: winning one while losing another is not the reason this
 * copy stayed. When nothing separates the survivor the report says so
 * plainly.
 *
 * @access private
 * @param array $survivor
 * @param array $losers
 * @return string $reason
 */
function duplicate_keep_reason(array $survivor, array $losers): string {
	$labels = [
		'favorite',
		'original path',
		'clean name',
		'clean NAS name',
		'shallower path',
		'shorter path',
	];

	$survivor_score = duplicate_keep_score($survivor);
	$loser_scores = [];
	foreach ($losers as $loser) {
		$loser_scores[] = duplicate_keep_score($loser);
	}

	$reasons = [];
	foreach ($labels as $index => $label) {
		$wins = true;
		foreach ($loser_scores as $loser_score) {
			if ($survivor_score[$index] >= $loser_score[$index]) {
				$wins = false;
				break;
			}
		}

		if ($wins === true) {
			$reasons[] = $label;
		}
	}

	if (count($reasons) === 0) {
		return 'first indexed';
	}

	return implode(', ', $reasons);
}

/**
 * What makes a copy the weaker one, for the report
 *
 * @access private
 * @param array $copy
 * @return string $markers
 */
function duplicate_weakness(array $copy): string {
	$markers = [];

	if ((int) $copy['favorite'] !== 1) {
		$markers[] = 'no star';
	}

	if (duplicate_mirrored_tree((string) $copy['relative_path']) === true) {
		$markers[] = 'mirrored tree';
	}

	if (duplicate_name_marker((string) $copy['filename']) === true) {
		$markers[] = 'copy in display name';
	}

	if (duplicate_name_marker(basename((string) $copy['relative_path'])) === true) {
		$markers[] = 'copy in NAS name';
	}

	if (count($markers) === 0) {
		return 'deeper/longer path, later row';
	}

	return implode(', ', $markers);
}

/**
 * The copy of a duplicate set that keeps its link to the cave
 *
 * @access private
 * @param array $copies Rows of one content on one cave
 * @return array $survivor
 */
function duplicate_survivor(array $copies): array {
	$survivor = $copies[0];
	$survivor_score = duplicate_keep_score($survivor);

	foreach (array_slice($copies, 1) as $copy) {
		$score = duplicate_keep_score($copy);

		// Element by element, the first difference decides: lower is better
		$lower = false;
		foreach ($score as $index => $value) {
			if ($value < $survivor_score[$index]) {
				$lower = true;
				break;
			}

			if ($value > $survivor_score[$index]) {
				break;
			}
		}

		if ($lower === true) {
			$survivor = $copy;
			$survivor_score = $score;
		}
	}

	return $survivor;
}

/**
 * Which caves a copy reaches: its primary link and its additional ones
 *
 * @access private
 * @param array $state The link state of one file
 * @return array<int> $cave_ids
 */
function duplicate_cave_ids(array $state): array {
	$cave_ids = $state['additional'];

	if ($state['primary'] !== null) {
		$cave_ids[] = $state['primary'];
	}

	return array_values(array_unique($cave_ids));
}

/**
 * The holding folder of a path: the segment under the library root
 *
 * "Speleo - Topo's/Frankrijk/…" is "Frankrijk", the folder the review
 * queue groups by. Used to report thousands of spares in a dozen lines
 * rather than one per row.
 *
 * @access private
 * @param string $relative_path
 * @return string $folder
 */
function duplicate_folder_of(string $relative_path): string {
	$segments = explode('/', $relative_path);

	if (count($segments) > 2) {
		return $segments[1];
	}

	return $segments[0];
}

/**
 * Does the file still reach a cave through any link
 *
 * Checked against the database before retiring a row: a link made by hand
 * while this script ran wins, the copy stays active with its link. The
 * connection is taken from the registry here rather than passed in:
 * `Database::get()` answers the driver proxy, which is not a
 * `Database` and would refuse a typed parameter.
 *
 * @access private
 * @param int $topo_file_id
 * @return bool $linked
 */
function duplicate_holds_a_link(int $topo_file_id): bool {
	$database = Database::get();

	$primary = $database->get_one(
		'SELECT topo_cave_id FROM topo_file WHERE id = ?',
		[ $topo_file_id ]
	);
	if ($primary !== null) {
		return true;
	}

	$additional = $database->get_one(
		'SELECT id FROM topo_file_cave WHERE topo_file_id = ? AND archived IS NULL',
		[ $topo_file_id ]
	);

	return $additional !== null;
}

/**
 * Read an undo log back: meta line first, then one entry per write
 *
 * @access private
 * @param string $path
 * @return array ['meta' => ?array, 'operations' => array]
 */
function duplicate_read_undo_log(string $path): array {
	if (is_readable($path) === false) {
		throw new RuntimeException('Undo log not readable: ' . $path);
	}

	$meta = null;
	$operations = [];
	foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
		$entry = json_decode($line, true);
		if (is_array($entry) === false) {
			throw new RuntimeException('Undo log holds a line that is not JSON: ' . $line);
		}

		if (($entry['op'] ?? '') === 'meta') {
			$meta = $entry;
			continue;
		}

		$operations[] = $entry;
	}

	return [ 'meta' => $meta, 'operations' => $operations ];
}

/**
 * Plan the undo of a recorded run, walking the log backwards
 *
 * The steps are judged against a simulated state rather than the live
 * rows read once per step: the log reverses an earlier write, so the
 * archives come back before the relinks that depend on them, and a
 * preview that judged each step against the untouched database would
 * report every relink as impossible while executing it would succeed.
 * Planning on a simulation makes the preview say exactly what the run
 * will do.
 *
 * Every step is still conditional on the state found now: a link made by
 * hand since the run, a row restored or archived by someone else, is kept
 * rather than overwritten. Reverting is therefore safe to re-run and safe
 * against a log whose writes only partly landed.
 *
 * @access private
 * @param array $operations The log entries, in the order they were written
 * @return array $planned One item per entry: action, and a note to print
 */
function duplicate_plan_revert(array $operations): array {
	$database = Database::get();

	$file_ids = [];
	foreach ($operations as $operation) {
		$file_ids[(int) $operation['file_id']] = true;
	}

	// The state as it stands now: primary link, archive flag, and the
	// additional links that are still active
	$state = [];
	foreach (array_chunk(array_keys($file_ids), 500) as $chunk) {
		$markers = implode(', ', array_fill(0, count($chunk), '?'));

		foreach ($database->get_all(
			'SELECT id, topo_cave_id, archived FROM topo_file WHERE id IN (' . $markers . ') ORDER BY id',
			$chunk
		) as $row) {
			$state[(int) $row['id']] = [
				'primary' => $row['topo_cave_id'] === null ? null : (int) $row['topo_cave_id'],
				'archived' => $row['archived'],
				'additional' => [],
			];
		}

		foreach ($database->get_all(
			'SELECT topo_file_id, topo_cave_id FROM topo_file_cave
			WHERE archived IS NULL
			AND topo_file_id IN (' . $markers . ')',
			$chunk
		) as $row) {
			$file_id = (int) $row['topo_file_id'];
			if (isset($state[$file_id]) === true) {
				$state[$file_id]['additional'][] = (int) $row['topo_cave_id'];
			}
		}
	}

	$planned = [];
	foreach (array_reverse($operations) as $operation) {
		$file_id = (int) ($operation['file_id'] ?? 0);
		$cave_id = isset($operation['cave_id']) ? (int) $operation['cave_id'] : null;
		$item = [
			'operation' => $operation,
			'action' => null,
			'note' => '',
		];

		if (isset($state[$file_id]) === false) {
			$item['note'] = 'file #' . $file_id . ' (the row is gone)';
			$planned[] = $item;
			continue;
		}

		switch ((string) ($operation['op'] ?? '')) {
			case 'archive':
				if ($state[$file_id]['archived'] === null) {
					$item['note'] = 'file #' . $file_id . ' (already active again)';
					break;
				}

				$item['action'] = 'restore';
				$item['note'] = 'file #' . $file_id;
				$state[$file_id]['archived'] = null;
				break;
			case 'unlink_primary':
				if ($state[$file_id]['archived'] !== null) {
					$item['note'] = 'file #' . $file_id . ' (still archived)';
					break;
				}

				if ($state[$file_id]['primary'] !== null) {
					$item['note'] = 'file #' . $file_id . ' (holds cave #'
						. $state[$file_id]['primary'] . ' now)';
					break;
				}

				$item['action'] = 'relink_primary';
				$item['note'] = 'file #' . $file_id . ' → cave #' . $cave_id;
				$state[$file_id]['primary'] = $cave_id;
				break;
			case 'unlink_additional':
				if ($state[$file_id]['archived'] !== null) {
					$item['note'] = 'file #' . $file_id . ' (still archived)';
					break;
				}

				if (in_array($cave_id, $state[$file_id]['additional'], true) === true) {
					$item['note'] = 'file #' . $file_id . ' (additional link is back)';
					break;
				}

				$item['action'] = 'relink_additional';
				$item['note'] = 'file #' . $file_id . ' → cave #' . $cave_id . ' (additional)';
				$state[$file_id]['additional'][] = $cave_id;
				break;
			case 'refuse':
				if (($operation['refusal_created'] ?? false) === false) {
					$item['note'] = 'refusal of file #' . $file_id . ' for cave #' . $cave_id
						. ' (it predates this run)';
					break;
				}

				$item['action'] = 'lift_refusal';
				$item['note'] = 'refusal of file #' . $file_id . ' for cave #' . $cave_id;
				break;
			default:
				throw new RuntimeException('Unknown undo entry: ' . json_encode($operation));
		}

		$planned[] = $item;
	}

	return $planned;
}

/**
 * Apply a planned revert, one transaction, every write guarded in its SQL
 *
 * The WHERE clauses carry the same conditions the plan judged, so a row
 * that moved between planning and writing keeps its new state instead of
 * being overwritten by this run.
 *
 * @access private
 * @param array $planned
 * @return array $counts ['applied' => int, 'skipped' => int]
 */
function duplicate_apply_revert(array $planned): array {
	$database = Database::get();
	$applied = 0;
	$skipped = 0;

	$database->transaction_begin();
	try {
		foreach ($planned as $item) {
			if ($item['action'] === null) {
				$skipped++;
				continue;
			}

			$file_id = (int) $item['operation']['file_id'];
			$cave_id = $item['operation']['cave_id'] === null ? null : (int) $item['operation']['cave_id'];

			switch ($item['action']) {
				case 'restore':
					$database->query(
						'UPDATE topo_file SET archived = NULL WHERE id = ? AND archived IS NOT NULL',
						[ $file_id ]
					);

					break;
				case 'relink_primary':
					$database->query(
						'UPDATE topo_file SET topo_cave_id = ?
						WHERE id = ?
						AND topo_cave_id IS NULL
						AND archived IS NULL',
						[ $cave_id, $file_id ]
					);

					break;
				case 'relink_additional':
					// link() restores the archived row or creates the pair
					\Topo_File_Cave::link($file_id, $cave_id);

					break;
				case 'lift_refusal':
					\Topo_Link_Archive::remove($file_id, $cave_id);

					break;
			}

			$applied++;
		}
	} catch (\Throwable $e) {
		// Throwable, not Exception: a TypeError or a count() on null is an
		// Error, and those are exactly the failures that must not leave a
		// half-reverted run behind
		$database->transaction_rollback();
		throw $e;
	}

	$database->transaction_commit();

	return [ 'applied' => $applied, 'skipped' => $skipped ];
}

$database = Database::get();
$empty_hash = hash('sha256', '');

// The revert flow reads the log and never looks at the library, so it
// branches out before anything is planned
if ($revert_path !== null) {
	$log = duplicate_read_undo_log($revert_path);
	$planned = duplicate_plan_revert($log['operations']);

	echo 'Reverting ' . $revert_path . ' (' . count($log['operations']) . ' recorded writes'
		. ($log['meta'] === null ? '' : ', run at ' . $log['meta']['at']) . ').' . PHP_EOL;
	echo ($execute === false ? 'The revert would apply:' : 'Reverting:') . PHP_EOL;

	$labels = [
		'restore' => 'RESTORE',
		'relink_primary' => 'RELINK ',
		'relink_additional' => 'RELINK+',
		'lift_refusal' => 'LIFT   ',
	];

	$reverts = 0;
	$skips = 0;
	foreach ($planned as $item) {
		if ($item['action'] === null) {
			echo '  SKIP    ' . $item['note'] . PHP_EOL;
			$skips++;
			continue;
		}

		echo '  ' . $labels[$item['action']] . ' ' . $item['note'] . PHP_EOL;
		$reverts++;
	}

	echo PHP_EOL;
	if ($execute === true) {
		$counts = duplicate_apply_revert($planned);
		echo 'Reverted: ' . $counts['applied'] . ' writes, skipped ' . $counts['skipped']
			. ' rows that moved since the run.' . PHP_EOL;
	} else {
		echo 'Would revert: ' . $reverts . ' writes, skip ' . $skips
			. ' rows that moved since the run.' . PHP_EOL;
		echo 'Preview only. Re-run with --execute to put the links, rows and refusals back.' . PHP_EOL;
	}

	exit;
}

if ($execute === true && $undo_path === null) {
	$undo_path = dirname(__DIR__, 2) . '/tmp/topos_unlink_duplicates_undo_' . date('Ymd_His') . '.jsonl';
}

// Every active file of a duplicated content, with its primary cave link
$files = $database->get_all(
	'SELECT f.id, f.sha256, f.filename, f.relative_path, f.topo_cave_id, f.favorite
	FROM topo_file f
	WHERE f.archived IS NULL
	AND f.size_bytes > 0
	AND f.sha256 IS NOT NULL
	AND f.sha256 <> ?
	AND f.sha256 IN (' . duplicate_group_sql('?') . ')
	ORDER BY f.sha256, f.id',
	[ $empty_hash, $empty_hash ]
);

// And the manual additional links those files carry (REQ-508)
$additional_rows = $database->get_all(
	'SELECT l.topo_file_id, l.topo_cave_id
	FROM topo_file_cave l
	JOIN topo_file f ON f.id = l.topo_file_id
	WHERE l.archived IS NULL
	AND f.archived IS NULL
	AND f.size_bytes > 0
	AND f.sha256 <> ?
	AND f.sha256 IN (' . duplicate_group_sql('?') . ')',
	[ $empty_hash, $empty_hash ]
);

$additional_links = [];
foreach ($additional_rows as $row) {
	$additional_links[(int) $row['topo_file_id']][] = (int) $row['topo_cave_id'];
}

// Grouped by content, with the links of every copy indexed. The state is
// what the run works on: a pair is removed from it as it is planned, so
// "does this copy still hold a link" answers for the written database too
$groups = [];
$link_state = [];
foreach ($files as $file) {
	$file_id = (int) $file['id'];

	$groups[(string) $file['sha256']][] = $file;
	$link_state[$file_id] = [
		'primary' => $file['topo_cave_id'] === null ? null : (int) $file['topo_cave_id'],
		'additional' => array_values(array_unique($additional_links[$file_id] ?? [])),
	];
}

// The (cave, content) pairs one cave reaches twice: the duplicates. And
// the groups whose copies sit on different caves, reported untouched
$duplicate_sets = [];
$cross_cave_groups = [];
$twins_in_queue = 0;
foreach ($groups as $sha => $copies) {
	$on_cave = [];
	$linked = 0;
	foreach ($copies as $copy) {
		$cave_ids = duplicate_cave_ids($link_state[(int) $copy['id']]);
		if (count($cave_ids) === 0) {
			continue;
		}

		$linked++;
		foreach ($cave_ids as $cave_id) {
			$on_cave[$cave_id][] = $copy;
		}
	}

	if ($linked === 0) {
		$twins_in_queue += count($copies);
		continue;
	}

	$duplicated_here = false;
	foreach ($on_cave as $cave_id => $cave_copies) {
		if (count($cave_copies) < 2) {
			continue;
		}

		$duplicated_here = true;
		$duplicate_sets[] = [
			'sha' => (string) $sha,
			'topo_cave_id' => (int) $cave_id,
			'copies' => $cave_copies,
		];
	}

	if ($duplicated_here === false && count($on_cave) > 1) {
		// Snapshot the links here: the report must show the state this
		// run found, not the state its own plan leaves behind
		$reported_copies = [];
		foreach ($copies as $copy) {
			$copy['cave_ids'] = duplicate_cave_ids($link_state[(int) $copy['id']]);
			if (count($copy['cave_ids']) === 0) {
				continue;
			}

			$reported_copies[] = $copy;
		}

		if (count($reported_copies) > 1) {
			$cross_cave_groups[] = [
				'sha' => (string) $sha,
				'copies' => $reported_copies,
			];
		}
	}

	$twins_in_queue += count($copies) - $linked;
}

// Cave names for the report: read once, only for the caves involved
$cave_names = [];
$reported_cave_ids = array_map(fn ($set) => $set['topo_cave_id'], $duplicate_sets);
foreach ($cross_cave_groups as $group) {
	foreach ($group['copies'] as $copy) {
		$reported_cave_ids = array_merge($reported_cave_ids, $copy['cave_ids']);
	}
}

foreach (array_chunk(array_values(array_unique($reported_cave_ids)), 500) as $chunk) {
	$markers = implode(', ', array_fill(0, count($chunk), '?'));
	foreach ($database->get_all(
		'SELECT id, name FROM topo_cave WHERE id IN (' . $markers . ') ORDER BY name',
		$chunk
	) as $row) {
		$cave_names[(int) $row['id']] = (string) $row['name'];
	}
}

echo 'Duplicated contents: ' . count($groups) . ' sha256 groups, ' . count($files) . ' files.' . PHP_EOL;
echo 'One cave reaching the same content twice: ' . count($duplicate_sets) . ' (cave, content) pairs.' . PHP_EOL;
echo 'Identical copies that hold no link at all (review queue, untouched): ' . $twins_in_queue . PHP_EOL . PHP_EOL;

// The plan: every write the run will do, in the order it will do it. The
// undo log is written from this, before anything touches the database
$operations = [];
$retire_ids = [];
foreach ($duplicate_sets as $set) {
	$survivor = duplicate_survivor($set['copies']);
	$cave_id = $set['topo_cave_id'];

	$losers = [];
	foreach ($set['copies'] as $copy) {
		if ((int) $copy['id'] !== (int) $survivor['id']) {
			$losers[] = $copy;
		}
	}

	echo 'CAVE ' . $cave_id . ' (' . ($cave_names[$cave_id] ?? '?') . ') — '
		. count($set['copies']) . ' copies of sha ' . substr($set['sha'], 0, 12) . PHP_EOL;
	echo '  KEEP   #' . $survivor['id'] . ' [' . duplicate_keep_reason($survivor, $losers) . ']' . PHP_EOL;
	echo '         ' . $survivor['relative_path'] . PHP_EOL;

	foreach ($losers as $copy) {
		$file_id = (int) $copy['id'];
		$state = $link_state[$file_id];

		$via_primary = $state['primary'] === $cave_id;
		$via_additional = in_array($cave_id, $state['additional'], true);
		$via = [];
		if ($via_primary === true) {
			$via[] = 'primary';
		}

		if ($via_additional === true) {
			$via[] = 'additional';
		}

		echo '  UNLINK #' . $file_id . ' [' . implode(' + ', $via) . ', '
			. duplicate_weakness($copy) . ']' . PHP_EOL;
		echo '         ' . $copy['relative_path'] . PHP_EOL;

		// The refusal is recorded once per pair; whether this run creates
		// it or it already refused the pair decides if a revert lifts it
		$refusal_created = \Topo_Link_Archive::is_archived($file_id, $cave_id) === false;
		$operations[] = [
			'op' => 'refuse',
			'file_id' => $file_id,
			'cave_id' => $cave_id,
			'refusal_created' => $refusal_created,
		];

		if ($via_primary === true) {
			$operations[] = [
				'op' => 'unlink_primary',
				'file_id' => $file_id,
				'cave_id' => $cave_id,
			];

			$link_state[$file_id]['primary'] = null;
		}

		if ($via_additional === true) {
			$operations[] = [
				'op' => 'unlink_additional',
				'file_id' => $file_id,
				'cave_id' => $cave_id,
			];

			$link_state[$file_id]['additional'] = array_values(array_diff(
				$link_state[$file_id]['additional'],
				[ $cave_id ]
			));
		}

		// Only a copy this run unlinks is a candidate to retire: the twins
		// that were never linked stay in the review queue alone
		if ($link_state[$file_id]['primary'] === null && count($link_state[$file_id]['additional']) === 0) {
			$retire_ids[$file_id] = true;
		}
	}

	echo PHP_EOL;
}

// Spare copies: identical files that carry no cave link at all. They are
// the review queue's half of the same accident — thousands of rows of one
// document, none of them saying anything the kept copy does not. --spares
// retires them, with one exception: a content whose every copy is
// unlinked keeps a single representative, so the document stays findable
// and assignable instead of vanishing from the interface altogether.
$spares = [];
$served_spares = [];
$representatives = [];
if ($retire_spares === true) {
	foreach ($groups as $sha => $copies) {
		$in_service = [];
		$unlinked = [];
		foreach ($copies as $copy) {
			if (count(duplicate_cave_ids($link_state[(int) $copy['id']])) > 0) {
				$in_service[] = $copy;
				continue;
			}

			$unlinked[] = $copy;
		}

		if (count($unlinked) === 0) {
			continue;
		}

		if (count($in_service) > 0) {
			foreach ($unlinked as $copy) {
				$spares[(int) $copy['id']] = $copy;
			}

			$served_spares[] = [ 'sha' => (string) $sha, 'spares' => $unlinked ];
			continue;
		}

		$survivor = duplicate_survivor($unlinked);
		$representatives[(int) $survivor['id']] = $survivor;
		foreach ($unlinked as $copy) {
			if ((int) $copy['id'] === (int) $survivor['id']) {
				continue;
			}

			$spares[(int) $copy['id']] = $copy;
		}
	}

	// A link-pass loser is already bound for the archive: never plan it twice
	foreach (array_keys($retire_ids) as $file_id) {
		unset($spares[$file_id]);
	}

	if (count($spares) > 0) {
		echo 'Spare copies to retire: ' . count($spares) . ', representatives kept in the queue: '
			. count($representatives) . '.' . PHP_EOL;
	}

	if (count($served_spares) > 0) {
		echo '  Spares of contents a cave already holds:' . PHP_EOL;
		foreach ($served_spares as $group) {
			foreach ($group['spares'] as $copy) {
				if (isset($spares[(int) $copy['id']]) === false) {
					continue;
				}

				echo '    ARCHIVE #' . $copy['id'] . ' (sha ' . substr($group['sha'], 0, 12) . ')' . PHP_EOL;
				echo '         ' . $copy['relative_path'] . PHP_EOL;
			}
		}
	}

	if (count($served_spares) < count($spares)) {
		$folders = [];
		foreach ($spares as $copy) {
			$folder = duplicate_folder_of((string) $copy['relative_path']);
			$folders[$folder] = ($folders[$folder] ?? 0) + 1;
		}

		arsort($folders);
		echo '  Spares per holding folder:' . PHP_EOL;
		foreach ($folders as $folder => $count) {
			echo '    ' . str_pad((string) $count, 6, ' ', STR_PAD_LEFT) . '  ' . $folder . PHP_EOL;
		}
	}

	echo PHP_EOL;
}

// What goes to the archive: the losers this run unlinked, and — when
// --spares asked for it — the spare copies of the review queue
$archive_ids = $retire_ids;
if ($retire_spares === true) {
	foreach (array_keys($spares) as $file_id) {
		$archive_ids[$file_id] = true;
	}
}

// A copy that now reaches no cave at all has little reason to stay active:
// unlinked it would sit in the review queue, and the next re-link sweep
// would match it again from its own path. Soft delete instead, so it
// leaves both — restorable, and the refusal keeps its old cave away.
if ($archive_twins === true) {
	foreach (array_keys($archive_ids) as $file_id) {
		$operations[] = [
			'op' => 'archive',
			'file_id' => $file_id,
			'cave_id' => null,
		];
	}
}

if (count($operations) === 0) {
	$nothing = 'Nothing to do: no cave holds the same content twice';

	if ($retire_spares === true) {
		$nothing .= ' and no spare copy is left to retire';
	}

	echo $nothing . '.' . PHP_EOL;
	exit;
}

// The undo log goes to disk before the writes: a run that dies halfways
// still leaves the list, and every inverse step is guarded against the
// state it finds, so reverting a write that never applied does nothing
$undo_header = null;
if ($execute === true) {
	$undo_header = [
		'op' => 'meta',
		'at' => date('Y-m-d H:i:s'),
		'script' => 'util/bin/topos_unlink_duplicates.php',
		'archive_twins' => $archive_twins,
		'spares' => $retire_spares,
		'writes' => count($operations),
	];

	$handle = fopen($undo_path, 'w');
	if ($handle === false) {
		throw new RuntimeException('Could not write the undo log to ' . $undo_path);
	}

	fwrite($handle, json_encode($undo_header) . PHP_EOL);
	foreach ($operations as $operation) {
		fwrite($handle, json_encode($operation) . PHP_EOL);
	}

	fclose($handle);

	echo 'Undo log written first: ' . $undo_path . PHP_EOL;
	echo 'Revert with: php util/bin/topos_unlink_duplicates.php --revert=' . $undo_path . ' --execute' . PHP_EOL . PHP_EOL;
}

// Apply the plan in one transaction: either every link, refusal and
// archive lands, or none of it does and the database is as it was
$applied = 0;
$retired = 0;
$retired_kept = 0;
if ($execute === true) {
	$database->transaction_begin();
	try {
		foreach ($operations as $operation) {
			$file_id = (int) $operation['file_id'];
			$cave_id = $operation['cave_id'];

			switch ((string) $operation['op']) {
				case 'refuse':
					// Refuse the pair before the link goes: a re-link run
					// finishing in between finds the refusal already in place
					\Topo_Link_Archive::archive($file_id, $cave_id);
					break;
				case 'unlink_primary':
					// Narrow guarded UPDATE: the quality flow edits other
					// columns of this row, a full save would write them back
					$database->query(
						'UPDATE topo_file SET topo_cave_id = NULL
						WHERE id = ? AND topo_cave_id = ?',
						[ $file_id, $cave_id ]
					);

					$applied++;
					break;
				case 'unlink_additional':
					\Topo_File_Cave::unlink($file_id, $cave_id);

					$applied++;
					break;
				case 'archive':
					// Skipped when a link was made meanwhile: that link wins
					if (duplicate_holds_a_link($file_id) === true) {
						$retired_kept++;
						break;
					}

					$file = \Topo_File::get_by_id($file_id);
					$file->archive();

					$retired++;
					break;
			}
		}
	} catch (\Throwable $e) {
		// Throwable, not Exception: a TypeError or a count() on null is an
		// Error, and those are exactly the failures that must not leave a
		// half-applied run behind
		$database->transaction_rollback();
		throw $e;
	}

	$database->transaction_commit();
}

$unlinked = 0;
$unlinked_primary = 0;
$unlinked_additional = 0;
$refused = 0;
foreach ($operations as $operation) {
	if ($operation['op'] === 'unlink_primary') {
		$unlinked_primary++;
		$unlinked++;
	}

	if ($operation['op'] === 'unlink_additional') {
		$unlinked_additional++;
		$unlinked++;
	}

	if ($operation['op'] === 'refuse') {
		$refused++;
	}
}

$archived_total = $execute === true ? $retired : count($archive_ids);
echo PHP_EOL . ($execute === true ? 'Unlinked' : 'Would unlink') . ': ' . $unlinked
	. ' links (' . $unlinked_primary . ' primary, ' . $unlinked_additional . ' additional), '
	. $refused . ' ' . ($execute === true ? 'refusals recorded' : 'refusals to record') . ', '
	. $archived_total . ' copies ' . ($execute === true ? 'archived' : 'to archive');
if ($retired_kept > 0) {
	echo ' (' . $retired_kept . ' kept, newly linked meanwhile)';
}

if ($archive_twins === false) {
	echo ', copies left active (--no-archive)';
}

echo '.' . PHP_EOL;

if ($execute === false) {
	echo 'Preview only. Re-run with --execute to unlink these copies, refuse the pairs and retire the losers.' . PHP_EOL;
	echo 'An undo log is written with every run; --no-archive unlinks without retiring the copies.' . PHP_EOL;
}

// The cross-cave groups are the legitimate shape of a multi-cave topo:
// listed so they can be eyeballed, then left exactly as they are
if (count($cross_cave_groups) > 0) {
	echo PHP_EOL . 'Identical content on different caves (a multi-cave topo, not touched):' . PHP_EOL;
	foreach ($cross_cave_groups as $group) {
		echo '  sha ' . substr($group['sha'], 0, 12) . PHP_EOL;
		foreach ($group['copies'] as $copy) {
			$names = [];
			foreach ($copy['cave_ids'] as $cave_id) {
				$names[] = '#' . $cave_id . ' ' . ($cave_names[$cave_id] ?? '?');
			}

			echo '    #' . $copy['id'] . ' on ' . implode(' / ', $names) . PHP_EOL;
			echo '         ' . $copy['relative_path'] . PHP_EOL;
		}
	}
}
