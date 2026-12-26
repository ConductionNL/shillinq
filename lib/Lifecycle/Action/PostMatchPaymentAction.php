<?php

/**
 * Shillinq PostMatchPaymentAction
 *
 * Lifecycle action on a ReconciliationMatch's confirm transition: post the payment of an invoice
 * match as a booking of type 3 or 4, when the declaration says `booking: journal` (ledger-booking-types
 * design D8d, task 8.5c2).
 *
 * @category Lifecycle
 * @package  OCA\Shillinq\Lifecycle\Action
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Lifecycle\Action;

use OCA\Shillinq\Service\Bank\MatchControlAccounts;
use OCA\Shillinq\Service\Bank\MatchPaymentPosting;
use OCA\Shillinq\Kernel\Exception\ManualMatchRefusedException;
use OCA\OpenRegister\Lifecycle\LifecycleActionContext;
use OCA\OpenRegister\Lifecycle\LifecycleActionInterface;
use DomainException;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * Without `booking: journal` the match is returned unchanged and nothing is posted, as before.
 * With it, the payment entry's id is stamped on the match as `paymentJournalEntryId`. A refusal
 * is recorded on the match as `paymentPostingFinding` and logged; it never fails the confirm, so
 * a settlement does not wait on the books.
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */
class PostMatchPaymentAction implements LifecycleActionInterface {

	/**
	 * Hold the collaborators.
	 *
	 * @param MatchPaymentPosting $posting   Posts the payment.
	 * @param IAppConfig          $appConfig The control account settings.
	 * @param LoggerInterface     $logger    Logs a refusal.
	 */
	public function __construct(
		private readonly MatchPaymentPosting $posting,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Post the match's payment when declared.
	 *
	 * @param LifecycleActionContext $context The transition context.
	 *
	 * @return array<string,mixed> The match, with its payment entry or its finding.
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function execute(LifecycleActionContext $context): array {
		$match = $context->objectData;
		if (($context->parameters['booking'] ?? '') !== 'journal') {
			return $match;
		}

		return $this->posted(match: $match);
	}//end execute()

	/**
	 * The match with its payment posted: the journal entry's id, or the refusal as a finding.
	 *
	 * @param array<string,mixed> $match The match.
	 *
	 * @return array<string,mixed>
	 */
	private function posted(array $match): array {
		try {
			$entryId = $this->posting->post(match: $match, controls: (new MatchControlAccounts(appConfig: $this->appConfig))->byMatchType());
		} catch (DomainException | ManualMatchRefusedException $e) {
			return $this->refused(match: $match, reason: $e->getMessage());
		}

		if ($entryId !== null) {
			$match['paymentJournalEntryId'] = $entryId;
			unset($match['paymentPostingFinding']);
		}

		return $match;
	}//end posted()

	/**
	 * The match with the reason its payment was not posted, logged as a warning.
	 *
	 * @param array<string,mixed> $match  The match.
	 * @param string              $reason Why the posting was refused.
	 *
	 * @return array<string,mixed>
	 */
	private function refused(array $match, string $reason): array {
		$match['paymentPostingFinding'] = $reason;
		$this->logger->warning('PostMatchPaymentAction: the payment was not posted', ['match' => ($match['id'] ?? ''), 'reason' => $reason]);

		return $match;
	}//end refused()
}//end class
