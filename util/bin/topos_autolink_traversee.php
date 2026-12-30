<?php
/**
 * Auto-link caves as traversées based on shared topos
 *
 * A topo that is listed on more than one cave (REQ-508, primary +
 * additional links) documents a system spanning those caves — strong
 * evidence that they can be traversed end to end. This script links
 * every such cave pair as a traversée (Topo_Traversee), skipping pairs
 * that are already linked (idempotent).
 *
 * Dry-run by default: prints the proposed pairs. Pass --execute to
 * write them. An undo is not provided — links are soft-deleted, so
 * they can be removed from the cave detail page.
 *
 * Usage:
 *   php util/bin/topos_autolink_traversee.php            # dry run
 *   php util/bin/topos_autolink_traversee.php --execute  # apply
 *
 * @author Roan Buysse <roan@buysse.be>
 */

require_once __DIR__ . '/../../lib/base/Bootstrap.php';
Bootstrap::boot();

$execute = in_array('--execute', $argv, true);

$database = \Skeleton\Database\Database::get();

// Build a map file_id => [cave ids] (primary + additional active links)
$file_caves = [];
$primary = $database->get_all('SELECT id, topo_cave_id FROM topo_file WHERE archived IS NULL AND topo_cave_id IS NOT NULL');
foreach ($primary as $r) {
    $file_caves[(int)$r['id']][] = (int)$r['topo_cave_id'];
}
$additional = $database->get_all('SELECT topo_file_id, topo_cave_id FROM topo_file_cave WHERE archived IS NULL');
foreach ($additional as $r) {
    $file_caves[(int)$r['topo_file_id']][] = (int)$r['topo_cave_id'];
}

// Candidate pairs: caves sharing at least one file
$pairs = [];
foreach ($file_caves as $file_id => $caves) {
    $caves = array_values(array_unique($caves));
    $n = count($caves);
    for ($i = 0; $i < $n; $i++) {
        for ($j = $i + 1; $j < $n; $j++) {
            $a = min($caves[$i], $caves[$j]);
            $b = max($caves[$i], $caves[$j]);
            $pairs[$a . '_' . $b] = [$a, $b];
        }
    }
}

echo "Proposed traversée links (shared topo): " . count($pairs) . "\n";
$applied = 0;
$skipped = 0;
foreach ($pairs as $key => $pair) {
    list($a, $b) = $pair;
    $name_a = '';
    $name_b = '';
    try { $name_a = \Topo_Cave::get_by_id($a)->name; } catch (\Exception $e) { $name_a = '?'; }
    try { $name_b = \Topo_Cave::get_by_id($b)->name; } catch (\Exception $e) { $name_b = '?'; }

    if (\Topo_Traversee::is_linked($a, $b)) {
        echo "  skip (already linked): $a $name_a  <->  $b $name_b\n";
        $skipped++;
        continue;
    }

    echo "  " . ($execute ? "LINK" : "would link") . ": $a $name_a  <->  $b $name_b\n";
    if ($execute) {
        \Topo_Traversee::link($a, $b);
        $applied++;
    }
}

echo "\n";
echo "already linked: $skipped\n";
if ($execute) {
    echo "applied: $applied\n";
} else {
    echo "dry run — pass --execute to apply\n";
}
