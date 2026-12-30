<?php

/**
 * ExemptLeaseReclassificationBookingTest — extending a short-term lease past 12 months reclassifies it.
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
use OCA\Shillinq\Service\ExemptLeaseReclassification;
use OCA\Shillinq\Service\ExemptLeaseReclassificationBooking;
use OCA\Shillinq\Service\LeaseAmortizationCalculator;
use OCA\Shillinq\Service\LeaseRecognitionService;
use OCA\Shillinq\Service\LeaseRouSubtype;
use OCA\Shillinq\Service\Ledger\ChartRoleAccounts;
use OCA\Shillinq\Service\Ledger\ChartRoleMissingException;
use OCA\Shillinq\Service\Ledger\LeaseLineAccounts;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Support\Cents;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCA\Shillinq\Util\ObjectRows;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\ExemptLeaseReclassificationBooking.
 */
#[UsesClass(LeaseRouSubtype::class)]
#[UsesClass(LeaseLineAccounts::class)]
#[UsesClass(ChartRoleMissingException::class)]
#[CoversClass(ExemptLeaseReclassificationBooking::class)]
#[UsesClass(ExemptLeasePosting::class)]
#[UsesClass(ExemptLeaseExpense::class)]
#[UsesClass(ExemptLeaseReclassification::class)]
#[UsesClass(LeaseAmortizationCalculator::class)]
#[UsesClass(LeaseRecognitionService::class)]
#[UsesClass(Cents::class)]
#[UsesClass(ObjectIdentifier::class)]
#[UsesClass(ObjectRows::class)]
final class ExemptLeaseReclassificationBookingTest extends TestCase {

	/**
	 * Every object saved, as [schema, object].
	 *
	 * @var list<array{0:string,1:array<string,mixed>}>
	 */
	private array $saved = [];

	/**
	 * The transitions run, as id => action.
	 *
	 * @var array<string,string>
	 */
	private array $posted = [];

	/**
	 * A short-term-exempt vehicle lease that began on 2024-01-15 with a 12-month term.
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
				'assetClass'               => 'vehicle',
				'commencementDate'         => '2024-01-15',
				'endDate'                  => '2025-01-14',
				'nonCancellableTermMonths' => 12,
				'paymentFrequency'         => 'monthly',
				'basePaymentAmount'        => 500,
				'ibrPercent'               => 6,
			],
			$fields
		);
	}//end lease()

	/**
	 * The accounts the booking resolves.
	 *
	 * @return list<array<string,string>>
	 */
	private static function accounts(): array {
		return [
			['accountNumber' => '4410', 'leaseAccountSubtype' => 'short-term-lease-expense'],
		];
	}//end accounts()

	/**
	 * The booking over an in-memory register.
	 *
	 * @param array<string,list<array<string,mixed>>> $objects The objects per schema.
	 *
	 * @return ExemptLeaseReclassificationBooking
	 */
	private function booking(array $objects, string $missingRole=''): ExemptLeaseReclassificationBooking {
		$schema  = '';
		$service = $this->createMock(type: ObjectServiceInterface::class);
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
			function (array $object) use (&$schema): ObjectEntityInterface {
				$this->saved[] = [$schema, $object];
				$entity        = $this->createMock(type: ObjectEntityInterface::class);
				$entity->method('jsonSerialize')->willReturn(['id' => 'obj-'.count($this->saved)]);
				return $entity;
			}
		);

		$transitions = $this->createMock(type: ObjectTransitionRunnerInterface::class);
		$transitions->method('run')->willReturnCallback(
			function (string $objectId, string $action): void {
				$this->posted[$objectId] = $action;
			}
		);

		$settings = $this->createMock(type: RegisterLocation::class);
		$settings->method('getRegisterSlug')->willReturn('shillinq');
		$roles = $this->createMock(type: ChartRoleAccounts::class);
		$roles->method('accountFor')->willReturnCallback(
			static function (string $role) use ($missingRole): string {
				if ($role === $missingRole) {
					throw new ChartRoleMissingException($role);
				}

				return ['rou-vehicles' => '1570', 'lease-liability-noncurrent' => '2440'][$role] ?? '1020';
			}
		);

		return new ExemptLeaseReclassificationBooking(
			objectService: $service,
			transitions: $transitions,
			settings: $settings,
			roles: $roles,
			lineAccounts: new LeaseLineAccounts(roleAccounts: $roles),
			expense: new ExemptLeaseExpense(),
			reclassifier: new ExemptLeaseReclassification(),
			recognition: new LeaseRecognitionService(calculator: new LeaseAmortizationCalculator())
		);
	}//end booking()

	/**
	 * The journal entry already booked for a month of the lease, with a stored id.
	 *
	 * @param string $month The month, as Y-m.
	 *
	 * @return array<string,mixed>
	 */
	private static function booked(string $month): array {
		$entry = (new ExemptLeaseExpense())->monthJournal(posting: new ExemptLeasePosting(lease: self::lease(), accounts: self::accounts(), bankAccount: '1020', month: $month));

		return ['id' => 'stored-'.$month, 'state' => 'posted'] + $entry;
	}//end booked()

	/**
	 * Scenario: extending a short-term lease beyond 12 months reverses the exempt postings, capitalises it and opens the RoU asset and liability.
	 *
	 * @return void
	 */
	public function testExtensionReversesTheExemptPostingsAndOpensTheRecognition(): void {
		$objects = [
			'Account'      => self::accounts(),
			'JournalEntry' => [self::booked(month: '2024-01'), self::booked(month: '2024-02')],
		];

		$done = $this->booking(objects: $objects)->reclassify(lease: self::lease(), term: ['months' => 24, 'from' => '2024-03-01']);

		self::assertTrue($done);
		$journals = array_values(array_filter($this->saved, static fn (array $row): bool => $row[0] === 'JournalEntry'));
		self::assertCount(3, $journals);

		$reversal = $journals[0][1];
		self::assertStringStartsWith('REV-LSE-', $reversal['journalNumber']);
		self::assertSame('2024-03-01', $reversal['entryDate']);
		self::assertSame('credit', $reversal['lines'][0]['side']);
		self::assertSame('4410', $reversal['lines'][0]['accountNumber']);
		self::assertArrayNotHasKey('id', $reversal);

		$recognition = $journals[2][1];
		self::assertSame('2024-03-01', $recognition['entryDate']);
		self::assertSame(['1570', '2440'], array_column($recognition['lines'], 'accountNumber'));
		self::assertSame(['debit', 'credit'], array_column($recognition['lines'], 'side'));
		self::assertGreaterThan(0.0, $recognition['lines'][0]['amount']);
		self::assertSame($recognition['lines'][0]['amount'], $recognition['lines'][1]['amount']);

		self::assertSame('postDirect', array_unique($this->posted)[array_key_first($this->posted)]);
		self::assertCount(3, $this->posted);

		$lease = array_values(array_filter($this->saved, static fn (array $row): bool => $row[0] === 'LeaseContract'));
		self::assertSame('IFRS16-capitalised', $lease[0][1]['classification']);
	}//end testExtensionReversesTheExemptPostingsAndOpensTheRecognition()

	/**
	 * An extension that stays within 12 months changes nothing.
	 *
	 * @return void
	 */
	public function testAnExtensionWithinTwelveMonthsChangesNothing(): void {
		$done = $this->booking(objects: ['Account' => self::accounts()])->reclassify(lease: self::lease(), term: ['months' => 12, 'from' => '2024-03-01']);

		self::assertFalse($done);
		self::assertSame([], $this->saved);
	}//end testAnExtensionWithinTwelveMonthsChangesNothing()

	/**
	 * A lease that is not short-term-exempt is not reclassified by an extension.
	 *
	 * @return void
	 */
	public function testACapitalisedLeaseIsLeftAlone(): void {
		$lease = self::lease(fields: ['classification' => 'IFRS16-capitalised']);

		self::assertFalse($this->booking(objects: [])->reclassify(lease: $lease, term: ['months' => 36, 'from' => '2024-03-01']));
		self::assertSame([], $this->saved);
	}//end testACapitalisedLeaseIsLeftAlone()

	/**
	 * A reclassification already booked is not booked again.
	 *
	 * @return void
	 */
	public function testAnAlreadyBookedReclassificationIsNotBookedTwice(): void {
		$objects = ['Account' => self::accounts(), 'JournalEntry' => [self::booked(month: '2024-01')]];
		$first   = $this->booking(objects: $objects);
		$first->reclassify(lease: self::lease(), term: ['months' => 24, 'from' => '2024-03-01']);
		$numbers = array_map(static fn (array $row): string => (string) ($row[1]['journalNumber'] ?? ''), array_filter($this->saved, static fn (array $row): bool => $row[0] === 'JournalEntry'));

		$this->saved = [];
		$objects['JournalEntry'] = array_merge($objects['JournalEntry'], array_map(static fn (string $number): array => ['journalNumber' => $number], $numbers));
		$this->booking(objects: $objects)->reclassify(lease: self::lease(), term: ['months' => 24, 'from' => '2024-03-01']);

		$again = array_filter($this->saved, static fn (array $row): bool => $row[0] === 'JournalEntry');
		self::assertSame([], array_values($again));
	}//end testAnAlreadyBookedReclassificationIsNotBookedTwice()

	/**
	 * A recognition line whose role the administration's chart cannot resolve refuses the reclassification before anything is posted.
	 *
	 * @return void
	 */
	public function testAMissingRecognitionAccountRefusesBeforeAnythingIsPosted(): void {
		$objects = [
			'Account'      => self::accounts(),
			'JournalEntry' => [self::booked(month: '2024-01')],
		];
		$booking = $this->booking(objects: $objects, missingRole: 'rou-vehicles');

		try {
			$booking->reclassify(lease: self::lease(), term: ['months' => 24, 'from' => '2024-03-01']);
			self::fail('The reclassification should be refused.');
		} catch (ChartRoleMissingException $e) {
			self::assertSame('rou-vehicles', $e->getMessage());
		}

		self::assertSame([], $this->saved);
		self::assertSame([], $this->posted);
	}//end testAMissingRecognitionAccountRefusesBeforeAnythingIsPosted()
}//end class
