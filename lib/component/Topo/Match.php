<?php
/**
 * Topo_Match
 *
 * Matches a NAS file (its filename and the folders it sits in) to a
 * cave of the catalogue. Loads every active cave once per instance and
 * compares names after the same normalization the finance categorizer
 * applies: lowercase, accents stripped, non-alphanumerics removed, so
 * "Grotte des Émotions", "Emotions" and "grotte-des-emotions" compare
 * equal where it matters.
 *
 * Match order (first success wins):
 *  - exact normalized equality between candidate and cave name
 *  - cave name contained in the candidate (folder name or filename)
 *  - candidate contained in the cave name
 *  - a shared stem: the candidate is (or contains) the leading run of
 *    a longer cave name. Grottocenter titles compound a head and an
 *    alias — "Haquin (Trou d') [Grotte du Fond d'Hestroy]" — while a
 *    filename often carries only the head ("Haquin (Trou d') -
 *    fiche.pdf"). A common leading run of at least 8 normalized
 *    characters wins, but only when unique: two caves tying over the
 *    same run leave the file unassigned. A run only counts when at
 *    least one meaningful word of the candidate appears in the cave
 *    name: "Grotte de Captiot" and "Grotte de Chaleux" share nothing
 *    but "grotte de", "Réseau de la Combe du Bryon" and "Réseau de
 *    Frênes" share "reseau de" — a generic head is not a name.
 *
 * A location (city) prefix in the candidate strengthens containment
 * matches but never overrides the exact order above. The scanner only
 * consults the matcher for files whose cave link is still NULL — manual
 * assignments are never overridden by a re-scan.
 *
 * @author Roan Buysse <roan@buysse.be>
 */

use Skeleton\Database\Database;

class Topo_Match {

	/**
	 * The minimum length of a shared leading run for a stem match
	 *
	 * @var int
	 */
	private const STEM_MINIMUM_LENGTH = 8;

	/**
	 * The stem-match minimum also bound the candidate cave names
	 *
	 * A cave whose whole normalized name is shorter can never reach
	 * the run length, so it is kept out of the stem buckets.
	 */
	private const STEM_CANDIDATE_MINIMUM = self::STEM_MINIMUM_LENGTH;

	/**
	 * Placeholder names that never take files automatically
	 *
	 * Grottocenter exports one catalogue row per commune with a bare
	 * placeholder name when nothing else is known about the entrance:
	 * "(Résurgence)" @ Onhaye, @ Godinne, @ … — dozens of caves whose
	 * only identity is the word, differing solely by location. No
	 * filename can distinguish them, so they never match by name
	 * (exact, containment or stem); they stay available in the review
	 * queue's manual picker. The word list also stops "hostage" links
	 * like the Ardèche/Gard/Lozère files that all ended up on one
	 * commune's "(Résurgence)".
	 *
	 * @var array<string>
	 */
	private const PLACEHOLDER_NAMES = [
		'resurgence', 'grotte', 'caverne', 'perte', 'gouffre', 'trou', 'grot',
		'scialet', 'aven', 'abysse', 'abime', 'submergence', 'siphon',
		'galerie', 'entree', 'grotteentree',
	];

	/**
	 * Words on their own carry no name signal
	 *
	 * Function words (articles, prepositions), bare speleology
	 * generics and the vocabulary of a document ("plan", "fiche",
	 * "scan", "coupe"). A candidate built only from these — a filename
	 * or folder called "La Résurgence de la" or plain "Grotte" — is a
	 * placeholder phrase: linking it through the containment rules
	 * would bind every such file to whichever multi-alias cave happens
	 * to contain the word anywhere in its name. Such candidates stay
	 * unassigned.
	 *
	 * The same list anchors the stem rule: a shared head made only of
	 * these words ("grotte de", "reseau de") is not evidence for a
	 * cave, so the run must be carried by a word that is not here.
	 *
	 * @var array<string>
	 */
	private const NOISE_WORDS = [
		// articles and prepositions
		'la', 'le', 'de', 'du', 'des', 'aux', 'au', 'et', 'sur', 'd', 'l',
		'les', 'en', 'a', 'van', 'het', 'den', 'der', 'the', 'of', 'and',
		// generic cave nouns
		'resurgence', 'grotte', 'caverne', 'perte', 'gouffre', 'trou', 'grot',
		'scialet', 'aven', 'abysse', 'abime', 'submergence', 'siphon',
		'galerie', 'entree', 'source', 'sources', 'puits', 'gat', 'gaten',
		// generic system words: a "Réseau de X" compound names its X,
		// not the network type every such cave shares
		'reseau', 'systeme', 'system',
		// document vocabulary: what the file is, never which cave
		'topo', 'topos', 'scan', 'scans', 'plan', 'plans', 'coupe', 'coupes',
		'fiche', 'fiches', 'foto', 'fotos', 'photo', 'photos', 'vue',
		'document', 'documents', 'bibliographie', 'biblio', 'geologie',
		'historique', 'hydrogeologie', 'materiel', 'equipement',
		'description', 'partie', 'deel', 'part', 'copie', 'copy',
		'nieuw', 'new', 'old', 'oud',
		'pdf', 'jpg', 'jpeg', 'png', 'gif', 'doc', 'txt',
	];

	/**
	 * The folder segments that carry a country, with their ISO code
	 *
	 * The library's second path segment ("Speleo - Topo's/{Seg}/…") is
	 * a country in its folder spelling. Files in a country folder must
	 * never link to a cave of another country; the catalogue's caves
	 * carry "XX - Name" country strings. An incomplete map silently
	 * disables the gate for that country — Swiss files then matched
	 * Belgian caves by name — so the list spells every country a
	 * Belgian caver's library plausibly holds, in each language the
	 * folders appear in. Holding folders ("nog te sorteren",
	 * "speleomateriaal") deliberately carry no country.
	 *
	 * @var array<string, string>
	 */
	private const COUNTRY_FOLDERS = [
		'belgie' => 'BE', 'belgique' => 'BE', 'belgium' => 'BE',
		'frankrijk' => 'FR', 'france' => 'FR',
		'uk' => 'GB', 'england' => 'GB', 'grootbrittannie' => 'GB', 'britain' => 'GB',
		'ierland' => 'IE', 'ireland' => 'IE',
		'duitsland' => 'DE', 'germany' => 'DE', 'allemagne' => 'DE',
		'italie' => 'IT', 'italy' => 'IT',
		'spanje' => 'ES', 'spain' => 'ES',
		'portugal' => 'PT',
		'zwitserland' => 'CH', 'suisse' => 'CH', 'switzerland' => 'CH', 'schweiz' => 'CH',
		'oostenrijk' => 'AT', 'austria' => 'AT', 'osterreich' => 'AT',
		'slovenie' => 'SI', 'slovenia' => 'SI',
		'kroatie' => 'HR', 'croatia' => 'HR',
		'polen' => 'PL', 'poland' => 'PL',
		'tsjechie' => 'CZ', 'czech' => 'CZ', 'tschechien' => 'CZ',
		'slowakije' => 'SK', 'slovakia' => 'SK',
		'hongarije' => 'HU', 'hungary' => 'HU',
		'roemenie' => 'RO', 'romania' => 'RO',
		'bulgarije' => 'BG', 'bulgaria' => 'BG',
		'griekenland' => 'GR', 'greece' => 'GR',
		'zweden' => 'SE', 'sweden' => 'SE',
		'noorwegen' => 'NO', 'norway' => 'NO',
		'denemarken' => 'DK', 'denmark' => 'DK',
		'finland' => 'FI',
		'turkije' => 'TR', 'turkey' => 'TR',
		'marokko' => 'MA', 'morocco' => 'MA',
		'algerije' => 'DZ', 'algeria' => 'DZ',
		'tunesie' => 'TN', 'tunisia' => 'TN',
		'libanon' => 'LB', 'lebanon' => 'LB',
		'israel' => 'IL',
		'rusland' => 'RU', 'russia' => 'RU',
		'georgie' => 'GE', 'georgia' => 'GE',
		'verenigdestaten' => 'US', 'usa' => 'US', 'unitedstates' => 'US',
		'canada' => 'CA',
		'mexico' => 'MX',
		'brazilie' => 'BR', 'brazil' => 'BR',
		'argentinie' => 'AR', 'argentina' => 'AR',
		'chili' => 'CL', 'chile' => 'CL',
		'peru' => 'PE',
		'china' => 'CN',
		'japan' => 'JP',
		'indonesie' => 'ID', 'indonesia' => 'ID',
		'india' => 'IN',
		'australie' => 'AU', 'australia' => 'AU',
		'nieuwzeeland' => 'NZ', 'newzealand' => 'NZ',
		'zuidafrika' => 'ZA', 'southafrica' => 'ZA',
	];

	/**
	 * Canonical NAS folder spelling for every known ISO country code
	 *
	 * @var array<string, string>
	 */
	private const COUNTRY_FOLDER_SPELLING = [
		'BE' => 'Belgie', 'FR' => 'Frankrijk', 'GB' => 'UK', 'IE' => 'Ierland',
		'DE' => 'Duitsland', 'IT' => 'Italie', 'ES' => 'Spanje', 'PT' => 'Portugal',
		'CH' => 'Zwitserland', 'AT' => 'Oostenrijk', 'SI' => 'Slovenie', 'HR' => 'Kroatie',
		'PL' => 'Polen', 'CZ' => 'Tsjechie', 'SK' => 'Slowakije', 'HU' => 'Hongarije',
		'RO' => 'Roemenie', 'BG' => 'Bulgarije', 'GR' => 'Griekenland', 'SE' => 'Zweden',
		'NO' => 'Noorwegen', 'DK' => 'Denemarken', 'FI' => 'Finland', 'TR' => 'Turkije',
		'MA' => 'Marokko', 'DZ' => 'Algerije', 'TN' => 'Tunesie', 'LB' => 'Libanon',
		'IL' => 'Israel', 'RU' => 'Rusland', 'GE' => 'Georgie', 'US' => 'Verenigde Staten',
		'CA' => 'Canada', 'MX' => 'Mexico', 'BR' => 'Brazilie', 'AR' => 'Argentinie',
		'CL' => 'Chili', 'PE' => 'Peru', 'CN' => 'China', 'JP' => 'Japan',
		'ID' => 'Indonesie', 'IN' => 'India', 'AU' => 'Australie', 'NZ' => 'Nieuw-Zeeland',
		'ZA' => 'Zuid-Afrika',
	];

	/**
	 * The canonical NAS folder spelling for a cave country value
	 *
	 * Accepts both the catalogue format ("BE - België") and a folder name or
	 * ISO code, and answers the fallback for unknown or empty values.
	 *
	 * @access public
	 * @param string $country
	 * @param string $fallback
	 * @return string $folder
	 */
	public static function country_folder(string $country, string $fallback = 'nog te sorteren'): string {
		$iso = self::cave_country($country);
		if ($iso === null) {
			$iso = self::folder_country($country);
		}

		if ($iso === null) {
			return $fallback;
		}

		return self::COUNTRY_FOLDER_SPELLING[$iso] ?? $fallback;
	}

	/**
	 * The ISO country code of a library folder segment
	 *
	 * Answers null for holding folders ("nog te sorteren") — files
	 * there carry no country signal and are not excluded from anything.
	 *
	 * @access public
	 * @param string $folder Raw folder segment
	 * @return ?string $country_iso
	 */
	public static function folder_country(string $folder): ?string {
		return self::COUNTRY_FOLDERS[self::normalize($folder)] ?? null;
	}

	/**
	 * The ISO country code of a cave's country string
	 *
	 * The catalogue keeps "BE - België" style values; the prefix before
	 * the dash is the code. Answers null when there is none.
	 *
	 * @access public
	 * @param string $country Raw cave country value
	 * @return ?string $country_iso
	 */
	public static function cave_country(string $country): ?string {
		$country = trim($country);
		if ($country === '') {
			return null;
		}

		$code = strtoupper(trim(explode('-', $country, 2)[0]));

		return preg_match('/^[A-Z]{2}$/', $code) === 1 ? $code : null;
	}

	/**
	 * The ISO country code carried by a file's relative path
	 *
	 * Reads the second path segment (the folder below the library
	 * root): "Speleo - Topo's/Frankrijk/…" is FR. Unknown for holding
	 * folders or shallower paths.
	 *
	 * @access public
	 * @param string $relative_path
	 * @return ?string $country_iso
	 */
	public static function path_country(string $relative_path): ?string {
		$parts = explode('/', $relative_path);

		return self::folder_country($parts[1] ?? '');
	}

	/**
	 * Does the file's folder country conflict with the cave's country
	 *
	 * Only a pair where both sides are known and different conflicts;
	 * an unknown folder ("nog te sorteren") or an unknown cave country
	 * imposes nothing.
	 *
	 * @access public
	 * @param ?string $file_country Country of the file's folder
	 * @param ?string $cave_country Country of the cave
	 * @return bool $conflict
	 */
	public static function country_mismatch(?string $file_country, ?string $cave_country): bool {
		if ($file_country === null || $cave_country === null) {
			return false;
		}

		return $file_country !== $cave_country;
	}

	/**
	 * The active caves, keyed by normalized name
	 *
	 * @var array $by_name
	 */
	private array $by_name = [];

	/**
	 * Every active cave, keyed by id
	 *
	 * @var array $by_id
	 */
	private array $by_id = [];

	/**
	 * The normalized cave names, keyed by id (stem candidates only)
	 *
	 * @var array $stem_names
	 */
	private array $stem_names = [];

	/**
	 * Stem candidates grouped by the first four normalized characters
	 *
	 * The stem rule only scores caves that could reach the run
	 * minimum, and those all share their first characters with the
	 * candidate — a four-character bucket keeps the per-call loop to a
	 * handful of caves instead of the whole catalogue.
	 *
	 * @var array $by_stem
	 */
	private array $by_stem = [];

	/**
	 * Build the matcher and preload the catalogue
	 *
	 * Two passes: count the normalized names first, so a name carried
	 * by more than one active cave (indistinguishable by any name
	 * rule) is never indexed — the review queue decides between those
	 * caves, not an arbitrary id order.
	 *
	 * @access public
	 */
	public function __construct() {
		$database = Database::get();
		$ids = $database->get_column('SELECT id FROM topo_cave WHERE archived IS NULL ORDER BY id');

		if (count($ids) === 0) {
			return;
		}

		$occurrences = [];
		foreach ($database->get_all('SELECT id, name FROM topo_cave WHERE archived IS NULL ORDER BY id', []) as $row) {
			$normalized = self::normalize((string) $row['name']);
			if ($normalized === '' || in_array($normalized, self::PLACEHOLDER_NAMES, true)) {
				continue;
			}

			$occurrences[$normalized] = ($occurrences[$normalized] ?? 0) + 1;
		}

		foreach (Topo_Cave::get_by_ids($ids) as $cave) {
			$this->by_id[(int) $cave->id] = $cave;
			$normalized = self::normalize((string) $cave->name);

			// Placeholder-named caves never index for automatic
			// matching; caves that share their normalized name with
			// another active cave neither (indistinguishable)
			if ($normalized === '' || in_array($normalized, self::PLACEHOLDER_NAMES, true)) {
				continue;
			}
			if (($occurrences[$normalized] ?? 0) > 1) {
				continue;
			}

			$this->by_name[$normalized] = (int) $cave->id;

			if (strlen($normalized) >= self::STEM_CANDIDATE_MINIMUM) {
				$this->stem_names[(int) $cave->id] = $normalized;
				$this->by_stem[substr($normalized, 0, 4)][] = (int) $cave->id;
			}
		}
	}

	/**
	 * Guess the cave for a candidate name
	 *
	 * A candidate is one signal for one file: its parent folder name or
	 * its filename. The strictest match (exact normalized equality)
	 * always outranks a containment match, which outranks the stem
	 * rule.
	 *
	 * @access public
	 * @param string $candidate Folder name or filename of the file
	 * @return ?Topo_Cave $cave
	 */
	public function guess(string $candidate): ?Topo_Cave {
		$normalized = self::normalize($candidate);
		if ($normalized === '') {
			return null;
		}

		// Placeholder phrasing: the candidate is only noise words
		// ("Grotte", "La Résurgence de la"). Containment would bind it
		// to whichever cave carries the word somewhere in a long alias
		// compound — no naming signal, candidate to the review queue.
		if (self::is_noise($candidate) === true) {
			return null;
		}

		// Exact: the folder or file is exactly the cave's name
		if (isset($this->by_name[$normalized]) === true) {
			return $this->by_id[$this->by_name[$normalized]];
		}

		// Cave name contained in the candidate (or the reverse): the
		// longer the contained name, the stronger the signal, so the
		// longest match in a folder chain wins ("grottedes" would
		// otherwise steal from "grottedesemotions"). Very short names
		// carry too little signal for a containment match — "my" must
		// not match a cave name containing "my" somewhere, and the
		// two-letter country folder "UK" must not be found inside
		// "…du Kaufmann…" — so both sides need five normalized
		// characters. The candidate-inside-cave direction is the one
		// that needs the floor: a candidate holding a whole cave name
		// is already as long as that name.
		$best = null;
		$best_length = 0;
		foreach ($this->by_name as $cave_normalized => $cave_id) {
			if (strlen($cave_normalized) <= $best_length || strlen($cave_normalized) < 5) {
				continue;
			}

			$contained = str_contains($normalized, $cave_normalized) === true
				|| (strlen($normalized) >= 5 && str_contains($cave_normalized, $normalized) === true);

			if ($contained === true) {
				$best = $cave_id;
				$best_length = strlen($cave_normalized);
			}
		}

		if ($best !== null) {
			return $this->by_id[$best];
		}

		// Stem: the candidate may be the leading part of a longer cave
		// name. Grottocenter titles compound a head and an alias —
		// "Haquin (Trou d') [Grotte du Fond d'Hestroy]" — while a
		// filename often carries only the head ("Haquin (Trou d') -
		// fiche.pdf"), and containment cannot bridge those. A common
		// leading run of at least 8 normalized characters wins, but
		// only when unique: two caves tying over the same run leave
		// the candidate to the review queue.
		//
		// The run must also be carried by a name, not by a generic
		// head: "Grotte de Captiot" and "Grotte de Chaleux" share
		// "grotte de", "Réseau de la Combe du Bryon" and "Réseau de
		// Frênes" share "reseau de", both exactly reaching the
		// minimum. At least one meaningful word of the candidate must
		// appear in the cave name, otherwise the files of a Jura or
		// Swiss folder end up on whichever Belgian cave shares the
		// noun.
		$tokens = self::meaningful_tokens($candidate);
		if (count($tokens) === 0) {
			return null;
		}

		$runs = [];
		foreach ($this->by_stem[substr($normalized, 0, 4)] ?? [] as $cave_id) {
			$run = self::common_prefix_length($normalized, $this->stem_names[$cave_id]);
			if ($run < self::STEM_MINIMUM_LENGTH) {
				continue;
			}

			if (self::shares_meaningful_token($tokens, $this->stem_names[$cave_id]) === false) {
				continue;
			}

			$runs[$cave_id] = $run;
		}

		if (count($runs) > 0) {
			$best_run = max($runs);
			if (count(array_keys($runs, $best_run, true)) === 1) {
				return $this->by_id[array_search($best_run, $runs, true)];
			}
		}

		return null;
	}

	/**
	 * The length of the common leading run of two normalized strings
	 *
	 * Also used by Topo_Suggest, which scores a stem run the matcher
	 * would reject (shorter than the importer's minimum, or tied).
	 *
	 * @access public
	 * @param string $left
	 * @param string $right
	 * @return int $length
	 */
	public static function common_prefix_length(string $left, string $right): int {
		$run = 0;
		$max = min(strlen($left), strlen($right));

		while ($run < $max && $left[$run] === $right[$run]) {
			$run++;
		}

		return $run;
	}

	/**
	 * The meaningful words of a candidate name
	 *
	 * Tokenized like is_noise(): per-token normalization, then drops
	 * function words, generic cave nouns, document vocabulary, bare
	 * numbers and one- and two-letter fragments. What is left is the
	 * name a candidate carries — "frenes", "combe", "chawresse".
	 *
	 * @access private
	 * @param string $candidate
	 * @return array<string> $tokens
	 */
	private static function meaningful_tokens(string $candidate): array {
		$tokens = [];

		foreach (preg_split('/[\s\-_]+/u', mb_strtolower($candidate, 'UTF-8')) as $token) {
			$token = self::normalize($token);
			if (strlen($token) < 3 || ctype_digit($token) === true) {
				continue;
			}

			if (in_array($token, self::NOISE_WORDS, true) === true) {
				continue;
			}

			$tokens[] = $token;
		}

		return array_values(array_unique($tokens));
	}

	/**
	 * Does one of the candidate's words appear in the cave name
	 *
	 * The anchor of the stem rule: the shared leading run only means
	 * something when the candidate carries a word the cave name also
	 * carries.
	 *
	 * @access private
	 * @param array<string> $tokens Meaningful candidate words
	 * @param string $cave_normalized Normalized cave name
	 * @return bool $shared
	 */
	private static function shares_meaningful_token(array $tokens, string $cave_normalized): bool {
		foreach ($tokens as $token) {
			if (str_contains($cave_normalized, $token) === true) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Is a candidate made of noise words only
	 *
	 * Tokenizes the raw candidate (per-token normalized, so "(Trou"
	 * is "trou") and answers true when every token, or none at all,
	 * carries a naming signal.
	 *
	 * @access private
	 * @param string $candidate
	 * @return bool $noise
	 */
	private static function is_noise(string $candidate): bool {
		$tokens = [];

		foreach (preg_split('/[\s\-_]+/u', mb_strtolower($candidate, 'UTF-8')) as $token) {
			$token = self::normalize($token);
			if ($token !== '') {
				$tokens[] = $token;
			}
		}

		// An all-digit tokenized name (folder "07") is not a name
		if (count($tokens) === 0) {
			return true;
		}

		foreach ($tokens as $token) {
			if (ctype_digit($token) === true) {
				continue;
			}

			if (in_array($token, self::NOISE_WORDS, true) === false) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Normalize a name or path segment for comparison
	 *
	 * Lowercase, accents stripped, every non-alphanumeric character
	 * removed — identical to the finance categorizer's normalization.
	 *
	 * @access public
	 * @param string $value
	 * @return string $normalized
	 */
	public static function normalize(string $value): string {
		$value = mb_strtolower($value, 'UTF-8');
		$map = [
			'à' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a', 'å' => 'a', 'æ' => 'ae',
			'ç' => 'c',
			'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
			'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
			'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o', 'ø' => 'o', 'œ' => 'oe',
			'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
			'ý' => 'y', 'ÿ' => 'y',
			'ñ' => 'n',
		];

		$value = strtr($value, $map);

		return preg_replace('/[^a-z0-9]/', '', $value) ?? '';
	}
}
