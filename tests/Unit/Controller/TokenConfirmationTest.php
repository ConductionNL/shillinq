<?php

/**
 * TokenConfirmationTest — a validated booking confirmation.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\Shillinq\Controller\TokenConfirmation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Controller\TokenConfirmation.
 */
#[CoversClass(TokenConfirmation::class)]
final class TokenConfirmationTest extends TestCase {

	/**
	 * The appointment and token are kept and the token id read.
	 *
	 * @return void
	 */
	public function testKeepsAppointmentAndToken(): void {
		$confirmation = new TokenConfirmation(appointmentId: 'apt-1', token: ['tokenId' => 'tok-1']);

		self::assertSame(expected: 'apt-1', actual: $confirmation->appointmentId);
		self::assertSame(expected: ['tokenId' => 'tok-1'], actual: $confirmation->token);
		self::assertSame(expected: 'tok-1', actual: $confirmation->tokenId());
	}//end testKeepsAppointmentAndToken()

	/**
	 * A token without id yields an empty token id.
	 *
	 * @return void
	 */
	public function testTokenIdIsEmptyWhenAbsent(): void {
		self::assertSame(expected: '', actual: (new TokenConfirmation(appointmentId: 'apt-1', token: []))->tokenId());
	}//end testTokenIdIsEmptyWhenAbsent()
}//end class
