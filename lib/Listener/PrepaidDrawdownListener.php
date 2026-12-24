<?php

/**
 * Prepaid Drawdown Listener
 *
 * A humaniq time entry that is approved draws down the prepaid pool it
 * matches; one that is un-approved or deleted gives the hours back
 * (prepaid-hour-bundles REQ-RETN-015). Only entries of the schema the register
 * fragment declares as a drawdown source, in that app's register, are read.
 *
 * A failure is logged and never blocks the time entry.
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
 * @spec openspec/changes/prepaid-hour-bundles/specs/retainer-billing-management/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\Shillinq\Kernel\Contracts\HrmqCostRateAdapterInterface;
use OCA\Shillinq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Shillinq\Service\Retainer\EntryChange;
use OCA\Shillinq\Service\Retainer\PrepaidDrawdownRuleSource;
use OCA\Shillinq\Service\Retainer\PrepaidDrawdownWriter;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Keeps the drawdown of each approved time entry in step with the entry.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/prepaid-hour-bundles/specs/retainer-billing-management/spec.md
 */
class PrepaidDrawdownListener implements IEventListener {
	/**
	 * The drawdown source schema.
	 */
	public const SOURCE_SCHEMA = 'TimeEntry';

	/**
	 * Construct the listener.
	 *
	 * @param PrepaidDrawdownWriter           $writer         Writes and reverses drawdowns.
	 * @param ListenerSchemaResolverInterface $schemaResolver Tells a humaniq time entry apart.
	 * @param HrmqCostRateAdapterInterface    $humaniq        Humaniq's register slug.
	 * @param LoggerInterface                 $logger         Failures.
	 * @param PrepaidDrawdownRuleSource       $rules          The configured match rules.
	 */
	public function __construct(
		private readonly PrepaidDrawdownWriter $writer,
		private readonly ListenerSchemaResolverInterface $schemaResolver,
		private readonly HrmqCostRateAdapterInterface $humaniq,
		private readonly LoggerInterface $logger,
		private readonly PrepaidDrawdownRuleSource $rules,
	) {
	}//end __construct()

	/**
	 * Handle a created, changed or deleted object.
	 *
	 * @param Event $event The OpenRegister object event.
	 *
	 * @return void
	 *
	 * @listener-placement inline cheap-bounded — every object that is not a
	 *     humaniq time entry returns after a schema check; a time entry costs
	 *     at most two finds and two saves, and only on an approval change.
	 *
	 * @spec openspec/changes/prepaid-hour-bundles/specs/retainer-billing-management/spec.md
	 */
	public function handle(Event $event): void {
		try {
			$entity = $this->timeEntryOf(event: $event);
			$rules  = $this->rules->forSchema(schema: self::SOURCE_SCHEMA);
			if ($entity === null || $rules === null) {
				return;
			}

			$entry = $this->entryOf(event: $event, entity: $entity);
			$this->writer->sync(change: new EntryChange(rules: $rules, entryId: ObjectIdentifier::resolve(saved: $entity), entry: $entry));
		} catch (Throwable $e) {
			$this->logger->warning('PrepaidDrawdownListener: drawdown not updated', ['exception' => $e->getMessage()]);
		}//end try
	}//end handle()

	/**
	 * The event's object when it is a humaniq time entry.
	 *
	 * @param Event $event The event.
	 *
	 * @return ObjectEntity|null The entity, or null for any other object or event.
	 */
	private function timeEntryOf(Event $event): ?ObjectEntity {
		$entity      = $this->objectOf(event: $event);
		$isTimeEntry = $this->schemaResolver->matchesRegisterAndSchema(
			entity: $entity,
			registerSlug: $this->humaniq->registerSlug(),
			schemaSlug: self::SOURCE_SCHEMA
		);
		if ($entity === null || $isTimeEntry === false) {
			return null;
		}

		return $entity;
	}//end timeEntryOf()

	/**
	 * The object an OpenRegister object event carries.
	 *
	 * @param Event $event The event.
	 *
	 * @return ObjectEntity|null The object, or null for another event.
	 */
	private function objectOf(Event $event): ?ObjectEntity {
		return match (true) {
			$event instanceof ObjectUpdatedEvent => $event->getNewObject(),
			$event instanceof ObjectCreatedEvent, $event instanceof ObjectDeletedEvent => $event->getObject(),
			default => null,
		};
	}//end objectOf()

	/**
	 * The entry as it is now; null when the event deleted it.
	 *
	 * @param Event        $event  The event.
	 * @param ObjectEntity $entity The time entry.
	 *
	 * @return array<string, mixed>|null The entry.
	 */
	private function entryOf(Event $event, ObjectEntity $entity): ?array {
		if ($event instanceof ObjectDeletedEvent) {
			return null;
		}

		return ($entity->getObject() ?? []);
	}//end entryOf()
}//end class
