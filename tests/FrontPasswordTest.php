<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class FrontPasswordTest extends TestCase {

	public function testPasswordIsHashedAndVerified(): void {
		$row = new Front_Password();
		$row->description = 'Test';
		$row->set_password('correct horse battery staple');

		$this->assertNotSame('correct horse battery staple', $row->password_hash);
		$this->assertStringStartsWith('$', (string) $row->password_hash);
		$this->assertTrue($row->verify('correct horse battery staple'));
		$this->assertFalse($row->verify('wrong password'));
	}

	public function testSetPasswordUsesFreshSalt(): void {
		$first = new Front_Password();
		$first->set_password('same password');
		$second = new Front_Password();
		$second->set_password('same password');

		$this->assertNotSame($first->password_hash, $second->password_hash);
	}
}
