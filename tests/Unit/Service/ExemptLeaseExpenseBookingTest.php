<?php

/**
 * ExemptLeaseExpenseBookingTest — a month's exempt-lease expense is booked once per lease.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Kernel\Contracts\ObjectTransitionRunnerInterface;
use OCA\Shillinq\Service\ExemptLeaseExpense;
use OCA\Shillinq\Service\ExemptLeasePosting;
use OCA\Shillinq\Service\ExemptLeaseExpenseBooking;
use OCA\Shillinq\Service\Ledger\ChartRoleAccounts;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Service\LeaseAmortizationCalculator;
use OCA\Shillinq\Support\Cents;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCA\Shillinq\Util\ObjectRows;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\ExemptLeaseExpenseBooking.
 */
#[CoversClass(ExemptLeaseExpenseBooking::class)]
#[UsesClass(ExemptLeaseExpense::class)]
#[UsesClass(ExemptLeasePosting::class)]
#[UsesClass(LeaseAmortizationCalculator::class)]
#[UsesClass(Cents::class)]
#[UsesClass(ObjectIdentifier::class)]
#[UsesClass(ObjectRows::class)]
final class ExemptLeaseExpenseBookingTest extends TestCase {

	/**
	 * The journal entries saved, in order.
	 *
	 * @var list<array<string,mixed>>
	 */
	private array $saved = [];

	/**
	 * The transitions run, as id => action.
	 *
	 * @var array<string,string>
	 */
	private array $posted = [];

	/**
	 * A lease with the given overrides.
	 *
	 * @param array<string,mixed> $fields Fields that replace the defaults.
	 *
	 * @return array<string,mixed>
	 */
	private static function lease(array $fields=[]): array {
		return array_merge(
			[
				'id'                       => 'lease-1',
				'leaseNumber'              => 'VH-1',
				'administrationId'         => 'adm-1',
				'classification'           => 'short-term-exempt',
				'status'                   => 'active',
				'commencementDate'         => '2024-01-15',
				'endDate'                  => '2025-01-14',
				'nonCancellableTermMonths' => 12,
				'paymentFrequency'         => 'monthly',
				'basePaymentAmount'        => 500,
			],
			$fields
		);
	}//end lease()

	/**
	 * The booking service over an in-memory register.
	 *
	 * @param array<string,list<array<string,mixed>>> $objects The objects per schema.
	 *
	 * @return ExemptLeaseExpenseBooking
	 */
	private function booking(array $objects): ExemptLeaseExpenseBooking {
		$schema  = '';
		$service = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$service->method('setRegister')->willReturnSelf();
		$service->method('setSchema')->willReturnCallback(
			function (string $name) use (&$schema, $service): ObjectServiceInterface {
				$schema = $name;
				return $service;
			}
		);
		$service->method('findAll')->willReturnCallback(
			static function () use (&$schema, $objects): array {
				return ($objects[$schema] ?? []);
			}
		);
		$service->method('saveObject')->willReturnCallback(
			function (array $object): ObjectEntityInterface {
				$this->saved[] = $object;
				$entity        = $this->createMock(originalClassName: ObjectEntityInterface::class);
				$entity->method('jsonSerialize')->willReturn(['id' => 'je-'.count($this->saved)]);
				return $entity;
			}
		);

		$transitions = $this->createMock(originalClassName: ObjectTransitionRunnerInterface::class);
		$transitions->method('run')->willReturnCallback(
			function (string $objectId, string $action): void {
				$this->posted[$objectId] = $action;
			}
		);

		$settings = $this->createMock(originalClassName: RegisterLocation::class);
		$settings->method('getRegisterSlug')->willReturn('shillinq');
		$roles = $this->createMock(originalClassName: ChartRoleAccounts::class);
		$roles->method('accountFor')->willReturn('1020');

		return new ExemptLeaseExpenseBooking(
			objectService: $service,
			transitions: $transitions,
			settings: $settings,
			roles: $roles,
			expense: new ExemptLeaseExpense()
		);
	}//end booking()

	/**
	 * Scenario: the month's expense of an active exempt lease is booked to the expense account and posted.
	 *
	 * @return void
	 */
	public function testBooksAndPostsTheMonthOfAnActiveExemptLease(): void {
		$objects = [
			'LeaseContract' => [
				self::lease(),
				self::lease(fields: ['id' => 'lease-2', 'classification' => 'IFRS16-capitalised']),
				self::lease(fields: ['id' => 'lease-3', 'status' => 'draft']),
				self::lease(fields: ['id' => 'lease-4', 'commencementDate' => '2024-03-01']),
			],
			'Account'       => [['accountNumber' => '4410', 'leaseAccountSubtype' => 'short-term-lease-expense']],
		];

		$ids = $this->booking(objects: $objects)->bookMonth(administrationId: 'adm-1', month: '2024-02');

		self::assertSame(expected: ['je-1'], actual: $ids);
		self::assertSame(expected: ['je-1' => 'postDirect'], actual: $this->posted);
		self::assertSame(expected: '4410', actual: $this->saved[0]['lines'][0]['accountNumber']);
		self::assertSame(expected: 500.0, actual: $this->saved[0]['lines'][0]['amount']);
	}//end testBooksAndPostsTheMonthOfAnActiveExemptLease()

	/**
	 * A month already booked for the lease is not booked again.
	 *
	 * @return void
	 */
	public function testSkipsAMonthAlreadyBooked(): void {
		$expense = new ExemptLeaseExpense();
		$account = [['accountNumber' => '4410', 'leaseAccountSubtype' => 'short-term-lease-expense']];
		$booked  = $expense->monthJournal(posting: new ExemptLeasePosting(lease: self::lease(), accounts: $account, bankAccount: '1020', month: '2024-02'));
		$objects = ['LeaseContract' => [self::lease()], 'Account' => $account, 'JournalEntry' => [$booked]];

		$ids = $this->booking(objects: $objects)->bookMonth(administrationId: 'adm-1', month: '2024-02');

		self::assertSame(expected: [], actual: $ids);
		self::assertSame(expected: [], actual: $this->saved);
	}//end testSkipsAMonthAlreadyBooked()
}//end class
