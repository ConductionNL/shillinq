<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Listener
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

namespace OCA\Shillinq\Tests\Unit\Listener;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\Shillinq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Shillinq\Listener\SignedContractBillingListener;
use OCA\Shillinq\Service\Billing\ContractBillingPlan;
use OCA\Shillinq\Service\Billing\ContractCustomers;
use OCA\Shillinq\Service\Billing\ContractInvoiceWriter;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A signed pipelinq contract gets its signing invoices for the one customer it maps to.
 */
final class SignedContractBillingListenerTest extends TestCase {

	/**
	 * A March hosting contract bills its one-off lines and the rest of the year to the mapped customer.
	 *
	 * @return void
	 */
	public function testSignedContractIsBilledToTheMappedCustomer(): void {
		$written = [];
		$writer  = $this->createMock(ContractInvoiceWriter::class);
		$writer->expects($this->once())->method('write')->willReturnCallback(
			static function (array $invoices) use (&$written): array {
				$written = $invoices;
				return [];
			}
		);

		$this->listener(writer: $writer, customers: [['id' => 'cust-1']])->handle(new ObjectCreatedEvent($this->contract()));

		$this->assertCount(2, $written);
		$this->assertSame(['cust-1'], array_values(array_unique(array_column($written, 'customerId'))));
	}//end testSignedContractIsBilledToTheMappedCustomer()

	/**
	 * No customer, or two, carrying the client's reference means no invoice.
	 *
	 * @return void
	 */
	public function testNoSingleCustomerMeansNoInvoice(): void {
		foreach ([[], [['id' => 'a'], ['id' => 'b']]] as $customers) {
			$writer = $this->createMock(ContractInvoiceWriter::class);
			$writer->expects($this->never())->method('write');

			$this->listener(writer: $writer, customers: $customers)->handle(new ObjectCreatedEvent($this->contract()));
		}
	}//end testNoSingleCustomerMeansNoInvoice()

	/**
	 * A contract that did not come from a quote, or another schema, is left alone.
	 *
	 * @return void
	 */
	public function testIgnoresOtherObjects(): void {
		$writer = $this->createMock(ContractInvoiceWriter::class);
		$writer->expects($this->never())->method('write');

		$plain = (new ObjectEntity())->setObject(['id' => 'k-2', 'clientRef' => 'client-9', 'signedAt' => '2026-03-15']);
		$this->listener(writer: $writer, customers: [['id' => 'cust-1']])->handle(new ObjectCreatedEvent($plain));
		$this->listener(writer: $writer, customers: [['id' => 'cust-1']], matches: false)->handle(new ObjectCreatedEvent($this->contract()));
	}//end testIgnoresOtherObjects()

	/**
	 * A contract made from a signed hosting quote.
	 *
	 * @return ObjectEntity
	 */
	private function contract(): ObjectEntity {
		return (new ObjectEntity())->setObject(
			[
				'id'               => 'k-1',
				'title'            => 'Hosting',
				'clientRef'        => 'client-9',
				'sourceQuoteRef'   => 'q-1',
				'quoteKind'        => 'hosting',
				'signedAt'         => '2026-03-15T14:00:00+01:00',
				'valuePerInterval' => 100.0,
				'oneOffValue'      => 2500.0,
			]
		);
	}//end contract()

	/**
	 * The listener with a fake customer register.
	 *
	 * @param ContractInvoiceWriter      $writer    The writer double.
	 * @param list<array<string, mixed>> $customers The CustomerMaster rows the lookup finds.
	 * @param bool                       $matches   Whether the entity is a pipelinq salesContract.
	 *
	 * @return SignedContractBillingListener
	 */
	private function listener(ContractInvoiceWriter $writer, array $customers, bool $matches = true): SignedContractBillingListener {
		$resolver = $this->createMock(ListenerSchemaResolverInterface::class);
		$resolver->method('matchesRegisterAndSchema')->willReturn($matches);

		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('setRegister')->willReturnSelf();
		$objects->method('setSchema')->willReturnSelf();
		$objects->method('findAll')->willReturnCallback(
			function (array $config) use ($customers): array {
				$this->assertSame(['externalReference' => 'client-9'], $config['filters']);
				return $customers;
			}
		);

		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnArgument(2);

		return new SignedContractBillingListener(
			schemaResolver: $resolver,
			plan: new ContractBillingPlan(appConfig: $config),
			writer: $writer,
			customers: new ContractCustomers(objectService: $objects, appConfig: $config),
			logger: $this->createMock(LoggerInterface::class),
		);
	}//end listener()
}//end class
