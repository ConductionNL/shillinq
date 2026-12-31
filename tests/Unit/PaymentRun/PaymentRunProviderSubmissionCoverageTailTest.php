<?php

/**
 * Coverage tail tests for PaymentRunProviderSubmission.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\PaymentRun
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

namespace OCA\Shillinq\Tests\Unit\PaymentRun;

use OCA\Shillinq\PaymentRun\PaymentRunProviderSubmission;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * A payment run whose paymentLines is not a list has no lines.
 */
#[CoversClass(\OCA\Shillinq\PaymentRun\PaymentRunProviderSubmission::class)]
final class PaymentRunProviderSubmissionCoverageTailTest extends TestCase {

	/**
	 * A payment run whose paymentLines is not a list has no lines.
	 *
	 * @return void
	 */
	public function testNonArrayPaymentLinesAreEmpty(): void {
		$subject = (new ReflectionClass(PaymentRunProviderSubmission::class))->newInstanceWithoutConstructor();
		$method  = new ReflectionMethod($subject, 'lines');
		$this->assertSame([], $method->invoke($subject, ['paymentLines' => 'oops']));
		$this->assertSame([], $method->invoke($subject, []));
	}
}
