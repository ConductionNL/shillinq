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

use DomainException;
use OCA\OpenRegister\Lifecycle\LifecycleActionContext;
use OCA\OpenRegister\Lifecycle\LifecycleActionInterface;
use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Kernel\Exception\ManualMatchRefusedException;
use OCA\Shillinq\Service\Bank\MatchPaymentPosting;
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

		try {
			$entryId = $this->posting->post(match: $match, controls: $this->controls());
		} catch (DomainException | ManualMatchRefusedException $e) {
			$match['paymentPostingFinding'] = $e->getMessage();
			$this->logger->warning('PostMatchPaymentAction: the payment was not posted', ['match' => ($match['id'] ?? ''), 'reason' => $e->getMessage()]);
			return $match;
		}

		if ($entryId !== null) {
			$match['paymentJournalEntryId'] = $entryId;
			unset($match['paymentPostingFinding']);
		}

		return $match;
	}//end execute()

	/**
	 * The control account per match type, from the settings the materialise action reads.
	 *
	 * @return array<string,string>
	 */
	private function controls(): array {
		$keys = [
			'ar-invoice' => MaterialiseGlTransactionAction::CFG_AR_CONTROL_ACCOUNT,
			'ap-invoice' => MaterialiseGlTransactionAction::CFG_AP_CONTROL_ACCOUNT,
		];
		$controls = [];
		foreach ($keys as $type => $key) {
			$controls[$type] = trim($this->appConfig->getValueString(AppIdentity::APP_ID, $key, ''));
			if ($controls[$type] === '') {
				$controls[$type] = MaterialiseGlTransactionAction::DEFAULT_ACCOUNTS[$key];
			}
		}

		return $controls;
	}//end controls()
}//end class
