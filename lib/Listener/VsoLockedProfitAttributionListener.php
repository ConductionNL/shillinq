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
		if ($event instanceof ObjectUpdatingEvent === false) {
			return;
		}

		$new = $event->getNewObject();
		$old = $event->getOldObject();
		if ($new === null || $old === null || $this->schemaResolver->matchesSchema(entity: $new, expectedSlug: self::SCHEMA) === false) {
			return;
		}

		$before = ($old->getObject() ?? []);
		$after = ($new->getObject() ?? []);
		$changed = $this->changedKeys(before: $before, after: $after);
		if ($changed === [] || $this->isSigning(before: $before, after: $after, changed: $changed) === true) {
			return;
		}

		if ($this->yearLocked(before: $before, after: $after) === false) {
			return;
		}

		$year = (int)($before['financialYear'] ?? ($after['financialYear'] ?? 0));
		$event->setErrors(
			[
				'message' => $this->l10n->t(
					'Year %1$s is VSO-locked (VSO-001). Amendments require amended aangifte + Belastingdienst approval.',
					[(string)$year]
				),
				'field' => $changed[0],
			]
		);
		$event->stopPropagation();

		$this->recordAttempt(subject: $old, before: $before, changed: $changed);
	}//end handle()

	/**
	 * Whether the update only signs the VSO: `vso_locked` goes from false to true and nothing else changes.
	 *
	 * @param array<string, mixed> $before  The attribution as stored.
	 * @param array<string, mixed> $after   The attribution as it would be saved.
	 * @param list<string>         $changed The fields the update changes.
	 *
	 * @return bool
	 */
	private function isSigning(array $before, array $after, array $changed): bool {
		return $changed === ['vso_locked']
			&& ($before['vso_locked'] ?? false) === false
			&& ($after['vso_locked'] ?? false) === true;
	}//end isSigning()

	/**
	 * Whether the year of the attribution is locked: the stored row is locked, or another row of the same year is.
	 *
	 * @param array<string, mixed> $before The attribution as stored.
	 * @param array<string, mixed> $after  The attribution as it would be saved.
	 *
	 * @return bool
	 */
	private function yearLocked(array $before, array $after): bool {
		if (($before['vso_locked'] ?? false) === true) {
			return true;
		}

		$administrationId = (string)($before['administrationId'] ?? ($after['administrationId'] ?? ''));
		$financialYear = (int)($before['financialYear'] ?? ($after['financialYear'] ?? 0));

		return $this->vsoValidator->isYearLocked(administrationId: $administrationId, financialYear: $financialYear);
	}//end yearLocked()

	/**
	 * The fields an update changes.
	 *
	 * @param array<string, mixed> $before The attribution as stored.
	 * @param array<string, mixed> $after  The attribution as it would be saved.
	 *
	 * @return list<string>
	 */
	private function changedKeys(array $before, array $after): array {
		$changed = [];
		foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $key) {
			if (($before[$key] ?? null) !== ($after[$key] ?? null)) {
				$changed[] = (string)$key;
			}
		}

		return $changed;
	}//end changedKeys()

	/**
	 * Write the refused attempt to the audit trail of the stored attribution. A failed write is logged, never thrown.
	 *
	 * @param object               $subject The stored attribution.
	 * @param array<string, mixed> $before  Its data.
	 * @param list<string>         $changed The fields the refused update would have changed.
	 *
	 * @return void
	 */
	private function recordAttempt(object $subject, array $before, array $changed): void {
		$context = [
			'administrationId' => (string)($before['administrationId'] ?? ''),
			'financialYear' => (int)($before['financialYear'] ?? 0),
			'subject_schema' => self::SCHEMA,
			'subject_id' => (string)$subject->getUuid(),
			'reason' => 'vso_locked',
			'details' => ['changed_keys' => $changed],
		];
		try {
			$this->auditTrail->recordObjectEvent(
				event: new ObjectAuditEvent(object: $subject, action: InnovatieboxAuditEventLoggerInterface::EVENT_PROFIT_AMENDMENT_BLOCKED, context: $context)
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'VsoLockedProfitAttributionListener: failed to write the audit row',
				['exception' => $e->getMessage()]
			);
		}
	}//end recordAttempt()
}//end class
