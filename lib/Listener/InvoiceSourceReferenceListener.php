<?php

/**
 * Invoice Source Reference Listener
 *
 * Fills an invoice's typed source reference from its string reference.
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
 * @spec openspec/changes/archive/2026-12-16-commercial-invoice-facts/tasks.md#task-3.2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Listener;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Shillinq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Sets `sourceLead` or `sourceContract` on an AR invoice whose
 * `relatedOpportunityReference` holds the UUID of a pipelinq lead or
 * salesContract (design D3).
 *
 * The string stays exactly as it was; a typed field that is already set is
 * never overwritten; a reference that is not a UUID, or that resolves to
 * nothing the caller can read, leaves the invoice as it is. The lookup runs
 * with the caller's own rights, so a source they cannot see is never linked.
 * A failure never blocks the save.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/archive/2026-12-16-commercial-invoice-facts/tasks.md#task-3.2
 */
class InvoiceSourceReferenceListener implements IEventListener {

	/**
	 * The register that holds the sources.
	 *
	 * @var string
	 */
	public const SOURCE_REGISTER = 'pipelinq';

	/**
	 * Source schema slug to the typed field it fills, in lookup order.
	 *
	 * @var array<string, string>
	 */
	public const SOURCES = [
		'lead'          => 'sourceLead',
		'salesContract' => 'sourceContract',
	];

	/**
	 * A UUID in its canonical text form.
	 *
	 * @var string
	 */
	private const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

	/**
	 * Constructor.
	 *
	 * @param ListenerSchemaResolverInterface $schemaResolver Tells an AR invoice apart.
	 * @param ObjectServiceInterface          $objectService  Reads the source in pipelinq's register.
	 * @param LoggerInterface                 $logger         PSR logger.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-16-commercial-invoice-facts/tasks.md#task-3.2
	 */
	public function __construct(
		private readonly ListenerSchemaResolverInterface $schemaResolver,
		private readonly ObjectServiceInterface $objectService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Fill the typed source on a created or updated AR invoice.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-16-commercial-invoice-facts/tasks.md#task-3.2
	 */
	public function handle(Event $event): void {
		if ($event instanceof ObjectCreatingEvent) {
			$this->fill(event: $event, entity: $event->getObject());
			return;
		}

		if ($event instanceof ObjectUpdatingEvent) {
			$this->fill(event: $event, entity: $event->getNewObject());
		}
	}//end handle()

	/**
	 * Put the typed source on the event when the string names one.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event  The pre-save event.
	 * @param mixed                                   $entity The invoice being saved.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-16-commercial-invoice-facts/tasks.md#task-3.2
	 */
	private function fill(ObjectCreatingEvent|ObjectUpdatingEvent $event, mixed $entity): void {
		if (is_object($entity) === false || $this->schemaResolver->matchesSchema(entity: $entity, expectedSlug: 'ARInvoice') === false) {
			return;
		}

		$invoice   = array_merge((array)($entity->getObject() ?? []), (array)$event->getModifiedData());
		$reference = self::text(value: ($invoice['relatedOpportunityReference'] ?? null));
		if (preg_match(self::UUID, $reference) !== 1) {
			return;
		}

		foreach (self::SOURCES as $field) {
			if (self::text(value: ($invoice[$field] ?? null)) !== '') {
				// Already linked: never overwrite, and never link a second kind.
				return;
			}
		}

		$field = $this->sourceField(uuid: $reference);
		if ($field === null) {
			return;
		}

		// Merge, never replace: another listener may already have modified the data.
		$event->setModifiedData(array_merge((array)$event->getModifiedData(), [$field => $reference]));
	}//end fill()

	/**
	 * The typed field a source UUID belongs in, or null when it is neither.
	 *
	 * @param string $uuid The UUID from the string reference.
	 *
	 * @return string|null The field name.
	 *
	 * @spec openspec/changes/archive/2026-12-16-commercial-invoice-facts/tasks.md#task-3.2
	 */
	private function sourceField(string $uuid): ?string {
		foreach (self::SOURCES as $schema => $field) {
			try {
				$found = $this->objectService->find($uuid, new ObjectFindOptions(register: self::SOURCE_REGISTER, schema: $schema));
			} catch (Throwable $e) {
				$this->logger->debug('InvoiceSourceReferenceListener: source not readable', ['schema' => $schema, 'exception' => $e->getMessage()]);
				continue;
			}

			// OpenRegister's find() retries a uuid missed in the schema without the
			// schema, so only an answer that IS a <schema> in the source register
			// names the field; an object of another schema is a miss.
			$isSource = $found !== null
				&& $this->schemaResolver->matchesRegisterAndSchema(entity: $found, registerSlug: self::SOURCE_REGISTER, schemaSlug: $schema) === true;
			if ($isSource === true) {
				return $field;
			}
		}

		return null;
	}//end sourceField()

	/**
	 * A trimmed string of a scalar, '' otherwise.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-12-16-commercial-invoice-facts/tasks.md#task-3.2
	 */
	private static function text(mixed $value): string {
		if (is_scalar($value) === false) {
			return '';
		}

		return trim((string)$value);
	}//end text()
}//end class
