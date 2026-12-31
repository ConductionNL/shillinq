<?php

/**
 * Unit tests for SelfBilledRejectRefusedException.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\EInvoice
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

namespace OCA\Shillinq\Tests\Unit\Service\EInvoice;

use OCA\Shillinq\Service\EInvoice\SelfBilledRejectRefusedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A refusal carries its slug and its caller-facing message.
 */
#[CoversClass(\OCA\Shillinq\Service\EInvoice\SelfBilledRejectRefusedException::class)]
final class SelfBilledRejectRefusedExceptionTest extends TestCase {
	/**
	 * The slug and message are kept, and a catch of the parent type still matches.
	 *
	 * @return void
	 */
	public function testItKeepsTheSlugAndTheMessage(): void {
		$refusal = new SelfBilledRejectRefusedException(slug: 'self-billed-reject-reason-missing', message: 'A reason is required to reject a self-billed invoice');

		$this->assertSame(expected: 'self-billed-reject-reason-missing', actual: $refusal->slug);
		$this->assertSame(expected: 'A reason is required to reject a self-billed invoice', actual: $refusal->getMessage());
		$this->assertInstanceOf(expected: RuntimeException::class, actual: $refusal);
	}//end testItKeepsTheSlugAndTheMessage()

	/**
	 * Only the not-found slug reads as not found, so the controller answers 404 for it alone.
	 *
	 * @return void
	 */
	public function testOnlyTheNotFoundSlugIsNotFound(): void {
		$missing = new SelfBilledRejectRefusedException(slug: SelfBilledRejectRefusedException::NOT_FOUND, message: 'ARInvoice not found');
		$other   = new SelfBilledRejectRefusedException(slug: 'self-billed-reject-reason-missing', message: 'A reason is required');

		$this->assertTrue(condition: $missing->isNotFound());
		$this->assertFalse(condition: $other->isNotFound());
	}//end testOnlyTheNotFoundSlugIsNotFound()
}//end class
