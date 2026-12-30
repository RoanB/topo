#!/usr/bin/env php
<?php
/**
 * Upload a topo file to the NAS for one cave
 *
 * Usage:
 *   php util/bin/topos_upload.php --cave=<id> --file=<path>
 *       [--label=...] [--source=...] [--year=...] [--favorite]
 *       [--name=<original filename>] [--execute]
 *
 * Dry run by default: validates the file, resolves the destination path and
 * prints it. Pass --execute to write to the NAS and index the file row.
 *
 * @author Roan Buysse <roan@buysse.io>
 */

require_once __DIR__ . '/../../lib/base/Bootstrap.php';
Bootstrap::boot();

$arguments = array_slice($argv, 1);
$execute = in_array('--execute', $arguments, true);
$options = [
	'label' => '',
	'source' => '',
	'year' => '',
	'favorite' => false,
	'cave' => 0,
	'file' => '',
	'name' => '',
];

foreach ($arguments as $argument) {
	if (str_starts_with($argument, '--cave=') === true) {
		$options['cave'] = (int) substr($argument, 7);
	} elseif (str_starts_with($argument, '--file=') === true) {
		$options['file'] = substr($argument, 7);
	} elseif (str_starts_with($argument, '--label=') === true) {
		$options['label'] = substr($argument, 8);
	} elseif (str_starts_with($argument, '--source=') === true) {
		$options['source'] = substr($argument, 9);
	} elseif (str_starts_with($argument, '--year=') === true) {
		$options['year'] = substr($argument, 7);
	} elseif (str_starts_with($argument, '--name=') === true) {
		$options['name'] = substr($argument, 7);
	} elseif ($argument === '--favorite') {
		$options['favorite'] = true;
	}
}

if ($options['cave'] <= 0 || $options['file'] === '') {
	fwrite(STDERR, "Usage: php util/bin/topos_upload.php --cave=<id> --file=<path> [--label=...] [--source=...] [--year=...] [--favorite] [--execute]\n");
	exit(1);
}

try {
	$cave = Topo_Cave::get_by_id($options['cave']);
} catch (\Exception $e) {
	fwrite(STDERR, "Cave not found: " . $options['cave'] . "\n");
	exit(1);
}

if ($cave->archived !== null) {
	fwrite(STDERR, "Cave is archived: " . $options['cave'] . "\n");
	exit(1);
}

if (is_file($options['file']) === false) {
	fwrite(STDERR, "File not found: " . $options['file'] . "\n");
	exit(1);
}

$original_filename = $options['name'] !== '' ? $options['name'] : basename($options['file']);

try {
	$validation = Topo_Upload::validate_file($options['file'], $original_filename, Topo_Upload::max_bytes());
	$filename = Topo_Upload_Path::build_filename($original_filename, (string) $cave->name, $options);
	try {
		$client = Topo_Nas::create();
		$root_folder = $client->get_folder_path();
	} catch (\Exception $e) {
		if ($execute === true) {
			throw $e;
		}
		// Dry run still resolves the destination from the configured root.
		$settings = Topo_Nas::settings();
		$root_folder = (string) ($settings['folder_path'] ?? '');
	}
	$resolved = Topo_Upload_Path::resolve($root_folder, $cave, $filename, Topo_Upload::unsorted_folder());
} catch (\Exception $e) {
	fwrite(STDERR, "Validation failed: " . $e->getMessage() . "\n");
	exit(1);
}

echo 'Cave:        #' . $cave->id . ' ' . $cave->name . "\n";
echo 'File:        ' . $validation['mime_type'] . ', ' . $validation['size'] . " bytes\n";
echo 'Destination: ' . $resolved['remote_path'] . "\n";

if ($execute === false) {
	echo "Dry run only. Re-run with --execute to upload and index.\n";
	exit(0);
}

try {
	$result = Topo_Upload::upload($cave, $options['file'], $original_filename, [
		'label' => $options['label'],
		'source' => $options['source'],
		'year' => $options['year'],
		'favorite' => $options['favorite'],
	]);
} catch (\Exception $e) {
	fwrite(STDERR, "Upload failed: " . $e->getMessage() . "\n");
	exit(1);
}

if ($result['status'] === 'duplicate') {
	echo "Duplicate content already linked to this cave: topo_file #" . $result['file']->id . "\n";
	exit(0);
}

echo 'Uploaded:    topo_file #' . $result['file']->id . ' -> ' . $result['relative_path'] . "\n";
