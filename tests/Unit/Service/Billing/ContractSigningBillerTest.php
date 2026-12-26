<?php

/**
 * Contract signing biller test
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Billing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/recurring-invoicing/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Billing;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\Shillinq\Service\Billing\ContractBillingPlan;
use OCA\Shillinq\Service\Billing\ContractCustomers;
use OCA\Shillinq\Service\Billing\ContractInvoiceWriter;
use OCA\Shillinq\Service\Billing\ContractSigningBiller;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The deferred billing re-reads the contract by uuid.
 */
final class ContractSigningBillerTest extends TestCase {

	/**
	 * The contract the fake register holds, or null when it is gone.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $stored = null;

	/**
	 * The RBAC and multitenancy flags of every read, in order.
	 *
	 * @var list<array{0: bool, 1: bool}>
	 */
	private array $flags = [];

	/**
	 * The contract as stored now is billed, not the copy the event carried.
	 *
	 * @return void
	 */
	public function testBillsTheContractAsStoredNow(): void {
		$this->stored = ['id' => 'k-1', 'clientRef' => 'client-9', 'sourceQuoteRef' => 'q-1', 'quoteKind' => 'build', 'signedAt' => '2026-05-02', 'oneOffValue' => 800.0];
		$written      = [];
		$writer       = $this->createMock(ContractInvoiceWriter::class);
		$writer->expects($this->once())->method('write')->willReturnCallback(
			static function (array $invoices) use (&$written): array {
				$written = $invoices;
				return [];
			}
		);

		$this->biller(writer: $writer)->billByUuid('k-1');

		$this->assertSame([800.0], array_column($written, 'netAmount'));
		$this->assertSame(['cust-1'], array_column($written, 'customerId'));
		$this->assertSame([[false, false], [false, false]], $this->flags, 'the portal client who signed must not scope the re-read or the customer lookup');
	}//end testBillsTheContractAsStoredNow()

	/**
	 * A contract deleted before the job ran, or an empty uuid, bills nothing.
	 *
	 * @return void
	 */
	public function testAGoneContractBillsNothing(): void {
		$writer = $this->createMock(ContractInvoiceWriter::class);
		$writer->expects($this->never())->method('write');

		$this->biller(writer: $writer)->billByUuid('k-1');
		$this->biller(writer: $writer)->billByUuid('');
	}//end testAGoneContractBillsNothing()

	/**
	 * The biller over a fake register: contracts by uuid, one customer for client-9.
	 *
	 * @param ContractInvoiceWriter $writer The writer double.
	 *
	 * @return ContractSigningBiller
	 */
	private function biller(ContractInvoiceWriter $writer): ContractSigningBiller {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('setRegister')->willReturnSelf();
		$objects->method('setSchema')->willReturnSelf();
		$objects->method('find')->willReturnCallback(
			function (int|string $id, mixed $options = null, bool $_rbac = true, bool $_multitenancy = true): ?ObjectEntity {
				$this->flags[] = [$_rbac, $_multitenancy];
				if ($this->stored === null || $id !== $this->stored['id']) {
					return null;
				}

				return (new ObjectEntity())->setObject($this->stored);
			}
		);
		$objects->method('findAll')->willReturnCallback(
			function (array $config = [], bool $_rbac = true, bool $_multitenancy = true): array {
				$this->flags[] = [$_rbac, $_multitenancy];
				return [['id' => 'cust-1']];
			}
		);

		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnArgument(2);

		return new ContractSigningBiller(
			plan: new ContractBillingPlan(appConfig: $config),
			customers: new ContractCustomers(objectService: $objects, appConfig: $config),
			writer: $writer,
			objectService: $objects,
			logger: $this->createMock(LoggerInterface::class),
		);
	}//end biller()
}//end class
