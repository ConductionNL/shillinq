<?php

/**
 * Scenario tests for the commercial-invoice-facts spec.
 *
 * Each test drives the shipped daily job, settlement rule, lifecycle declaration
 * or listener with the GIVEN of one spec scenario and asserts its THEN. These
 * scenarios have no screen of their own, so this suite is their proof instead
 * of a Playwright test.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Scenario
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/commercial-invoice-facts/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Shillinq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Shillinq\Listener\InvoiceSourceReferenceListener;
use OCA\Shillinq\Service\Bank\InvoiceSettlementService;
use OCA\Shillinq\Service\Dunning\DunningRecords;
use OCA\Shillinq\Service\DunningRunService;
use OCA\Shillinq\Service\Dunning\DunningTickRunner;
use OCA\Shillinq\Service\Lifecycle\ObjectTransitionRunner;
use OCA\Shillinq\Tests\Unit\Service\Bank\LifecycleFaithfulTransitionEngine;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use OCA\Shillinq\Util\ObjectRows;
use OCP\IAppConfig;
use OCP\Lock\ILockingProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * One test per commercial-invoice-facts scenario.
 */
final class CommercialInvoiceFactsScenariosTest extends TestCase {

	/**
	 * The day the daily job runs.
	 */
	private const TODAY = '2026-10-22T06:00:00+00:00';

	/**
	 * A pipelinq lead UUID.
	 */
	private const LEAD = '0b6a2c3e-1d4f-4a5b-8c9d-0e1f2a3b4c5d';

	/**
	 * Run the daily job over invoices in the given states and read them back.
	 *
	 * @param array<string,array{state:string,dueDate:string}> $invoices Record id to its state and due date.
	 *
	 * @return array<string,string> Record id to its lifecycle state after the run.
	 */
	private function dailyJob(array $invoices): array {
		$rows = [];
		foreach ($invoices as $id => $invoice) {
			$rows[] = [
				'id' => $id,
				'administrationId' => 'ADM-KADE',
				'invoiceNumber' => 'F-' . $id,
				'invoiceDate' => '2026-09-01',
				'dueDate' => $invoice['dueDate'],
				'lifecycleState' => $invoice['state'],
				'currency' => 'EUR',
				'grossAmount' => 121.0,
			];
		}

		$store = new InMemoryObjectServiceStub(
			data: [
				'Administration' => [
					[
						'id' => 'uuid-adm-kade',
						'administrationCode' => 'ADM-KADE',
						'name' => 'Adviesbureau Kade B.V.',
						'legalForm' => 'bv',
						'status' => 'actief',
						'dunningEnabled' => false,
					],
				],
				'ARInvoice' => $rows,
			],
			idFiltersMatchNothing: true
		);

		$config = [];
		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($config + ['register' => 'shillinq'])[$key] ?? $default
		);
		$appConfig->method('setValueString')->willReturn(true);

		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willReturn($store);
		$dunning = new DunningRunService(
			container: $container,
			appConfig: $appConfig,
			logger: new NullLogger(),
			records: new DunningRecords($store, $appConfig, new NullLogger())
		);

		$engineContainer = $this->createStub(ContainerInterface::class);
		$engineContainer->method('has')->willReturn(true);
		$engineContainer->method('get')->willReturn(new LifecycleFaithfulTransitionEngine(store: $store, schemas: ['ARInvoice']));

		$runner = new DunningTickRunner(
			objectService: $store,
			dunning: $dunning,
			transitions: new ObjectTransitionRunner(container: $engineContainer),
			locks: $this->createMock(ILockingProvider::class),
			appConfig: $appConfig,
			logger: new NullLogger()
		);
		$runner->runAll(now: new DateTimeImmutable(self::TODAY));

		$states = [];
		foreach (ObjectRows::all(rows: $store->setSchema('ARInvoice')->findAll([], _rbac: false, _multitenancy: false)) as $row) {
			$states[(string)$row['id']] = (string)$row['lifecycleState'];
		}

		return $states;
	}//end dailyJob()

	/**
	 * The declared transition, with the fields its actions stamp.
	 *
	 * @param string $name The transition name.
	 *
	 * @return array{from:mixed,to:string,stamped:array<string,mixed>}
	 */
	private function transition(string $name): array {
		$declared = RegisterSchema::schema(slug: 'ARInvoice')['x-openregister-lifecycle']['transitions'][$name];
		$stamped  = [];
		foreach ((array)($declared['actions'] ?? []) as $action) {
			if (($action['action'] ?? '') === 'set-fields') {
				$stamped = array_merge($stamped, (array)$action['actionParameters']);
			}
		}

		return ['from' => $declared['from'], 'to' => (string)$declared['to'], 'stamped' => $stamped];
	}//end transition()

	/**
	 * Scenario: due yesterday. An issued invoice due yesterday is overdue after the daily job.
	 *
	 * @return void
	 */
	public function testDueYesterday(): void {
		$states = $this->dailyJob(
			[
				'inv-late' => ['state' => 'issued', 'dueDate' => '2026-10-21'],
				'inv-today' => ['state' => 'issued', 'dueDate' => '2026-10-22'],
			]
		);

		self::assertSame('overdue', $states['inv-late']);
		// An invoice due today is not yet late.
		self::assertSame('issued', $states['inv-today']);
	}//end testDueYesterday()

	/**
	 * Scenario: paid or cancelled invoices stay. Their lifecycleState is unchanged after the daily job.
	 *
	 * @return void
	 */
	public function testPaidOrCancelledInvoicesStay(): void {
		$states = $this->dailyJob(
			[
				'inv-paid' => ['state' => 'paid', 'dueDate' => '2026-09-01'],
				'inv-cancelled' => ['state' => 'cancelled', 'dueDate' => '2026-09-01'],
				'inv-written-off' => ['state' => 'written-off', 'dueDate' => '2026-09-01'],
			]
		);

		self::assertSame(['inv-paid' => 'paid', 'inv-cancelled' => 'cancelled', 'inv-written-off' => 'written-off'], $states);
	}//end testPaidOrCancelledInvoicesStay()

	/**
	 * Scenario: settled by the last payment. The payment that settles an invoice runs
	 * the transition that stamps paidAt with the moment, from issued and from overdue.
	 *
	 * @return void
	 */
	public function testSettledByTheLastPayment(): void {
		self::assertSame('mark-paid', InvoiceSettlementService::transitionFor('ARInvoice', 'issued', false));
		self::assertSame('pay-overdue', InvoiceSettlementService::transitionFor('ARInvoice', 'overdue', false));

		foreach (['mark-paid' => 'issued', 'pay-overdue' => 'overdue'] as $name => $from) {
			$declared = $this->transition(name: $name);
			self::assertSame($from, $declared['from']);
			self::assertSame('paid', $declared['to']);
			self::assertSame(['paidAt' => '@now'], $declared['stamped']);
		}
	}//end testSettledByTheLastPayment()

	/**
	 * Scenario: partial payment. A payment of 40 on an invoice of 100 runs no transition,
	 * so the invoice stays issued and paidAt stays empty.
	 *
	 * @return void
	 */
	public function testPartialPayment(): void {
		foreach (['issued', 'overdue'] as $state) {
			self::assertNull(InvoiceSettlementService::transitionFor('ARInvoice', $state, true));
		}

		// Only the two paid transitions stamp paidAt, so no other path fills it.
		$stampers = [];
		foreach (array_keys(RegisterSchema::schema(slug: 'ARInvoice')['x-openregister-lifecycle']['transitions']) as $name) {
			if (array_key_exists('paidAt', $this->transition(name: $name)['stamped']) === true) {
				$stampers[] = $name;
			}
		}

		sort($stampers);
		self::assertSame(['mark-paid', 'pay-overdue'], $stampers);
		self::assertNotContains('paidAt', (array)(RegisterSchema::schema(slug: 'ARInvoice')['required'] ?? []));
	}//end testPartialPayment()

	/**
	 * Scenario: string reference holds a lead UUID. Saving an invoice whose
	 * relatedOpportunityReference is a lead's UUID sets sourceLead and leaves the string alone.
	 *
	 * @return void
	 */
	public function testStringReferenceHoldsALeadUuid(): void {
		$resolver = $this->createMock(ListenerSchemaResolverInterface::class);
		$resolver->method('matchesSchema')->willReturn(true);
		$resolver->method('matchesRegisterAndSchema')->willReturnCallback(
			static fn (?object $entity, string $registerSlug, string $schemaSlug): bool => $entity instanceof ObjectEntity
				&& $entity->getRegister() === $registerSlug
				&& $entity->getSchema() === $schemaSlug
		);
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturnCallback(
			static function (int|string $id, ?ObjectFindOptions $options = null): ?ObjectEntity {
				if ($id !== self::LEAD) {
					return null;
				}

				return (new ObjectEntity())->setRegister('pipelinq')->setSchema('lead');
			}
		);

		$invoice = new ObjectEntity();
		$invoice->setObject(['relatedOpportunityReference' => self::LEAD]);
		$event = new ObjectCreatingEvent($invoice);
		(new InvoiceSourceReferenceListener($resolver, $objects, new NullLogger()))->handle($event);

		self::assertSame(['sourceLead' => self::LEAD], $event->getModifiedData());
		self::assertSame(self::LEAD, $invoice->getObject()['relatedOpportunityReference']);

		$properties = RegisterSchema::schema(slug: 'ARInvoice')['properties'];
		foreach (['sourceLead', 'sourceContract'] as $field) {
			self::assertArrayHasKey($field, $properties);
		}

		self::assertSame('uuid', $properties['sourceLead']['format']);
	}//end testStringReferenceHoldsALeadUuid()
}//end class
