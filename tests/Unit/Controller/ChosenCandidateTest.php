<?php

/**
 * ChosenCandidateTest — the operator's chosen PO/GRN line tuple read from a request.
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

use OCA\Shillinq\Controller\ChosenCandidate;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Controller\ChosenCandidate.
 */
#[CoversClass(ChosenCandidate::class)]
final class ChosenCandidateTest extends TestCase {

	/**
	 * Both ids are read trimmed and well formed.
	 *
	 * @return void
	 */
	public function testReadsAndTrimsBothIds(): void {
		$params = ['chosenPoLineId' => ' po-1 ', 'chosenGrnLineId' => ' grn-1 '];
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);

		$chosen = new ChosenCandidate(request: $request);

		self::assertSame(expected: 'po-1', actual: $chosen->poLineId);
		self::assertSame(expected: 'grn-1', actual: $chosen->grnLineId);
		self::assertTrue(condition: $chosen->hasPoLine());
		self::assertTrue(condition: $chosen->grnLineWellFormed());
	}//end testReadsAndTrimsBothIds()

	/**
	 * Missing ids read empty: no PO line, but an absent GRN line is well formed.
	 *
	 * @return void
	 */
	public function testMissingIdsAreEmpty(): void {
		$params = [];
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);

		$chosen = new ChosenCandidate(request: $request);

		self::assertSame(expected: '', actual: $chosen->poLineId);
		self::assertFalse(condition: $chosen->hasPoLine());
		self::assertTrue(condition: $chosen->grnLineWellFormed());
	}//end testMissingIdsAreEmpty()

	/**
	 * Ids with characters outside the pattern are not well formed.
	 *
	 * @return void
	 */
	public function testMalformedIdsAreRefused(): void {
		$params = ['chosenPoLineId' => 'po 1;', 'chosenGrnLineId' => 'grn/1'];
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);

		$chosen = new ChosenCandidate(request: $request);

		self::assertFalse(condition: $chosen->hasPoLine());
		self::assertFalse(condition: $chosen->grnLineWellFormed());
	}//end testMalformedIdsAreRefused()
}//end class
