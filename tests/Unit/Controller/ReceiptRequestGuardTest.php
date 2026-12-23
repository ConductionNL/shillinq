<?php

/**
 * ReceiptRequestGuardTest — the receipt request guard checks login, id and administration.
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

use OCA\Shillinq\Controller\ReceiptNames;
use OCA\Shillinq\Controller\ReceiptRequestGuard;
use OCA\Shillinq\Controller\ReceiptRequestScope;
use OCA\Shillinq\Kernel\Contracts\AdministrationContextServiceInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Controller\ReceiptRequestGuard.
 */
#[CoversClass(ReceiptRequestGuard::class)]
#[UsesClass(ReceiptRequestScope::class)]
#[UsesClass(ReceiptNames::class)]
final class ReceiptRequestGuardTest extends TestCase {

	/**
	 * A guard for the given session user, administration parameter and access answer.
	 *
	 * @param bool $loggedIn Whether a user is logged in.
	 * @param string $administrationId The administrationId parameter.
	 * @param bool $canAccess Whether the user may access the administration.
	 *
	 * @return ReceiptRequestGuard
	 */
	private function guard(bool $loggedIn, string $administrationId, bool $canAccess): ReceiptRequestGuard {
		$session = $this->createMock(originalClassName: IUserSession::class);
		$user = null;
		if ($loggedIn === true) {
			$user = $this->createMock(originalClassName: IUser::class);
		}

		$session->method('getUser')->willReturn($user);

		$context = $this->createMock(originalClassName: AdministrationContextServiceInterface::class);
		$context->method('canAccess')->willReturn($canAccess);

		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ([$key => $default, 'administrationId' => $administrationId][$key])
		);

		return new ReceiptRequestGuard(userSession: $session, scope: new ReceiptRequestScope(request: $request, administrationContext: $context));
	}//end guard()

	/**
	 * Without a logged-in user a new receipt is refused with 401.
	 *
	 * @return void
	 */
	public function testNewReceiptRefusesAnonymousUsers(): void {
		$result = $this->guard(loggedIn: false, administrationId: 'adm-1', canAccess: true)->newReceipt();

		self::assertInstanceOf(expected: JSONResponse::class, actual: $result);
		self::assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $result->getStatus());
		self::assertSame(expected: ['error' => 'Not logged in'], actual: $result->getData());
	}//end testNewReceiptRefusesAnonymousUsers()

	/**
	 * A logged-in user with access gets the administration id.
	 *
	 * @return void
	 */
	public function testNewReceiptAnswersTheAdministration(): void {
		$result = $this->guard(loggedIn: true, administrationId: ' adm-1 ', canAccess: true)->newReceipt();

		self::assertSame(expected: 'adm-1', actual: $result);
	}//end testNewReceiptAnswersTheAdministration()

	/**
	 * An administration the user cannot access answers 404 with the generic message.
	 *
	 * @return void
	 */
	public function testNewReceiptWithoutAccessIsNotFound(): void {
		$result = $this->guard(loggedIn: true, administrationId: 'adm-1', canAccess: false)->newReceipt();

		self::assertInstanceOf(expected: JSONResponse::class, actual: $result);
		self::assertSame(expected: Http::STATUS_NOT_FOUND, actual: $result->getStatus());
		self::assertSame(expected: ['error' => 'Administration not found'], actual: $result->getData());
	}//end testNewReceiptWithoutAccessIsNotFound()

	/**
	 * Without a logged-in user an existing receipt is refused with 401.
	 *
	 * @return void
	 */
	public function testReceiptRefusesAnonymousUsers(): void {
		$result = $this->guard(loggedIn: false, administrationId: 'adm-1', canAccess: true)
			->receipt(id: 'r-1', names: new ReceiptNames(invalidId: 'Bad id', notFound: 'No receipt'));

		self::assertInstanceOf(expected: JSONResponse::class, actual: $result);
		self::assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $result->getStatus());
	}//end testReceiptRefusesAnonymousUsers()

	/**
	 * A malformed receipt id is refused with 400 and the given message.
	 *
	 * @return void
	 */
	public function testReceiptRefusesAMalformedId(): void {
		$guard = $this->guard(loggedIn: true, administrationId: 'adm-1', canAccess: true);
		$names = new ReceiptNames(invalidId: 'Bad id', notFound: 'No receipt');

		$result = $guard->receipt(id: 'r/1', names: $names);
		$tooLong = $guard->receipt(id: str_repeat('a', 65), names: $names);

		self::assertInstanceOf(expected: JSONResponse::class, actual: $result);
		self::assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $result->getStatus());
		self::assertSame(expected: ['error' => 'Bad id'], actual: $result->getData());
		self::assertInstanceOf(expected: JSONResponse::class, actual: $tooLong);
	}//end testReceiptRefusesAMalformedId()

	/**
	 * A valid id gets the administration, or 404 with the given message without access.
	 *
	 * @return void
	 */
	public function testReceiptAnswersTheAdministrationOrItsNotFound(): void {
		$names = new ReceiptNames(invalidId: 'Bad id', notFound: 'No receipt');

		$allowed = $this->guard(loggedIn: true, administrationId: 'adm-1', canAccess: true)->receipt(id: 'r_1.x-2', names: $names);
		$denied = $this->guard(loggedIn: true, administrationId: 'adm-1', canAccess: false)->receipt(id: 'r-1', names: $names);

		self::assertSame(expected: 'adm-1', actual: $allowed);
		self::assertInstanceOf(expected: JSONResponse::class, actual: $denied);
		self::assertSame(expected: Http::STATUS_NOT_FOUND, actual: $denied->getStatus());
		self::assertSame(expected: ['error' => 'No receipt'], actual: $denied->getData());
	}//end testReceiptAnswersTheAdministrationOrItsNotFound()
}//end class
