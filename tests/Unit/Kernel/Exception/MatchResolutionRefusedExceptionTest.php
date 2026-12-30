<?php

/**
 * Unit tests for MatchResolutionRefusedException.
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

use PHPUnit\Framework\Attributes\CoversClass;
use RuntimeException;
use OCA\Shillinq\Kernel\Exception\MatchResolutionRefusedException;
use PHPUnit\Framework\TestCase;

/**
 * A refusal carries its slug and its caller-facing message.
 */
#[CoversClass(\OCA\Shillinq\Kernel\Exception\MatchResolutionRefusedException::class)]
final class MatchResolutionRefusedExceptionTest extends TestCase {
	/**
	 * The slug and message are kept, and older RuntimeException catches still match.
	 *
	 * @return void
	 */
	public function testItKeepsTheSlugAndTheMessage(): void {
		$refusal = new MatchResolutionRefusedException(slug: 'payout-reason-missing', message: 'Rejecting a payout needs a reason.');

		$this->assertSame(expected: 'payout-reason-missing', actual: $refusal->slug);
		$this->assertSame(expected: 'Rejecting a payout needs a reason.', actual: $refusal->getMessage());
		$this->assertInstanceOf(expected: RuntimeException::class, actual: $refusal);
	}//end testItKeepsTheSlugAndTheMessage()
}//end class
