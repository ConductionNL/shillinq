<?php

/**
 * HostObjectFeeTest
 *
 * The fee a finance leaf reports for its host object: read from
 * OpenRegister's entity row, resolved at the desk, and null without an object
 * or when anything fails (REQ-SOPR-008).
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/object-payment-requests/spec.md (REQ-SOPR-008)
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\FinancialDocumentFinder;
use OCA\Shillinq\Service\HostObjectFee;
use OCP\IAppConfig;
use OCA\Shillinq\Kernel\Contracts\FeeScheduleServiceInterface;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/object-payment-requests/spec.md (REQ-SOPR-008)
 */
final class HostObjectFeeTest extends TestCase {

	private const FEE = ['amount' => 125.5, 'currency' => 'EUR', 'typeValue' => 'omgevingsvergunning'];

	/**
	 * An object service scoped to any register and schema whose find() answers the given row.
	 *
	 * @param ObjectEntityInterface|null $found What find() answers.
	 *
	 * @return ObjectServiceInterface The double.
	 */
	private function objectService(?ObjectEntityInterface $found): ObjectServiceInterface {
		$service = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$service->method('setRegister')->willReturnSelf();
		$service->method('setSchema')->willReturnSelf();
		$service->method('find')->willReturn($found);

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
		$entity = $this->createMock(originalClassName: ObjectEntityInterface::class);
		$entity->method('getObject')->willReturn($data);

		return $entity;
	}//end entity()

	/**
	 * The fee is resolved from the entity row OpenRegister answers, at the desk.
	 *
	 * @return void
	 */
	public function testTheFeeIsResolvedFromTheEntityRowAtTheDesk(): void {
		$case      = ['title' => 'Dakkapel Kerkstraat 1', 'caseTypeIdentifier' => 'omgevingsvergunning'];
		$schedules = $this->createMock(originalClassName: FeeScheduleServiceInterface::class);
		$schedules->expects(self::once())
			->method('resolveForObject')
			->with('dossiq', 'case', $case, ['intakeChannel' => 'desk'])
			->willReturn(self::FEE);

		$hostFee = new HostObjectFee(objectService: $this->objectService(found: $this->entity(data: $case)), feeSchedules: $schedules);

		self::assertSame(expected: self::FEE, actual: $hostFee->forObject(register: 'dossiq', schema: 'case', objectId: 'c-1'));
	}//end testTheFeeIsResolvedFromTheEntityRowAtTheDesk()

	/**
	 * A caller that names a channel is priced for that channel, not the desk.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-30-fees-payments-and-the-contract-register/tasks.md#task-7.2
	 */
	public function testTheGivenChannelIsPricedInsteadOfTheDesk(): void {
		$case      = ['caseTypeIdentifier' => 'omgevingsvergunning'];
		$schedules = $this->createMock(originalClassName: FeeScheduleServiceInterface::class);
		$schedules->expects(self::once())
			->method('resolveForObject')
			->with('dossiq', 'case', $case, ['intakeChannel' => 'portal'])
			->willReturn(self::FEE);

		$hostFee = new HostObjectFee(objectService: $this->objectService(found: $this->entity(data: $case)), feeSchedules: $schedules);

		self::assertSame(expected: self::FEE, actual: $hostFee->forObject(register: 'dossiq', schema: 'case', objectId: 'c-1', intakeChannel: 'portal'));
	}//end testTheGivenChannelIsPricedInsteadOfTheDesk()

	/**
	 * Without the object, or without an id, there is no fee and no lookup.
	 *
	 * @return void
	 */
	public function testNoObjectMeansNoFee(): void {
		$schedules = $this->createMock(originalClassName: FeeScheduleServiceInterface::class);
		$schedules->expects(self::never())->method('resolveForObject');

		$hostFee = new HostObjectFee(objectService: $this->objectService(found: null), feeSchedules: $schedules);

		self::assertNull(actual: $hostFee->forObject(register: 'dossiq', schema: 'case', objectId: 'missing'));
		self::assertNull(actual: $hostFee->forObject(register: 'dossiq', schema: 'case', objectId: ''));
	}//end testNoObjectMeansNoFee()

	/**
	 * A failing lookup is no fee, not an error that takes the leaf down.
	 *
	 * @return void
	 */
	public function testAFailingLookupIsNoFeeNotAnError(): void {
		$schedules = $this->createMock(originalClassName: FeeScheduleServiceInterface::class);
		$schedules->method('resolveForObject')->willThrowException(new \RuntimeException('register down'));

		$service = $this->objectService(found: $this->entity(data: ['caseTypeIdentifier' => 'x']));
		$hostFee = new HostObjectFee(objectService: $service, feeSchedules: $schedules);

		self::assertNull(actual: $hostFee->forObject(register: 'dossiq', schema: 'case', objectId: 'c-1'));
	}//end testAFailingLookupIsNoFeeNotAnError()

	/**
	 * The financial documents finder reports the same fee, and none without a fee lookup.
	 *
	 * @return void
	 */
	public function testTheFinancialDocumentsFinderReportsThePublishedFee(): void {
		$service   = $this->objectService(found: $this->entity(data: ['caseTypeIdentifier' => 'omgevingsvergunning']));
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$schedules = $this->createMock(originalClassName: FeeScheduleServiceInterface::class);
		$schedules->method('resolveForObject')->willReturn(self::FEE);

		$withFees    = new FinancialDocumentFinder(objectService: $service, appConfig: $appConfig, feeSchedules: $schedules);
		$withoutFees = new FinancialDocumentFinder(objectService: $service, appConfig: $appConfig);

		self::assertSame(expected: self::FEE, actual: $withFees->publishedFee(register: 'dossiq', schema: 'case', objectId: 'c-1'));
		self::assertNull(actual: $withoutFees->publishedFee(register: 'dossiq', schema: 'case', objectId: 'c-1'));
	}//end testTheFinancialDocumentsFinderReportsThePublishedFee()

	/**
	 * An unknown register or schema is no fee and no object lookup.
	 *
	 * @return void
	 */
	public function testAnUnknownRegisterIsNoFee(): void {
		$schedules = $this->createMock(originalClassName: FeeScheduleServiceInterface::class);
		$schedules->expects(self::never())->method('resolveForObject');

		$service = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$service->method('setRegister')->willThrowException(new \OCP\AppFramework\Db\DoesNotExistException('no register'));
		$service->expects(self::never())->method('find');

		$hostFee = new HostObjectFee(objectService: $service, feeSchedules: $schedules);

		self::assertNull(actual: $hostFee->forObject(register: 'gone', schema: 'case', objectId: 'c-1'));
	}//end testAnUnknownRegisterIsNoFee()
}//end class
