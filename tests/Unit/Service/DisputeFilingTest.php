<?php

/**
 * Unit tests for DisputeFiling.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\DisputeFiling;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The resolution notes of a filed dispute.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(\OCA\Shillinq\Service\DisputeFiling::class)]
final class DisputeFilingTest extends TestCase {

	/**
	 * A dispatch id from the adapter is appended to the reason.
	 *
	 * @return void
	 */
	public function testNotesCarryTheDispatchId(): void {
		$filing = new DisputeFiling();
		$filing->reason = 'Price differs from the order';

		self::assertSame(
			'Price differs from the order [creditNoteDispatchId=cn-42]',
			$filing->notesWith(dispatch: ['accepted' => true, 'dispatchId' => 'cn-42', 'error' => null])
		);

	}//end testNotesCarryTheDispatchId()

	/**
	 * Without a dispatch id, or with an empty one, the notes are the reason alone.
	 *
	 * @return void
	 */
	public function testNotesWithoutDispatchIdAreTheReason(): void {
		$filing = new DisputeFiling();
		$filing->reason = 'Quantity short';

		self::assertSame('Quantity short', $filing->notesWith(dispatch: ['accepted' => false, 'dispatchId' => null, 'error' => 'down']));
		self::assertSame('Quantity short', $filing->notesWith(dispatch: ['accepted' => true, 'dispatchId' => '', 'error' => null]));

	}//end testNotesWithoutDispatchIdAreTheReason()
}//end class
