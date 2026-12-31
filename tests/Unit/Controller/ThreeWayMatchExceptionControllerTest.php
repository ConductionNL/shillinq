<?php

/**
 * Unit tests for ThreeWayMatchExceptionController.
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
 * @spec openspec/specs/bookkeeping-purchase-order-3way/spec.md#req-po3w-005
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\Shillinq\Controller\ThreeWayMatchExceptionController;
use OCA\Shillinq\Service\AdministrationContextService;
use OCA\Shillinq\Service\ExceptionResolutionService;
use OCA\Shillinq\Service\ForbiddenActionException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests the three exception dispositions: accept-with-motivation, dispute and
 * reject-and-block-payment.
 *
 * All three are writes on a match record, so each is exercised for: the
 * anonymous refusal, the required administration scope, the cross-tenant 404
 * mask (ADR-005), the required matchId and free-text reason, the 2000-character
 * notes cap, the service-refusal mapping, and the no-stack-trace 500.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class ThreeWayMatchExceptionControllerTest extends TestCase {

	/**
	 * Mock IRequest.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest&MockObject $request;

	/**
	 * Mock ExceptionResolutionService (slice 08, server-authoritative).
	 *
	 * @var ExceptionResolutionService&MockObject
	 */
	private ExceptionResolutionService&MockObject $exceptions;

	/**
	 * Mock AdministrationContextService (IDOR + tenant scope).
	 *
	 * @var AdministrationContextService&MockObject
	 */
	private AdministrationContextService&MockObject $administrationContext;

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
	 * The user the session reports; null models an anonymous caller.
	 *
	 * @var IUser|null
	 */
	private ?IUser $currentUser = null;

	/**
	 * The groups the caller is in (alice is an exception approver by default).
	 *
	 * @var list<string>
	 */
	private array $groups = ['shillinq_approver'];

	private bool $isAdmin = false;

	/**
	 * The controller under test.
	 *
	 * @var ThreeWayMatchExceptionController
	 */
	private ThreeWayMatchExceptionController $controller;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->request = $this->createMock(IRequest::class);
		$this->exceptions = $this->createMock(ExceptionResolutionService::class);
		$this->administrationContext = $this->createMock(AdministrationContextService::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->currentUser = $user;

		$this->userSession->method('getUser')->willReturnCallback(
			function (): ?IUser {
				return $this->currentUser;
			}
		);

		$this->controller = new ThreeWayMatchExceptionController(
			request: $this->request,
			exceptions: $this->exceptions,
			administrationContext: $this->administrationContext,
			userSession: $this->userSession,
			logger: $this->logger,
			groupManager: $this->groupManager(),
		);

	}//end setUp()

	/**
	 * A group manager answering from $this->groups and $this->isAdmin.
	 *
	 * @return IGroupManager
	 */
	private function groupManager(): IGroupManager {
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(fn (string $uid): bool => $uid === 'alice' && $this->isAdmin);
		$groups->method('isInGroup')->willReturnCallback(fn (string $uid, string $group): bool => $uid === 'alice' && in_array($group, $this->groups, true));

		return $groups;
	}//end groupManager()

	/**
	 * A caller in no approver group cannot accept, and nothing is read or written.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-17-enforced-schema-authorization/tasks.md#2-state-guards
	 */
	public function testAcceptRefusesACallerWhoIsNoExceptionApprover(): void {
		$this->groups = ['shillinq_bookkeeper', 'shillinq_procurement_officer'];
		$this->withParams(['administrationId' => 'adm-1', 'matchId' => 'match-3', 'resolutionNotes' => 'ok']);
		$this->administrationContext->expects($this->never())->method('canAccess');
		$this->exceptions->expects($this->never())->method('acceptWithMotivation');

		$response = $this->controller->accept();

		self::assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		self::assertSame(['error' => 'Only an exception approver can accept a three-way-match exception'], $response->getData());
	}//end testAcceptRefusesACallerWhoIsNoExceptionApprover()

	/**
	 * A controller and an administrator may accept, like an approver.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-17-enforced-schema-authorization/tasks.md#2-state-guards
	 */
	public function testAControllerOrAnAdministratorMayAccept(): void {
		$this->withParams(['administrationId' => 'adm-1', 'matchId' => 'match-3', 'resolutionNotes' => 'ok']);
		$this->administrationContext->method('canAccess')->willReturn(true);
		$this->exceptions->expects($this->exactly(2))->method('acceptWithMotivation')->willReturn(['id' => 'match-3']);

		$this->groups = ['shillinq_controller'];
		self::assertSame(Http::STATUS_OK, $this->controller->accept()->getStatus());

		$this->groups = [];
		$this->isAdmin = true;
		self::assertSame(Http::STATUS_OK, $this->controller->accept()->getStatus());
	}//end testAControllerOrAnAdministratorMayAccept()

	/**
	 * Disputing and rejecting are not limited to exception approvers.
	 *
	 * @return void
	 */
	public function testDisputeAndRejectNeedNoApproverRole(): void {
		$this->groups = [];
		$this->withParams(['administrationId' => 'adm-1', 'matchId' => 'match-3', 'disputeReason' => 'wrong price', 'rejectionReason' => 'not ordered']);
		$this->administrationContext->method('canAccess')->willReturn(true);
		$this->exceptions->expects($this->once())->method('fileDispute')->willReturn(['id' => 'match-3']);
		$this->exceptions->expects($this->once())->method('rejectAndBlockPayment')->willReturn(['id' => 'match-3']);

		self::assertSame(Http::STATUS_OK, $this->controller->dispute()->getStatus());
		self::assertSame(Http::STATUS_OK, $this->controller->reject()->getStatus());
	}//end testDisputeAndRejectNeedNoApproverRole()

	/**
	 * Configure request params from a key => value map.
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
	 * Accept-with-motivation returns 200 and forwards scope, match and notes.
	 *
	 * @return void
	 */
	public function testAcceptReturns200WithUpdatedMatch(): void {
		$this->withParams(
			[
				'administrationId' => 'adm-1',
				'matchId' => 'match-3',
				'resolutionNotes' => '  price rise agreed with supplier  ',
			]
		);
		$this->administrationContext->method('canAccess')->willReturn(true);

		$seen = [];
		$this->exceptions->expects($this->once())
			->method('acceptWithMotivation')
			->willReturnCallback(
				static function (string $administrationId, string $matchId, string $resolutionNotes) use (&$seen): array {
					$seen = [$administrationId, $matchId, $resolutionNotes];
					return ['id' => $matchId, 'status' => 'accepted', 'resolutionNotes' => $resolutionNotes];
				}
			);

		$response = $this->controller->accept();

		self::assertInstanceOf(JSONResponse::class, $response);
		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame(['adm-1', 'match-3', 'price rise agreed with supplier'], $seen);
		self::assertSame('accepted', $response->getData()['status']);

	}//end testAcceptReturns200WithUpdatedMatch()

	/**
	 * An anonymous accept is refused with 401 and never reaches the service.
	 *
	 * @return void
	 */
	public function testAcceptRejectsAnonymousCaller(): void {
		$this->currentUser = null;
		$this->exceptions->expects($this->never())->method('acceptWithMotivation');

		$response = $this->controller->accept();

		self::assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		self::assertSame(['error' => 'Not logged in'], $response->getData());

	}//end testAcceptRejectsAnonymousCaller()

	/**
	 * A missing administrationId is a 400 — the disposition is never unscoped.
	 *
	 * @return void
	 */
	public function testAcceptRequiresAdministrationId(): void {
		$this->withParams(['matchId' => 'match-3', 'resolutionNotes' => 'ok']);
		$this->exceptions->expects($this->never())->method('acceptWithMotivation');

		$response = $this->controller->accept();

		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		self::assertSame(['error' => 'administrationId is required'], $response->getData());

	}//end testAcceptRequiresAdministrationId()

	/**
	 * Accepting inside another tenant's administration is masked as 404 (ADR-005).
	 *
	 * @return void
	 */
	public function testAcceptForeignAdministrationReturns404(): void {
		$this->withParams(['administrationId' => 'adm-other', 'matchId' => 'match-3', 'resolutionNotes' => 'ok']);
		$this->administrationContext->method('canAccess')->willReturn(false);
		$this->exceptions->expects($this->never())->method('acceptWithMotivation');

		$response = $this->controller->accept();

		self::assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		self::assertSame(['error' => 'Administration not found'], $response->getData());

	}//end testAcceptForeignAdministrationReturns404()

	/**
	 * A missing matchId is a 400 (a blank id would otherwise reach the service).
	 *
	 * @return void
	 */
	public function testAcceptRequiresMatchId(): void {
		$this->withParams(['administrationId' => 'adm-1', 'resolutionNotes' => 'ok']);
		$this->administrationContext->method('canAccess')->willReturn(true);
		$this->exceptions->expects($this->never())->method('acceptWithMotivation');

		$response = $this->controller->accept();

		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		self::assertSame(['error' => 'matchId is required'], $response->getData());

	}//end testAcceptRequiresMatchId()

	/**
	 * Acceptance without a motivation is refused with 400 — the motivation is the
	 * whole point of the disposition.
	 *
	 * @return void
	 */
	public function testAcceptRequiresResolutionNotes(): void {
		$this->withParams(['administrationId' => 'adm-1', 'matchId' => 'match-3', 'resolutionNotes' => '   ']);
		$this->administrationContext->method('canAccess')->willReturn(true);
		$this->exceptions->expects($this->never())->method('acceptWithMotivation');

		$response = $this->controller->accept();

		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		self::assertSame(['error' => 'resolutionNotes is required'], $response->getData());

	}//end testAcceptRequiresResolutionNotes()

	/**
	 * Over-long motivations are capped at 2000 characters, so the endpoint cannot
	 * be used as a blob store.
	 *
	 * @return void
	 */
	public function testAcceptCapsResolutionNotesAtTwoThousandCharacters(): void {
		$this->withParams(
			[
				'administrationId' => 'adm-1',
				'matchId' => 'match-3',
				'resolutionNotes' => str_repeat('x', 5000),
			]
		);
		$this->administrationContext->method('canAccess')->willReturn(true);

		$received = '';
		$this->exceptions->method('acceptWithMotivation')->willReturnCallback(
			static function (string $administrationId, string $matchId, string $resolutionNotes) use (&$received): array {
				$received = $resolutionNotes;
				return ['id' => $matchId, 'status' => 'accepted'];
			}
		);

		$response = $this->controller->accept();

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame(2000, mb_strlen($received));

	}//end testAcceptCapsResolutionNotesAtTwoThousandCharacters()

	/**
	 * An unexpected failure is logged and returns a generic 500 with no trace.
	 *
	 * @return void
	 */
	public function testAcceptUnexpectedFailureReturns500WithoutStackTrace(): void {
		$this->withParams(['administrationId' => 'adm-1', 'matchId' => 'match-3', 'resolutionNotes' => 'ok']);
		$this->administrationContext->method('canAccess')->willReturn(true);
		$this->exceptions->method('acceptWithMotivation')
			->willThrowException(new \LogicException('SQLSTATE[42S02] shillinq_match missing'));
		$this->logger->expects($this->once())->method('error');

		$response = $this->controller->accept();

		self::assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		self::assertSame(['error' => 'Could not record acceptance'], $response->getData());
		self::assertStringNotContainsStringIgnoringCase(
			'SQLSTATE',
			(string)json_encode($response->getData())
		);

	}//end testAcceptUnexpectedFailureReturns500WithoutStackTrace()

	/**
	 * F2-S6: a caller outside the approver role, or the invoice's creator, gets 403.
	 *
	 * @return void
	 */
	public function testAcceptByAnUnauthorisedApproverReturns403(): void {
		$this->withParams(['administrationId' => 'adm-1', 'matchId' => 'match-3', 'resolutionNotes' => 'ok']);
		$this->administrationContext->method('canAccess')->willReturn(true);
		$this->exceptions->method('acceptWithMotivation')
			->willThrowException(new ForbiddenActionException('The person who entered the invoice cannot accept its exception.'));

		$response = $this->controller->accept();

		self::assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		self::assertSame(
			['message' => 'The person who entered the invoice cannot accept its exception.', 'error' => 'match-action-forbidden'],
			$response->getData()
		);

	}//end testAcceptByAnUnauthorisedApproverReturns403()

	/**
	 * Filing a dispute returns 200 with both the updated match and the credit-note
	 * dispatch record.
	 *
	 * @return void
	 */
	public function testDisputeReturns200WithMatchAndDispatch(): void {
		$this->withParams(
			[
				'administrationId' => 'adm-1',
				'matchId' => 'match-3',
				'disputeReason' => 'quantity short by 4 units',
			]
		);
		$this->administrationContext->method('canAccess')->willReturn(true);

		$seen = [];
		$this->exceptions->expects($this->once())
			->method('fileDispute')
			->willReturnCallback(
				static function (string $administrationId, string $matchId, string $disputeReason) use (&$seen): array {
					$seen = [$administrationId, $matchId, $disputeReason];
					return [
						'match' => ['id' => $matchId, 'status' => 'disputed'],
						'dispatch' => ['documentType' => 'CreditNoteRequest', 'delivered' => true],
					];
				}
			);

		$response = $this->controller->dispute();

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame(['adm-1', 'match-3', 'quantity short by 4 units'], $seen);
		self::assertSame('disputed', $response->getData()['match']['status']);
		self::assertSame('CreditNoteRequest', $response->getData()['dispatch']['documentType']);

	}//end testDisputeReturns200WithMatchAndDispatch()

	/**
	 * A dispute without a reason is refused with 400.
	 *
	 * @return void
	 */
	public function testDisputeRequiresReason(): void {
		$this->withParams(['administrationId' => 'adm-1', 'matchId' => 'match-3']);
		$this->administrationContext->method('canAccess')->willReturn(true);
		$this->exceptions->expects($this->never())->method('fileDispute');

		$response = $this->controller->dispute();

		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		self::assertSame(['error' => 'disputeReason is required'], $response->getData());

	}//end testDisputeRequiresReason()

	/**
	 * Disputing inside another tenant's administration is masked as 404
	 * (ADR-005) and the exception-resolution service is never reached —
	 * proving the guard short-circuits rather than merely matching the
	 * status code.
	 *
	 * @return void
	 */
	public function testDisputeForeignAdministrationReturns404(): void {
		$this->withParams(['administrationId' => 'adm-other', 'matchId' => 'match-3', 'disputeReason' => 'short']);
		$this->administrationContext->method('canAccess')->willReturn(false);
		$this->exceptions->expects($this->never())->method('fileDispute');

		$response = $this->controller->dispute();

		self::assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		self::assertSame(['error' => 'Administration not found'], $response->getData());

	}//end testDisputeForeignAdministrationReturns404()

	/**
	 * A "not found" refusal from the service maps to 404, not 400.
	 *
	 * @return void
	 */
	public function testDisputeUnknownMatchReturns404(): void {
		$this->withParams(['administrationId' => 'adm-1', 'matchId' => 'match-3', 'disputeReason' => 'short']);
		$this->administrationContext->method('canAccess')->willReturn(true);
		$this->exceptions->method('fileDispute')
			->willThrowException(new \OCA\Shillinq\Kernel\Exception\MatchResolutionRefusedException(slug: 'match-not-found', message: 'ThreeWayMatch not found'));

		$response = $this->controller->dispute();

		self::assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		self::assertSame(['message' => 'ThreeWayMatch not found', 'error' => 'match-not-found'], $response->getData());

	}//end testDisputeUnknownMatchReturns404()

	/**
	 * Any other service refusal on dispute maps to 400 (validation).
	 *
	 * @return void
	 */
	public function testDisputeServiceRefusalReturns400(): void {
		$this->withParams(['administrationId' => 'adm-1', 'matchId' => 'match-3', 'disputeReason' => 'short']);
		$this->administrationContext->method('canAccess')->willReturn(true);
		$this->exceptions->method('fileDispute')
			->willThrowException(new \OCA\Shillinq\Kernel\Exception\MatchResolutionRefusedException(slug: 'match-not-in-exception', message: 'ThreeWayMatch is not in an exception state'));

		$response = $this->controller->dispute();

		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		self::assertSame('match-not-in-exception', $response->getData()['error']);

	}//end testDisputeServiceRefusalReturns400()

	/**
	 * A RuntimeException that is not the service's refusal is a logged 500 without its text.
	 *
	 * @return void
	 */
	public function testDisputeForeignRuntimeExceptionReturns500WithoutItsText(): void {
		$this->withParams(['administrationId' => 'adm-1', 'matchId' => 'match-3', 'disputeReason' => 'short']);
		$this->administrationContext->method('canAccess')->willReturn(true);
		$this->exceptions->method('fileDispute')
			->willThrowException(new \RuntimeException('Failed to persist ThreeWayMatch: deadlock on oc_openregister_objects'));

		$response = $this->controller->dispute();

		self::assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		self::assertStringNotContainsString('deadlock', (string) json_encode($response->getData()));

	}//end testDisputeForeignRuntimeExceptionReturns500WithoutItsText()

	/**
	 * An anonymous dispute is refused with 401 and never reaches the service.
	 *
	 * @return void
	 */
	public function testDisputeRejectsAnonymousCaller(): void {
		$this->currentUser = null;
		$this->exceptions->expects($this->never())->method('fileDispute');

		$response = $this->controller->dispute();

		self::assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());

	}//end testDisputeRejectsAnonymousCaller()

	/**
	 * Rejecting blocks payment and returns 200 with the updated match.
	 *
	 * @return void
	 */
	public function testRejectReturns200WithBlockedMatch(): void {
		$this->withParams(
			[
				'administrationId' => 'adm-1',
				'matchId' => 'match-3',
				'rejectionReason' => 'goods never delivered',
			]
		);
		$this->administrationContext->method('canAccess')->willReturn(true);

		$seen = [];
		$this->exceptions->expects($this->once())
			->method('rejectAndBlockPayment')
			->willReturnCallback(
				static function (string $administrationId, string $matchId, string $rejectionReason) use (&$seen): array {
					$seen = [$administrationId, $matchId, $rejectionReason];
					return ['id' => $matchId, 'status' => 'rejected', 'paymentBlocked' => true];
				}
			);

		$response = $this->controller->reject();

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame(['adm-1', 'match-3', 'goods never delivered'], $seen);
		self::assertTrue($response->getData()['paymentBlocked']);

	}//end testRejectReturns200WithBlockedMatch()

	/**
	 * A rejection without a reason is refused with 400.
	 *
	 * @return void
	 */
	public function testRejectRequiresReason(): void {
		$this->withParams(['administrationId' => 'adm-1', 'matchId' => 'match-3']);
		$this->administrationContext->method('canAccess')->willReturn(true);
		$this->exceptions->expects($this->never())->method('rejectAndBlockPayment');

		$response = $this->controller->reject();

		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		self::assertSame(['error' => 'rejectionReason is required'], $response->getData());

	}//end testRejectRequiresReason()

	/**
	 * Rejecting inside another tenant's administration is masked as 404 (ADR-005).
	 *
	 * @return void
	 */
	public function testRejectForeignAdministrationReturns404(): void {
		$this->withParams(['administrationId' => 'adm-other', 'matchId' => 'match-3', 'rejectionReason' => 'nope']);
		$this->administrationContext->method('canAccess')->willReturn(false);
		$this->exceptions->expects($this->never())->method('rejectAndBlockPayment');

		$response = $this->controller->reject();

		self::assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());

	}//end testRejectForeignAdministrationReturns404()

	/**
	 * A malformed matchId never reaches the service — the slug pattern rejects it
	 * as a missing id, so no forged path can pivot into another record.
	 *
	 * @return void
	 */
	public function testRejectRejectsMalformedMatchId(): void {
		$this->withParams(
			[
				'administrationId' => 'adm-1',
				'matchId' => '../../match',
				'rejectionReason' => 'nope',
			]
		);
		$this->administrationContext->method('canAccess')->willReturn(true);
		$this->exceptions->expects($this->never())->method('rejectAndBlockPayment');

		$response = $this->controller->reject();

		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		self::assertSame(['error' => 'matchId is required'], $response->getData());

	}//end testRejectRejectsMalformedMatchId()

	/**
	 * An unexpected failure on reject is logged and returns a generic 500.
	 *
	 * @return void
	 */
	public function testRejectUnexpectedFailureReturns500WithoutStackTrace(): void {
		$this->withParams(['administrationId' => 'adm-1', 'matchId' => 'match-3', 'rejectionReason' => 'nope']);
		$this->administrationContext->method('canAccess')->willReturn(true);
		$this->exceptions->method('rejectAndBlockPayment')
			->willThrowException(new \LogicException('SQLSTATE[42S02] shillinq_match missing'));
		$this->logger->expects($this->once())->method('error');

		$response = $this->controller->reject();

		self::assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		self::assertSame(['error' => 'Could not record rejection'], $response->getData());
		self::assertStringNotContainsStringIgnoringCase(
			'SQLSTATE',
			(string)json_encode($response->getData())
		);

	}//end testRejectUnexpectedFailureReturns500WithoutStackTrace()

	/**
	 * An anonymous reject is refused with 401 and never reaches the service.
	 *
	 * @return void
	 */
	public function testRejectRejectsAnonymousCaller(): void {
		$this->currentUser = null;
		$this->exceptions->expects($this->never())->method('rejectAndBlockPayment');

		$response = $this->controller->reject();

		self::assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());

	}//end testRejectRejectsAnonymousCaller()

	// phpcs:enable CustomSniffs.Functions.NamedParameters
	/**
	 * Each action's failure body and log line, its reason body, and the trimmed
	 * scope and capped notes passed to the service.
	 *
	 * @return void
	 */
	public function testEveryActionsBodiesLogAndArguments(): void {
		$long = ' ' . str_repeat('é', 2005) . ' ';
		$this->withParams(
			[
				'administrationId' => ' adm-1 ',
				'matchId' => ' match-3 ',
				'resolutionNotes' => $long,
				'disputeReason' => $long,
				'rejectionReason' => $long,
			]
		);
		$this->administrationContext->method('canAccess')->with('adm-1')->willReturn(true);
		$capped = str_repeat('é', 2000);
		$boom = new \LogicException('boom');
		$this->exceptions->expects($this->once())->method('acceptWithMotivation')->with('adm-1', 'match-3', $capped)->willThrowException($boom);
		$this->exceptions->expects($this->once())->method('fileDispute')->with('adm-1', 'match-3', $capped)->willThrowException($boom);
		$this->exceptions->expects($this->once())->method('rejectAndBlockPayment')->with('adm-1', 'match-3', $capped)->willThrowException($boom);
		$logged = [];
		$this->logger->method('error')->willReturnCallback(
			static function (string $message, array $context) use (&$logged): void {
				$logged[] = [$message, $context];
			}
		);

		self::assertSame(['error' => 'Could not record acceptance'], $this->controller->accept()->getData());
		self::assertSame(['error' => 'Could not file dispute'], $this->controller->dispute()->getData());
		self::assertSame(['error' => 'Could not record rejection'], $this->controller->reject()->getData());

		$context = ['administrationId' => 'adm-1', 'matchId' => 'match-3', 'exception' => 'boom'];
		self::assertSame(
			[
				['ThreeWayMatchExceptionController: accept failed', $context],
				['ThreeWayMatchExceptionController: dispute failed', $context],
				['ThreeWayMatchExceptionController: reject failed', $context],
			],
			$logged
		);

	}//end testEveryActionsBodiesLogAndArguments()

	/**
	 * The reason bodies of dispute and reject, and a refused administration
	 * answered before the match or reason is checked.
	 *
	 * @return void
	 */
	public function testReasonBodiesAndCheckOrder(): void {
		$params = ['administrationId' => 'adm-1', 'matchId' => 'match-3'];
		$this->request->method('getParam')->willReturnCallback(
			static function (string $key, mixed $default = null) use (&$params): mixed {
				return ($params[$key] ?? $default);
			}
		);
		$access = true;
		$this->administrationContext->method('canAccess')->willReturnCallback(
			static function () use (&$access): bool {
				return $access;
			}
		);
		$this->exceptions->expects($this->never())->method($this->anything());

		self::assertSame(['error' => 'disputeReason is required'], $this->controller->dispute()->getData());
		self::assertSame(['error' => 'rejectionReason is required'], $this->controller->reject()->getData());

		$access = false;
		$params = ['administrationId' => 'adm-1'];
		$response = $this->controller->reject();
		self::assertSame([Http::STATUS_NOT_FOUND, ['error' => 'Administration not found']], [$response->getStatus(), $response->getData()]);

		$params = ['administrationId' => 'a b', 'matchId' => 'x'];
		self::assertSame(['error' => 'administrationId is required'], $this->controller->dispute()->getData());

	}//end testReasonBodiesAndCheckOrder()
}//end class
