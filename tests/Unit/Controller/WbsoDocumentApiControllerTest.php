<?php

/**
 * Controller tests for WbsoDocumentApiController.
 *
 * Covers REQ-WBSO-003/005/007/009 — list / show / create / file / archive
 * endpoints.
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
 * @spec openspec/changes/archive/2026-06-14-bookkeeping-wbso-sno-administratie/tasks.md#task-36
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\Shillinq\Controller\WbsoDocumentApiController;
use OCA\Shillinq\Service\WbsoDocumentService;
use OCA\Shillinq\Service\AdministrationContextService;
use OCA\Shillinq\Service\WbsoRbacResolver;
use OCP\AppFramework\Http;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @spec openspec/changes/archive/2026-06-14-bookkeeping-wbso-sno-administratie/tasks.md#task-36
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class WbsoDocumentApiControllerTest extends TestCase {

	/**
	 * Request.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest&MockObject $request;

	/**
	 * Service.
	 *
	 * @var WbsoDocumentService&MockObject
	 */
	private WbsoDocumentService&MockObject $documents;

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
	 * Mock IL10N.
	 *
	 * @var IL10N&MockObject
	 */
	private IL10N&MockObject $l10n;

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
	 * @var WbsoDocumentApiController
	 */
	private WbsoDocumentApiController $controller;

	/**
	 * Set up.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->request = $this->createMock(IRequest::class);
		$this->documents = $this->createMock(WbsoDocumentService::class);
		$this->rbac = $this->createMock(WbsoRbacResolver::class);
		$this->session = $this->createMock(IUserSession::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->l10n = $this->createMock(IL10N::class);
		$this->l10n->method('t')->willReturnCallback(static fn (string $text): string => $text);
		$this->context = $this->createMock(AdministrationContextService::class);
		$this->context->method('accessibleAdministrationIds')->willReturn(['adm-1']);
		$this->context->method('canAccess')->willReturnCallback(static fn (string $administrationId): bool => $administrationId === 'adm-1');
		$this->context->method('canPostJournalEntry')->willReturnCallback(
			fn (string $administrationId): bool => $administrationId === 'adm-1' && $this->mayPost
		);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$this->session->method('getUser')->willReturn($user);

		$this->controller = new WbsoDocumentApiController(
			request: $this->request,
			documents: $this->documents,
			rbac: $this->rbac,
			userSession: $this->session,
			logger: $this->logger,
			l10n: $this->l10n,
			administrationContext: $this->context,
		);
	}//end setUp()

	/**
	 * Index returns rows.
	 *
	 * @return void
	 */
	public function testIndexReturnsRows(): void {
		// Only `administration_id` resolves to adm-1; type / status / filedFrom
		// must fall back to their default empty strings so the controller takes
		// the unfiltered `getDocumentsByAdministration` path.
		$this->request->method('getParam')->willReturnCallback(
			static function (string $key, mixed $default = null): mixed {
				if ($key === 'administration_id') {
					return 'adm-1';
				}

				return $default;
			}
		);
		$this->rbac->method('hasAny')->willReturn(true);
		$this->documents->method('getDocumentsByAdministration')->willReturn([
			['documentNumber' => 'DOC-1', 'status' => 'draft', 'administrationId' => 'adm-1'],
		]);

		$response = $this->controller->index();
		self::assertSame(Http::STATUS_OK, $response->getStatus());
		$data = $response->getData();
		self::assertCount(1, $data['documents']);

	}//end testIndexReturnsRows()

	/**
	 * The filed range narrows the list at both ends, inclusive by date.
	 *
	 * @return void
	 */
	public function testIndexNarrowsOnFiledRange(): void {
		$params = ['administration_id' => 'adm-1', 'filedFrom' => '2026-12-05', 'filedTo' => '2026-12-20'];
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);
		$this->rbac->method('hasAny')->willReturn(true);
		$this->documents->method('getDocumentsByAdministration')->willReturn([
			['documentNumber' => 'BEFORE', 'filedAt' => '2026-12-04T23:59:00'],
			['documentNumber' => 'FIRST', 'filedAt' => '2026-12-05T00:00:00'],
			['documentNumber' => 'LAST', 'filedAt' => '2026-12-20T12:30:00'],
			['documentNumber' => 'AFTER', 'documentDate' => '2026-12-21'],
		]);

		$data = $this->controller->index()->getData();
		self::assertSame(['FIRST', 'LAST'], array_column($data['documents'], 'documentNumber'));

	}//end testIndexNarrowsOnFiledRange()

	/**
	 * A To date alone keeps everything filed on or before it.
	 *
	 * @return void
	 */
	public function testIndexNarrowsOnFiledToAlone(): void {
		$params = ['administration_id' => 'adm-1', 'filedTo' => '2026-12-10'];
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);
		$this->rbac->method('hasAny')->willReturn(true);
		$this->documents->method('getDocumentsByAdministration')->willReturn([
			['documentNumber' => 'OLD', 'filedAt' => '2026-01-01T08:00:00'],
			['documentNumber' => 'ON', 'filedAt' => '2026-12-10T17:00:00'],
			['documentNumber' => 'NEW', 'filedAt' => '2026-12-11T00:00:00'],
			['documentNumber' => 'UNDATED'],
		]);

		$data = $this->controller->index()->getData();
		self::assertSame(['OLD', 'ON'], array_column($data['documents'], 'documentNumber'));

	}//end testIndexNarrowsOnFiledToAlone()

	/**
	 * Reading another administration's document reads as not found.
	 *
	 * @return void
	 */
	public function testShowRefusesAnotherAdministration(): void {
		$this->request->method('getParam')->willReturn('adm-other');
		$this->documents->expects(self::never())->method('getDocument');

		$response = $this->controller->show(id: 'd-1');

		self::assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());

	}//end testShowRefusesAnotherAdministration()
}//end class
