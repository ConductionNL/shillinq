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
use OCA\Shillinq\Service\Billing\ContractSigningBiller;
use OCA\OpenRegister\Service\Deferral\ListenerDeferralService;
use OCA\Shillinq\BackgroundJob\SignedContractBillingJob;
use Psr\Container\ContainerInterface;
use RuntimeException;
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
	 * With deferral on, a contract with a uuid is queued for the billing job and nothing is written in the request.
	 *
	 * @return void
	 */
	public function testSignedContractIsDeferredToTheBillingJob(): void {
		$writer = $this->createMock(ContractInvoiceWriter::class);
		$writer->expects($this->never())->method('write');

		$deferral = $this->createMock(ListenerDeferralService::class);
		$deferral->method('isDeferralEnabled')->willReturn(true);
		$deferral->expects($this->once())->method('defer')->with(
			SignedContractBillingJob::class,
			['uuid' => 'uuid-k-1'],
			$this->anything(),
			'shillinq.signed-contract-billing|uuid-k-1'
		);

		$contract = $this->contract()->setUuid('uuid-k-1');
		$this->listener(writer: $writer, customers: [['id' => 'cust-1']], deferral: $deferral)->handle(new ObjectCreatedEvent($contract));
	}//end testSignedContractIsDeferredToTheBillingJob()

	/**
	 * A contract that did not come from a quote is not even queued.
	 *
	 * @return void
	 */
	public function testAContractWithoutAQuoteIsNotQueued(): void {
		$deferral = $this->createMock(ListenerDeferralService::class);
		$deferral->method('isDeferralEnabled')->willReturn(true);
		$deferral->expects($this->never())->method('defer');

		$plain = (new ObjectEntity())->setObject(['id' => 'k-2', 'clientRef' => 'client-9'])->setUuid('uuid-k-2');
		$this->listener(writer: $this->createMock(ContractInvoiceWriter::class), customers: [], deferral: $deferral)->handle(new ObjectCreatedEvent($plain));
	}//end testAContractWithoutAQuoteIsNotQueued()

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
	 * @param ListenerDeferralService|null $deferral The deferral service; null bills inline.
	 *
	 * @return SignedContractBillingListener
	 */
	private function listener(ContractInvoiceWriter $writer, array $customers, bool $matches = true, ?ListenerDeferralService $deferral = null): SignedContractBillingListener {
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

		$logger = $this->createMock(LoggerInterface::class);
		$biller = new ContractSigningBiller(
			plan: new ContractBillingPlan(appConfig: $config),
			customers: new ContractCustomers(objectService: $objects, appConfig: $config),
			writer: $writer,
			objectService: $objects,
			logger: $logger,
		);

		$container = $this->createMock(ContainerInterface::class);
		if ($deferral === null) {
			$container->method('get')->willThrowException(new RuntimeException('no deferral'));
		} else {
			$container->method('get')->willReturn($deferral);
		}

		return new SignedContractBillingListener(
			schemaResolver: $resolver,
			biller: $biller,
			container: $container,
			logger: $logger,
		);
	}//end listener()
}//end class
