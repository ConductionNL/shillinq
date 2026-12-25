<?php

/**
 * ResolutionRunTest — a resolution run keeps its decision and logs per match.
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
use OCA\Shillinq\Controller\ResolutionRun;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Covers OCA\Shillinq\Controller\ResolutionRun.
 */
#[CoversClass(ResolutionRun::class)]
#[UsesClass(ResolutionDecision::class)]
final class ResolutionRunTest extends TestCase {

	/**
	 * A request whose getParam answers from the given parameters.
	 *
	 * @param array<string,mixed> $params The request parameters.
	 *
	 * @return IRequest
	 */
	private function request(array $params): IRequest {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);

		return $request;
	}//end request()

	/**
	 * Recon, decision and actor are kept; nothing is applied or failed yet.
	 *
	 * @return void
	 */
	public function testConstructedValuesAndDefaults(): void {
		$decision = new ResolutionDecision(request: $this->request(params: ['resolutionStatus' => 'resolved']));
		$run = new ResolutionRun(reconId: 'rec-1', decision: $decision, actor: 'alice');

		self::assertSame(expected: 'rec-1', actual: $run->reconId);
		self::assertSame(expected: $decision, actual: $run->decision);
		self::assertSame(expected: 'alice', actual: $run->actor);
		self::assertSame(expected: 0, actual: $run->applied);
		self::assertSame(expected: [], actual: $run->failed);
	}//end testConstructedValuesAndDefaults()

	/**
	 * The log context names the recon, the match and the failure message.
	 *
	 * @return void
	 */
	public function testLogContextNamesReconMatchAndFailure(): void {
		$run = new ResolutionRun(reconId: 'rec-1', decision: new ResolutionDecision(request: $this->request(params: [])), actor: 'alice');

		self::assertSame(
			expected: ['reconId' => 'rec-1', 'matchId' => 'm-2', 'exception' => 'boom'],
			actual: $run->logContext(matchId: 'm-2', e: new RuntimeException('boom'))
		);
	}//end testLogContextNamesReconMatchAndFailure()
}//end class
