<?php

/**
 * Unit tests for ServerWriteGrantGuard, PaymentTerm and InventoryScannerSync.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Lifecycle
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

namespace OCA\Shillinq\Tests\Unit\Lifecycle;

use OCA\Shillinq\Lifecycle\ServerWriteGrantGuard;
use OCA\Shillinq\Service\InventoryScannerSync;
use OCA\Shillinq\Service\PaymentTerm;
use OCA\Shillinq\Service\ServerWriteAuthority;
use PHPUnit\Framework\TestCase;

final class ServerWriteGrantGuardTest extends TestCase {
	/**
	 * A concrete guard for one purpose.
	 *
	 * @param ServerWriteAuthority $authority The authority.
	 *
	 * @return ServerWriteGrantGuard
	 */
	private function guard(ServerWriteAuthority $authority): ServerWriteGrantGuard {
		return new class ($authority) extends ServerWriteGrantGuard {
			public const PURPOSE = 'test-purpose';
			public const MESSAGE = 'Only the server may do this.';
		};

	}//end guard()

	/**
	 * A save under the grant is allowed.
	 *
	 * @return void
	 */
	public function testAllowsWhileGrantHeld(): void {
		$authority = new ServerWriteAuthority();
		$guard     = $this->guard($authority);
		$result    = $authority->during(
			purpose: 'test-purpose',
			objectId: 'obj-1',
			work: static fn () => $guard->check(['id' => 'obj-1'], 'approve', 'u1'),
		);

		self::assertTrue($result->isAllowed());

	}//end testAllowsWhileGrantHeld()

	/**
	 * Without the grant, or for another object, the save is denied with the message.
	 *
	 * @return void
	 */
	public function testDeniesWithoutGrant(): void {
		$authority = new ServerWriteAuthority();
		$guard     = $this->guard($authority);

		$bare = $guard->check(['id' => 'obj-1'], 'approve', 'u1');
		self::assertFalse($bare->isAllowed());
		self::assertSame('Only the server may do this.', $bare->getMessage());

		$other = $authority->during(
			purpose: 'test-purpose',
			objectId: 'obj-2',
			work: static fn () => $guard->check(['id' => 'obj-1'], 'approve', 'u1'),
		);
		self::assertFalse($other->isAllowed());

	}//end testDeniesWithoutGrant()

	/**
	 * The object id is also read from the @self block, and the grant ends with the work.
	 *
	 * @return void
	 */
	public function testReadsIdFromSelfBlockAndReleasesGrant(): void {
		$authority = new ServerWriteAuthority();
		$guard     = $this->guard($authority);
		$object    = ['@self' => ['id' => 'obj-3']];

		$during = $authority->during(
			purpose: 'test-purpose',
			objectId: 'obj-3',
			work: static fn () => $guard->check($object, 'approve', 'u1'),
		);
		self::assertTrue($during->isAllowed());
		self::assertFalse($guard->check($object, 'approve', 'u1')->isAllowed());

		self::assertFalse($guard->check([], 'approve', 'u1')->isAllowed());

	}//end testReadsIdFromSelfBlockAndReleasesGrant()

	/**
	 * The default payment term is 30 days when nothing is configured.
	 *
	 * @return void
	 */
	public function testPaymentTermDefault(): void {
		self::assertSame(30, PaymentTerm::DEFAULT_DAYS);

	}//end testPaymentTermDefault()

	/**
	 * The scanner sync value object exposes what it was built with.
	 *
	 * @return void
	 */
	public function testInventoryScannerSyncCarriesContext(): void {
		$service = new \stdClass();
		$sync    = new InventoryScannerSync(
			objectService: $service,
			registerSlug: 'shillinq',
			userId: 'u1',
			roles: ['warehouse'],
			administrationId: 'adm-1',
			serverTimestamp: '2026-12-23T10:00:00Z',
		);

		self::assertSame($service, $sync->objectService);
		self::assertSame('shillinq', $sync->registerSlug);
		self::assertSame('u1', $sync->userId);
		self::assertSame(['warehouse'], $sync->roles);
		self::assertSame('adm-1', $sync->administrationId);
		self::assertSame('2026-12-23T10:00:00Z', $sync->serverTimestamp);

	}//end testInventoryScannerSyncCarriesContext()
}//end class
