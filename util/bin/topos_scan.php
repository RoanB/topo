<?php
/**
 * Walk the NAS topos folder and update the file index
 *
 * The full recursive counterpart of the settings-page scan button:
 * boots the skeleton, connects one FileStation session and hands the
 * whole walk to Topo_Scanner in a single process. Idempotent — an
 * interrupted first run continues cheaply on the next run because
 * unchanged files are skipped on path + size + mtime.
 *
 * On an interactive terminal the script keeps ONE line updated in
 * place while the walk runs: elapsed time, files listed so far,
 * folders visited, the running new/updated/skipped/failed counts and
 * the tail of the path being processed. There is no percentage bar —
 * the total number of files is only known once every folder has been
 * listed, so the moving counts are the honest progress. The final
 * summary (plus the archived count the walk only knows at the end)
 * prints after the line is cleared.
 *
 * The live line turns itself off when output is not a terminal (cron,
 * nohup, tee): piped output would otherwise fill the log with \r
 * fragments. --quiet forces summary-only output.
 *
 * A download that stops moving is abandoned after 120 s of silence, and
 * any single transfer is cut at 15 minutes (Topo_Scanner::STALL_SECONDS
 * / MAX_DOWNLOAD_SECONDS). Those files are counted as "Timed out" and
 * retried by the next run, so one stuck file never blocks the library.
 *
 * Usage:
 *   php util/bin/topos_scan.php            # live progress line
 *   php util/bin/topos_scan.php --quiet    # summary only (cron)
 *
 * @author Roan Buysse <roan@buysse.be>
 */

require_once __DIR__ . '/../../lib/base/Bootstrap.php';
Bootstrap::boot();

set_time_limit(0);

$arguments = $argv;
array_shift($arguments);
$quiet = in_array('--quiet', $arguments, true);

try {
	$client = Topo_Nas::create();
} catch (\Exception $e) {
	echo 'Probe failed: ' . $e->getMessage() . PHP_EOL;
	exit(1);
}

echo 'Scanning ' . $client->get_folder_path() . ' on ds.buysse.io …' . PHP_EOL;

$scanner = new \Topo_Scanner($client);
$started = time();

// The live line only renders on an interactive terminal. posix_isatty
// is probed by name: a PHP without the posix extension must not fatal
// over a progress nicety.
$interactive = $quiet === false
	&& defined('STDOUT')
	&& function_exists('posix_isatty')
	&& posix_isatty(STDOUT);

if ($interactive === true) {
	$width = (int) (getenv('COLUMNS') ?: 100);
	if ($width < 60) {
		$width = 100;
	}

	$scanner->set_progress_callback(function (array $stats, string $current_path) use ($started, $width): void {
		$elapsed = max(0, time() - $started);
		$prefix = sprintf(
			'[%02d:%02d:%02d] %d files · %d folders · %d new · %d upd · %d skip · %d fail · ',
			intdiv($elapsed, 3600),
			intdiv($elapsed % 3600, 60),
			$elapsed % 60,
			$stats['listed'],
			$stats['folders'],
			$stats['created'],
			$stats['updated'],
			$stats['skipped'],
			$stats['failed']
		);

		// The tail of the path carries the useful part (country and
		// cave folders), so an overlong path is truncated on the left
		$available = $width - strlen($prefix) - 2;
		if (mb_strlen($current_path) > $available) {
			$current_path = '…' . mb_substr($current_path, -(max(1, $available - 1)));
		}

		// Pad with spaces so the previous, longer line is fully
		// overwritten, then clip in case the path still won
		$line = substr(str_pad($prefix . $current_path, $width), 0, $width);

		fwrite(STDOUT, "\r" . $line);
	});
}

try {
	$stats = $scanner->run();
} catch (\Exception $e) {
	if ($interactive === true) {
		fwrite(STDOUT, PHP_EOL);
	}

	echo 'Scan failed: ' . $e->getMessage() . PHP_EOL;
	exit(1);
}

if ($interactive === true) {
	// Leave the last progress line behind instead of eating it
	fwrite(STDOUT, PHP_EOL);
}

$elapsed = max(0, time() - $started);

echo 'Folders visited: ' . $stats['folders'] . PHP_EOL;
echo 'Files listed:    ' . $stats['listed'] . PHP_EOL;
echo 'Created:         ' . $stats['created'] . PHP_EOL;
echo 'Updated:         ' . $stats['updated'] . PHP_EOL;
echo 'Skipped:         ' . $stats['skipped'] . PHP_EOL;
echo 'Ignored (zip):   ' . $stats['ignored'] . PHP_EOL;
echo 'Timed out:       ' . $stats['timed_out'] . PHP_EOL;
echo 'Matched to cave: ' . $stats['matched'] . PHP_EOL;
echo 'Unmatched:       ' . $stats['unmatched'] . PHP_EOL;
echo 'Archived:        ' . $stats['archived'] . PHP_EOL;
echo 'Failed:          ' . $stats['failed'] . PHP_EOL;
echo 'Duration:        ' . sprintf('%02d:%02d:%02d', intdiv($elapsed, 3600), intdiv($elapsed % 3600, 60), $elapsed % 60) . PHP_EOL;
