<?php

/**
 * Contract invoice writer test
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
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Service\Billing\ContractInvoiceWriter;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

/**
 * Contract invoices are written once per number.
 *
 * @covers \OCA\Shillinq\Service\Billing\ContractInvoiceWriter
 * @uses \OCA\Shillinq\Support\RegisterSlug
 * @uses \OCA\Shillinq\Util\ObjectIdentifier
 */
final class ContractInvoiceWriterTest extends TestCase {

	/**
	 * The ARInvoices in the fake register.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $invoices = [];

	/**
	 * Saved payloads, in order.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $saves = [];

	/**
	 * The RBAC and multitenancy flags of every lookup and save, in order.
	 *
	 * @var list<array{0: bool, 1: bool}>
	 */
	private array $flags = [];

	/**
	 * Two new invoices are written; writing the same two again writes nothing and answers the same ids.
	 *
	 * @return void
	 */
	public function testWritesEachNumberOnce(): void {
		$writer   = $this->writer();
		$invoices = [['invoiceNumber' => 'CON-A-ONEOFF-202603', 'netAmount' => 1.0], ['invoiceNumber' => 'CON-A-RESTOFYEAR-202603', 'netAmount' => 2.0]];

		$first  = $writer->write($invoices);
		$second = $writer->write($invoices);

		$this->assertCount(2, $this->saves);
		$this->assertSame(['CON-A-ONEOFF-202603' => 'inv-1', 'CON-A-RESTOFYEAR-202603' => 'inv-2'], $first);
		$this->assertSame($first, $second);
	}//end testWritesEachNumberOnce()

	/**
	 * An invoice without a number is not written.
	 *
	 * @return void
	 */
	public function testSkipsAnInvoiceWithoutANumber(): void {
		$this->assertSame([], $this->writer()->write([['netAmount' => 1.0]]));
		$this->assertSame([], $this->saves);
	}//end testSkipsAnInvoiceWithoutANumber()

	/**
	 * Record a call's RBAC and multitenancy flags.
	 *
	 * @param bool $rbac         Whether RBAC applied.
	 * @param bool $multitenancy Whether multitenancy applied.
	 *
	 * @return array{} Nothing, so it can be added to a result.
	 */
	private function scoped(bool $rbac, bool $multitenancy): array {
		$this->flags[] = [$rbac, $multitenancy];
		return [];
	}//end scoped()

	/**
	 * Lookups and saves ignore the acting user's RBAC and tenancy: a portal client never decides what is billed.
	 *
	 * @return void
	 */
	public function testReadsAndWritesInSystemContext(): void {
		$this->writer()->write([['invoiceNumber' => 'CON-A-ONEOFF-202603', 'netAmount' => 1.0]]);

		$this->assertSame([[false, false], [false, false]], $this->flags);
	}//end testReadsAndWritesInSystemContext()

	/**
	 * A writer over a fake ARInvoice store.
	 *
	 * @return ContractInvoiceWriter
	 */
	private function writer(): ContractInvoiceWriter {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('setRegister')->willReturnSelf();
		$objects->method('setSchema')->willReturnSelf();
		$objects->method('findAll')->willReturnCallback(
			fn (array $config = [], bool $_rbac = true, bool $_multitenancy = true): array => $this->scoped(rbac: $_rbac, multitenancy: $_multitenancy) + array_map(
				static fn (array $row): ObjectEntity => (new ObjectEntity())->setObject($row),
				array_values(array_filter($this->invoices, static fn (array $row): bool => $row['invoiceNumber'] === ($config['filters']['invoiceNumber'] ?? null)))
			)
		);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): ObjectEntity {
				$this->scoped(rbac: $_rbac, multitenancy: $_multitenancy);
				$this->saves[]    = $object;
				$row              = ['id' => 'inv-'.count($this->saves)] + $object;
				$this->invoices[] = $row;
				return (new ObjectEntity())->setObject($row);
			}
		);

		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($key === 'register' ? 'shillinq' : $default)
		);

		return new ContractInvoiceWriter(objectService: $objects, appConfig: $config);
	}//end writer()
}//end class
