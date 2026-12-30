<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class TopoUploadPathTest extends TestCase {

	public function testSanitizeSegmentStripsUnsafeCharacters(): void {
		$this->assertSame('Grotte des Émotions', Topo_Upload_Path::sanitize_segment("  Grotte / des \\ Émotions.  "));
		$this->assertSame('ab c', Topo_Upload_Path::sanitize_segment("a..b??c"));
		$this->assertSame('Grotte de Ramioul', Topo_Upload_Path::sanitize_segment("Grotte\nde\x00 Ramioul"));
	}

	public function testSanitizeSegmentRejectsEmptyAndTraversalOnly(): void {
		$this->expectException(InvalidArgumentException::class);
		Topo_Upload_Path::sanitize_segment(' .. / \\ ');
	}

	public function testSanitizeSegmentLimitsLength(): void {
		$long = str_repeat('a', 200);
		$this->assertSame(120, mb_strlen(Topo_Upload_Path::sanitize_segment($long), 'UTF-8'));
	}

	public function testBuildFilenameDefaultAndCurated(): void {
		$this->assertSame('Topo 2020 (1).pdf', Topo_Upload_Path::build_filename('../Topo 2020 (1).pdf', 'Cave X'));
		$this->assertSame(
			'Grotte du Chalet - plan (Belgian Cave Guide, 2024).jpg',
			Topo_Upload_Path::build_filename('IMG_001.JPG', 'Grotte du Chalet', [
				'label' => 'plan',
				'source' => 'Belgian Cave Guide',
				'year' => '2024',
			])
		);
	}

	public function testBuildFilenameAlsoUsesLabelExtensionFromOriginal(): void {
		$this->assertSame(
			'Cave X - plan (2024).jpg',
			Topo_Upload_Path::build_filename('original.JPG', 'Cave X', [ 'label' => 'plan', 'year' => '2024' ])
		);
	}

	public function testWithCopySuffixPreservesExtensionAndLength(): void {
		$this->assertSame('Plan (copy 2).pdf', Topo_Upload_Path::with_copy_suffix('Plan.pdf', 2));

		$long = str_repeat('a', 115) . '.pdf';
		$copy = Topo_Upload_Path::with_copy_suffix($long, 3);
		$this->assertLessThanOrEqual(120, mb_strlen($copy, 'UTF-8'));
		$this->assertStringEndsWith(' (copy 3).pdf', $copy);
	}

	public function testBuildRelativePathUsesCountryProvinceCaveFolders(): void {
		$relative = Topo_Upload_Path::build_relative_path('BE - België', 'Luik', 'Liège', 'Grotte du Chalet', 'Plan.pdf');

		$this->assertSame('Belgie/Luik/Grotte du Chalet/Plan.pdf', $relative);
	}

	public function testBuildRelativePathFallsBackToLocationAndUnsorted(): void {
		$relative = Topo_Upload_Path::build_relative_path('BE - België', null, 'Comblain-au-Pont', 'Cave X', 'plan.pdf', 'nog te sorteren');
		$this->assertSame('Belgie/Comblain-au-Pont/Cave X/plan.pdf', $relative);

		$fallback = Topo_Upload_Path::build_relative_path('Unknown', null, '', 'Cave X', 'plan.pdf', 'nog te sorteren');
		$this->assertSame('nog te sorteren/nog te sorteren/Cave X/plan.pdf', $fallback);
	}

	public function testResolveRejectsTraversalAndStaysUnderRoot(): void {
		$cave = new Topo_Cave();
		$cave->name = 'Grotte / ../ du Chalet';
		$cave->country = 'BE - België';
		$cave->province = 'Luik';
		$cave->location = 'Liège';

		$resolved = Topo_Upload_Path::resolve("/public/Topo's", $cave, 'Plan.pdf');
		$this->assertSame("Belgie/Luik/Grotte du Chalet/Plan.pdf", $resolved['relative_path']);
		$this->assertSame("/public/Topo's/Belgie/Luik/Grotte du Chalet/Plan.pdf", $resolved['remote_path']);
		$this->assertStringStartsWith("/public/Topo's/", $resolved['remote_path']);
		$this->assertStringNotContainsString('..', $resolved['remote_path']);

		$this->expectException(InvalidArgumentException::class);
		Topo_Upload_Path::remote_path("/public/Topo's", '../escape');
	}

	public function testResolveInFolderTargetsAnExistingFolder(): void {
		$resolved = Topo_Upload_Path::resolve_in_folder(
			"/public/Topo's",
			"Speleo - Topo's/Belgie/Luik",
			'Plan.pdf'
		);

		$this->assertSame("Speleo - Topo's/Belgie/Luik/Plan.pdf", $resolved['relative_path']);
		$this->assertSame("/public/Topo's/Speleo - Topo's/Belgie/Luik/Plan.pdf", $resolved['remote_path']);
		$this->assertSame("/public/Topo's/Speleo - Topo's/Belgie/Luik", $resolved['folder_remote']);
	}

	public function testResolveInFolderRejectsTraversal(): void {
		$this->expectException(InvalidArgumentException::class);
		Topo_Upload_Path::resolve_in_folder("/public/Topo's", '../escape', 'Plan.pdf');
	}

	public function testAssertSafeRelativePathRejectsAbsoluteAndBackslashes(): void {
		foreach ([ '/absolute/path', "a\\b", 'a/../b', 'a//b', ''] as $bad ) {
			$threw = false;
			try {
				Topo_Upload_Path::assert_safe_relative_path($bad);
			} catch (InvalidArgumentException $e) {
				$threw = true;
			}
			$this->assertTrue($threw, 'Expected rejection for: ' . $bad);
		}
	}
}
