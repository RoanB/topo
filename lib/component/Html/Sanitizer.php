<?php
/**
 * Html_Sanitizer
 *
 * Cleans the HTML the cave description WYSIWYG editor produces. The
 * description is stored as HTML and rendered raw (|raw) on the detail and
 * the public share page, so everything that comes in through the form is
 * reduced to a small allowlist of formatting tags first: every other
 * element is removed (its children kept), every attribute is dropped
 * except a validated href on a link, and script/style blocks and comments
 * go away completely.
 *
 * Legacy descriptions written before the editor existed are plain text;
 * plain_to_html() lifts such a text into <p>…<br>…</p> paragraphs so the
 * editor and the raw rendering both show the same line breaks.
 *
 * @author Roan Buysse <roan@buysse.be>
 */

class Html_Sanitizer {
	/**
	 * The tags that survive a sanitize pass
	 *
	 * @var array $allowed_tags
	 */
	private static array $allowed_tags = [
		'p', 'br', 'strong', 'em', 'b', 'i', 'u', 's', 'small', 'sub', 'sup',
		'ul', 'ol', 'li', 'h2', 'h3', 'h4', 'blockquote', 'a', 'code', 'pre',
	];

	/**
	 * Sanitize an HTML fragment
	 *
	 * Returns the cleaned inner HTML of the fragment, trimmed.
	 *
	 * @access public
	 * @param string $html The raw editor content
	 * @return string $html The allowlisted HTML
	 */
	public static function sanitize(string $html): string {
		$html = trim($html);
		if ($html === '') {
			return '';
		}

		$document = self::load_fragment($html);

		$body = $document->getElementsByTagName('body')->item(0);
		if ($body === null) {
			return '';
		}

		// Walk a static snapshot of every element: the walker below both
		// removes nodes and moves grandchildren up, so a live childNodes
		// iteration would skip entries
		$nodes = [];
		foreach ($body->getElementsByTagName('*') as $element) {
			$nodes[] = $element;
		}

		foreach ($nodes as $element) {
			/** @var \DOMElement $element */
			$tag = strtolower($element->tagName);

			if (in_array($tag, [ 'script', 'style' ], true)) {
				$element->parentNode?->removeChild($element);
				continue;
			}

			if (in_array($tag, self::$allowed_tags, true) === false) {
				// Unknown tag: unwrap it, keeping its content
				while ($element->firstChild !== null) {
					$element->parentNode?->insertBefore($element->firstChild, $element);
				}
				$element->parentNode?->removeChild($element);
				continue;
			}

			// The only attribute any allowed tag keeps is a sane href on a
			// link; everything else (style, onclick, class, …) goes
			$href = $tag === 'a' ? trim((string) $element->getAttribute('href')) : '';

			$attributes = [];
			foreach ($element->attributes as $attribute) {
				$attributes[] = $attribute->name;
			}

			foreach ($attributes as $name) {
				$element->removeAttribute($name);
			}

			if ($tag === 'a' && self::is_safe_url($href) === true) {
				$element->setAttribute('href', $href);
				$element->setAttribute('rel', 'noopener');
			}
		}

		// Comment nodes are not elements, so the walk above missed them
		$xpath = new \DOMXPath($document);
		foreach ($xpath->query('//comment()') as $comment) {
			$comment->parentNode?->removeChild($comment);
		}

		$html = '';
		foreach ($body->childNodes as $child) {
			$html .= $document->saveHTML($child);
		}

		return trim($html);
	}

	/**
	 * Lift a plain-text description into paragraph HTML
	 *
	 * Descriptions written before the WYSIWYG editor are stored as raw
	 * text and were rendered with nl2br. This converts the same text to
	 * the equivalent HTML (<p>…</p> with <br> line breaks) so the editor
	 * starts with the exact same picture. A text that already contains
	 * markup is passed through the sanitizer untouched.
	 *
	 * @access public
	 * @param string $text The stored description
	 * @return string $html The editor-ready HTML
	 */
	public static function plain_to_html(string $text): string {
		if (preg_match('/<[a-z][^>]*>/i', $text) === 1) {
			return self::sanitize($text);
		}

		if (trim($text) === '') {
			return '';
		}

		return '<p>' . nl2br(htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')) . '</p>';
	}

	/**
	 * Load an HTML fragment into a DOMDocument
	 *
	 * libxml misreads UTF-8 fragments unless a fake encoding declaration
	 * precedes them; the html/body wrapper libxml adds around the
	 * fragment is what sanitize() reads back out, and parse errors are
	 * muted (the caller wants the salvageable content, not a report).
	 *
	 * @access private
	 * @param string $html
	 * @return \DOMDocument $document
	 */
	private static function load_fragment(string $html): \DOMDocument {
		$document = new \DOMDocument();
		$previous = libxml_use_internal_errors(true);
		$document->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_NONET | LIBXML_HTML_NODEFDTD);
		libxml_clear_errors();
		libxml_use_internal_errors($previous);

		return $document;
	}

	/**
	 * Whether a link target is safe to keep
	 *
	 * Only absolute http(s) and mailto links survive; javascript:, data:
	 * and scheme-less targets are dropped. The href is trimmed by the
	 * caller and may not carry control characters.
	 *
	 * @access private
	 * @param string $url
	 * @return bool $safe
	 */
	private static function is_safe_url(string $url): bool {
		if (preg_match('/[\x00-\x1F\x7F]/', $url) === 1) {
			return false;
		}

		$scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

		return in_array($scheme, [ 'http', 'https', 'mailto' ], true);
	}
}
