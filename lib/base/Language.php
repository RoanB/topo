<?php
/**
 * Language
 *
 * In-memory language registry for the trilingual interface (English, Dutch,
 * French). UI translations live in the po/ directory and are loaded through
 * Skeleton's Po storage; no language table is needed.
 *
 * @author Roan Buysse <roan@buysse.io>
 */

class Language extends \Skeleton\I18n\Language {

	/**
	 * Supported languages keyed by short name
	 *
	 * @var array<string, array{id: int, name: string, name_short: string}> $definitions
	 */
	private const DEFINITIONS = [
		'en' => [ 'id' => 1, 'name' => 'English', 'name_short' => 'en' ],
		'nl' => [ 'id' => 2, 'name' => 'Nederlands', 'name_short' => 'nl' ],
		'fr' => [ 'id' => 3, 'name' => 'Français', 'name_short' => 'fr' ],
	];

	/**
	 * Language instances keyed by short name
	 *
	 * @var array<string, Language> $instances
	 */
	private static array $instances = [];

	/**
	 * Current language
	 *
	 * @var ?Language $current
	 */
	private static ?Language $current = null;

	/**
	 * Constructor
	 *
	 * @access public
	 * @param string $name_short
	 */
	public function __construct(string $name_short = 'en') {
		if (isset(self::DEFINITIONS[$name_short]) === false) {
			$name_short = 'en';
		}

		$definition = self::DEFINITIONS[$name_short];
		$this->id = $definition['id'];
		$this->details = $definition;
	}

	/**
	 * Whether the language is translatable
	 *
	 * @access public
	 * @return bool
	 */
	public function is_translatable(): bool {
		return $this->name_short !== 'en';
	}

	/**
	 * Whether the language is the base language
	 *
	 * @access public
	 * @return bool
	 */
	public function is_base(): bool {
		return $this->name_short === 'en';
	}

	/**
	 * Get the language by short name
	 *
	 * @access public
	 * @param string $name_short
	 * @return Language
	 */
	public static function get_by_name_short($name_short) {
		$name_short = (string) $name_short;
		if (isset(self::DEFINITIONS[$name_short]) === false) {
			throw new \Exception('Language not supported');
		}

		return self::instance($name_short);
	}

	/**
	 * Get all languages
	 *
	 * @access public
	 * @param ?string $sort
	 * @param ?string $direction
	 * @return array<Language>
	 */
	public static function get_all($sort = null, $direction = null) {
		$languages = [];
		foreach (array_keys(self::DEFINITIONS) as $name_short) {
			$languages[] = self::instance($name_short);
		}

		return $languages;
	}

	/**
	 * Get the current language
	 *
	 * @access public
	 * @return Language
	 */
	public static function get() {
		if (self::$current === null) {
			self::$current = self::instance('en');
		}

		return self::$current;
	}

	/**
	 * Set the current language
	 *
	 * @access public
	 * @param \Skeleton\I18n\Language $language
	 */
	public static function set(\Skeleton\I18n\Language $language) {
		if ($language instanceof self) {
			self::$current = $language;
		}
	}

	/**
	 * Resolve the active language from the request and session
	 *
	 * The shared footer language links use ?language=; the selection is kept
	 * in the session and drives both UI chrome and content-language fallback.
	 *
	 * @access public
	 * @return Language
	 */
	public static function resolve_from_request(): self {
		$code = null;

		if (isset($_GET['language']) === true && is_string($_GET['language']) === true) {
			$requested = (string) $_GET['language'];
			if (isset(self::DEFINITIONS[$requested]) === true) {
				$code = $requested;
			}
		}

		if ($code === null && isset($_SESSION['language']) === true && $_SESSION['language'] instanceof self) {
			$code = $_SESSION['language']->name_short;
		}

		if ($code === null && isset($_SESSION['content_language']) === true) {
			$stored = (string) $_SESSION['content_language'];
			if (isset(self::DEFINITIONS[$stored]) === true) {
				$code = $stored;
			}
		}

		if ($code === null) {
			$code = 'en';
		}

		return self::instance($code);
	}

	/**
	 * Translate a string with the current application's translator
	 *
	 * @access public
	 * @param string $source
	 * @return string
	 */
	public static function translate(string $source): string {
		try {
			$application = \Skeleton\Core\Application::get();
			$translation = \Skeleton\I18n\Translation::get(self::get(), $application->name);
			return $translation->translate($source);
		} catch (\Throwable $e) {
			// Translation is unavailable outside an application request (CLI, tests).
			return $source;
		}
	}

	/**
	 * Get a cached language instance
	 *
	 * @access private
	 * @param string $name_short
	 * @return Language
	 */
	private static function instance(string $name_short): self {
		if (isset(self::$instances[$name_short]) === false) {
			self::$instances[$name_short] = new self($name_short);
		}

		return self::$instances[$name_short];
	}
}
