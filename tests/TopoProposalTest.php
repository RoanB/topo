<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class TopoProposalTest extends TestCase {

	public function testNormalizeFieldValues(): void {
		$this->assertSame('Grotte X', Topo_Proposal_Service::normalize_field_value('name', '  Grotte X  '));
		$this->assertSame(120, Topo_Proposal_Service::normalize_field_value('depth_m', '120'));
		$this->assertNull(Topo_Proposal_Service::normalize_field_value('depth_m', ''));
		$this->assertSame(12.5, Topo_Proposal_Service::normalize_field_value('latitude', '12.5'));
		$this->assertNull(Topo_Proposal_Service::normalize_field_value('longitude', ''));

		$this->expectException(InvalidArgumentException::class);
		Topo_Proposal_Service::normalize_field_value('latitude', '999');
	}

	public function testNormalizeNameRejectsEmpty(): void {
		$this->expectException(InvalidArgumentException::class);
		Topo_Proposal_Service::normalize_field_value('name', '   ');
	}

	public function testNormalizeDescriptionIsSanitized(): void {
		$sanitized = Topo_Proposal_Service::normalize_field_value('description', '<p>Hello</p><script>alert(1)</script>');
		$this->assertStringNotContainsString('<script', $sanitized);
		$this->assertStringContainsString('Hello', $sanitized);
	}

	public function testBuildEditChangesKeepsOnlyChangedNonEmptyFields(): void {
		$cave = new Topo_Cave();
		$cave->name = 'Grotte X';
		$cave->location = 'Dinant';
		$cave->depth_m = 120;
		$cave->latitude = 50.25;
		$cave->longitude = 4.9;
		$cave->description = '<p>Old</p>';

		$changes = Topo_Proposal_Service::build_edit_changes($cave, [
			'name' => 'Grotte X',
			'location' => 'Dinant ',
			'depth_m' => '150',
			'latitude' => '50.250000',
			'longitude' => '',
			'description' => '<p>New</p>',
		]);

		$this->assertArrayHasKey('depth_m', $changes);
		$this->assertSame(120, $changes['depth_m']['old']);
		$this->assertSame(150, $changes['depth_m']['new']);
		$this->assertArrayHasKey('description', $changes);
		$this->assertArrayNotHasKey('name', $changes);
		$this->assertArrayNotHasKey('location', $changes);
		$this->assertArrayNotHasKey('latitude', $changes);
		$this->assertArrayNotHasKey('longitude', $changes);
	}

	public function testStorageResolvePathRejectsTraversal(): void {
		$resolved = Topo_Proposal_Storage::resolve_path('/tmp/proposals', 'uuid-1/file.pdf');
		$this->assertSame('/tmp/proposals/uuid-1/file.pdf', $resolved);

		foreach ([ '../escape.pdf', '/absolute.pdf', 'uuid/../../escape.pdf', 'uuid//file.pdf', "uuid/\x00file" ] as $bad) {
			try {
				Topo_Proposal_Storage::resolve_path('/tmp/proposals', $bad);
				$this->fail('Expected invalid path rejection for ' . $bad);
			} catch (InvalidArgumentException $e) {
				$this->assertInstanceOf(InvalidArgumentException::class, $e);
			}
		}
	}

	public function testRiggingIsEditableRichField(): void {
		$cave = new Topo_Cave();
		$cave->rigging = '<p>Old rigging</p>';

		$changes = Topo_Proposal_Service::build_edit_changes($cave, [
			'rigging' => '<p>New rigging</p><script>x</script>',
		]);
		$this->assertArrayHasKey('rigging', $changes);
		$this->assertStringNotContainsString('<script', $changes['rigging']['new']);
		$this->assertStringContainsString('New rigging', $changes['rigging']['new']);
		$this->assertSame('<p>Old rigging</p>', $changes['rigging']['old']);

		$unchanged = Topo_Proposal_Service::build_edit_changes($cave, [ 'rigging' => '<p>Old rigging</p>' ]);
		$this->assertArrayNotHasKey('rigging', $unchanged);
	}

	public function testHtmlFieldsIncludeDescriptionsAndRigging(): void {
		foreach ([ 'description', 'description_fr', 'description_nl', 'rigging' ] as $field) {
			$this->assertTrue(Topo_Proposal_Service::is_html_field($field), $field);
		}
		foreach ([ 'name', 'location', 'latitude', 'longitude', 'depth_m', 'length_m' ] as $field) {
			$this->assertFalse(Topo_Proposal_Service::is_html_field($field), $field);
		}
	}

	public function testRiggingIsInformationalOnly(): void {
		$this->assertTrue(Topo_Proposal_Service::is_informational_field('rigging'));
		foreach ([ 'description', 'description_fr', 'description_nl', 'name', 'location', 'latitude', 'longitude', 'depth_m', 'length_m' ] as $field) {
			$this->assertFalse(Topo_Proposal_Service::is_informational_field($field), $field);
		}
	}

	public function testPayloadHelpersRejectEmptyValues(): void {
		$this->assertTrue(Topo_Proposal_Service::is_empty_value(null));
		$this->assertTrue(Topo_Proposal_Service::is_empty_value('   '));
		$this->assertTrue(Topo_Proposal_Service::is_empty_value(''));
		$this->assertFalse(Topo_Proposal_Service::is_empty_value('0'));
		$this->assertTrue(Topo_Proposal_Service::values_equal('depth_m', '120', 120));
		$this->assertTrue(Topo_Proposal_Service::values_equal('latitude', '50.25', 50.250000));
		$this->assertFalse(Topo_Proposal_Service::values_equal('name', 'A', 'B'));
	}
}
