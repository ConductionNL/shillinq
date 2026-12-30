<?php

/**
 * Unit tests for WbsoActionGuard.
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

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\Shillinq\Controller\WbsoActionGuard;
use OCA\Shillinq\Controller\WbsoAdministrationScope;
use OCA\Shillinq\Controller\WbsoCallerCheck;
use OCA\Shillinq\Kernel\Contracts\AdministrationContextServiceInterface;
use OCA\Shillinq\Kernel\Contracts\WbsoRbacResolverInterface;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins the WBSO access steps: authentication, role, administration, posting.
 */
#[CoversClass(\OCA\Shillinq\Controller\WbsoActionGuard::class)]
#[UsesClass(\OCA\Shillinq\Controller\WbsoCallerCheck::class)]
#[UsesClass(\OCA\Shillinq\Controller\WbsoAdministrationScope::class)]
final class WbsoActionGuardTest extends TestCase {

	/**
	 * Build the guard.
	 *
	 * @param bool        $loggedIn Whether a user is in session.
	 * @param bool        $hasRole  Whether the caller holds a role.
	 * @param string|null $adminId  The requested administration id.
	 * @param bool        $canPost  Whether the caller may post.
	 *
	 * @return WbsoActionGuard
	 */
	private function guard(bool $loggedIn, bool $hasRole, ?string $adminId, bool $canPost): WbsoActionGuard {
		$session = $this->createStub(IUserSession::class);
		$session->method('getUser')->willReturn($loggedIn === true ? $this->createStub(IUser::class) : null);
		$rbac = $this->createStub(WbsoRbacResolverInterface::class);
		$rbac->method('hasAny')->willReturn($hasRole);

		$request = $this->createStub(IRequest::class);
		$request->method('getParam')->willReturn($adminId ?? '');
		$context = $this->createStub(AdministrationContextServiceInterface::class);
		$context->method('accessibleAdministrationIds')->willReturn([]);
		$context->method('canAccess')->willReturn(true);
		$context->method('canPostJournalEntry')->willReturn($canPost);

		return new WbsoActionGuard(
			caller: new WbsoCallerCheck(userSession: $session, rbac: $rbac),
			scope: new WbsoAdministrationScope(request: $request, administrationContext: $context),
		);

	}//end guard()

	/**
	 * Book refuses without posting rights, passes the id with them, and
	 * forwards the write refusal unchanged.
	 *
	 * @return void
	 */
	public function testBook(): void {
		$denied = $this->guard(loggedIn: true, hasRole: true, adminId: 'adm-1', canPost: false)->book(roles: ['r'], refusal: 'no');
		self::assertInstanceOf(JSONResponse::class, $denied);
		self::assertSame(403, $denied->getStatus());
		self::assertSame(['error' => 'Posting rights in this administration required'], $denied->getData());

		self::assertSame('adm-1', $this->guard(loggedIn: true, hasRole: true, adminId: 'adm-1', canPost: true)->book(roles: ['r'], refusal: 'no'));

		$noRole = $this->guard(loggedIn: true, hasRole: false, adminId: 'adm-1', canPost: true)->book(roles: ['r'], refusal: 'Role needed');
		self::assertInstanceOf(JSONResponse::class, $noRole);
		self::assertSame(['error' => 'Role needed'], $noRole->getData());

	}//end testBook()

	/**
	 * Read refuses anonymous callers and masks a missing administration.
	 *
	 * @return void
	 */
	public function testRead(): void {
		$anon = $this->guard(loggedIn: false, hasRole: true, adminId: 'adm-1', canPost: true)->read();
		self::assertInstanceOf(JSONResponse::class, $anon);
		self::assertSame(401, $anon->getStatus());

		$none = $this->guard(loggedIn: true, hasRole: true, adminId: null, canPost: true)->read();
		self::assertInstanceOf(JSONResponse::class, $none);
		self::assertSame(404, $none->getStatus());

		self::assertSame('adm-2', $this->guard(loggedIn: true, hasRole: false, adminId: 'adm-2', canPost: false)->read());

	}//end testRead()
}//end class
