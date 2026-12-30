<?php
/**
 * Identity_Translator_Storage
 *
 * Legacy English-only storage backend, no longer used by the applications:
 * UI translations are now loaded from po/ through Skeleton's Po storage
 * configured in Bootstrap::boot(). Kept for isolated scripts/backwards
 * compatibility; the base language returns the source string untouched.
 *
 * @author Roan Buysse <roan@buysse.io>
 */

class Identity_Translator_Storage extends \Skeleton\I18n\Translator\Storage {

	/**
	 * Load translations (none)
	 *
	 * @access public
	 * @return ?array
	 */
	public function load_translations(): ?array {
		return [];
	}

	/**
	 * Save translations (nothing to persist)
	 *
	 * @access public
	 */
	public function save_translations(): void {
	}

	/**
	 * Last modified (cache disabled)
	 *
	 * @access public
	 * @return ?\Datetime
	 */
	public function get_last_modified(): ?\Datetime {
		return null;
	}
}
