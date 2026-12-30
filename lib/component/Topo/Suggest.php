<?php
/**
 * Topo_Suggest
 *
 * Tolerant file proposals for a single cave: the "suggested files" card
 * on the detail page. Where Topo_Match decides for the scanner and must
 * stay conservative (whole-string containment, a unique stem run, first
 * match wins, no ranking), this component proposes candidates for a
 * human: every unassigned file is scored against the cave by several
 * independent, lenient signals — tokens, segment containment, a short
 * stem run, the commune — summed into a score with a confidence tier
 * and a list of the signals that fired.
 *
 * Deliberately more tolerant than the auto importer:
 *  - word-level matching instead of whole normalized strings, so
 *    "074_haquin_desob_persuasive_1.pdf" still proposes itself for
 *    "Haquin (Trou d') [Grotte du Fond d'Hestroy]"
 *  - a stem run of 6 characters instead of 8, and no uniqueness
 *    requirement (ties simply score equal and both show)
 *  - generic speleology and document words ("grotte", "trou", "topo",
 *    "plan", extensions, ...) carry no signal and never match, so the
 *    tolerance lands on the distinguishing words
 *  - nothing is ever decided: results are ranked proposals, capped and
 *    filtered by a minimum score, and only files without a cave are
 *    pool candidates — a suggestion never steals from another cave.
 *
 * @author Roan Buysse <roan@buysse.be>
 */

use Skeleton\Database\Database;

class Topo_Suggest {

	/**
	 * The number of unassigned files scored per page view
	 *
	 * The pool is the review queue; scoring is cheap string work, but
	 * the fetch stays bounded so a huge queue never materialises on a
	 * detail page (same lesson as the queue's OOM note, REQ-303).
	 */
	private const MAX_CANDIDATES = 2000;

	/**
	 * The number of proposals the detail page shows
	 *
	 * @var int
	 */
	private const RESULT_LIMIT = 20;

	/**
	 * Below this score a file is not proposed at all
	 *
	 * @var int
	 */
	private const MINIMUM_SCORE = 12;

	/**
	 * The "very likely" tier — roughly one strong signal
	 *
	 * @var int
	 */
	private const HIGH_SCORE = 55;

	/**
	 * The "possible" tier — two real token signals or one segment
	 * containment plus a stem run
	 *
	 * @var int
	 */
	private const MEDIUM_SCORE = 20;

	/**
	 * Shortest normalized segment that may take a containment signal
	 *
	 * The importer's containment floor is five characters on the whole
	 * candidate; this floor is lower because the result is a proposal,
	 * not a link.
	 */
	private const SEGMENT_MINIMUM_LENGTH = 4;

	/**
	 * Shortest common leading run for a stem signal
	 *
	 * The importer demands eight characters and uniqueness; here six
	 * are enough to propose and ties are allowed.
	 */
	private const STEM_MINIMUM_LENGTH = 6;

	/**
	 * Normalized words that carry no identifying signal
	 *
	 * File extensions, document and scan vocabulary, and the generic
	 * speleology nouns a cave name opens with ("Grotte de X", "Trou de
	 * Y", "Gouffre Z") — the distinguishing part of such names is the
	 * proper noun, and that is what must match.
	 *
	 * @var array<string>
	 */
	private const NOISE_TOKENS = [
		// extensions and containers
		'pdf', 'jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp', 'svg', 'tif', 'tiff', 'eps',
		'doc', 'docx', 'rtf', 'odt', 'xls', 'xlsx', 'csv', 'ppt', 'pptx', 'txt', 'md',
		'zip', 'rar', 'tar', 'gz', '7z',
		// document and scan vocabulary
		'topo', 'topos', 'topoos', 'topoie', 'scan', 'scans', 'scannen', 'copie', 'copy',
		'kopie', 'dubbel', 'plan', 'plans', 'plattegrond', 'kaart', 'kaarten', 'fiche',
		'fiches', 'foto', 'fotos', 'photo', 'photos', 'img', 'image', 'afbeelding',
		'niveau', 'niveaus', 'profiel', 'versie', 'version', 'final', 'def', 'definitief',
		'nieuw', 'new', 'old', 'oud', 'test', 'tmp', 'temp', 'backup', 'map', 'folder',
		'dossier', 'lijst', 'list', 'club', 'groupe', 'speleo', 'speleologie',
		// articles that survive the length floor
		'les', 'des', 'den', 'het', 'een', 'the',
		// generic cave nouns
		'grot', 'grotte', 'grotten', 'grottes', 'grotta', 'cave', 'caves', 'caverne',
		'cavern', 'trou', 'trous', 'gouffre', 'gouffres', 'av', 'aven', 'avens',
		'siphon', 'siphons', 'puits', 'source', 'sources', 'gat', 'gaten', 'hole', 'holes',
		// generic system words: every "Réseau de X" shares them, so they
		// carry no cave signal ("Réseau de la Combe du Bryon" is not a
		// proposal for "Réseau de Frênes")
		'reseau', 'reseaus', 'systeme', 'systemes', 'system',
	];

	/**
	 * Rank the unassigned files as proposals for one cave
	 *
	 * Scores every active, cave-less file (capped at MAX_CANDIDATES
	 * rows, id order) and returns the top proposals: id, filename,
	 * relative_path, size_bytes, score, confidence (high/medium/low)
	 * and the signals that fired. Files this cave has archived a link
	 * for are out of the pool (Topo_Link_Archive, REQ-305). Highest
	 * score first, filename alphabetical on a tie.
	 *
	 * @access public
	 * @param Topo_Cave $cave The cave to propose files for
	 * @param int $limit How many proposals to return
	 * @return array $suggestions
	 */
	public static function suggest_for(Topo_Cave $cave, int $limit = self::RESULT_LIMIT): array {
		$database = Database::get();
		$excluded_ids = \Topo_Link_Archive::get_archived_file_ids((int) $cave->id);

		$sql = 'SELECT id, filename, relative_path, size_bytes FROM topo_file
			WHERE archived IS NULL
			AND topo_cave_id IS NULL';
		$params = [];

		if (count($excluded_ids) > 0) {
			$sql .= '
			AND id NOT IN (' . implode(',', array_fill(0, count($excluded_ids), '?')) . ')';
			$params = $excluded_ids;
		}

		$sql .= '
			ORDER BY id
			LIMIT ' . self::MAX_CANDIDATES;

		$rows = $database->get_all($sql, $params);

		$suggestions = [];
		foreach ($rows as $row) {
			// A proposal never crosses countries: a file under the
			// Frankrijk folder is never suggested for a Belgian cave
			// and vice versa (REQ-301 country gate)
			if (
				Topo_Match::country_mismatch(
					Topo_Match::path_country((string) $row['relative_path']),
					Topo_Match::cave_country((string) $cave->country)
				) === true
			) {
				continue;
			}

			$suggestion = self::score(
				(string) $cave->name,
				(string) $cave->location,
				(string) $row['filename'],
				(string) $row['relative_path']
			);

			if ($suggestion === null) {
				continue;
			}

			$suggestion['id'] = (int) $row['id'];
			$suggestion['filename'] = (string) $row['filename'];
			$suggestion['relative_path'] = (string) $row['relative_path'];
			$suggestion['size_bytes'] = (int) $row['size_bytes'];
			$suggestions[] = $suggestion;
		}

		usort($suggestions, function ($left, $right) {
			$comparison = $right['score'] <=> $left['score'];
			if ($comparison !== 0) {
				return $comparison;
			}

			return strcasecmp($left['filename'], $right['filename']);
		});

		return array_slice($suggestions, 0, $limit);
	}

	/**
	 * Score one file against one cave
	 *
	 * Pure string work, no database: every lenient signal adds to the
	 * score and names itself in the returned signals list. Returns null
	 * when nothing reaches MINIMUM_SCORE, so unrelated files stay out
	 * of the card.
	 *
	 * @access public
	 * @param string $cave_name
	 * @param string $cave_location The cave's commune, may be empty
	 * @param string $filename
	 * @param string $relative_path The file's path below the NAS root
	 * @return ?array $suggestion score, confidence and signals, null below the floor
	 */
	public static function score(string $cave_name, string $cave_location, string $filename, string $relative_path): ?array {
		$cave_normalized = Topo_Match::normalize($cave_name);
		if ($cave_normalized === '') {
			return null;
		}

		$segments = array_values(array_filter(explode('/', str_replace('\\', '/', $relative_path))));
		$folder_segments = $segments;
		array_pop($folder_segments);

		$filename = trim($filename);
		if ($filename === '' && count($segments) > 0) {
			$filename = (string) end($segments);
		}

		$folder_norms = [];
		foreach ($folder_segments as $segment) {
			$folder_norms[] = Topo_Match::normalize((string) $segment);
		}

		$file_norm = Topo_Match::normalize($filename);

		$folder_tokens = [];
		foreach ($folder_segments as $segment) {
			foreach (self::tokens((string) $segment) as $token) {
				$folder_tokens[$token] = true;
			}
		}
		$folder_tokens = array_keys($folder_tokens);
		$file_tokens = self::tokens($filename);
		$cave_tokens = self::tokens($cave_name);

		$score = 0;
		$signals = [];

		// Whole cave name somewhere in the path: the importer's top
		// rule, here one signal among many
		if (strlen($cave_normalized) >= self::SEGMENT_MINIMUM_LENGTH
			&& str_contains(Topo_Match::normalize($relative_path), $cave_normalized) === true) {
			$score += 55;
			$signals[] = 'cave name';
		}

		// A whole folder (or the filename) reads as a run inside the
		// cave name — the importer only knows the other direction
		foreach ($folder_norms as $folder_normalized) {
			if (strlen($folder_normalized) < self::SEGMENT_MINIMUM_LENGTH) {
				continue;
			}

			if (str_contains($cave_normalized, $folder_normalized) === true) {
				$score += 25;
				$signals[] = 'folder name';
				break;
			}
		}

		if (strlen($file_norm) >= self::SEGMENT_MINIMUM_LENGTH
			&& str_contains($cave_normalized, $file_norm) === true) {
			$score += 18;
			$signals[] = 'filename';
		}

		// Word-level signals: an exact token of the cave name in the
		// folder chain or the filename, and a weaker containment of
		// tokens that differ by a prefix, suffix or plural
		$folder_matches = array_values(array_intersect($folder_tokens, $cave_tokens));
		if (count($folder_matches) > 0) {
			$score += min(36, 18 * count($folder_matches));
			$signals[] = 'folder words';
		}

		$file_matches = array_values(array_intersect($file_tokens, $cave_tokens));
		if (count($file_matches) > 0) {
			$score += min(45, 15 * count($file_matches));
			$signals[] = 'filename words';
		}

		$partial_folder = self::count_partial_matches($folder_tokens, $cave_tokens, $folder_matches);
		if ($partial_folder > 0) {
			$score += min(15, 5 * $partial_folder);
			$signals[] = 'similar folder names';
		}

		$partial_file = self::count_partial_matches($file_tokens, $cave_tokens, $file_matches);
		if ($partial_file > 0) {
			$score += min(12, 4 * $partial_file);
			$signals[] = 'similar filenames';
		}

		// The commune appearing in the path strengthens a candidate but
		// never carries one on its own (many caves share a town)
		$location_tokens = self::tokens($cave_location, 4);
		if (count($location_tokens) > 0) {
			$location_matches = array_intersect(
				array_unique(array_merge($folder_tokens, $file_tokens)),
				$location_tokens
			);
			if (count($location_matches) > 0) {
				$score += 8;
				$signals[] = 'commune';
			}
		}

		// Short stem run against any segment: the importer demands eight
		// characters and uniqueness; a proposal needs neither
		foreach (array_merge($folder_norms, [ $file_norm ]) as $segment_normalized) {
			if (strlen($cave_normalized) < self::STEM_MINIMUM_LENGTH
				|| strlen($segment_normalized) < self::STEM_MINIMUM_LENGTH) {
				continue;
			}

			if (Topo_Match::common_prefix_length($cave_normalized, $segment_normalized) >= self::STEM_MINIMUM_LENGTH) {
				$score += 15;
				$signals[] = 'name stem';
				break;
			}
		}

		if ($score < self::MINIMUM_SCORE) {
			return null;
		}

		if ($score >= self::HIGH_SCORE) {
			$confidence = 'high';
		} elseif ($score >= self::MEDIUM_SCORE) {
			$confidence = 'medium';
		} else {
			$confidence = 'low';
		}

		return [
			'score' => $score,
			'confidence' => $confidence,
			'signals' => array_values(array_unique($signals)),
		];
	}

	/**
	 * The tokens of a value that may carry an identifying signal
	 *
	 * Split on anything that is not a letter or a number, normalized
	 * per token like the matcher does; pure numbers, too-short tokens
	 * and the generic words of NOISE_TOKENS never match.
	 *
	 * @access private
	 * @param string $value A folder segment, filename or cave name
	 * @param int $minimum_length The shortest token that may count
	 * @return array<string> $tokens
	 */
	private static function tokens(string $value, int $minimum_length = 3): array {
		$parts = preg_split('/[^\p{L}\p{N}]+/u', $value);
		if ($parts === false) {
			return [];
		}

		$tokens = [];
		foreach ($parts as $part) {
			$token = Topo_Match::normalize($part);
			if (strlen($token) < $minimum_length) {
				continue;
			}

			if (ctype_digit($token) === true) {
				continue;
			}

			if (in_array($token, self::NOISE_TOKENS, true) === true) {
				continue;
			}

			$tokens[$token] = true;
		}

		return array_keys($tokens);
	}

	/**
	 * Count tokens that match a cave token by containment, not equality
	 *
	 * The containment partner must itself be at least four normalized
	 * characters long, so the tolerance stops before letter pairs.
	 * Already-exact tokens are excluded — the stronger signal counted.
	 *
	 * @access private
	 * @param array<string> $tokens File or folder tokens
	 * @param array<string> $cave_tokens The cave's tokens
	 * @param array<string> $exact Tokens that already matched exactly
	 * @return int $count
	 */
	private static function count_partial_matches(array $tokens, array $cave_tokens, array $exact): int {
		$count = 0;
		foreach ($tokens as $token) {
			if (in_array($token, $exact, true) === true) {
				continue;
			}

			foreach ($cave_tokens as $cave_token) {
				if (strlen($cave_token) < 4 || strlen($token) < 4) {
					continue;
				}

				if (str_contains($token, $cave_token) === true || str_contains($cave_token, $token) === true) {
					$count++;
					break;
				}
			}
		}

		return $count;
	}
}
