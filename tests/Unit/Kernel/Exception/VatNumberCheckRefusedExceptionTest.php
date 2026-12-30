<?php

/**
 * Unit tests for VatNumberCheckRefusedException.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Kernel\Exception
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

namespace OCA\Shillinq\Tests\Unit\Kernel\Exception;

use DomainException;
use OCA\Shillinq\Kernel\Exception\VatNumberCheckRefusedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A refusal carries its slug and its caller-facing message.
 */
#[CoversClass(\OCA\Shillinq\Kernel\Exception\VatNumberCheckRefusedException::class)]
final class VatNumberCheckRefusedExceptionTest extends TestCase {
	/**
	 * The slug and message are kept, and older DomainException catches still match.
	 *
	 * @return void
	 */
	public function testItKeepsTheSlugAndTheMessage(): void {
		$refusal = new VatNumberCheckRefusedException(slug: 'payout-reason-missing', message: 'Rejecting a payout needs a reason.');

		$this->assertSame(expected: 'payout-reason-missing', actual: $refusal->slug);
		$this->assertSame(expected: 'Rejecting a payout needs a reason.', actual: $refusal->getMessage());
		$this->assertInstanceOf(expected: DomainException::class, actual: $refusal);
	}//end testItKeepsTheSlugAndTheMessage()
}//end class
