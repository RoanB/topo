<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class TopoUploadValidationTest extends TestCase {

	private array $files = [];

	protected function tearDown(): void {
		foreach ($this->files as $file) {
			if (file_exists($file) === true) {
				unlink($file);
			}
		}
	}

	private function make_file(string $name, string $content): string {
		$path = sys_get_temp_dir() . '/topo-test-' . bin2hex(random_bytes(6)) . '-' . $name;
		file_put_contents($path, $content);
		$this->files[] = $path;

		return $path;
	}

	public function testAcceptsValidPdf(): void {
		$path = $this->make_file('plan.pdf', "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n");

		$result = Topo_Upload::validate_file($path, 'plan.pdf', 1000000);

		$this->assertSame('application/pdf', $result['mime_type']);
		$this->assertSame('pdf', $result['extension']);
	}

	public function testAcceptsValidPng(): void {
		$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
		$path = $this->make_file('plan.png', $png);

		$result = Topo_Upload::validate_file($path, 'plan.png', 1000000);
		$this->assertSame('image/png', $result['mime_type']);
	}

	public function testRejectsDisallowedExtensionsEvenWithValidImage(): void {
		$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
		$path = $this->make_file('plan.svg', $png);

		$this->expectException(Exception::class);
		Topo_Upload::validate_file($path, 'plan.svg', 1000000);
	}

	public function testRejectsHtmlDisguisedAsPdf(): void {
		$path = $this->make_file('evil.pdf', '<html><body>not a pdf</body></html>');

		$this->expectException(Exception::class);
		Topo_Upload::validate_file($path, 'evil.pdf', 1000000);
	}

	public function testRejectsZeroByteFile(): void {
		$path = $this->make_file('empty.pdf', '');

		$this->expectException(Exception::class);
		Topo_Upload::validate_file($path, 'empty.pdf', 1000000);
	}

	public function testRejectsTooLargeFile(): void {
		$path = $this->make_file('big.pdf', "%PDF-1.4\n" . str_repeat('x', 200) . "\n%%EOF\n");

		$this->expectException(Exception::class);
		Topo_Upload::validate_file($path, 'big.pdf', 50);
	}

	public function testRejectsZipAndExecutableExtensions(): void {
		foreach ([ 'archive.zip', 'tool.exe', 'page.html', 'plan.svg' ] as $name) {
			$path = $this->make_file($name, 'dummy bytes');
			$threw = false;
			try {
				Topo_Upload::validate_file($path, $name, 1000000);
			} catch (Exception $e) {
				$threw = true;
			}
			$this->assertTrue($threw, 'Expected rejection for ' . $name);
		}
	}
}
