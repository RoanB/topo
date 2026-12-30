<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class ListFilterTest extends TestCase {

	protected function setUp(): void {
		$_POST = [];
	}

	private function get_pager(): \Skeleton\Pager\Web\Pager {
		return new \Skeleton\Pager\Web\Pager('Topo_Cave');
	}

	public function testSelectChoiceFilterAppliesCondition(): void {
		$pager = $this->get_pager();
		$_POST = [ 'filter' => [ 'validated' => '1' ] ];

		$definitions = \List_Filter::apply($pager, [
			[ 'field' => 'validated', 'type' => 'select', 'label' => 'Validated', 'choices' => [ '1' => 'Yes', '0' => 'No' ] ],
		]);

		$conditions = $pager->get_conditions();
		$this->assertArrayHasKey('topo_cave.validated', $conditions);
		$this->assertSame('1', $definitions[0]['value']);
	}

	public function testInvalidChoiceIsIgnored(): void {
		$pager = $this->get_pager();
		$_POST = [ 'filter' => [ 'validated' => 'evil' ] ];

		\List_Filter::apply($pager, [
			[ 'field' => 'validated', 'type' => 'select', 'label' => 'Validated', 'choices' => [ '1' => 'Yes', '0' => 'No' ] ],
		]);

		$this->assertArrayNotHasKey('topo_cave.validated', $pager->get_conditions());
	}

	public function testDateRangeAppliesBothBounds(): void {
		$pager = $this->get_pager();
		$_POST = [ 'filter' => [ 'created_from' => '2026-01-01', 'created_till' => '2026-02-01' ] ];

		$definitions = \List_Filter::apply($pager, [
			[ 'field' => 'created', 'type' => 'daterange', 'label' => 'Created' ],
		]);

		$conditions = $pager->get_conditions()['topo_cave.created'];
		$this->assertCount(2, $conditions);
		$this->assertSame('2026-01-01', $definitions[0]['value_from']);
		$this->assertSame('2026-02-01', $definitions[0]['value_till']);
	}

	public function testInvalidDatesAreIgnored(): void {
		$pager = $this->get_pager();
		$_POST = [ 'filter' => [ 'created_from' => 'not-a-date', 'created_till' => '2026-02-30' ] ];

		\List_Filter::apply($pager, [
			[ 'field' => 'created', 'type' => 'daterange', 'label' => 'Created' ],
		]);

		$this->assertArrayNotHasKey('topo_cave.created', $pager->get_conditions());
	}
}
