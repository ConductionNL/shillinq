<?php

/**
 * Revenue Cutoff Booking
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Posts a period's recognised revenue for the nightly soft close
 * (bookkeeping-ifrs15-revenue REQ-IFRS15-003 and REQ-IFRS15-007): debit the
 * accrued-revenue account, credit the revenue account. Every entry it writes
 * names the administration and period in its sourceDocumentUri, so a rerun
 * reads what the period already carries. When that equals the amount to post,
 * nothing is written; when it differs, the earlier amount is reversed and the
 * new one posted fresh, so the period ends up with exactly one live amount.
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Revenue
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/revenue-cutoff-posting/specs/bookkeeping-ifrs15-revenue/spec.md#requirement-the-soft-close-posts-the-periods-recognised-revenue-once
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Revenue;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Kernel\Contracts\ObjectTransitionRunnerInterface;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCP\IAppConfig;

/**
 * Writes and posts the revenue cut-off entries of a period.
 *
 * @spec openspec/changes/revenue-cutoff-posting/specs/bookkeeping-ifrs15-revenue/spec.md#requirement-the-soft-close-posts-the-periods-recognised-revenue-once
 */
class RevenueCutoffBooking {

	/**
	 * The app config key naming the accrued-revenue account (debited).
	 */
	public const ACCRUED_REVENUE_ACCOUNT_KEY = 'revenueCutoffAccruedRevenueAccount';

	/**
	 * The app config key naming the revenue account (credited).
	 */
	public const REVENUE_ACCOUNT_KEY = 'revenueCutoffRevenueAccount';

	/**
	 * The app that writes these entries, as their sourceDocumentApp.
	 */
	public const SOURCE_APP = 'shillinq';

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface          $objectService OpenRegister's object service.
	 * @param ObjectTransitionRunnerInterface $transitions   Posts journal entries through `postDirect`.
	 * @param RegisterLocation                $settings      The register the objects live in.
	 * @param IAppConfig                      $appConfig     Holds the two account numbers.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly ObjectTransitionRunnerInterface $transitions,
		private readonly RegisterLocation $settings,
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * Whether both accounts the entries post to are configured.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/revenue-cutoff-posting/specs/bookkeeping-ifrs15-revenue/spec.md#requirement-the-soft-close-posts-the-periods-recognised-revenue-once
	 */
	public function accountsConfigured(): bool {
		return $this->account(key: self::ACCRUED_REVENUE_ACCOUNT_KEY) !== ''
			&& $this->account(key: self::REVENUE_ACCOUNT_KEY) !== '';
	}//end accountsConfigured()

	/**
	 * Bring the period's posted revenue cut-off to the given amount.
	 *
	 * @param RevenueCutoff $cutoff The administration, the yyyy-mm period, its last day and the amount in cents.
	 *
	 * @return int The journal entries posted: 0 when the period already carries the amount, 1 for a first
	 *             posting, 2 when an earlier amount was reversed and the new one posted.
	 *
	 * @spec openspec/changes/revenue-cutoff-posting/specs/bookkeeping-ifrs15-revenue/spec.md#requirement-the-soft-close-posts-the-periods-recognised-revenue-once
	 */
	public function post(RevenueCutoff $cutoff): int {
		$entries = $this->resendDrafts(entries: $this->entries(cutoff: $cutoff));
		$live    = $this->liveCents(entries: $entries);
		if ($live === $cutoff->cents) {
			return 0;
		}

		$postings = self::postings(live: $live, cutoff: $cutoff);
		foreach ($postings as $index => [$cents, $text]) {
			$entry = ['serial' => (count($entries) + $index + 1), 'cents' => $cents, 'text' => $text . $cutoff->periodId];
			$this->postJournal(journal: $this->journal(cutoff: $cutoff, entry: $entry));
		}

		return count($postings);
	}//end post()

	/**
	 * Post the entries an earlier failed posting left in draft, so the period carries one live amount.
	 *
	 * @param list<array<string,mixed>> $entries The period's entries.
	 *
	 * @return list<array<string,mixed>> The entries, each resent draft now marked posted.
	 *
	 * @spec openspec/changes/revenue-cutoff-posting/specs/bookkeeping-ifrs15-revenue/spec.md#requirement-the-soft-close-posts-the-periods-recognised-revenue-once
	 */
	private function resendDrafts(array $entries): array {
		foreach ($entries as $index => $entry) {
			if ((string)($entry['state'] ?? '') === 'posted') {
				continue;
			}

			$this->transitions->run(objectId: (string)$entry['id'], action: 'postDirect');
			$entries[$index]['state'] = 'posted';
		}

		return $entries;
	}//end resendDrafts()

	/**
	 * The signed amounts to post with their descriptions: the reversal of what the period carries, then the new amount.
	 *
	 * @param int           $live   The amount the period carries, in cents.
	 * @param RevenueCutoff $cutoff The cut-off.
	 *
	 * @return list<array{0: int, 1: string}>
	 */
	private static function postings(int $live, RevenueCutoff $cutoff): array {
		$postings = [];
		if ($live !== 0) {
			$postings[] = [-$live, 'Reversal of revenue cut-off '];
		}

		if ($cutoff->cents !== 0) {
			$postings[] = [$cutoff->cents, 'Revenue cut-off '];
		}

		return $postings;
	}//end postings()

	/**
	 * The source reference every entry of this administration and period carries.
	 *
	 * @param RevenueCutoff $cutoff The cut-off.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/revenue-cutoff-posting/specs/bookkeeping-ifrs15-revenue/spec.md#requirement-the-soft-close-posts-the-periods-recognised-revenue-once
	 */
	public static function sourceUri(RevenueCutoff $cutoff): string {
		return 'revenue-cutoff/' . $cutoff->administrationId . '/' . $cutoff->periodId;
	}//end sourceUri()

	/**
	 * The cut-off entries already written for the administration and period.
	 *
	 * @param RevenueCutoff $cutoff The cut-off.
	 *
	 * @return list<array<string,mixed>>
	 */
	private function entries(RevenueCutoff $cutoff): array {
		$rows = $this->scoped(schema: 'JournalEntry')->findAll(
			['filters' => ['sourceDocumentApp' => self::SOURCE_APP, 'sourceDocumentUri' => self::sourceUri(cutoff: $cutoff)]]
		);

		$entries = [];
		foreach ($rows as $row) {
			$entry = ObjectIdentifier::recordWithId(candidate: $row);
			if ($entry !== null && (string)($entry['sourceDocumentUri'] ?? '') === self::sourceUri(cutoff: $cutoff)) {
				$entries[] = $entry;
			}
		}

		return $entries;
	}//end entries()

	/**
	 * The net amount in cents the posted entries leave on the accrued-revenue account (debit positive).
	 *
	 * @param list<array<string,mixed>> $entries The entries.
	 *
	 * @return int
	 */
	private function liveCents(array $entries): int {
		$accrued = $this->account(key: self::ACCRUED_REVENUE_ACCOUNT_KEY);
		$cents   = 0;
		foreach ($entries as $entry) {
			if ((string)($entry['state'] ?? '') !== 'posted') {
				continue;
			}

			foreach ((array)($entry['lines'] ?? []) as $line) {
				$cents += self::lineCents(line: (array)$line, account: $accrued);
			}
		}

		return $cents;
	}//end liveCents()

	/**
	 * What one journal line adds to an account in cents: its amount when it debits the account,
	 * minus its amount when it credits it, 0 for another account.
	 *
	 * @param array<string,mixed> $line    The journal line.
	 * @param string              $account The account number.
	 *
	 * @return int
	 */
	private static function lineCents(array $line, string $account): int {
		if ((string)($line['accountNumber'] ?? '') !== $account) {
			return 0;
		}

		$amount = (int)round(((float)($line['amount'] ?? 0)) * 100);
		if ((string)($line['side'] ?? '') === 'debit') {
			return $amount;
		}

		return -$amount;
	}//end lineCents()


	/**
	 * The draft entry: debit accrued revenue and credit revenue for a positive amount, the mirror for a negative one.
	 *
	 * @param RevenueCutoff                               $cutoff The cut-off.
	 * @param array{serial: int, cents: int, text: string} $entry  The entry's serial within the period, its signed
	 *                                                            amount in cents and its description.
	 *
	 * @return array<string,mixed>
	 */
	private function journal(RevenueCutoff $cutoff, array $entry): array {
		return [
			'journalNumber' => 'REVCUT-' . $cutoff->periodId . '-' . $cutoff->administrationId . '-' . $entry['serial'],
			'entryDate' => $cutoff->entryDate,
			'description' => $entry['text'],
			'lines' => $this->lines(cents: $entry['cents'], text: $entry['text']),
			'sourceDocumentApp' => self::SOURCE_APP,
			'sourceDocumentUri' => self::sourceUri(cutoff: $cutoff),
			'journalType' => 'manual',
			'approvalState' => 'not-required',
			'administrationId' => $cutoff->administrationId,
			'state' => 'draft',
		];
	}//end journal()

	/**
	 * The two lines: debit accrued revenue and credit revenue for a positive amount, the mirror for a negative one.
	 *
	 * @param int    $cents The signed amount in cents.
	 * @param string $text  The description.
	 *
	 * @return list<array<string,mixed>>
	 */
	private function lines(int $cents, string $text): array {
		$debit  = $this->account(key: self::ACCRUED_REVENUE_ACCOUNT_KEY);
		$credit = $this->account(key: self::REVENUE_ACCOUNT_KEY);
		if ($cents < 0) {
			[$debit, $credit] = [$credit, $debit];
		}

		$amount = round(abs($cents) / 100, 2);
		return [
			['accountNumber' => $debit, 'side' => 'debit', 'amount' => $amount, 'description' => $text],
			['accountNumber' => $credit, 'side' => 'credit', 'amount' => $amount, 'description' => $text],
		];
	}//end lines()

	/**
	 * A configured account number, trimmed.
	 *
	 * @param string $key The app config key.
	 *
	 * @return string
	 */
	private function account(string $key): string {
		return trim($this->appConfig->getValueString('shillinq', $key, ''));
	}//end account()

	/**
	 * Save a draft journal entry and post it through `postDirect`.
	 *
	 * @param array<string,mixed> $journal The draft entry.
	 *
	 * @return void
	 */
	private function postJournal(array $journal): void {
		$journalId = ObjectIdentifier::resolve(saved: $this->scoped(schema: 'JournalEntry')->saveObject($journal));
		$this->transitions->run(objectId: $journalId, action: 'postDirect');
	}//end postJournal()

	/**
	 * The object service pointed at shillinq's register and a schema.
	 *
	 * @param string $schema The schema slug.
	 *
	 * @return ObjectServiceInterface
	 */
	private function scoped(string $schema): ObjectServiceInterface {
		return $this->objectService->setRegister($this->settings->getRegisterSlug())->setSchema($schema);
	}//end scoped()
}//end class
