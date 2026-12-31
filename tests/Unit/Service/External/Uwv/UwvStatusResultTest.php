<?php

/**
 * Unit tests for UwvStatusResult.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\External\Uwv
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\External\Uwv;

use OCA\Shillinq\Service\External\Uwv\UwvStatusResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The result value-object carries what it was built with.
 */
#[CoversClass(\OCA\Shillinq\Service\External\Uwv\UwvStatusResult::class)]
final class UwvStatusResultTest extends TestCase {

	/**
	 * Every field reads back; extras default to empty.
	 *
	 * @return void
	 */
	public function testCarriesItsFields(): void {
		$result = new UwvStatusResult(outcome: 'ACCEPTED', reference: 'K-1', dormant: true, extras: ['gediff' => 1]);
		self::assertSame('ACCEPTED', $result->outcome);
		self::assertSame('K-1', $result->reference);
		self::assertTrue($result->dormant);
		self::assertSame(['gediff' => 1], $result->extras);
		self::assertSame([], (new UwvStatusResult(outcome: 'ERROR', reference: '', dormant: false))->extras);

	}//end testCarriesItsFields()
}//end class
