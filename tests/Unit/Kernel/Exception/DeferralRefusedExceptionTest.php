<?php

/**
 * Unit tests for DeferralRefusedException.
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

use OCA\Shillinq\Kernel\Exception\DeferralRefusedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A deferral refusal carries its HTTP status, defaulting to invalid.
 */
#[CoversClass(\OCA\Shillinq\Kernel\Exception\DeferralRefusedException::class)]
final class DeferralRefusedExceptionTest extends TestCase {
	/**
	 * The status defaults to 422 and keeps an explicit conflict.
	 *
	 * @return void
	 */
	public function testTheStatusDefaultsToInvalidAndKeepsAConflict(): void {
		$invalid = new DeferralRefusedException('Not usable');
		$conflict = new DeferralRefusedException('Already spread', DeferralRefusedException::CONFLICT);

		$this->assertSame('Not usable', $invalid->getMessage());
		$this->assertSame(422, $invalid->getStatus());
		$this->assertSame(409, $conflict->getStatus());
		$this->assertInstanceOf(\DomainException::class, $conflict);
	}//end testTheStatusDefaultsToInvalidAndKeepsAConflict()
}//end class
