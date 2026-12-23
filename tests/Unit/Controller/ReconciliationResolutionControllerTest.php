<?php

/**
 * Unit tests for ReconciliationResolutionController.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-reconciliation-reports/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\Shillinq\Controller\ReconciliationResolutionController;
use OCA\Shillinq\Service\ReconciliationResolutionService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Covers the bulk unmatched-item resolution endpoint (REQ-REC-008).
 *
 * Asserts the payload validation (classification allow-list + mandatory
 * audit reason), the authenticated-session guard, the per-id failure
 * isolation that must not short-circuit the batch, and the actor stamping
 * that comes from the session rather than the request body.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class ReconciliationResolutionControllerTest extends TestCase {

	/**
	 * Mock IRequest.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest&MockObject $request;

	/**
	 * Mock ReconciliationResolutionService.
	 *
	 * @var ReconciliationResolutionService&MockObject
	 */
	private ReconciliationResolutionService&MockObject $service;

	/**
	 * Mock IUserSession.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $userSession;

	/**
	 * Mock LoggerInterface.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Mock IL10N.
	 *
	 * @var IL10N&MockObject
	 */
	private IL10N&MockObject $l10n;

	/**
	 * Set up shared fixtures — authenticated as `alice` by default.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->request = $this->createMock(IRequest::class);
		$this->service = $this->createMock(ReconciliationResolutionService::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->l10n = $this->createMock(IL10N::class);
		$this->l10n->method('t')->willReturnCallback(static fn (string $text): string => $text);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->userSession->method('getUser')->willReturn($user);

	}//end setUp()

	/**
	 * Configure the request params from a key => value map.
	 *
	 * @param array<string,mixed> $map Param map.
	 *
	 * @return void
	 */
	private function withParams(array $map): void {
		$this->request->method('getParam')->willReturnCallback(
			static function (string $key, mixed $default = null) use ($map): mixed {
				return ($map[$key] ?? $default);
			}
		);

	}//end withParams()

	/**
	 * Build the controller over the current mocks.
	 *
	 * @return ReconciliationResolutionController
	 */
	private function controller(): ReconciliationResolutionController {
		return new ReconciliationResolutionController(
			$this->request,
			$this->service,
			$this->userSession,
			$this->logger,
			$this->l10n,
		);

	}//end controller()

	/**
	 * bulkResolve() applies the same classification + reason to every id and
	 * reports the applied count with HTTP 200 (REQ-REC-008).
	 *
	 * @return void
	 */
	public function testBulkResolveAppliesClassificationToEveryMatch(): void {
		$this->withParams(
			[
				'matchIds' => ['m-1', 'm-2', 'm-3'],
				'resolutionStatus' => 'timing',
				'resolutionReason' => 'cheque cleared next period',
			]
		);
		$seen = [];
		$this->service->expects($this->exactly(3))
			->method('resolveMatch')
			->willReturnCallback(
				static function (
					string $reconId,
					string $matchId,
					array $decision,
					string $actor
				) use (&$seen): array {
					$resolutionStatus = $decision['status'];
					$resolutionReason = $decision['reason'];
					self::assertSame('rec-1', $reconId);
					self::assertSame('timing', $resolutionStatus);
					self::assertSame('cheque cleared next period', $resolutionReason);
					self::assertSame('alice', $actor);
					$seen[] = $matchId;
					return ['id' => $matchId, 'resolutionStatus' => $resolutionStatus];
				}
			);

		$response = $this->controller()->bulkResolve('rec-1');

		self::assertInstanceOf(JSONResponse::class, $response);
		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame(['applied' => 3, 'failed' => []], $response->getData());
		self::assertSame(['m-1', 'm-2', 'm-3'], $seen);

	}//end testBulkResolveAppliesClassificationToEveryMatch()

	/**
	 * A failure on one id is surfaced under `failed` without short-circuiting
	 * the rest of the batch — and the surfaced text is the localized generic
	 * message for the exception *type*, not the raw exception message.
	 *
	 * The raw text is only written to the server log. Contract changed
	 * deliberately: this map previously carried `$e->getMessage()` verbatim
	 * inside a 200 body, which is the same information-leak class already
	 * closed across ~30 other endpoints in this app.
	 *
	 * @return void
	 */
	public function testBulkResolveIsolatesPerIdFailures(): void {
		$this->withParams(
			[
				'matchIds' => ['m-1', 'm-locked', 'm-3'],
				'resolutionStatus' => 'matched',
				'resolutionReason' => 'manual tie-out',
			]
		);
		$this->service->method('resolveMatch')->willReturnCallback(
			static function (
				string $reconId,
				string $matchId,
				array $decision,
				string $actor
			): array {
				if ($matchId === 'm-locked') {
					throw new \DomainException('reconciliation rec-1 is closed');
				}

				return ['id' => $matchId];
			}
		);

		$logged = [];
		$this->logger->expects($this->once())
			->method('error')
			->willReturnCallback(
				static function (mixed $message, array $context = []) use (&$logged): void {
					$logged = $context;
				}
			);

		$response = $this->controller()->bulkResolve('rec-1');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		$data = $response->getData();
		self::assertSame(2, $data['applied']);
		self::assertSame(
			['m-locked' => 'Unable to resolve a match on a locked reconciliation'],
			$data['failed']
		);

		// The raw service text must not survive anywhere in the 200 body.
		self::assertStringNotContainsString(
			'reconciliation rec-1 is closed',
			(string)json_encode($data)
		);

		// ...but it must still be recoverable from the server log.
		self::assertSame('reconciliation rec-1 is closed', $logged['exception']);
		self::assertSame('m-locked', $logged['matchId']);

	}//end testBulkResolveIsolatesPerIdFailures()

	/**
	 * A missing match inside a batch reports the generic not-found message and
	 * leaks neither the raw text nor the internals it carries.
	 *
	 * @return void
	 */
	public function testBulkResolveMasksMissingMatchText(): void {
		$this->withParams(
			[
				'matchIds' => ['m-gone'],
				'resolutionStatus' => 'timing',
				'resolutionReason' => 'in transit',
			]
		);
		$this->service->method('resolveMatch')->willThrowException(
			new \OutOfBoundsException('ReconciliationMatch m-gone absent from register 42')
		);

		$this->logger->expects($this->once())->method('error');

		$response = $this->controller()->bulkResolve('rec-1');

		$data = $response->getData();
		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame(0, $data['applied']);
		self::assertSame(
			['m-gone' => 'Unable to find the reconciliation match'],
			$data['failed']
		);
		self::assertStringNotContainsString('register 42', (string)json_encode($data));

	}//end testBulkResolveMasksMissingMatchText()

	/**
	 * An unexpected infrastructure failure (the shape that carries SQL state,
	 * class names and file paths) is reduced to a generic message before it
	 * reaches the 200 body.
	 *
	 * @return void
	 */
	public function testBulkResolveMasksUnexpectedFailureText(): void {
		$this->withParams(
			[
				'matchIds' => ['m-1'],
				'resolutionStatus' => 'adjustment',
				'resolutionReason' => 'write-off',
			]
		);
		$this->service->method('resolveMatch')->willThrowException(
			new \RuntimeException(
				'SQLSTATE[42S02]: Base table oc_shillinq_recon_match missing in /var/www/lib/Db/Mapper.php'
			)
		);

		$this->logger->expects($this->once())->method('error');

		$response = $this->controller()->bulkResolve('rec-1');

		$data = $response->getData();
		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame(0, $data['applied']);
		self::assertSame(['m-1' => 'Unable to resolve this match'], $data['failed']);

		$encoded = (string)json_encode($data);
		self::assertStringNotContainsStringIgnoringCase('SQLSTATE', $encoded);
		self::assertStringNotContainsStringIgnoringCase('/var/www', $encoded);
		self::assertStringNotContainsStringIgnoringCase('oc_shillinq_recon_match', $encoded);

	}//end testBulkResolveMasksUnexpectedFailureText()

	/**
	 * Blank ids inside the array are skipped without counting as applied or
	 * failed.
	 *
	 * @return void
	 */
	public function testBulkResolveSkipsBlankIds(): void {
		$this->withParams(
			[
				'matchIds' => ['m-1', '   ', ''],
				'resolutionStatus' => 'pending',
				'resolutionReason' => 'awaiting supplier',
			]
		);
		$this->service->expects($this->once())
			->method('resolveMatch')
			->willReturn(['id' => 'm-1']);

		$response = $this->controller()->bulkResolve('rec-1');

		self::assertSame(['applied' => 1, 'failed' => []], $response->getData());

	}//end testBulkResolveSkipsBlankIds()

	/**
	 * An empty reconId (path parameter) is rejected with HTTP 400.
	 *
	 * @return void
	 */
	public function testBulkResolveMissingReconIdReturns400(): void {
		$this->withParams([]);
		$this->service->expects($this->never())->method('resolveMatch');

		$response = $this->controller()->bulkResolve('   ');

		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		self::assertSame('reconId is required', $response->getData()['error']);

	}//end testBulkResolveMissingReconIdReturns400()

	/**
	 * A non-array matchIds payload is rejected with HTTP 400.
	 *
	 * @return void
	 */
	public function testBulkResolveNonArrayMatchIdsReturns400(): void {
		$this->withParams(
			[
				'matchIds' => 'm-1',
				'resolutionStatus' => 'matched',
				'resolutionReason' => 'manual tie-out',
			]
		);
		$this->service->expects($this->never())->method('resolveMatch');

		$response = $this->controller()->bulkResolve('rec-1');

		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		self::assertSame('matchIds must be a non-empty array', $response->getData()['error']);

	}//end testBulkResolveNonArrayMatchIdsReturns400()

	/**
	 * A classification outside the REQ-REC-004 allow-list is rejected with
	 * HTTP 400 — the endpoint uses an allow-list, not a deny-list.
	 *
	 * @return void
	 */
	public function testBulkResolveRejectsUnknownClassification(): void {
		$this->withParams(
			[
				'matchIds' => ['m-1'],
				'resolutionStatus' => 'written-off',
				'resolutionReason' => 'manager said so',
			]
		);
		$this->service->expects($this->never())->method('resolveMatch');

		$response = $this->controller()->bulkResolve('rec-1');

		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		self::assertStringContainsString('resolutionStatus must be one of', $response->getData()['error']);

	}//end testBulkResolveRejectsUnknownClassification()

	/**
	 * The audit reason is mandatory — a blank one is HTTP 400 (REQ-REC-004).
	 *
	 * @return void
	 */
	public function testBulkResolveRequiresAuditReason(): void {
		$this->withParams(
			[
				'matchIds' => ['m-1'],
				'resolutionStatus' => 'adjustment',
				'resolutionReason' => '   ',
			]
		);
		$this->service->expects($this->never())->method('resolveMatch');

		$response = $this->controller()->bulkResolve('rec-1');

		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		self::assertStringContainsString('resolutionReason is required', $response->getData()['error']);

	}//end testBulkResolveRequiresAuditReason()

	/**
	 * An unauthenticated caller with an otherwise valid payload is refused —
	 * the guard throws rather than writing with a 'system' actor.
	 *
	 * @return void
	 */
	public function testBulkResolveWithoutSessionIsForbidden(): void {
		$this->userSession = $this->createMock(IUserSession::class);
		$this->userSession->method('getUser')->willReturn(null);
		$this->withParams(
			[
				'matchIds' => ['m-1'],
				'resolutionStatus' => 'matched',
				'resolutionReason' => 'manual tie-out',
			]
		);
		$this->service->expects($this->never())->method('resolveMatch');

		$this->expectException(OCSForbiddenException::class);

		$this->controller()->bulkResolve('rec-1');

	}//end testBulkResolveWithoutSessionIsForbidden()

	// phpcs:enable CustomSniffs.Functions.NamedParameters
	/**
	 * F2-S4: match ids alone go to the service in one call, de-duplicated,
	 * and failures come back as safe messages.
	 *
	 * @return void
	 */
	public function testBulkResolveMatchesTakesMatchIdsOnly(): void {
		$this->withParams(
			[
				'matchIds' => ['a', ' b ', '', 'a'],
				'resolutionStatus' => 'timing',
				'resolutionReason' => 'Betaling onderweg',
			]
		);
		$this->service->expects(self::once())->method('resolveMatches')
			->with(['a', 'b'], 'timing', 'Betaling onderweg', 'alice')
			->willReturn(['applied' => 1, 'failed' => ['b' => new \OutOfBoundsException('reconciliation recon-9 not found')]]);

		$response = $this->controller()->bulkResolveMatches();

		self::assertSame(200, $response->getStatus());
		self::assertSame(
			['applied' => 1, 'failed' => ['b' => 'Unable to find the reconciliation match']],
			$response->getData()
		);

	}//end testBulkResolveMatchesTakesMatchIdsOnly()

	/**
	 * The match-id bulk call needs a reason.
	 *
	 * @return void
	 */
	public function testBulkResolveMatchesRequiresAReason(): void {
		$this->withParams(['matchIds' => ['a'], 'resolutionStatus' => 'timing', 'resolutionReason' => ' ']);
		$this->service->expects(self::never())->method('resolveMatches');

		self::assertSame(400, $this->controller()->bulkResolveMatches()->getStatus());

	}//end testBulkResolveMatchesRequiresAReason()

	/**
	 * The match-id bulk call refuses a missing or empty matchIds list before anything else.
	 *
	 * @return void
	 */
	public function testBulkResolveMatchesRefusesAnEmptyOrMissingList(): void {
		$this->service->expects(self::never())->method('resolveMatches');

		$matchIds = null;
		$this->request->method('getParam')->willReturnCallback(
			static function (string $key, mixed $default = null) use (&$matchIds): mixed {
				return ['matchIds' => $matchIds, 'resolutionStatus' => 'timing', 'resolutionReason' => 'Betaling onderweg'][$key] ?? $default;
			}
		);

		foreach ([[], 'a,b', null] as $matchIds) {
			$response = $this->controller()->bulkResolveMatches();

			self::assertSame(400, $response->getStatus(), var_export($matchIds, true));
			self::assertSame(['error' => 'matchIds must be a non-empty array'], $response->getData());
		}

	}//end testBulkResolveMatchesRefusesAnEmptyOrMissingList()

	/**
	 * resolve(): the id and payload refusals in order, then the forbidden
	 * session; nothing reaches the service.
	 *
	 * @return void
	 */
	public function testResolveRefusals(): void {
		$params = [];
		$this->request->method('getParam')->willReturnCallback(
			static function (string $key, mixed $default = null) use (&$params): mixed {
				return ($params[$key] ?? $default);
			}
		);
		$this->service->expects($this->never())->method('resolveMatch');
		$controller = $this->controller();

		self::assertSame(['error' => 'reconId and matchId are required'], $controller->resolve(' ', 'm-1')->getData());
		self::assertSame(['error' => 'reconId and matchId are required'], $controller->resolve('r-1', ' ')->getData());
		self::assertSame(
			['error' => 'resolutionStatus must be one of: matched, timing, pending, adjustment'],
			$controller->resolve('r-1', 'm-1')->getData()
		);
		$params = ['resolutionStatus' => ' timing '];
		self::assertSame(
			['error' => 'resolutionReason is required (audit-trailed per REQ-REC-004)'],
			$controller->resolve('r-1', 'm-1')->getData()
		);

		$params = ['resolutionStatus' => 'timing', 'resolutionReason' => 'bank delay'];
		$anonymous = $this->createMock(IUserSession::class);
		$anonymous->method('getUser')->willReturn(null);
		$this->userSession = $anonymous;
		$this->expectException(\OCP\AppFramework\OCS\OCSForbiddenException::class);
		$this->controller()->resolve('r-1', 'm-1');

	}//end testResolveRefusals()

	/**
	 * resolve(): the trimmed arguments and actor reach the service; each
	 * failure kind has its own body, status and log line.
	 *
	 * @return void
	 */
	public function testResolveOutcomesAndLogLines(): void {
		$this->withParams(['resolutionStatus' => ' matched ', 'resolutionReason' => ' same amount ']);
		$this->service->expects($this->exactly(4))->method('resolveMatch')
			->with('r-1', 'm-1', ['status' => 'matched', 'reason' => 'same amount'], 'alice')
			->willReturnOnConsecutiveCalls(
				['id' => 'm-1', 'resolutionStatus' => 'matched'],
				self::throwException(new \OutOfBoundsException('no m-1')),
				self::throwException(new \DomainException('locked')),
				self::throwException(new \LogicException('db'))
			);
		$logged = [];
		$this->logger->method('error')->willReturnCallback(
			static function (string $message, array $context) use (&$logged): void {
				$logged[] = [$message, $context];
			}
		);
		$controller = $this->controller();
		$answer = static function ($response): array {
			return [$response->getStatus(), $response->getData()];
		};

		self::assertSame([200, ['id' => 'm-1', 'resolutionStatus' => 'matched']], $answer($controller->resolve(' r-1 ', ' m-1 ')));
		self::assertSame(
			[404, ['message' => 'Unable to find the reconciliation match', 'error' => 'reconciliation-match-not-found']],
			$answer($controller->resolve('r-1', 'm-1'))
		);
		self::assertSame(
			[409, ['message' => 'Unable to resolve a match on a locked reconciliation', 'error' => 'reconciliation-match-locked']],
			$answer($controller->resolve('r-1', 'm-1'))
		);
		self::assertSame([500, ['error' => 'resolution failed; see server log']], $answer($controller->resolve('r-1', 'm-1')));

		$context = static fn (string $e): array => ['reconId' => 'r-1', 'matchId' => 'm-1', 'exception' => $e];
		self::assertSame(
			[
				['ReconciliationResolutionController: resolve target not found', $context('no m-1')],
				['ReconciliationResolutionController: resolve rejected by domain rule', $context('locked')],
				['ReconciliationResolutionController: resolve failed', $context('db')],
			],
			$logged
		);

	}//end testResolveOutcomesAndLogLines()

	/**
	 * bulkResolve(): the per-match log line and the tally body.
	 *
	 * @return void
	 */
	public function testBulkResolveLogLineAndTally(): void {
		$this->withParams(['matchIds' => [' m-1 ', 'm-2', ''], 'resolutionStatus' => 'pending', 'resolutionReason' => 'wait']);
		$this->service->method('resolveMatch')->willReturnCallback(
			static function (string $reconId, string $matchId): array {
				if ($matchId === 'm-2') {
					throw new \DomainException('locked');
				}

				return [];
			}
		);
		$this->logger->expects($this->once())->method('error')->with(
			'ReconciliationResolutionController: bulk resolve failed for one match',
			['reconId' => 'r-1', 'matchId' => 'm-2', 'exception' => 'locked']
		);

		$response = $this->controller()->bulkResolve(' r-1 ');

		self::assertSame(
			[200, ['applied' => 1, 'failed' => ['m-2' => 'Unable to resolve a match on a locked reconciliation']]],
			[$response->getStatus(), $response->getData()]
		);

	}//end testBulkResolveLogLineAndTally()
}//end class
