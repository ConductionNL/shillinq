<?php

/**
 * MatchResolutionTest — a match resolution reads safe ids and capped notes per action.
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

use OCA\Shillinq\Controller\MatchResolution;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Covers OCA\Shillinq\Controller\MatchResolution.
 */
#[CoversClass(MatchResolution::class)]
final class MatchResolutionTest extends TestCase {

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
	 * Ids are trimmed and the notes come from the action's own field.
	 *
	 * @return void
	 */
	public function testParametersAreReadForTheAction(): void {
		$resolution = new MatchResolution(
			request: $this->request(params: ['administrationId' => ' adm-1 ', 'matchId' => 'm-1', 'disputeReason' => ' wrong qty ', 'resolutionNotes' => 'x']),
			action: 'dispute'
		);

		self::assertSame(expected: 'dispute', actual: $resolution->action);
		self::assertSame(expected: 'adm-1', actual: $resolution->administrationId);
		self::assertSame(expected: 'm-1', actual: $resolution->matchId);
		self::assertSame(expected: 'wrong qty', actual: $resolution->notes);
	}//end testParametersAreReadForTheAction()

	/**
	 * Ids outside the allowed pattern or too long are emptied.
	 *
	 * @return void
	 */
	public function testMalformedIdsBecomeEmpty(): void {
		$resolution = new MatchResolution(
			request: $this->request(params: ['administrationId' => 'adm 1', 'matchId' => str_repeat('m', 65)]),
			action: 'accept'
		);

		self::assertSame(expected: '', actual: $resolution->administrationId);
		self::assertSame(expected: '', actual: $resolution->matchId);
		self::assertSame(expected: '', actual: $resolution->notes);
	}//end testMalformedIdsBecomeEmpty()

	/**
	 * Notes longer than 2000 characters are cut to 2000; exactly 2000 are kept.
	 *
	 * @return void
	 */
	public function testNotesAreCappedAt2000Characters(): void {
		$long = new MatchResolution(request: $this->request(params: ['rejectionReason' => str_repeat('é', 2001)]), action: 'reject');
		$exact = new MatchResolution(request: $this->request(params: ['rejectionReason' => str_repeat('a', 2000)]), action: 'reject');

		self::assertSame(expected: str_repeat('é', 2000), actual: $long->notes);
		self::assertSame(expected: str_repeat('a', 2000), actual: $exact->notes);
	}//end testNotesAreCappedAt2000Characters()

	/**
	 * Each action names its own notes field and failure message.
	 *
	 * @return void
	 */
	public function testNotesFieldAndFailureFollowTheAction(): void {
		$accept = new MatchResolution(request: $this->request(params: []), action: 'accept');
		$dispute = new MatchResolution(request: $this->request(params: []), action: 'dispute');
		$reject = new MatchResolution(request: $this->request(params: []), action: 'reject');

		self::assertSame(expected: 'resolutionNotes', actual: $accept->notesField());
		self::assertSame(expected: 'Could not record acceptance', actual: $accept->failureError());
		self::assertSame(expected: 'disputeReason', actual: $dispute->notesField());
		self::assertSame(expected: 'Could not file dispute', actual: $dispute->failureError());
		self::assertSame(expected: 'rejectionReason', actual: $reject->notesField());
		self::assertSame(expected: 'Could not record rejection', actual: $reject->failureError());
	}//end testNotesFieldAndFailureFollowTheAction()

	/**
	 * The log context names the administration, match and failure message.
	 *
	 * @return void
	 */
	public function testLogContextNamesAdministrationMatchAndFailure(): void {
		$resolution = new MatchResolution(request: $this->request(params: ['administrationId' => 'adm-1', 'matchId' => 'm-1']), action: 'accept');

		self::assertSame(
			expected: ['administrationId' => 'adm-1', 'matchId' => 'm-1', 'exception' => 'boom'],
			actual: $resolution->logContext(exception: new RuntimeException('boom'))
		);
	}//end testLogContextNamesAdministrationMatchAndFailure()
}//end class
