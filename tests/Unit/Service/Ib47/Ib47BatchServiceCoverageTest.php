<?php

/**
 * Unit tests for Ib47BatchService: scope checks, paid totals, record reuse and incomplete payees.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Ib47
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-people-ib47-statement/specs/bookkeeping-detachering-payroll-administratie/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Ib47;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Kernel\Exception\Ib47RefusedException;
use OCA\Shillinq\Service\Ib47\Ib47BatchService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests which payments count, one record per payee and year, and what is left out as incomplete.
 */
#[CoversClass(Ib47BatchService::class)]
#[UsesClass(\OCA\Shillinq\Kernel\Exception\Ib47RefusedException::class)]
#[UsesClass(\OCA\Shillinq\Support\Cents::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectIdentifier::class)]
final class Ib47BatchServiceCoverageTest extends TestCase {

	/**
	 * Objects handed to saveObject.
	 *
	 * @var array<int,array{object: array<string,mixed>, uuid: ?string}>
	 */
	private array $saved = [];

	/**
	 * Build the service over a register holding the given objects per schema.
	 *
	 * @param array<string,array<int,array<string,mixed>>> $data Objects per schema name.
	 *
	 * @return Ib47BatchService
	 */
	private function service(array $data): Ib47BatchService {
		$schema  = '';
		$objects = $this->createStub(ObjectServiceInterface::class);
		$objects->method('setRegister')->willReturnSelf();
		$objects->method('setSchema')->willReturnCallback(
			function (string $name) use (&$schema, $objects): ObjectServiceInterface {
				$schema = $name;
				return $objects;
			}
		);
		$objects->method('findAll')->willReturnCallback(
			function () use (&$schema, $data): array {
				return ($data[$schema] ?? []);
			}
		);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, $options): ObjectEntityInterface {
				$this->saved[] = ['object' => $object, 'uuid' => $options->uuid];
				$entity        = $this->createStub(ObjectEntityInterface::class);
				$entity->method('getObject')->willReturn(['id' => 'rec-new'] + $object);
				$entity->method('jsonSerialize')->willReturn(['id' => 'rec-new'] + $object);
				return $entity;
			}
		);

		return new Ib47BatchService($objects, $this->createStub(IAppConfig::class));
	}//end service()

	/**
	 * A payee with everything the statement needs.
	 *
	 * @param string              $id       The payee id.
	 * @param array<string,mixed> $override Fields to replace.
	 *
	 * @return array<string,mixed>
	 */
	private static function payee(string $id, array $override=[]): array {
		return array_merge(
			[
				'id' => $id,
				'administrationId' => 'adm-1',
				'ib47Recipient' => true,
				'name' => ' Jan Jansen ',
				'bsn' => '123456782',
				'address' => ['street' => 'Voorbeeldstraat', 'houseNumber' => '1', 'postcode' => '1234AB', 'city' => 'Amsterdam'],
				'ib47PaymentTypeCode' => '3',
			],
			$override
		);
	}//end payee()

	/**
	 * A reconciled payment run with the given lines.
	 *
	 * @param array<int,mixed>    $lines The payment lines.
	 * @param array<string,mixed> $extra Fields to replace.
	 *
	 * @return array<string,mixed>
	 */
	private static function paymentRun(array $lines, array $extra=[]): array {
		return array_merge(
			['id' => 'run-1', 'administrationId' => 'adm-1', 'lifecycleState' => 'reconciled', 'executionDate' => '2026-12-30', 'paymentLines' => $lines],
			$extra
		);
	}//end paymentRun()

	/**
	 * A batch without an administration, or with a year out of range, is refused.
	 *
	 * @return void
	 */
	public function testAnEmptyAdministrationOrAnOutOfRangeYearIsRefused(): void {
		$service = $this->service([]);

		try {
			$service->prepare(administrationId: '  ', taxYear: 2026);
			self::fail(message: 'An empty administration must be refused.');
		} catch (Ib47RefusedException $refused) {
			self::assertSame(expected: 'ib47-administration-missing', actual: $refused->slug);
		}

		try {
			$service->prepare(administrationId: 'adm-1', taxYear: 1999);
			self::fail(message: 'A year before 2000 must be refused.');
		} catch (Ib47RefusedException $refused) {
			self::assertSame(expected: 'ib47-invalid-tax-year', actual: $refused->slug);
		}

		$this->expectException(Ib47RefusedException::class);
		$service->prepare(administrationId: 'adm-1', taxYear: 2101);
	}//end testAnEmptyAdministrationOrAnOutOfRangeYearIsRefused()

	/**
	 * Only reconciled runs of the year count, by payee uuid or slug, and the line date beats the run date.
	 *
	 * @return void
	 */
	public function testOnlyReconciledPaymentsOfTheYearCountByUuidOrSlug(): void {
		$service = $this->service(
			[
				'Payee' => [self::payee('p-1', ['slug' => 'jan-jansen'])],
				'PaymentRun' => [
					self::paymentRun(
						[
							['payeeId' => 'p-1', 'amount' => 100.10],
							['payeeId' => 'jan-jansen', 'amount' => '50.05', 'requestedExecutionDate' => '2026-06-01'],
							['payeeId' => 'p-1', 'amount' => 999, 'requestedExecutionDate' => '2025-12-31'],
							['payeeId' => '', 'amount' => 5],
							'not a line',
						]
					),
					self::paymentRun([['payeeId' => 'p-1', 'amount' => 700]], ['id' => 'run-2', 'lifecycleState' => 'approved']),
					self::paymentRun([['payeeId' => 'p-1', 'amount' => 800]], ['id' => 'run-3', 'administrationId' => 'adm-2']),
				],
			]
		);

		$result = $service->prepare(administrationId: ' adm-1 ', taxYear: 2026);

		self::assertSame(expected: 'adm-1', actual: $result['administrationId']);
		self::assertSame(expected: [], actual: $result['incomplete']);
		self::assertCount(expectedCount: 1, haystack: $result['prepared']);
		self::assertSame(
			expected: ['payeeId' => 'p-1', 'recipientName' => 'Jan Jansen', 'paymentsTotal' => 150.15, 'recordId' => 'rec-new', 'created' => true],
			actual: $result['prepared'][0]
		);
		self::assertSame(expected: 'Voorbeeldstraat 1, 1234AB Amsterdam', actual: $this->saved[0]['object']['recipientAddress']);
		self::assertSame(expected: '123456782', actual: $this->saved[0]['object']['recipientBSN']);
		self::assertFalse(condition: $this->saved[0]['object']['isDryRun']);
		self::assertNull(actual: $this->saved[0]['uuid']);
	}//end testOnlyReconciledPaymentsOfTheYearCountByUuidOrSlug()

	/**
	 * A payee's existing final record is updated in place, even when its payments fell to nothing.
	 *
	 * @return void
	 */
	public function testAnExistingRecordIsUpdatedAndKeptAtZero(): void {
		$service = $this->service(
			[
				'Payee' => [self::payee('p-1'), self::payee('p-2')],
				'PaymentRun' => [],
				'IB47Record' => [
					['id' => 'rec-1', 'payeeId' => 'p-1', 'taxYear' => 2026, 'administrationId' => 'adm-1', 'paymentsTotal' => 40.0, '@self' => ['x' => 1]],
					['id' => 'rec-dry', 'payeeId' => 'p-2', 'taxYear' => 2026, 'administrationId' => 'adm-1', 'isDryRun' => true],
					['id' => 'rec-old', 'payeeId' => 'p-2', 'taxYear' => 2025, 'administrationId' => 'adm-1'],
				],
			]
		);

		$result = $service->prepare(administrationId: 'adm-1', taxYear: 2026);

		self::assertCount(expectedCount: 1, haystack: $result['prepared']);
		self::assertSame(
			expected: ['payeeId' => 'p-1', 'recipientName' => 'Jan Jansen', 'paymentsTotal' => 0.0, 'recordId' => 'rec-1', 'created' => false],
			actual: $result['prepared'][0]
		);
		self::assertSame(expected: 'rec-1', actual: $this->saved[0]['uuid']);
		self::assertArrayNotHasKey(key: '@self', array: $this->saved[0]['object']);
	}//end testAnExistingRecordIsUpdatedAndKeptAtZero()

	/**
	 * A recipient missing a statement field is named in incomplete, and nothing is written for it.
	 *
	 * @return void
	 */
	public function testAnIncompleteRecipientIsNamedAndNotWritten(): void {
		$service = $this->service(
			[
				'Payee' => [
					self::payee('p-1', ['name' => ' ', 'bsn' => '12345', 'address' => ['street' => 'Straat'], 'ib47PaymentTypeCode' => '0']),
					self::payee('p-3', ['ib47Recipient' => false]),
					self::payee('p-4', ['administrationId' => 'adm-2']),
				],
				'PaymentRun' => [self::paymentRun([['payeeId' => 'p-1', 'amount' => 10], ['payeeId' => 'p-3', 'amount' => 10], ['payeeId' => 'p-4', 'amount' => 10]])],
			]
		);

		$result = $service->prepare(administrationId: 'adm-1', taxYear: 2026);

		self::assertSame(expected: [], actual: $result['prepared']);
		self::assertSame(
			expected: [['payeeId' => 'p-1', 'name' => ' ', 'missing' => ['name', 'bsn', 'address', 'ib47PaymentTypeCode']]],
			actual: $result['incomplete']
		);
		self::assertSame(expected: [], actual: $this->saved);
	}//end testAnIncompleteRecipientIsNamedAndNotWritten()
}//end class
