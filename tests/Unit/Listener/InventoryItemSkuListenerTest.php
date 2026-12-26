<?php

/**
 * Tests for InventoryItemSkuListener.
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
 * @spec openspec/changes/sku-generated-on-save/specs/inventory-barcode-sku/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Shillinq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Shillinq\Listener\InventoryItemSkuListener;
use OCA\Shillinq\Service\SkuGenerator;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A new inventory item with a SKU template and no SKU gets its SKU from the template (REQ-SKU-002).
 *
 * @spec openspec/changes/sku-generated-on-save/specs/inventory-barcode-sku/spec.md
 */
class InventoryItemSkuListenerTest extends TestCase {

	private const APPAREL = [
		'name'         => 'Running shirt',
		'skuTemplate'  => 'RETAIL_APPAREL_TEMPLATE',
		'category'     => 'Apparel',
		'manufacturer' => 'Nike',
		'size'         => 'M',
		'color'        => 'Black',
	];

	/**
	 * The logger the listener was given.
	 *
	 * @var LoggerInterface&\PHPUnit\Framework\MockObject\MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The listener over the real generator and the shipped templates.
	 *
	 * @param string $schema The schema the saved object is.
	 *
	 * @return InventoryItemSkuListener
	 */
	private function listener(string $schema = 'InventoryItem'): InventoryItemSkuListener {
		$resolver = $this->createMock(ListenerSchemaResolverInterface::class);
		$resolver->method('matchesSchema')->willReturnCallback(
			static fn (?object $entity, string $expectedSlug): bool => $expectedSlug === $schema
		);
		$this->logger = $this->createMock(LoggerInterface::class);

		return new InventoryItemSkuListener($resolver, new SkuGenerator(), $this->logger);
	}//end listener()

	/**
	 * A create event for an item with the given data.
	 *
	 * @param array<string,mixed> $data The item's data.
	 *
	 * @return ObjectCreatingEvent
	 */
	private function creating(array $data): ObjectCreatingEvent {
		$entity = new ObjectEntity();
		$entity->setObject($data);

		return new ObjectCreatingEvent($entity);
	}//end creating()

	/**
	 * Scenario: a new product gets its SKU from its template.
	 *
	 * @return void
	 */
	public function testANewItemGetsItsSkuFromItsTemplate(): void {
		$event = $this->creating(self::APPAREL);

		$this->listener()->handle($event);

		self::assertSame(['sku' => 'AP-NK-M-000'], $event->getModifiedData());
	}//end testANewItemGetsItsSkuFromItsTemplate()

	/**
	 * Scenario: a SKU the user typed is kept.
	 *
	 * @return void
	 */
	public function testATypedSkuIsKept(): void {
		$event = $this->creating(self::APPAREL + ['sku' => 'MY-OWN-SKU']);

		$this->listener()->handle($event);

		self::assertSame([], (array)$event->getModifiedData());
	}//end testATypedSkuIsKept()

	/**
	 * A SKU that is only whitespace counts as no SKU.
	 *
	 * @return void
	 */
	public function testABlankSkuIsFilledIn(): void {
		$event = $this->creating(['sku' => '  '] + self::APPAREL);

		$this->listener()->handle($event);

		self::assertSame(['sku' => 'AP-NK-M-000'], $event->getModifiedData());
	}//end testABlankSkuIsFilledIn()

	/**
	 * Scenario: an item without a template is unchanged.
	 *
	 * @return void
	 */
	public function testAnItemWithoutATemplateIsUnchanged(): void {
		$event = $this->creating(['name' => 'Loose item', 'category' => 'Apparel']);

		$this->listener()->handle($event);

		self::assertSame([], (array)$event->getModifiedData());
	}//end testAnItemWithoutATemplateIsUnchanged()

	/**
	 * Scenario: an unknown template does not block the save, and a warning is logged.
	 *
	 * @return void
	 */
	public function testAnUnknownTemplateSavesWithoutASkuAndLogsAWarning(): void {
		$event    = $this->creating(['skuTemplate' => 'NO_SUCH_TEMPLATE'] + self::APPAREL);
		$listener = $this->listener();
		$this->logger->expects(self::once())->method('warning')->with(
			self::stringContains('no SKU generated'),
			self::callback(static fn (array $context): bool => $context['template'] === 'NO_SUCH_TEMPLATE')
		);

		$listener->handle($event);

		self::assertSame([], (array)$event->getModifiedData());
		self::assertFalse($event->isPropagationStopped());
	}//end testAnUnknownTemplateSavesWithoutASkuAndLogsAWarning()

	/**
	 * Another schema's objects are not touched, even with the same field names.
	 *
	 * @return void
	 */
	public function testAnotherSchemaIsLeftAlone(): void {
		$event = $this->creating(self::APPAREL);

		$this->listener(schema: 'Barcode')->handle($event);

		self::assertSame([], (array)$event->getModifiedData());
	}//end testAnotherSchemaIsLeftAlone()

	/**
	 * What an earlier listener already changed is kept next to the SKU.
	 *
	 * @return void
	 */
	public function testEarlierModifiedDataIsKeptAndRead(): void {
		$event = $this->creating(['name' => 'Running shirt', 'skuTemplate' => 'RETAIL_APPAREL_TEMPLATE', 'category' => 'Apparel']);
		$event->setModifiedData(['manufacturer' => 'Adidas', 'size' => 'L', 'color' => 'Red']);

		$this->listener()->handle($event);

		self::assertSame(['manufacturer' => 'Adidas', 'size' => 'L', 'color' => 'Red', 'sku' => 'AP-AD-L-F00'], $event->getModifiedData());
	}//end testEarlierModifiedDataIsKeptAndRead()

	/**
	 * An update is not a create: a SKU is only ever generated for a new item.
	 *
	 * @return void
	 */
	public function testAnUpdateGeneratesNothing(): void {
		$entity = new ObjectEntity();
		$entity->setObject(self::APPAREL);
		$event = new ObjectUpdatingEvent($entity, new ObjectEntity());

		$this->listener()->handle($event);

		self::assertSame([], (array)$event->getModifiedData());
	}//end testAnUpdateGeneratesNothing()

	/**
	 * Any other event is ignored.
	 *
	 * @return void
	 */
	public function testAnotherEventIsIgnored(): void {
		$this->listener()->handle(new Event());

		$this->addToAssertionCount(1);
	}//end testAnotherEventIsIgnored()
}//end class
