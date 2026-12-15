<?php

/**
 * The hours label of a time-and-materials line when formatting yields nothing.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

require_once __DIR__ . '/Support/ServiceFunctionShadow.php';

use OCA\Shillinq\Service\BillingModelEngine;
use OCA\Shillinq\Tests\Unit\Service\Support\ServiceFunctionShadow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Hours that format to nothing are labelled 0, never left blank.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(BillingModelEngine::class)]
final class BillingModelEngineFormatTailTest extends TestCase {

	/**
	 * Drop every override.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		ServiceFunctionShadow::reset();
		parent::tearDown();

	}//end tearDown()

	/**
	 * The line description says 0 hours when the formatted hours trim to nothing.
	 *
	 * @return void
	 */
	public function testHoursThatFormatToNothingAreLabelledZero(): void {
		$entries = [
			['timeEntryId' => 1, 'resourceType' => 'senior_consultant', 'hours' => 3.25, 'rateCents' => 10000],
		];
		$engine  = new BillingModelEngine();
		$real    = $engine->calculateTAndM($entries, []);
		self::assertStringContainsString('— 3.25 hours @', $real[0]['description']);

		ServiceFunctionShadow::set(
			ServiceFunctionShadow::SERVICE,
			'number_format',
			static fn (float $num, int $decimals = 0, ?string $point = '.', ?string $thousands = ','): string => ($decimals === 2 && $num === 3.25)
				? ''
				: \number_format($num, $decimals, $point, $thousands)
		);

		$lines = $engine->calculateTAndM($entries, []);
		self::assertSame('Senior Consultant — 0 hours @ €100.00/hr', $lines[0]['description']);
		self::assertSame(32500, $lines[0]['costAmountCents']);

	}//end testHoursThatFormatToNothingAreLabelledZero()
}//end class
