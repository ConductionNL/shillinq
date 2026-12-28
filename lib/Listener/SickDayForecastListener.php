<?php

/**
 * Sick Day Forecast Listener
 *
 * Recalculates the urencriterium forecast when a sick day is registered, so a
 * worsening status raises its switch alert at once (REQ-URC-003).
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
 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#scenario-omslagalert-bij-ziekte
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Listener;

use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\Shillinq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Shillinq\Service\HoursForecastRecalculation;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Runs the forecast recalculation for a saved sick day.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#scenario-omslagalert-bij-ziekte
 */
final class SickDayForecastListener implements IEventListener {

	/**
	 * The schema of a day registration.
	 */
	public const DAY_SCHEMA = 'UrenDagregistratie';

	/**
	 * Constructor.
	 *
	 * @param HoursForecastRecalculation      $recalculation  Recalculates the year and raises the alert.
	 * @param ListenerSchemaResolverInterface $schemaResolver Resolves an entity's schema slug.
	 * @param LoggerInterface                 $logger         Logger.
	 */
	public function __construct(
		private readonly HoursForecastRecalculation $recalculation,
		private readonly ListenerSchemaResolverInterface $schemaResolver,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Recalculate the forecast when a created or updated day registration is a sick day.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @listener-placement inline correctness — the switch alert must exist as soon as the sick
	 *   day is saved (the scenario's "at once"); every other object returns on the schema check.
	 *
	 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#scenario-omslagalert-bij-ziekte
	 */
	public function handle(Event $event): void {
		$entity = null;
		if ($event instanceof ObjectCreatedEvent) {
			$entity = $event->getObject();
		} else if ($event instanceof ObjectUpdatedEvent) {
			$entity = $event->getNewObject();
		}

		if ($entity === null || $this->schemaResolver->schemaSlug(entity: $entity) !== self::DAY_SCHEMA) {
			return;
		}

		try {
			$this->recalculation->recalculateForSickDay(registration: ($entity->getObject() ?? []), asOf: gmdate('Y-m-d'));
		} catch (Throwable $e) {
			$this->logger->warning('SickDayForecastListener: forecast not recalculated', ['exception' => $e->getMessage()]);
		}

	}//end handle()
}//end class
