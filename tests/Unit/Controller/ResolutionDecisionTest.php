<?php

/**
 * ResolutionDecisionTest — the status and reason are read from the request and trimmed.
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

use OCA\Shillinq\Controller\ResolutionDecision;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Controller\ResolutionDecision.
 */
#[CoversClass(ResolutionDecision::class)]
final class ResolutionDecisionTest extends TestCase {

	/**
	 * Status and reason come from their request parameters, trimmed.
	 *
	 * @return void
	 */
	public function testReadsAndTrimsStatusAndReason(): void {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnMap(
			[
				['resolutionStatus', '', '  resolved '],
				['resolutionReason', '', "\tpaid in full\n"],
			]
		);

		$decision = new ResolutionDecision(request: $request);

		self::assertSame(expected: 'resolved', actual: $decision->status);
		self::assertSame(expected: 'paid in full', actual: $decision->reason);
	}//end testReadsAndTrimsStatusAndReason()

	/**
	 * Missing parameters fall back to empty strings, and non-strings are cast.
	 *
	 * @return void
	 */
	public function testFallsBackToEmptyAndCastsNonStrings(): void {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnMap(
			[
				['resolutionStatus', '', ''],
				['resolutionReason', '', 42],
			]
		);

		$decision = new ResolutionDecision(request: $request);

		self::assertSame(expected: '', actual: $decision->status);
		self::assertSame(expected: '42', actual: $decision->reason);
	}//end testFallsBackToEmptyAndCastsNonStrings()
}//end class
