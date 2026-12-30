<?php

/**
 * Coverage tail tests for PaymentReconciliationService.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\PaymentReconciliationService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * A confirmation summary without a capture time is dated today.
 */
#[CoversClass(\OCA\Shillinq\Service\PaymentReconciliationService::class)]
final class PaymentReconciliationServiceCoverageTailTest extends TestCase {

	/**
	 * With no capturedAt the summary falls back to today's UTC date.
	 *
	 * @return void
	 */
	public function testSummaryWithoutCaptureTimeIsDatedToday(): void {
		$subject = (new ReflectionClass(PaymentReconciliationService::class))->newInstanceWithoutConstructor();
		$method  = new ReflectionMethod($subject, 'buildObjectConfirmationSummary');

		$today   = gmdate('Y-m-d');
		$summary = $method->invoke($subject, ['description' => 'Permit fee', 'settlementReference' => 'REF-9']);

		$this->assertSame('Permit fee paid on ' . $today . ', reference REF-9.', $summary);
	}
}
