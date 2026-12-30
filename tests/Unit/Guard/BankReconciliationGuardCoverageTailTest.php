<?php

/**
 * Parent lookup payload of the BankReconciliationGuard.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Guard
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

namespace OCA\Shillinq\Tests\Unit\Guard;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Guard\BankReconciliationGuard;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * A parent whose serialisation is not an array counts as not found.
 */
#[CoversClass(\OCA\Shillinq\Guard\BankReconciliationGuard::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectIdentifier::class)]
final class BankReconciliationGuardCoverageTailTest extends TestCase {

	/**
	 * A guard whose find() answers an entity serialising to $serialised.
	 *
	 * @param mixed $serialised What the parent's jsonSerialize() returns.
	 *
	 * @return BankReconciliationGuard
	 */
	private function guard(mixed $serialised): BankReconciliationGuard {
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('jsonSerialize')->willReturn($serialised);

		$service = $this->createMock(ObjectServiceInterface::class);
		$service->method('setRegister')->willReturn($service);
		$service->method('setSchema')->willReturn($service);
		$service->expects(self::once())->method('find')->with('rec-1')->willReturn($entity);

		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('shillinq');

		return new BankReconciliationGuard(appConfig: $config, logger: new NullLogger(), objectService: $service);
	}//end guard()

	/**
	 * A scalar-serialising parent is treated as absent: the save is permitted.
	 *
	 * @return void
	 */
	public function testScalarParentPayloadPermits(): void {
		self::assertTrue($this->guard('opaque')->requireParentUnlocked(['reconciliationId' => 'rec-1']));
	}//end testScalarParentPayloadPermits()

	/**
	 * The same lookup with a reconciled parent refuses, so the payload is read.
	 *
	 * @return void
	 */
	public function testReconciledParentRefuses(): void {
		self::assertFalse($this->guard(['status' => 'reconciled'])->requireParentUnlocked(['reconciliationId' => 'rec-1']));
	}//end testReconciledParentRefuses()
}//end class
