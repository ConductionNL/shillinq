<?php

/**
 * VSO Locked Profit Attribution Listener
 *
 * A fiscal year that Belastingdienst approved in a VSO keeps its profit
 * attribution as it was agreed. A change to a profit attribution of a locked
 * year is refused before it is saved, and the attempt is written to the audit
 * trail of the attribution.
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
 * @spec openspec/specs/bookkeeping-innovatiebox-administratie/spec.md#req-iba-008
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Listener;

use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Shillinq\Kernel\Contracts\InnovatieboxAuditEventLoggerInterface;
use OCA\Shillinq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Shillinq\Kernel\Contracts\VsoLockingValidatorInterface;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IL10N;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Refuses a change to the profit attribution of a VSO-locked year.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/bookkeeping-innovatiebox-administratie/spec.md#req-iba-008
 */
final class VsoLockedProfitAttributionListener implements IEventListener {
	/**
	 * Schema slug of the profit attribution.
	 *
	 * @var string
	 */
	public const SCHEMA = 'IBProfitAttribution';

	/**
	 * Construct the listener.
	 *
	 * @param ListenerSchemaResolverInterface $schemaResolver Matches IBProfitAttribution in shillinq's register.
	 * @param VsoLockingValidatorInterface $vsoValidator Tells whether the year is locked by any of its rows.
	 * @param AuditTrailMapper $auditTrail Receives the refused attempt.
	 * @param IL10N $l10n Translator for the refusal.
	 * @param LoggerInterface $logger Logger for a failed audit write.
	 */
	public function __construct(
		private readonly ListenerSchemaResolverInterface $schemaResolver,
		private readonly VsoLockingValidatorInterface $vsoValidator,
		private readonly AuditTrailMapper $auditTrail,
		private readonly IL10N $l10n,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Refuse an update that changes a profit attribution of a locked year.
	 *
	 * @param Event $event The pre-save event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-innovatiebox-administratie/spec.md#req-iba-008
	 */
	public function handle(Event $event): void {
		$change = $this->profitChange(event: $event);
		if ($change !== null && $this->refuses(change: $change) === true) {
			$this->refuse(event: $event, change: $change);
		}
	}//end handle()

	/**
	 * The profit attribution update an event carries, or null for another schema.
	 *
	 * @param Event $event The event.
	 *
	 * @return ProfitAttributionChange|null
	 */
	private function profitChange(Event $event): ?ProfitAttributionChange {
		if ($event instanceof ObjectUpdatingEvent === false) {
			return null;
		}

		$stored = $event->getOldObject();
		$next = $event->getNewObject();
		if ($stored === null || $next === null || $this->schemaResolver->matchesSchema(entity: $next, expectedSlug: self::SCHEMA) === false) {
			return null;
		}

		return new ProfitAttributionChange($stored, ($stored->getObject() ?? []), ($next->getObject() ?? []));
	}//end profitChange()

	/**
	 * Whether the update is an amendment of a locked year: it changes something, is no signing, and the row or its year is locked.
	 *
	 * @param ProfitAttributionChange $change The update.
	 *
	 * @return bool
	 */
	private function refuses(ProfitAttributionChange $change): bool {
		if ($change->changedKeys() === [] || $change->isSigning() === true) {
			return false;
		}

		return $change->wasLocked() === true
			|| $this->vsoValidator->isYearLocked(administrationId: $change->administrationId(), financialYear: $change->year());
	}//end refuses()

	/**
	 * Stop the save with the refusal and audit the attempt.
	 *
	 * @param Event                   $event  The pre-save event a change was read from.
	 * @param ProfitAttributionChange $change The update.
	 *
	 * @return void
	 */
	private function refuse(Event $event, ProfitAttributionChange $change): void {
		if ($event instanceof ObjectUpdatingEvent === false) {
			return;
		}

		$message = $this->l10n->t(
			'Year %1$s is VSO-locked (VSO-001). Amendments require amended aangifte + Belastingdienst approval.',
			[(string)$change->year()]
		);
		$event->setErrors(['message' => $message, 'field' => $change->changedKeys()[0]]);
		$event->stopPropagation();
		$this->recordAttempt(change: $change);
	}//end refuse()

	/**
	 * Write the refused attempt to the audit trail of the stored attribution. A failed write is logged, never thrown.
	 *
	 * @param ProfitAttributionChange $change The refused update.
	 *
	 * @return void
	 */
	private function recordAttempt(ProfitAttributionChange $change): void {
		$action = InnovatieboxAuditEventLoggerInterface::EVENT_PROFIT_AMENDMENT_BLOCKED;
		try {
			$this->auditTrail->recordObjectEvent(event: new ObjectAuditEvent(object: $change->subject, action: $action, context: $change->auditContext()));
		} catch (Throwable $e) {
			$this->logger->warning('VsoLockedProfitAttributionListener: failed to write the audit row', ['exception' => $e->getMessage()]);
		}
	}//end recordAttempt()
}//end class
