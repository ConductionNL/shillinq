<?php

/**
 * Tail coverage for WbsoDocumentApiController::show().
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\Shillinq\Controller\WbsoDocumentApiController;
use OCA\Shillinq\Kernel\Contracts\AdministrationContextServiceInterface;
use OCA\Shillinq\Kernel\Contracts\WbsoDocumentServiceInterface;
use OCA\Shillinq\Kernel\Contracts\WbsoRbacResolverInterface;
use OCP\AppFramework\Http;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A document the caller may read is returned as-is with 200; an absent one is a 404.
 */
#[CoversClass(\OCA\Shillinq\Controller\WbsoDocumentApiController::class)]
#[UsesClass(\OCA\Shillinq\Controller\WbsoActionGuard::class)]
#[UsesClass(\OCA\Shillinq\Controller\WbsoCallerCheck::class)]
#[UsesClass(\OCA\Shillinq\Controller\WbsoAdministrationScope::class)]
final class WbsoDocumentApiControllerCoverageTailTest extends TestCase {

	/**
	 * The controller over a document service and a caller in adm-1.
	 *
	 * @param WbsoDocumentServiceInterface $documents The documents.
	 *
	 * @return WbsoDocumentApiController
	 */
	private function controller(WbsoDocumentServiceInterface $documents): WbsoDocumentApiController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($key === 'administration_id' ? 'adm-1' : $default)
		);
		$rbac = $this->createMock(WbsoRbacResolverInterface::class);
		$rbac->method('hasAny')->willReturn(true);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => $text);
		$context = $this->createMock(AdministrationContextServiceInterface::class);
		$context->method('accessibleAdministrationIds')->willReturn(['adm-1']);
		$context->method('canAccess')->willReturnCallback(static fn (string $id): bool => $id === 'adm-1');

		return new WbsoDocumentApiController(
			request: $request,
			documents: $documents,
			rbac: $rbac,
			userSession: $session,
			logger: $this->createMock(LoggerInterface::class),
			l10n: $l10n,
			administrationContext: $context,
		);
	}//end controller()

	/**
	 * A found document is the 200 body.
	 *
	 * @return void
	 */
	public function testAFoundDocumentIsReturned(): void {
		$row = ['id' => 'd-1', 'documentNumber' => 'DOC-1', 'status' => 'filed'];
		$documents = $this->createMock(WbsoDocumentServiceInterface::class);
		$documents->expects(self::once())->method('getDocument')->with('adm-1', 'd-1')->willReturn($row);

		$response = $this->controller($documents)->show(id: 'd-1');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame($row, $response->getData());
	}//end testAFoundDocumentIsReturned()

	/**
	 * An absent document is a 404.
	 *
	 * @return void
	 */
	public function testAnAbsentDocumentIsNotFound(): void {
		$documents = $this->createMock(WbsoDocumentServiceInterface::class);
		$documents->method('getDocument')->willReturn(null);

		$response = $this->controller($documents)->show(id: 'd-2');

		self::assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		self::assertSame(['error' => 'Document not found'], $response->getData());
	}//end testAnAbsentDocumentIsNotFound()
}//end class
