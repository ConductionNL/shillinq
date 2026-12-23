<?php

/**
 * StoredSecretTest — the secret is read, stored trimmed, or deleted when blank.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\StoredSecret;
use OCP\Security\ICredentialsManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\StoredSecret.
 */
#[CoversClass(StoredSecret::class)]
final class StoredSecretTest extends TestCase {

	/**
	 * A stored string secret is returned.
	 *
	 * @return void
	 */
	public function testReadReturnsTheStoredSecret(): void {
		$manager = $this->createMock(originalClassName: ICredentialsManager::class);
		$manager->expects($this->once())->method('retrieve')->with('', 'shillinq/api-key')->willReturn('s3cret');

		self::assertSame(expected: 's3cret', actual: (new StoredSecret(credentialsManager: $manager, identifier: 'shillinq/api-key'))->read());
	}//end testReadReturnsTheStoredSecret()

	/**
	 * A missing or non-string secret reads as empty.
	 *
	 * @return void
	 */
	public function testReadReturnsEmptyForMissingOrNonString(): void {
		$manager = $this->createMock(originalClassName: ICredentialsManager::class);
		$manager->method('retrieve')->willReturnOnConsecutiveCalls(null, ['key' => 'x'], '');
		$secret = new StoredSecret(credentialsManager: $manager, identifier: 'id');

		self::assertSame(expected: '', actual: $secret->read());
		self::assertSame(expected: '', actual: $secret->read());
		self::assertSame(expected: '', actual: $secret->read());
	}//end testReadReturnsEmptyForMissingOrNonString()

	/**
	 * Writing a value stores it trimmed and deletes nothing.
	 *
	 * @return void
	 */
	public function testWriteStoresTheTrimmedValue(): void {
		$manager = $this->createMock(originalClassName: ICredentialsManager::class);
		$manager->expects($this->once())->method('store')->with('', 'id', 'abc');
		$manager->expects($this->never())->method('delete');

		(new StoredSecret(credentialsManager: $manager, identifier: 'id'))->write(value: '  abc  ');
	}//end testWriteStoresTheTrimmedValue()

	/**
	 * Writing a blank value deletes the secret and stores nothing.
	 *
	 * @return void
	 */
	public function testWriteBlankDeletesTheSecret(): void {
		$manager = $this->createMock(originalClassName: ICredentialsManager::class);
		$manager->expects($this->once())->method('delete')->with('', 'id');
		$manager->expects($this->never())->method('store');

		(new StoredSecret(credentialsManager: $manager, identifier: 'id'))->write(value: " \t ");
	}//end testWriteBlankDeletesTheSecret()
}//end class
