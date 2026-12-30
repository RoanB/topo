<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class HtmlSanitizerTest extends TestCase {

	public function testAllowsFormattingTagsAndValidHref(): void {
		$html = '<p>Intro <strong>bold</strong> <a href="https://example.org/x" onclick="evil()">link</a></p>';

		$this->assertSame(
			'<p>Intro <strong>bold</strong> <a href="https://example.org/x" rel="noopener">link</a></p>',
			Html_Sanitizer::sanitize($html)
		);
	}

	public function testRemovesScriptStyleAndUnwrapsUnknownTags(): void {
		$html = '<script>alert(1)</script><style>p{color:red}</style><div><p>Kept</p></div><!-- comment -->';

		$clean = Html_Sanitizer::sanitize($html);

		$this->assertStringNotContainsString('script', $clean);
		$this->assertStringNotContainsString('style', $clean);
		$this->assertStringNotContainsString('alert', $clean);
		$this->assertStringNotContainsString('comment', $clean);
		$this->assertStringContainsString('<p>Kept</p>', $clean);
	}

	public function testDropsUnsafeLinkProtocols(): void {
		$clean = Html_Sanitizer::sanitize('<p><a href="javascript:alert(1)">bad</a> <a href="mailto:a@b.c">mail</a></p>');

		$this->assertStringNotContainsString('javascript:', $clean);
		$this->assertStringContainsString('href="mailto:a@b.c"', $clean);
	}

	public function testPlainToHtmlLiftsParagraphs(): void {
		$this->assertSame('<p>Line one<br />'. "\n" . 'Line two</p>', Html_Sanitizer::plain_to_html("Line one\nLine two"));
		$this->assertSame('', Html_Sanitizer::plain_to_html('   '));
		$this->assertSame('<p><strong>x</strong></p>', Html_Sanitizer::plain_to_html('<p><strong>x</strong></p>'));
	}
}
