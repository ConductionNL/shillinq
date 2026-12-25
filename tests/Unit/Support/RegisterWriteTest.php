<?php

/**
 * RegisterWriteTest — save options and deletions target the given register and schema.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Support;

use OCA\Shillinq\Support\RegisterWrite;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Support\RegisterWrite.
 */
#[CoversClass(RegisterWrite::class)]
final class RegisterWriteTest extends TestCase {

	/**
	 * Save options target the register and the asked schema, with no uuid.
	 *
	 * @return void
	 */
	public function testSaveOptionsTargetTheRegisterAndSchema(): void {
		$options = (new RegisterWrite(register: 'books'))->saveOptions(schema: 'GLLine');

		self::assertSame(expected: 'books', actual: $options->target->register);
		self::assertSame(expected: 'GLLine', actual: $options->target->schema);
		self::assertNull(actual: $options->uuid);
	}//end testSaveOptionsTargetTheRegisterAndSchema()

	/**
	 * A deletion names the object and targets the register and schema, not permanent.
	 *
	 * @return void
	 */
	public function testDeletionTargetsTheObjectInTheRegisterAndSchema(): void {
		$deletion = (new RegisterWrite(register: 'books'))->deletion(uuid: 'tx-1', schema: 'GLTransaction');

		self::assertSame(expected: 'tx-1', actual: $deletion->uuid);
		self::assertSame(expected: 'books', actual: $deletion->target->register);
		self::assertSame(expected: 'GLTransaction', actual: $deletion->target->schema);
		self::assertFalse(condition: $deletion->permanent);
	}//end testDeletionTargetsTheObjectInTheRegisterAndSchema()
}//end class
