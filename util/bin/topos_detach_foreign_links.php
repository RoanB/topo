<?php
/**
 * Detach topo files that sit in another country than their cave
 *
 * The matcher's country gate only knows the countries its folder map
 * lists; a folder it does not know ("Zwitserland" before the map was
 * completed) let a Swiss file fall through to the name rules, and the
 * stem rule then bound it to the Belgian cave that shared a generic
 * head ("Réseau de …"). The same happens to the files of a foreign
 * batch parked in the holding folder ("nog te sorteren/Jura …"): no
 * country signal at all, so a name rule decides.
 *
 * This script finds the links that are wrong on their face and undoes
 * them:
 *   - the file's country folder and the cave's country disagree; or
 *   - the file lives outside the Belgian tree and the current matcher
 *     has no evidence at all for the link (it would not make it again).
 *
 * Every detached pair is also recorded as a refusal
 * (Topo_Link_Archive, REQ-305), so no future scan, re-link run or rule
 * change can put the same pair back. The file itself stays indexed and
 * unassigned: it returns to the review queue.
 *
 * Links inside the Belgian tree are never judged here — a manual pick
 * may legitimately bypass the name rules.
 *
 * Usage:
 *   php util/bin/topos_detach_foreign_links.php            # preview
 *   php util/bin/topos_detach_foreign_links.php --execute  # detach + refuse
 *
 * @author Roan Buysse <roan@buysse.be>
 */

require_once __DIR__ . '/../../lib/base/Bootstrap.php';
Bootstrap::boot();

use Skeleton\Database\Database;

$arguments = $argv;
array_shift($arguments);
$execute = in_array('--execute', $arguments, true);

$database = Database::get();
$matcher = new \Topo_Match();

/**
 * Would the matcher link this path to a cave at all
 *
 * Mirrors Topo_Scanner::match_file() without writing: deepest path
 * segment first, the country gate and the refusal list applied.
 *
 * @param \Topo_Match $matcher
 * @param int $topo_file_id
 * @param string $relative_path
 * @param ?int $only_cave_id Report only when this cave is the verdict
 * @return ?\Topo_Cave $cave
 */
function detach_foreign_match(\Topo_Match $matcher, int $topo_file_id, string $relative_path, ?int $only_cave_id): ?\Topo_Cave {
	$segments = [];
	foreach (explode('/', $relative_path) as $part) {
		if (\Topo_Match::normalize($part) !== '') {
			$segments[] = $part;
		}
	}

	$file_country = \Topo_Match::path_country($relative_path);

	foreach (array_reverse($segments) as $segment) {
		$cave = $matcher->guess($segment);
		if ($cave === null) {
			continue;
		}

		if ($only_cave_id !== null && (int) $cave->id !== $only_cave_id) {
			continue;
		}

		if (\Topo_Match::country_mismatch($file_country, \Topo_Match::cave_country((string) $cave->country)) === true) {
			continue;
		}

		if (\Topo_Link_Archive::is_archived($topo_file_id, (int) $cave->id) === true) {
			continue;
		}

		return $cave;
	}

	return null;
}

$rows = $database->get_all(
	'SELECT f.id, f.filename, f.relative_path, f.topo_cave_id, c.name AS cave_name, c.country AS cave_country
	FROM topo_file f
	JOIN topo_cave c ON c.id = f.topo_cave_id
	WHERE f.archived IS NULL
	ORDER BY f.relative_path'
);

$detached = 0;
$kept = 0;
$in_tree = 0;
foreach ($rows as $row) {
	$file_country = \Topo_Match::path_country((string) $row['relative_path']);
	$cave_country = \Topo_Match::cave_country((string) $row['cave_country']);

	$parts = explode('/', (string) $row['relative_path']);
	$in_belgian_tree = ($parts[1] ?? '') === 'Belgie';

	$reason = null;
	if (\Topo_Match::country_mismatch($file_country, $cave_country) === true) {
		$reason = $file_country . ' file on a ' . $cave_country . ' cave';
	}

	if ($reason === null && $in_belgian_tree === false) {
		$cave = detach_foreign_match($matcher, (int) $row['id'], (string) $row['relative_path'], (int) $row['topo_cave_id']);
		if ($cave === null) {
			$reason = 'no name evidence for the link (outside the Belgian tree)';
		}
	}

	if ($reason === null) {
		if ($in_belgian_tree === true) {
			$in_tree++;
		} else {
			$kept++;
		}

		continue;
	}

	echo 'DETACH #' . $row['id'] . ' from cave ' . $row['topo_cave_id'] . ' (' . $row['cave_name'] . ')' . PHP_EOL;
	echo '       ' . $row['relative_path'] . PHP_EOL;
	echo '       [' . $reason . ']' . PHP_EOL;

	if ($execute === true) {
		// Refuse the pair first: a re-link run finishing in between
		// finds the refusal already in place
		\Topo_Link_Archive::archive((int) $row['id'], (int) $row['topo_cave_id']);

		// Narrow guarded UPDATE: the enrichment flow edits other
		// columns of the same row, a full save would write them back
		$database->query(
			'UPDATE topo_file SET topo_cave_id = NULL
			WHERE id = ? AND topo_cave_id = ?',
			[ (int) $row['id'], (int) $row['topo_cave_id'] ]
		);
	}

	$detached++;
}

// The same mistake can exist as an additional link (topo_file_cave):
// a foreign file "also a topo of" a Belgian cave
$extra_rows = $database->get_all(
	'SELECT l.topo_file_id, l.topo_cave_id, f.relative_path, c.name AS cave_name, c.country AS cave_country
	FROM topo_file_cave l
	JOIN topo_file f ON f.id = l.topo_file_id
	JOIN topo_cave c ON c.id = l.topo_cave_id
	WHERE l.archived IS NULL'
);

$extra_detached = 0;
foreach ($extra_rows as $row) {
	$file_country = \Topo_Match::path_country((string) $row['relative_path']);
	$cave_country = \Topo_Match::cave_country((string) $row['cave_country']);

	if (\Topo_Match::country_mismatch($file_country, $cave_country) === false) {
		continue;
	}

	echo 'DETACH additional #' . $row['topo_file_id'] . ' from cave ' . $row['topo_cave_id']
		. ' (' . $row['cave_name'] . ')' . PHP_EOL;
	echo '       ' . $row['relative_path'] . ' [' . $file_country . ' file on a ' . $cave_country . ' cave]' . PHP_EOL;

	if ($execute === true) {
		\Topo_Link_Archive::archive((int) $row['topo_file_id'], (int) $row['topo_cave_id']);
		\Topo_File_Cave::unlink((int) $row['topo_file_id'], (int) $row['topo_cave_id']);
	}

	$extra_detached++;
}

echo PHP_EOL . ($execute === true ? 'Detached' : 'Would detach') . ': ' . $detached . ' primary links, '
	. $extra_detached . ' additional links. Kept outside the Belgian tree with name evidence: ' . $kept
	. ' (Belgian tree links untouched: ' . $in_tree . ').' . PHP_EOL;
if ($execute === false) {
	echo 'Preview only. Re-run with --execute to detach these links and record the refusal (REQ-305).' . PHP_EOL;
}
