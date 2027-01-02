<?php

/**
 * Scenario test: a new product with a SKU template is saved.
 *
 * Runs the create path the way OpenRegister runs it: the SKU listener fills
 * the item on ObjectCreatingEvent, then the result is validated against the
 * real merged register schema.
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
 * @spec openspec/specs/inventory-barcode-sku/spec.md#req-sku-006-the-inventoryitem-schema-shall-be-patched-with-three-additive-barcode-related-fields
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\Shillinq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Shillinq\Listener\InventoryItemSkuListener;
use OCA\Shillinq\Service\SkuGenerator;
use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Proves a new InventoryItem naming a SKU template saves with its SKU.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
class InventoryItemCreatedWithTemplateScenarioTest extends TestCase
{
    /**
     * Scenario: new product can be created with barcode template.
     *
     * A new item with skuTemplate RETAIL_APPAREL_TEMPLATE and no SKU gets
     * its SKU on create, and the item as it is saved validates against the
     * InventoryItem schema.
     *
     * @return void
     *
     * @spec openspec/specs/inventory-barcode-sku/spec.md#req-sku-006-the-inventoryitem-schema-shall-be-patched-with-three-additive-barcode-related-fields
     */
    public function testANewItemWithASkuTemplateIsSaved(): void
    {
        $item = [
            'name'         => 'Running shirt',
            'skuTemplate'  => 'RETAIL_APPAREL_TEMPLATE',
            'category'     => 'Apparel',
            'manufacturer' => 'Nike',
            'size'         => 'M',
            'color'        => 'Black',
        ];

        $resolver = $this->createStub(ListenerSchemaResolverInterface::class);
        $resolver->method('matchesSchema')->willReturnCallback(
            static fn (?object $entity, string $expectedSlug): bool => $expectedSlug === 'InventoryItem'
        );
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('warning');

        $entity = new ObjectEntity();
        $entity->setObject($item);
        $event = new ObjectCreatingEvent($entity);

        (new InventoryItemSkuListener($resolver, new SkuGenerator(), $logger))->handle($event);

        $saved = array_merge($item, $event->getModifiedData());
        $this->assertSame(expected: 'AP-NK-M-000', actual: $saved['sku'] ?? null);
        $this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'InventoryItem', object: $saved));
    }
}
