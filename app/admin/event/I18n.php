<?php

declare(strict_types=1);

/**
 * I18n event
 *
 * Trilingual UI chrome (EN/NL/FR) loaded from po/ files through Skeleton's
 * Po storage. The active language also drives the content-language fallback.
 *
 * @author Roan Buysse <roan@buysse.io>
 */

namespace App\Admin\Event;

class I18n extends \Skeleton\Application\Web\Event\I18n {

	/**
	 * Detect the language
	 *
	 * @access public
	 * @return \Skeleton\I18n\LanguageInterface
	 */
	public function detect_language(): \Skeleton\I18n\LanguageInterface {
		$language = \Language::resolve_from_request();
		\Language::set($language);

		return $language;
	}
}
