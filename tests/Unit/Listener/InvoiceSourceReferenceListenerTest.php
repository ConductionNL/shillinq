<?php

/**
 * Unit tests for InvoiceSourceReferenceListener.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Listener;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Shillinq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Shillinq\Listener\InvoiceSourceReferenceListener;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The string reference fills the typed source and keeps working (commercial-invoice-facts D3).
 *
 * @spec openspec/changes/archive/2026-12-16-commercial-invoice-facts/tasks.md#task-3.2
 */
class InvoiceSourceReferenceListenerTest extends TestCase {

	private const LEAD     = '0b6a2c3e-1d4f-4a5b-8c9d-0e1f2a3b4c5d';
	private const CONTRACT = '7f1e2d3c-4b5a-4968-8776-655443322110';
	private const OTHER    = '2c4e6a8b-1d3f-4a5c-9e7b-0a2c4e6a8b1d';

	/**
	 * Schema slugs looked up, in order.
	 *
	 * @var list<string>
	 */
	private array $lookups = [];

	/**
	 * The listener over a pipelinq register holding one lead and one contract.
	 *
	 * @param string $schema The schema the saved object is.
	 *
	 * @return InvoiceSourceReferenceListener
	 */
	private function listener(string $schema = 'ARInvoice'): InvoiceSourceReferenceListener {
		$resolver = $this->createMock(ListenerSchemaResolverInterface::class);
		$resolver->method('matchesSchema')->willReturnCallback(
			static fn (?object $entity, string $expectedSlug): bool => $expectedSlug === $schema
		);
		$resolver->method('matchesRegisterAndSchema')->willReturnCallback(
			static fn (?object $entity, string $registerSlug, string $schemaSlug): bool => $entity instanceof ObjectEntity
				&& $entity->getRegister() === $registerSlug
				&& $entity->getSchema() === $schemaSlug
		);

		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options = null): ?ObjectEntity {
				$this->lookups[] = (string)$options?->schema;
				TestCase::assertSame('pipelinq', $options?->register);
				if ($id === 'b3d0f6a1-0000-4000-8000-000000000000') {
					throw new RuntimeException('register missing');
				}

				// As OpenRegister does: a uuid missed in the schema asked for is
				// retried without it, so the answer may be of another schema.
				$known = ['lead' => self::LEAD, 'salesContract' => self::CONTRACT, 'contactPerson' => self::OTHER];
				$schema = array_search($id, $known, true);
				if ($schema === false) {
					return null;
				}

				return (new ObjectEntity())->setRegister('pipelinq')->setSchema($schema);
			}
		);

		return new InvoiceSourceReferenceListener($resolver, $objects, $this->createMock(LoggerInterface::class));
	}//end listener()

	/**
	 * An invoice with the given data.
	 *
	 * @param array<string,mixed> $data The data.
	 *
	 * @return ObjectEntity
	 */
	private function invoice(array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setObject($data);
		return $entity;
	}//end invoice()

	/**
	 * A lead UUID fills sourceLead; the string itself is left as it is.
	 *
	 * @return void
	 */
	public function testALeadUuidFillsSourceLead(): void {
		$event = new ObjectCreatingEvent($this->invoice(['relatedOpportunityReference' => self::LEAD]));
		$event->setModifiedData(['invoiceNumber' => 'F-2026-0001']);

		$this->listener()->handle($event);

		$this->assertSame(['invoiceNumber' => 'F-2026-0001', 'sourceLead' => self::LEAD], $event->getModifiedData());
	}//end testALeadUuidFillsSourceLead()

	/**
	 * A contract UUID set on an update fills sourceContract.
	 *
	 * @return void
	 */
	public function testAContractUuidFillsSourceContractOnUpdate(): void {
		$event = new ObjectUpdatingEvent($this->invoice(['relatedOpportunityReference' => ' '.self::CONTRACT.' ']), $this->invoice([]));

		$this->listener()->handle($event);

		$this->assertSame(['sourceContract' => self::CONTRACT], $event->getModifiedData());
		$this->assertSame(['lead', 'salesContract'], $this->lookups);
	}//end testAContractUuidFillsSourceContractOnUpdate()

	/**
	 * A UUID that find() answers with an object of another schema fills nothing.
	 *
	 * @return void
	 */
	public function testAUuidOfAnotherSchemaFillsNothing(): void {
		$event = new ObjectCreatingEvent($this->invoice(['relatedOpportunityReference' => self::OTHER]));
		$event->setModifiedData(['invoiceNumber' => 'F-2026-0002']);

		$this->listener()->handle($event);

		$this->assertSame(['invoiceNumber' => 'F-2026-0002'], $event->getModifiedData());
		$this->assertSame(['lead', 'salesContract'], $this->lookups);
	}//end testAUuidOfAnotherSchemaFillsNothing()

	/**
	 * A free-text reference, an unknown or unreadable UUID, a set typed field and another schema change nothing.
	 *
	 * @return void
	 */
	public function testTheStringKeepsWorkingWhenNothingResolves(): void {
		foreach ([
			[$this->invoice(['relatedOpportunityReference' => 'OPP-2026-014']), 'ARInvoice'],
			[$this->invoice(['relatedOpportunityReference' => '11111111-2222-4333-8444-555555555555']), 'ARInvoice'],
			[$this->invoice(['relatedOpportunityReference' => 'b3d0f6a1-0000-4000-8000-000000000000']), 'ARInvoice'],
			[$this->invoice(['relatedOpportunityReference' => self::CONTRACT, 'sourceLead' => self::LEAD]), 'ARInvoice'],
			[$this->invoice(['relatedOpportunityReference' => self::LEAD]), 'APInvoice'],
		] as [$entity, $schema]) {
			$event = new ObjectCreatingEvent($entity);
			$this->listener(schema: $schema)->handle($event);
			$this->assertSame([], $event->getModifiedData());
			$this->assertSame($entity->getObject()['relatedOpportunityReference'], $event->getObject()->getObject()['relatedOpportunityReference']);
		}

		$this->listener()->handle(new Event());
	}//end testTheStringKeepsWorkingWhenNothingResolves()
}//end class
