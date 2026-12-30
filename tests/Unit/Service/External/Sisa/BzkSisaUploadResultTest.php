<?php

/**
 * Unit tests for BzkSisaUploadResult.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\External\Sisa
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

namespace OCA\Shillinq\Tests\Unit\Service\External\Sisa;

use OCA\Shillinq\Service\External\Sisa\BzkSisaUploadResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The SiSa upload result carries what the adapter built it with.
 */
#[CoversClass(BzkSisaUploadResult::class)]
final class BzkSisaUploadResultTest extends TestCase {

	/**
	 * Every field reads back as given.
	 *
	 * @return void
	 */
	public function testCarriesItsFields(): void {
		$result = new BzkSisaUploadResult(deliveryStatus: 'ACCEPTED', trackingId: 'bzk-42', dormant: false, extras: ['receipt' => 'r-1']);

		self::assertSame(expected: 'ACCEPTED', actual: $result->deliveryStatus);
		self::assertSame(expected: 'bzk-42', actual: $result->trackingId);
		self::assertFalse(condition: $result->dormant);
		self::assertSame(expected: ['receipt' => 'r-1'], actual: $result->extras);
	}//end testCarriesItsFields()

	/**
	 * A dormant result built without extras has an empty extras list.
	 *
	 * @return void
	 */
	public function testExtrasDefaultToEmpty(): void {
		$result = new BzkSisaUploadResult(deliveryStatus: 'DEFERRED', trackingId: '', dormant: true);

		self::assertSame(expected: 'DEFERRED', actual: $result->deliveryStatus);
		self::assertTrue(condition: $result->dormant);
		self::assertSame(expected: [], actual: $result->extras);
	}//end testExtrasDefaultToEmpty()
}//end class
