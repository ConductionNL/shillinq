<?php

/**
 * HostObjectFeeTest
 *
 * The fee a finance leaf reports for its host object: read from
 * OpenRegister's entity row, resolved at the desk, and null without an object
 * or when anything fails (REQ-SOPR-008).
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Integration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/leges-at-intake/specs/object-payment-requests/spec.md (REQ-SOPR-008)
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Integration;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Integration\HostObjectFee;
use OCA\Shillinq\Kernel\Contracts\FeeScheduleServiceInterface;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/leges-at-intake/specs/object-payment-requests/spec.md (REQ-SOPR-008)
 */
final class HostObjectFeeTest extends TestCase {

	private const FEE = ['amount' => 125.5, 'currency' => 'EUR', 'typeValue' => 'omgevingsvergunning'];

	/**
	 * An object service scoped to any register and schema whose find() answers the given row.
	 *
	 * @param mixed $found What find() answers, or a Throwable to throw.
	 *
	 * @return ObjectServiceInterface The double.
	 */
	private function objectService(mixed $found): ObjectServiceInterface {
		$service = $this->createMock(ObjectServiceInterface::class);
		$service->method('setRegister')->willReturnSelf();
		$service->method('setSchema')->willReturnSelf();
		if ($found instanceof \Throwable) {
			$service->method('find')->willThrowException($found);
		} else {
			$service->method('find')->willReturn($found);
		}

		return $service;
	}//end objectService()

	/**
	 * An OpenRegister entity row: its data behind getObject(), as on a live instance.
	 *
	 * @param array<string, mixed> $data The object data.
	 *
	 * @return ObjectEntityInterface The entity.
	 */
	private function entity(array $data): ObjectEntityInterface {
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('getObject')->willReturn($data);

		return $entity;
	}//end entity()

	public function testTheFeeIsResolvedFromTheEntityRowAtTheDesk(): void {
		$case = ['title' => 'Dakkapel Kerkstraat 1', 'caseTypeIdentifier' => 'omgevingsvergunning'];
		$schedules = $this->createMock(FeeScheduleServiceInterface::class);
		$schedules->expects(self::once())
			->method('resolveForObject')
			->with('dossiq', 'case', $case, 'desk')
			->willReturn(self::FEE);

		$fee = (new HostObjectFee(objectService: $this->objectService($this->entity($case)), feeSchedules: $schedules))
			->forObject(register: 'dossiq', schema: 'case', objectId: 'f936d588-cb00-43b8-81d8-ed9df0838ff1');

		self::assertSame(self::FEE, $fee);
	}//end testTheFeeIsResolvedFromTheEntityRowAtTheDesk()

	public function testNoObjectMeansNoFee(): void {
		$schedules = $this->createMock(FeeScheduleServiceInterface::class);
		$schedules->expects(self::never())->method('resolveForObject');

		$hostFee = new HostObjectFee(objectService: $this->objectService(null), feeSchedules: $schedules);

		self::assertNull($hostFee->forObject(register: 'dossiq', schema: 'case', objectId: 'missing'));
		self::assertNull($hostFee->forObject(register: 'dossiq', schema: 'case', objectId: ''));
	}//end testNoObjectMeansNoFee()

	public function testAFailingLookupIsNoFeeNotAnError(): void {
		$schedules = $this->createMock(FeeScheduleServiceInterface::class);
		$schedules->method('resolveForObject')->willThrowException(new \RuntimeException('register down'));

		$fee = (new HostObjectFee(objectService: $this->objectService($this->entity(['caseTypeIdentifier' => 'x'])), feeSchedules: $schedules))
			->forObject(register: 'dossiq', schema: 'case', objectId: 'c-1');

		self::assertNull($fee);
	}//end testAFailingLookupIsNoFeeNotAnError()
}//end class
