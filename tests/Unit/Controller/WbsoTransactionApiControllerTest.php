<?php

/**
 * Controller tests for WbsoTransactionApiController.
 *
 * Covers REQ-WBSO-002/005/008 — list / create / post / reverse with role
 * enforcement (REQ-WBSO-005).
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
 * @spec openspec/changes/archive/2026-06-14-bookkeeping-wbso-sno-administratie/tasks.md#task-35
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\Shillinq\Controller\WbsoTransactionApiController;
use OCA\Shillinq\Service\AdministrationContextService;
use OCA\Shillinq\Service\WbsoRbacResolver;
use OCA\Shillinq\Service\WbsoTransactionService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @spec openspec/changes/archive/2026-06-14-bookkeeping-wbso-sno-administratie/tasks.md#task-35
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class WbsoTransactionApiControllerTest extends TestCase {

	/**
	 * Request.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest&MockObject $request;

	/**
	 * Service.
	 *
	 * @var WbsoTransactionService&MockObject
	 */
	private WbsoTransactionService&MockObject $transactions;

	/**
	 * Rbac.
	 *
	 * @var WbsoRbacResolver&MockObject
	 */
	private WbsoRbacResolver&MockObject $rbac;

	/**
	 * Session.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $session;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Memberships: the caller is a member of adm-1 only.
	 *
	 * @var AdministrationContextService&MockObject
	 */
	private AdministrationContextService&MockObject $context;

	/**
	 * Whether the caller's adm-1 membership grants posting.
	 *
	 * @var boolean
	 */
	private bool $mayPost = true;

	/**
	 * Controller.
	 *
	 * @var WbsoTransactionApiController
	 */
	private WbsoTransactionApiController $controller;

	/**
	 * Set up.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->request = $this->createMock(IRequest::class);
		$this->transactions = $this->createMock(WbsoTransactionService::class);
		$this->rbac = $this->createMock(WbsoRbacResolver::class);
		$this->session = $this->createMock(IUserSession::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->context = $this->createMock(AdministrationContextService::class);
		$this->context->method('accessibleAdministrationIds')->willReturn(['adm-1']);
		$this->context->method('canAccess')->willReturnCallback(static fn (string $administrationId): bool => $administrationId === 'adm-1');
		$this->context->method('canPostJournalEntry')->willReturnCallback(
			fn (string $administrationId): bool => $administrationId === 'adm-1' && $this->mayPost
		);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->session->method('getUser')->willReturn($user);

		$this->controller = new WbsoTransactionApiController(
			request: $this->request,
			transactions: $this->transactions,
			rbac: $this->rbac,
			userSession: $this->session,
			logger: $this->logger,
			administrationContext: $this->context,
		);
	}//end setUp()

	/**
	 * Index returns 200 with rows.
	 *
	 * @return void
	 */
	public function testIndexReturnsRows(): void {
		$this->request->method('getParam')->willReturn('adm-1');
		$this->rbac->method('hasAny')->willReturn(true);
		$this->transactions->method('listTransactions')->willReturn([
			['id' => 'tx-1', 'transactionNumber' => 'INV-1', 'amount' => 100.0, 'status' => 'draft'],
		]);

		$response = $this->controller->index();
		self::assertSame(Http::STATUS_OK, $response->getStatus());
		$data = $response->getData();
		self::assertCount(1, $data['transactions']);
		self::assertFalse($data['canCreate'], 'the ledger list offers no create');

	}//end testIndexReturnsRows()

	/**
	 * Reading another administration's transactions reads as not found.
	 *
	 * @return void
	 */
	public function testIndexRefusesAnotherAdministration(): void {
		$this->request->method('getParam')->willReturn('adm-other');
		$this->transactions->expects(self::never())->method('listTransactions');

		$response = $this->controller->index();

		self::assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());

	}//end testIndexRefusesAnotherAdministration()
	/**
	 * Show answers the transaction with 200, and an unknown one with 404.
	 *
	 * @return void
	 */
	public function testShowReturnsTheTransactionOrNotFound(): void {
		$this->request->method('getParam')->willReturn('adm-1');
		$this->rbac->method('hasAny')->willReturn(true);
		$this->transactions->method('getTransaction')->willReturnCallback(
			static fn (string $administrationId, string $transactionId): ?array => $transactionId === 'tx-1' ? ['id' => 'tx-1', 'administrationId' => $administrationId] : null
		);

		$found = $this->controller->show('tx-1');
		self::assertSame(Http::STATUS_OK, $found->getStatus());
		self::assertSame(['id' => 'tx-1', 'administrationId' => 'adm-1'], $found->getData());

		$missing = $this->controller->show('tx-2');
		self::assertSame(Http::STATUS_NOT_FOUND, $missing->getStatus());

	}//end testShowReturnsTheTransactionOrNotFound()
}//end class
