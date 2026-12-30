<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class TopoSuggestTest extends TestCase {

	public function testScoresMatchingNameTokensHigh(): void {
		$result = Topo_Suggest::score(
			'Haquin (Trou d\') [Grotte du Fond d\'Hestroy]',
			'Namen',
			'074_haquin_desob_persuasive_1.pdf',
			'Belgie/Namen/Haquin (Trou d\')/074_haquin_desob_persuasive_1.pdf'
		);

		$this->assertNotNull($result);
		$this->assertSame('high', $result['confidence']);
		$this->assertContains('filename words', $result['signals']);
		$this->assertContains('folder words', $result['signals']);
		$this->assertGreaterThanOrEqual(55, $result['score']);
	}

	public function testUnrelatedFileIsBelowFloor(): void {
		$result = Topo_Suggest::score(
			'Réseau de Frênes',
			'Comblain',
			'unrelated_scan_2020.pdf',
			'Belgie/Luik/Autre cave/unrelated_scan_2020.pdf'
		);

		$this->assertNull($result);
	}

	public function testCommuneAloneNeverPassesFloor(): void {
		$result = Topo_Suggest::score('Gouffre Z', 'Namen', 'plan.pdf', 'Belgie/Namen/Alpha/plan.pdf');

		$this->assertNull($result);
	}
}
