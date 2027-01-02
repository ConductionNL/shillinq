<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/recurring-invoicing/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\BackgroundJob;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\BackgroundJob\ContractYearlyBillingJob;
use OCA\Shillinq\Service\Billing\ContractBillingPlan;
use OCA\Shillinq\Service\Billing\ContractCustomers;
use OCA\Shillinq\Service\Billing\ContractInvoiceWriter;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * The yearly run drafts next year's invoice of every signed contract, on the billing day only.
 *
 * @spec openspec/specs/recurring-invoicing/spec.md
 */
final class ContractYearlyBillingJobTest extends TestCase {

	/**
	 * App-config values the job recorded, by key.
	 *
	 * @var array<string, string>
	 */
	private array $recorded = [];

	/**
	 * Schemas the fake store was asked for, in order.
	 *
	 * @var list<string>
	 */
	private array $asked = [];

	/**
	 * On the billing day a signed contract gets one invoice for twelve months of the next year.
	 *
	 * @return void
	 */
	public function testBillingDayBillsNextYearOfASignedContract(): void {
		$written = [];
		$writer  = $this->createMock(ContractInvoiceWriter::class);
		$writer->expects($this->once())->method('write')->willReturnCallback(
			static function (array $invoices) use (&$written): array {
				$written = $invoices;
				return [];
			}
		);

		$this->runJob(job: $this->job(day: '2026-12-01', writer: $writer, customers: [['id' => 'cust-1']]));

		$this->assertCount(1, $written);
		$this->assertSame('cust-1', $written[0]['customerId']);
		$this->assertStringContainsString('2027', json_encode($written[0]));
		$this->assertContains('salesContract', $this->asked);
	}//end testBillingDayBillsNextYearOfASignedContract()

	/**
	 * Any other day reads nothing and writes nothing.
	 *
	 * @return void
	 */
	public function testOtherDaysDoNothing(): void {
		$writer = $this->createMock(ContractInvoiceWriter::class);
		$writer->expects($this->never())->method('write');

		$this->runJob(job: $this->job(day: '2026-11-30', writer: $writer, customers: [['id' => 'cust-1']]));

		$this->assertSame([], $this->asked);
	}//end testOtherDaysDoNothing()

	/**
	 * A contract whose client maps to no single customer is not billed.
	 *
	 * @return void
	 */
	public function testNoSingleCustomerMeansNoInvoice(): void {
		$writer = $this->createMock(ContractInvoiceWriter::class);
		$writer->expects($this->never())->method('write');

		$this->runJob(job: $this->job(day: '2026-12-01', writer: $writer, customers: []));
	}//end testNoSingleCustomerMeansNoInvoice()

	/**
	 * A job that first runs days after the billing day still bills that year, once, and records it.
	 *
	 * @return void
	 */
	public function testALateFirstRunStillBillsTheYearOnce(): void {
		$writer = $this->createMock(ContractInvoiceWriter::class);
		$writer->expects($this->once())->method('write');

		$this->runJob(job: $this->job(day: '2026-12-03', writer: $writer, customers: [['id' => 'cust-1']]));

		$this->assertSame([ContractBillingPlan::BILLED_YEAR_KEY => '2026'], $this->recorded);
	}//end testALateFirstRunStillBillsTheYearOnce()

	/**
	 * Once this year's run is recorded, later days read and write nothing.
	 *
	 * @return void
	 */
	public function testARecordedYearIsNotBilledAgain(): void {
		$writer = $this->createMock(ContractInvoiceWriter::class);
		$writer->expects($this->never())->method('write');

		$this->runJob(job: $this->job(day: '2026-12-04', writer: $writer, customers: [['id' => 'cust-1']], billedYear: '2026'));

		$this->assertSame([], $this->asked);
	}//end testARecordedYearIsNotBilledAgain()

	/**
	 * Run the job's protected run().
	 *
	 * @param ContractYearlyBillingJob $job The job.
	 *
	 * @return void
	 */
	private function runJob(ContractYearlyBillingJob $job): void {
		(new ReflectionMethod($job, 'run'))->invoke($job, null);
	}//end runJob()

	/**
	 * The job on a given day, over two contracts: one from a signed quote, one not.
	 *
	 * @param string                     $day       The day the clock reads (Y-m-d).
	 * @param ContractInvoiceWriter      $writer    The writer double.
	 * @param list<array<string, mixed>> $customers  The CustomerMaster rows the lookup finds.
	 * @param string                     $billedYear The last year whose yearly run is recorded.
	 *
	 * @return ContractYearlyBillingJob
	 */
	private function job(string $day, ContractInvoiceWriter $writer, array $customers, string $billedYear = '0'): ContractYearlyBillingJob {
		$contracts = [
			[
				'id'               => 'k-1',
				'title'            => 'Hosting',
				'status'           => 'active',
				'clientRef'        => 'client-9',
				'sourceQuoteRef'   => 'q-1',
				'quoteKind'        => 'hosting',
				'signedAt'         => '2026-03-15T14:00:00+01:00',
				'valuePerInterval' => 100.0,
			],
			['id' => 'k-2', 'status' => 'active', 'clientRef' => 'client-9', 'valuePerInterval' => 50.0],
		];

		$schema  = '';
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('setRegister')->willReturnSelf();
		$objects->method('setSchema')->willReturnCallback(
			function (string $name) use (&$schema, $objects): ObjectServiceInterface {
				$schema        = $name;
				$this->asked[] = $name;
				return $objects;
			}
		);
		$objects->method('findAll')->willReturnCallback(
			static function (array $config) use (&$schema, $contracts, $customers): array {
				if ($schema === 'CustomerMaster') {
					return $customers;
				}

				return $contracts;
			}
		);

		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($key === ContractBillingPlan::BILLED_YEAR_KEY ? $billedYear : $default)
		);
		$config->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->recorded[$key] = $value;
				return true;
			}
		);

		$noon = new DateTimeImmutable($day.' 12:00:00', new DateTimeZone(date_default_timezone_get()));
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn($noon->getTimestamp());

		return new ContractYearlyBillingJob(
			time: $time,
			plan: new ContractBillingPlan(appConfig: $config),
			customers: new ContractCustomers(objectService: $objects, appConfig: $config),
			writer: $writer,
			objectService: $objects,
			logger: $this->createMock(LoggerInterface::class),
		);
	}//end job()
}//end class
