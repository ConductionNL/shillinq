<?php

/**
 * Inventory Item SKU Listener
 *
 * Generates the SKU of a new inventory item from its SKU template.
 *
 * @category Listener
 * @package  OCA\Shillinq\Listener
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

namespace OCA\Shillinq\Listener;

use InvalidArgumentException;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\Shillinq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Shillinq\Service\SkuGenerator;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;

/**
 * Fills `sku` on a created inventory item that names a `skuTemplate` and has no SKU.
 *
 * A SKU the user typed is kept, an item without a template is left as it is, and
 * a template that does not exist (or cannot be read) never blocks the save: the
 * item is saved without a SKU and a warning is logged.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/sku-generated-on-save/specs/inventory-barcode-sku/spec.md
 */
class InventoryItemSkuListener implements IEventListener {

	/**
	 * The schema the SKU is generated for.
	 *
	 * @var string
	 */
	private const SCHEMA_SLUG = 'InventoryItem';

	/**
	 * Constructor.
	 *
	 * @param ListenerSchemaResolverInterface $schemaResolver Tells an inventory item apart.
	 * @param SkuGenerator                    $generator      Builds a SKU from a template.
	 * @param LoggerInterface                 $logger         PSR logger.
	 */
	public function __construct(
		private readonly ListenerSchemaResolverInterface $schemaResolver,
		private readonly SkuGenerator $generator,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Put a generated SKU on a created inventory item.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/sku-generated-on-save/specs/inventory-barcode-sku/spec.md
	 */
	public function handle(Event $event): void {
		if (($event instanceof ObjectCreatingEvent) === false) {
			return;
		}

		$entity = $event->getObject();
		if (is_object($entity) === false || $this->schemaResolver->matchesSchema(entity: $entity, expectedSlug: self::SCHEMA_SLUG) === false) {
			return;
		}

		// What the save will carry: the object's own data, then what an earlier listener changed.
		$item     = array_merge((array)($entity->getObject() ?? []), (array)$event->getModifiedData());
		$template = self::text(value: ($item['skuTemplate'] ?? null));
		if ($template === '' || self::text(value: ($item['sku'] ?? null)) !== '') {
			return;
		}

		try {
			$sku = $this->generator->generate(item: $item, templateId: $template);
		} catch (InvalidArgumentException $exception) {
			$this->logger->warning(
				'Shillinq: no SKU generated for a new inventory item',
				['template' => $template, 'reason' => $exception->getMessage()]
			);
			return;
		}

		// Merge, never replace: another listener may already have modified the data.
		$event->setModifiedData(array_merge((array)$event->getModifiedData(), ['sku' => $sku]));
	}//end handle()

	/**
	 * A value as trimmed text, or an empty string when it is not a string or number.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string The text.
	 */
	private static function text(mixed $value): string {
		if (is_string($value) === true || is_int($value) === true) {
			return trim((string)$value);
		}

		return '';
	}//end text()
}//end class
