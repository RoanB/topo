<?php
/**
 * Topo_Scanner
 *
 * Walks the NAS topos folder through the FileStation client and keeps
 * the topo_file index in step with what actually lives on the NAS:
 *
 * - a file whose relative_path is new is downloaded once, hashed and
 *   mime-typed, then stored;
 * - a file whose stored size or NAS modified date no longer match is
 *   rehashed the same way;
 * - everything else is reported as skipped without a download;
 * - an archived row whose path is still on the NAS, unchanged, is
 *   normally restored (the file was moved away and is back) — unless it is
 *   a spare copy of content another active row already carries, which
 *   stays retired and is skipped (REQ-306);
 * - zip archives are ignored entirely: never downloaded, hashed or
 *   matched, and a zip indexed before that rule existed is archived by
 *   the end-of-run sweep;
 * - a download that stops moving (no byte for STALL_SECONDS) or runs
 *   past MAX_DOWNLOAD_SECONDS is abandoned and the walk continues: the
 *   file is counted as timed out and the next scan retries it;
 * - a row whose path no longer appears anywhere on the NAS is
 *   archived, never deleted, so a forgotten move does not wipe the
 *   library.
 *
 * After storing a row the scanner tries to link it to a cave through
 * the matcher — parent folder first, filename second — but only when
 * the link is still NULL: manual assignments survive re-scans.
 *
 * The scan is idempotent, so an interrupted first run simply continues
 * cheaply the next time (paths already indexed are skipped).
 *
 * A progress callback can be set (set_progress_callback): it fires once
 * per listed file with the running stats and the path just processed.
 * The web actions never set one; the CLI scan script uses it to keep
 * one terminal line updated in place.
 *
 * @author Roan Buysse <roan@buysse.be>
 */

use Skeleton\Database\Database;

class Topo_Scanner {

	/**
	 * File extensions the scan never indexes
	 *
	 * Archives are delivery containers, not topos: a zip is never
	 * downloaded, hashed or matched, and the walk does not mark it
	 * visited, so a row indexed before this rule existed is archived
	 * by the end-of-run sweep. Lowercase comparison, so .ZIP is
	 * caught too.
	 *
	 * @var array<int,string> $ignored_extensions
	 */
	private const IGNORED_EXTENSIONS = [ 'zip' ];

	/**
	 * Seconds without a single new byte before one transfer is abandoned
	 *
	 * A dead socket or a hung TLS handshake can hold the walk forever;
	 * two minutes of silence is never a working download.
	 *
	 * @var int $stall_seconds
	 */
	private const STALL_SECONDS = 120;

	/**
	 * Seconds one download may take in total before it is abandoned
	 *
	 * The stall check above never fires on a transfer that trickles
	 * along at 2 kB/s — technically moving, never finishing. The
	 * ceiling turns that into a skip so the walk continues; the next
	 * scan retries the file.
	 *
	 * @var int $max_download_seconds
	 */
	private const MAX_DOWNLOAD_SECONDS = 900;

	/**
	 * The FileStation client, ready to list
	 *
	 * @var Topo_Nas_Client $client
	 */
	private Topo_Nas_Client $client;

	/**
	 * The NAS root folder: relative paths are computed against it
	 *
	 * @var string $root
	 */
	private string $root;

	/**
	 * Cave matcher, catalogue preloaded once
	 *
	 * @var Topo_Match $match
	 */
	private Topo_Match $match;

	/**
	 * Per-run counters
	 *
	 * @var array $stats
	 */
	private array $stats = [
		'folders' => 0,
		'listed' => 0,
		'created' => 0,
		'updated' => 0,
		'skipped' => 0,
		'ignored' => 0,
		'timed_out' => 0,
		'failed' => 0,
		'matched' => 0,
		'unmatched' => 0,
	];

	/**
	 * Sections visited during this run
	 *
	 * @var array<int,string>
	 */
	private array $paths_visited = [];

	/**
	 * Optional per-file progress reporter
	 *
	 * Receives (stats, current_path) after every listed file. Null on
	 * the web path, where nobody is watching line by line.
	 *
	 * @var ?\Closure $progress_callback
	 */
	private ?\Closure $progress_callback = null;

	/**
	 * Build a scanner on top of a connected FileStation client
	 *
	 * @access public
	 * @param Topo_Nas_Client $client
	 */
	public function __construct(Topo_Nas_Client $client) {
		$this->client = $client;
		$this->root = $client->get_folder_path();
		$this->match = new Topo_Match();
	}

	/**
	 * Set the per-file progress reporter
	 *
	 * The callable receives (stats, current_path) after every listed
	 * file — skipped, updated and failed alike, so the counter keeps
	 * moving through the unchanged bulk of the walk. Setting it never
	 * changes what the scan does, only who gets told about it.
	 *
	 * @access public
	 * @param ?\Closure $callback
	 */
	public function set_progress_callback(?\Closure $callback): void {
		$this->progress_callback = $callback;
	}

	/**
	 * Walk the root folder recursively and update the index
	 *
	 * @access public
	 * @return array $stats ['folders', 'listed', 'created', 'updated',
	 *   'skipped', 'ignored', 'timed_out', 'failed', 'matched',
	 *   'unmatched', 'archived']
	 */
	public function run(): array {
		$this->walk($this->root);

		// Paths visited after this walk but still active and in the
		// index in the database are gone from the NAS: archive them
		$archived = 0;
		$seen = array_flip($this->paths_visited);
		$database = Database::get();

		foreach ($database->get_all('SELECT id, relative_path FROM topo_file WHERE archived IS NULL', []) as $row) {
			if (isset($seen[$row['relative_path']]) === false) {
				$file = Topo_File::get_by_id((int) $row['id']);
				if ($file->id !== null) {
					$file->archive();
					$archived++;
				}
			}
		}

		$this->stats['archived'] = $archived;

		return $this->stats;
	}

	/**
	 * Re-run the matcher over every unassigned indexed file
	 *
	 * The settings page's re-link action: every active row without a
	 * cave link goes through match_file() again with the current
	 * catalogue and matching rules, so rule changes retroactively link
	 * the queue. Rows that already carry a link (automatic or manual)
	 * are never touched. Files are processed in id batches so the
	 * whole queue never materialises at once.
	 *
	 * @access public
	 * @return array $stats ['files', 'matched', 'unmatched']
	 */
	public function rematch(): array {
		$database = Database::get();
		$ids = $database->get_column(
			'SELECT id FROM topo_file
			WHERE archived IS NULL
			AND topo_cave_id IS NULL
			ORDER BY id'
		);

		$this->stats['files'] = count($ids);

		// Same batch size the slider on the run path effectively uses
		// per folder; 200 rows per round keeps memory flat
		foreach (array_chunk($ids, 200) as $batch_ids) {
			foreach (Topo_File::get_by_ids($batch_ids) as $file) {
				if ($file->topo_cave_id !== null || $file->archived !== null) {
					// Linked (by the run of this same sweep or a
					// concurrent scan) or archived since the id list
					// was taken
					continue;
				}

				$this->match_file($file, (string) $file->relative_path);
			}
		}

		return [ 'files' => $this->stats['files'], 'matched' => $this->stats['matched'], 'unmatched' => $this->stats['unmatched'] ];
	}

	/**
	 * Walk one folder, recursing into every subfolder
	 *
	 * @access private
	 * @param string $folder Absolute NAS path
	 */
	private function walk(string $folder): void {
		$this->stats['folders']++;

		$entries = $this->client->list_folder($folder);

		foreach ($entries as $entry) {
			if ($entry['is_dir'] === true) {
				$this->walk($entry['path']);
				continue;
			}

			$this->stats['listed']++;

			$relative_path = $this->relative_path($entry['path']);
			if ($relative_path === '') {
				continue;
			}

			// Archives are skipped before any download and before the
			// path is marked visited: a zip indexed before this rule
			// existed therefore falls out of the walk and is archived
			// by the sweep at the end of the run
			if ($this->is_ignored($relative_path) === true) {
				$this->stats['ignored']++;
				$this->progress($relative_path);
				continue;
			}

			$this->paths_visited[] = $relative_path;

			$file = Topo_File::get_by_relative_path($relative_path);

			// A retired spare copy stays retired (REQ-306): another active row
			// already carries these bytes, so this path holds nothing the index
			// does not have. Without this test the archive flag alone makes the
			// row look changed — the walk would download the file again, hash
			// it, restore the row, and hand the duplicate straight back to the
			// review queue and to the matcher.
			if ($this->is_retired_spare($file, $entry) === true) {
				$this->stats['skipped']++;
				$this->progress($relative_path);
				continue;
			}

			$unchanged = $file !== null
				&& $file->id !== null
				&& $file->archived === null
				&& (int) $file->size_bytes === (int) $entry['size']
				&& (string) $file->nas_modified === (string) $entry['modified'];

			if ($unchanged === true) {
				// The bulk of a repeat scan: indexed, and untouched on the
				// share. Counted, because the progress line is what tells a
				// waiting operator that the walk is moving at all
				$this->stats['skipped']++;
				$this->progress($relative_path);
				continue;
			}

			try {
				$temporary_file = tempnam(sys_get_temp_dir(), 'topo-');
				if ($temporary_file === false) {
					throw new \Exception('Could not create a temporary file');
				}

				try {
					$guard = new Topo_Transfer_Guard(self::STALL_SECONDS, self::MAX_DOWNLOAD_SECONDS);
					$this->client->fetch_to_file($entry['path'], $temporary_file, $guard);
					$this->store($file, $relative_path, $entry, $temporary_file);
				} finally {
					@unlink($temporary_file);
				}
			} catch (Topo_Transfer_Timeout $e) {
				// Stuck, not broken: the walk moves on and the next
				// scan retries the file, which keeps the library
				// indexable even when one file fights back
				error_log('Topo scan skipped ' . $relative_path . ': ' . $e->getMessage());
				$this->stats['timed_out']++;
			} catch (\Exception $e) {
				error_log('Topo scan failed on ' . $relative_path . ': ' . $e->getMessage());
				$this->stats['failed']++;
			}

			$this->progress($relative_path);
		}
	}

	/**
	 * Is this archived row a spare copy the index already carries elsewhere
	 *
	 * Three signals, and all of them must hold: the row is archived, the
	 * NAS entry still matches what was last indexed at that path (same size,
	 * same timestamp), and another active row holds the same content hash.
	 * A file that genuinely changed on the share escapes the test and is
	 * restored as before — new bytes make it no longer a copy of something
	 * else, so it is the library's business again. A row that never got a
	 * hash (a download that timed out) is never a spare either: its hash
	 * would say nothing.
	 *
	 * @access private
	 * @param ?Topo_File $file The row of this path, null when there is none
	 * @param array $entry NAS listing entry
	 * @return bool $spare
	 */
	private function is_retired_spare(?Topo_File $file, array $entry): bool {
		if ($file === null || $file->id === null || $file->archived === null) {
			return false;
		}

		if ($file->sha256 === null || $file->sha256 === '') {
			return false;
		}

		if ((int) $file->size_bytes !== (int) $entry['size']) {
			return false;
		}

		if ((string) $file->nas_modified !== (string) $entry['modified']) {
			return false;
		}

		return Topo_File::has_active_twin((int) $file->id, (string) $file->sha256);
	}

	/**
	 * Is this path an archive the scan never indexes
	 *
	 * @access private
	 * @param string $relative_path
	 * @return bool $ignored
	 */
	private function is_ignored(string $relative_path): bool {
		$extension = strtolower((string) pathinfo($relative_path, PATHINFO_EXTENSION));

		return in_array($extension, self::IGNORED_EXTENSIONS, true);
	}

	/**
	 * Fire the progress callback, when one is set
	 *
	 * @access private
	 * @param string $current_path The relative path just processed
	 */
	private function progress(string $current_path): void {
		if ($this->progress_callback === null) {
			return;
		}

		($this->progress_callback)($this->stats, $current_path);
	}

	/**
	 * Index one file that is already on the NAS (upload pipeline)
	 *
	 * Looks up the listing entry of the file, hashes and mime-types it (from
	 * the local copy when supplied, otherwise by fetching it from the NAS),
	 * stores the row and links it to the explicitly chosen cave. Only files
	 * left unlinked are offered to the matcher.
	 *
	 * @access public
	 * @param string $relative_path Path below the configured NAS root
	 * @param array $options source, uploaded_by, topo_cave_id, favorite
	 * @param ?string $local_path Existing local copy to hash instead of fetching
	 * @return Topo_File $file
	 */
	public function index_file(string $relative_path, array $options = [], ?string $local_path = null): Topo_File {
		$entry = $this->find_entry($relative_path);
		$existing = Topo_File::get_by_relative_path($relative_path);

		$temporary_file = null;
		if ($local_path === null) {
			$temporary_file = tempnam(sys_get_temp_dir(), 'topo-');
			if ($temporary_file === false) {
				throw new \Exception('Could not create a temporary file');
			}
			$local_path = $temporary_file;
			$guard = new Topo_Transfer_Guard(self::STALL_SECONDS, self::MAX_DOWNLOAD_SECONDS);
			$this->client->fetch_to_file($entry['path'], $local_path, $guard);
		}

		try {
			return $this->store($existing, $relative_path, $entry, $local_path, $options);
		} finally {
			if ($temporary_file !== null) {
				@unlink($temporary_file);
			}
		}
	}

	/**
	 * Find one NAS listing entry by its relative path
	 *
	 * @access private
	 * @param string $relative_path
	 * @return array $entry
	 * @throws \Exception When the file is not present on the NAS
	 */
	private function find_entry(string $relative_path): array {
		$basename = basename($relative_path);
		$folder = trim(dirname($relative_path), '.');
		$nas_folder = rtrim($this->root, '/');
		if ($folder !== '') {
			$nas_folder .= '/' . $folder;
		}

		foreach ($this->client->list_folder($nas_folder) as $entry) {
			if ($entry['is_dir'] === false && $entry['name'] === $basename) {
				return $entry;
			}
		}

		throw new \Exception('Uploaded file is not visible on the NAS: ' . $relative_path);
	}

	/**
	 * Store (create or update) one indexed file row
	 *
	 * @access private
	 * @param ?Topo_File $file The existing row, null for new
	 * @param string $relative_path
	 * @param array $entry NAS listing entry
	 * @param string $local_path Local path of the fetched file, for hash and mime
	 * @param array $options Optional source, uploaded_by, topo_cave_id, favorite
	 * @return Topo_File $file The stored row
	 */
	private function store(?Topo_File $file, string $relative_path, array $entry, string $local_path, array $options = []): Topo_File {
		$is_new = $file === null || $file->id === null;
		if ($is_new === true) {
			$file = new Topo_File();
			$file->relative_path = $relative_path;
		} elseif ($file->archived !== null) {
			// The file re-appeared at a path that was archived earlier
			// (it was moved away and is back): restore instead of skip
			$file->archived = null;
		}

		$file->filename = basename($relative_path);
		$file->mime_type = self::mime_type($local_path);
		$file->size_bytes = (int) $entry['size'];
		$file->sha256 = hash_file('sha256', $local_path);
		$file->nas_modified = $entry['modified'];

		if ($is_new === true) {
			$file->source = (string) ($options['source'] ?? 'nas');
		} elseif (isset($options['source']) === true) {
			$file->source = (string) $options['source'];
		}

		if (isset($options['uploaded_by']) === true) {
			$file->uploaded_by = $options['uploaded_by'];
		}
		if (isset($options['topo_cave_id']) === true) {
			$file->topo_cave_id = $options['topo_cave_id'];
		}
		if (array_key_exists('favorite', $options) === true) {
			$file->favorite = $options['favorite'] ? 1 : 0;
		}

		$file->save();

		if ($is_new === true) {
			$this->stats['created']++;
		} else {
			$this->stats['updated']++;
		}

		// An explicitly chosen cave always wins; match_file() itself only
		// acts when the file is still unlinked.
		$this->match_file($file, $relative_path);

		return $file;
	}

	/**
	 * Try to link an unlinked file to its cave
	 *
	 * Signals: the parent folder name first (folders are how topos
	 * folders usually organise caves), then the file name itself. Only
	 * files without a cave link participate — manual picks are never
	 * overwritten — and a cave the file was deliberately unlinked from
	 * (Topo_Link_Archive, REQ-305) is skipped like any other failed
	 * guess, so the next segment may still claim the file.
	 *
	 * @access private
	 * @param Topo_File $file
	 * @param string $relative_path
	 */
	private function match_file(Topo_File $file, string $relative_path): void {
		if ($file->topo_cave_id !== null) {
			return;
		}

		$segments = [];
		$parts = explode('/', $relative_path);

		foreach ($parts as $part) {
			$normalized = Topo_Match::normalize($part);
			if ($normalized !== '') {
				$segments[] = $normalized;
			}
		}

		// The second path segment is the library's country folder
		// ("Speleo - Topo's/Frankrijk/…"): a file in France never takes
		// a Belgian cave and vice versa. Files in a holding folder
		// ("nog te sorteren") impose no country.
		$file_country = Topo_Match::path_country($relative_path);

		// Walk the segments from the deepest (filename) upward so a
		// cave-name folder beats a generic subfolder name
		foreach (array_reverse($segments) as $segment) {
			$cave = $this->match->guess($segment);
			if ($cave === null) {
				continue;
			}

			if (Topo_Match::country_mismatch($file_country, Topo_Match::cave_country((string) $cave->country)) === true) {
				// The cave lives in another country than the file's
				// folder: not this cave, but a later segment may still
				// claim the file for a country-consistent cave
				continue;
			}

			if (\Topo_Link_Archive::is_archived((int) $file->id, (int) $cave->id) === true) {
				// The pair was archived on the cave detail page: the
				// link stays refused, the file may still match another
				// cave through the remaining segments
				continue;
			}

			$file->topo_cave_id = (int) $cave->id;
			$file->save();
			$this->stats['matched']++;
			return;
		}

		$this->stats['unmatched']++;
	}

	/**
	 * Get the relative path of an NAS path below the root
	 *
	 * @access private
	 * @param string $nas_path
	 * @return string $relative_path
	 */
	private function relative_path(string $nas_path): string {
		if ($this->root === '' || str_starts_with($nas_path, $this->root) === false) {
			return '';
		}

		$relative_path = substr($nas_path, strlen($this->root));

		return ltrim($relative_path, '/');
	}

	/**
	 * The mime type of a fetched file, browser-safe default
	 *
	 * @access private
	 * @param string $local_path
	 * @return string $mime_type
	 */
	private static function mime_type(string $local_path): string {
		$finfo = new \finfo(FILEINFO_MIME_TYPE);

		$mime_type = $finfo->file($local_path);
		if ($mime_type === false || $mime_type === '') {
			return 'application/octet-stream';
		}

		return (string) $mime_type;
	}
}
