<?php

/**
 * FeeObjectLookupTest — every field starts empty.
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

use OCA\Shillinq\Service\FeeObjectLookup;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\FeeObjectLookup.
 */
#[CoversClass(FeeObjectLookup::class)]
final class FeeObjectLookupTest extends TestCase {

	/**
	 * A new lookup has empty strings and empty arrays.
	 *
	 * @return void
	 */
	public function testStartsEmpty(): void {
		$lookup = new FeeObjectLookup();

		self::assertSame(expected: '', actual: $lookup->register);
		self::assertSame(expected: '', actual: $lookup->schema);
		self::assertSame(expected: [], actual: $lookup->object);
		self::assertSame(expected: '', actual: $lookup->intakeChannel);
		self::assertSame(expected: '', actual: $lookup->onDate);
		self::assertSame(expected: [], actual: $lookup->seen);
		self::assertSame(expected: '', actual: $lookup->variant);
	}//end testStartsEmpty()
}//end class
