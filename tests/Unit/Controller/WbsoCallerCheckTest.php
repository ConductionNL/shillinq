<?php

/**
 * WbsoCallerCheckTest — the sign-in and role refusals of the WBSO endpoints.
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
 *
 * @spec openspec/changes/bookkeeping-wbso-sno-administratie/tasks.md#task-26
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\Shillinq\Controller\WbsoCallerCheck;
use OCA\Shillinq\Kernel\Contracts\WbsoRbacResolverInterface;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Controller\WbsoCallerCheck.
 */
final class WbsoCallerCheckTest extends TestCase {

	/**
	 * Build the check for a signed-in or anonymous caller who holds the given roles.
	 *
	 * @param bool                      $signedIn Whether a user is signed in.
	 * @param array<int, string>|null   $holds    The roles the caller holds; null means the resolver must not be asked.
	 *
	 * @return WbsoCallerCheck
	 */
	private function check(bool $signedIn, ?array $holds=null): WbsoCallerCheck {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($signedIn === true ? $this->createMock(IUser::class) : null);

		$rbac = $this->createMock(WbsoRbacResolverInterface::class);
		if ($holds === null) {
			$rbac->expects($this->never())->method('hasAny');
		} else {
			$rbac->method('hasAny')->willReturnCallback(static fn (array $allowed): bool => count(array_intersect($allowed, $holds)) > 0);
		}

		return new WbsoCallerCheck($session, $rbac);
	}

	public function testAnAnonymousCallerIsAnsweredUnauthorised(): void {
		$refusal = $this->check(false)->authenticationRefusal();

		$this->assertSame(401, $refusal->getStatus());
		$this->assertSame(['error' => 'Authentication required'], $refusal->getData());
	}

	public function testASignedInCallerIsNotRefusedForAuthentication(): void {
		$this->assertNull($this->check(true)->authenticationRefusal());
	}

	public function testACallerWithoutAnAllowedRoleIsForbiddenWithTheGivenReason(): void {
		$refusal = $this->check(true, ['viewer'])->roleRefusal(['wbso-admin', 'wbso-editor'], 'Only a WBSO editor can do this.');

		$this->assertSame(403, $refusal->getStatus());
		$this->assertSame(['error' => 'Only a WBSO editor can do this.'], $refusal->getData());
	}

	public function testACallerWithOneOfTheAllowedRolesPasses(): void {
		$this->assertNull($this->check(true, ['wbso-editor'])->roleRefusal(['wbso-admin', 'wbso-editor'], 'Only a WBSO editor can do this.'));
	}
}
