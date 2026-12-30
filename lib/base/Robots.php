<?php
/**
 * Robots
 *
 * Keeps this tool off the web: every response carries an X-Robots-Tag
 * header telling search engines and AI crawlers not to index, follow,
 * archive, snippet, translate or train on anything served here.
 *
 * The .htaccess mirrors the same header for responses Apache itself
 * produces and serves robots.txt and .well-known/ai.{txt,json} from
 * disk; this class is the server-agnostic layer, so the guard also
 * holds when mod_headers is not loaded.
 *
 * @author Roan Buysse <roan@buysse.be>
 */
class Robots {
	/**
	 * Directives every crawler is asked to respect
	 *
	 * @var string $directives
	 */
	protected static $directives = 'noindex, nofollow, noarchive, nosnippet, noimageindex, notranslate, noai, noimageai';

	/**
	 * Send the X-Robots-Tag header for this request
	 *
	 * Called from Bootstrap::boot() before any output or redirect, so
	 * the header is present on pages, JSON actions, streamed files,
	 * redirects and error pages alike. Does nothing on the CLI (the
	 * util/bin scripts share the bootstrap) or when headers have
	 * already been sent.
	 *
	 * @access public
	 * @return void
	 */
	public static function deny(): void {
		if (PHP_SAPI === 'cli') {
			return;
		}

		if (headers_sent()) {
			return;
		}

		header('X-Robots-Tag: ' . self::$directives);
	}
}
