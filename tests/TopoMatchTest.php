<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class TopoMatchTest extends TestCase {

	public function testNormalizeStripsAccentsAndNonAlphanumerics(): void {
		$this->assertSame('grottedesemotions', Topo_Match::normalize('Grotte des Émotions'));
		$this->assertSame('troudhaquin', Topo_Match::normalize("Trou d'Haquin"));
		$this->assertSame('', Topo_Match::normalize(' - / '));
	}

	public function testCommonPrefixLength(): void {
		$this->assertSame(8, Topo_Match::common_prefix_length('grottede', 'grottedesemotions'));
		$this->assertSame(0, Topo_Match::common_prefix_length('abc', 'xyz'));
	}

	public function testCountryHelpers(): void {
		$this->assertSame('BE', Topo_Match::cave_country('BE - België'));
		$this->assertNull(Topo_Match::cave_country('België'));
		$this->assertSame('BE', Topo_Match::folder_country('Belgie'));
		$this->assertSame('CH', Topo_Match::folder_country('Zwitserland'));
		$this->assertNull(Topo_Match::folder_country('nog te sorteren'));
		$this->assertSame('Belgie', Topo_Match::country_folder('BE - België'));
		$this->assertSame('Frankrijk', Topo_Match::country_folder('FR - France'));
		$this->assertSame('nog te sorteren', Topo_Match::country_folder('XX - Nowhere'));
		$this->assertSame('FR', Topo_Match::path_country("Topo's/Frankrijk/Ariège/file.pdf"));
		$this->assertTrue(Topo_Match::country_mismatch('FR', 'BE'));
		$this->assertFalse(Topo_Match::country_mismatch(null, 'BE'));
		$this->assertFalse(Topo_Match::country_mismatch('BE', 'BE'));
	}
}
