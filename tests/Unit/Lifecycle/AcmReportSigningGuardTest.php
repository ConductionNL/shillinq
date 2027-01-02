<?php

/**
 * ACM Report Signing Guard Test
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/shillinq-delegate-signing/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Lifecycle;

use OCA\Shillinq\Lifecycle\AcmReportSigningGuard;
use PHPUnit\Framework\TestCase;

final class AcmReportSigningGuardTest extends TestCase {

	/**
	 * Scenario "An ACM report cannot advance to ready-for-submission without a completed
	 * signature": a requested, declined, expired or missing signature with no approved
	 * decision is refused.
	 *
	 * @return void
	 */
	public function testAReportWithoutAConcludedSignatureCannotSign(): void {
		$guard = new AcmReportSigningGuard();

		foreach (['requested', 'declined', 'expired', null] as $status) {
			self::assertFalse($guard->canSign(acmReportId: 'acm-1', object: ['signingStatus' => $status]));
		}

		self::assertFalse($guard->canSign(acmReportId: 'acm-1', object: ['signingStatus' => 'requested', 'decisionOutcome' => 'pending']));
		self::assertFalse($guard->canSign(acmReportId: 'acm-1', object: ['decisionOutcome' => 'rejected']));
		self::assertFalse($guard->canSign(acmReportId: 'acm-1'));
		self::assertFalse($guard->canSign(acmReportId: '', object: ['signingStatus' => 'signed']));
	}//end testAReportWithoutAConcludedSignatureCannotSign()

	/**
	 * A signed report, or one whose decision is approved, may sign.
	 *
	 * @return void
	 */
	public function testASignedOrApprovedReportMaySign(): void {
		$guard = new AcmReportSigningGuard();

		self::assertTrue($guard->canSign(acmReportId: 'acm-2', object: ['signingStatus' => 'signed']));
		self::assertTrue($guard->canSign(acmReportId: 'acm-2', object: ['signingStatus' => 'requested', 'decisionOutcome' => 'approved']));
	}//end testASignedOrApprovedReportMaySign()
}//end class
