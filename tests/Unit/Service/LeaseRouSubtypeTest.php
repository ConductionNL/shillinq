<?php

/**
 * Unit tests for LeaseRouSubtype.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-lease-accounting/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\LeaseRouSubtype;
use PHPUnit\Framework\TestCase;

/**
 * The asset class to right-of-use subtype mapping.
 *
 * @spec openspec/specs/bookkeeping-lease-accounting/spec.md
 */
class LeaseRouSubtypeTest extends TestCase {

	/**
	 * Each known asset class names its own right-of-use subtype.
	 *
	 * @return void
	 */
	public function testKnownAssetClassesNameTheirSubtype(): void {
		self::assertSame(expected: 'rou-vehicles', actual: LeaseRouSubtype::forAssetClass(assetClass: 'vehicle'));
		self::assertSame(expected: 'rou-real-estate', actual: LeaseRouSubtype::forAssetClass(assetClass: 'real-estate'));
		self::assertSame(expected: 'rou-IT', actual: LeaseRouSubtype::forAssetClass(assetClass: 'IT-hardware'));
		self::assertSame(expected: 'rou-other', actual: LeaseRouSubtype::forAssetClass(assetClass: 'machinery'));
		self::assertSame(expected: 'rou-other', actual: LeaseRouSubtype::forAssetClass(assetClass: 'other'));

	}//end testKnownAssetClassesNameTheirSubtype()

	/**
	 * An unknown or differently cased asset class falls back to rou-other.
	 *
	 * @return void
	 */
	public function testUnknownAssetClassFallsBackToOther(): void {
		self::assertSame(expected: 'rou-other', actual: LeaseRouSubtype::forAssetClass(assetClass: 'spaceship'));
		self::assertSame(expected: 'rou-other', actual: LeaseRouSubtype::forAssetClass(assetClass: ''));
		self::assertSame(expected: 'rou-other', actual: LeaseRouSubtype::forAssetClass(assetClass: 'Vehicle'));

	}//end testUnknownAssetClassFallsBackToOther()
}//end class
