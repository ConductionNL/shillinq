<?php

/**
 * Payout Bank Matcher
 *
 * Reconciles the bank statement line a provider payout arrived as with that
 * payout (design D4, REQ-RPPO-004): a line whose amount equals a booked
 * payout's net amount and whose remittance names its settlement reference gets
 * one confirmed `provider-payout` match, and the payout moves to `reconciled`
 * with the line on it. The payout's posting already booked the money, so the
 * match books nothing.
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Payout
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-receivables-provider-payouts/tasks.md#task-2.5
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Payout;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Kernel\Contracts\ManualMatchServiceInterface;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCA\Shillinq\Support\Cents;

/**
 * Bank statement line to the booked provider payout it brought in.
 *
 * @spec openspec/changes/archive/2026-11-24-receivables-provider-payouts/tasks.md#task-2.5
 */
class PayoutBankMatcher {

	/**
	 * The actor recorded on an automatic payout match.
	 *
	 * @var string
	 */
	public const ACTOR = 'system:bank-match';

	/**
	 * The most booked payouts read for one line.
	 *
	 * @var int
	 */
	private const READ_LIMIT = 500;

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface      $objectService    OpenRegister's object service.
	 * @param RegisterLocation            $registerLocation Where the register lives.
	 * @param ManualMatchServiceInterface $manualMatch      Writes and confirms the match.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly RegisterLocation $registerLocation,
		private readonly ManualMatchServiceInterface $manualMatch,
	) {
	}//end __construct()

	/**
	 * The booked, not yet reconciled payout a bank line brought in, or null.
	 *
	 * @param array<string, mixed> $line The bank statement line.
	 *
	 * @return array<string, mixed>|null The payout, with its id.
	 *
	 * @spec openspec/changes/archive/2026-11-24-receivables-provider-payouts/tasks.md#task-2.5
	 */
	public function find(array $line): ?array {
		$cents = Cents::fromEuros(amount: ($line['amount'] ?? 0));
		$text  = $this->searchText(line: $line);
		if ($cents <= 0 || trim($text) === '') {
			return null;
		}

		$query = ['cents' => $cents, 'text' => $text, 'administrationId' => trim((string)($line['administrationId'] ?? ''))];
		$found = $this->candidates(query: $query);

		// Two payouts with the same net and reference cannot be told apart: leave the line to the bookkeeper.
		if (count($found) !== 1) {
			return null;
		}

		return $found[0];
	}//end find()

	/**
	 * The lower-cased text of a bank line a settlement reference may be quoted in.
	 *
	 * @param array<string, mixed> $line The bank statement line.
	 *
	 * @return string
	 */
	private function searchText(array $line): string {
		$parts = [(string)($line['remittanceInfo'] ?? ''), (string)($line['endToEndRef'] ?? ''), (string)($line['reference'] ?? '')];
		return mb_strtolower(implode(' ', $parts));
	}//end searchText()

	/**
	 * The booked payouts a bank line may have brought in.
	 *
	 * @param array<string, mixed> $query The line's `cents`, its lower-cased `text` and its `administrationId` (or '').
	 *
	 * @return list<array<string, mixed>>
	 */
	private function candidates(array $query): array {
		$found = [];
		foreach ($this->bookedPayouts() as $payout) {
			if ($this->matches(payout: $payout, query: $query) === true) {
				$found[] = $payout;
			}
		}

		return $found;
	}//end candidates()

	/**
	 * Whether a payout has the line's net amount, the line's administration and a reference the line quotes.
	 *
	 * @param array<string, mixed> $payout The payout.
	 * @param array<string, mixed> $query  The line's `cents`, `text` and `administrationId`.
	 *
	 * @return bool
	 */
	private function matches(array $payout, array $query): bool {
		return Cents::fromEuros(amount: ($payout['amountNet'] ?? 0)) === $query['cents']
			&& $this->isOfAdministration(payout: $payout, administrationId: $query['administrationId']) === true
			&& $this->quotes(text: $query['text'], reference: (string)($payout['settlementReference'] ?? '')) === true;
	}//end matches()

	/**
	 * Whether a payout is the administration's; any payout is when the line names none.
	 *
	 * @param array<string, mixed> $payout           The payout.
	 * @param string               $administrationId The line's administration, or ''.
	 *
	 * @return bool
	 */
	private function isOfAdministration(array $payout, string $administrationId): bool {
		return $administrationId === '' || trim((string)($payout['administrationId'] ?? '')) === $administrationId;
	}//end isOfAdministration()

	/**
	 * Match a new bank line to its payout, if it brought one in.
	 *
	 * @param array<string, mixed> $line The unmatched bank statement line, with its id.
	 *
	 * @return array<string, mixed>|null The confirmed match, or null when the line brought in no payout.
	 *
	 * @spec openspec/changes/archive/2026-11-24-receivables-provider-payouts/tasks.md#task-2.5
	 */
	public function reconcile(array $line): ?array {
		$payout = $this->find(line: $line);
		if ($payout === null) {
			return null;
		}

		$match = $this->manualMatch->matchProviderPayout(line: $line, payout: $payout, actor: self::ACTOR);

		$payout['bankStatementLineId'] = (string)($line['id'] ?? '');
		$payout['state'] = 'reconciled';
		$this->scoped()->saveObject(object: $payout);

		return $match;
	}//end reconcile()

	/**
	 * The payouts that are booked and carry no bank line yet.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function bookedPayouts(): array {
		$payouts = [];
		foreach ($this->scoped()->findAll(['filters' => ['state' => 'booked'], 'limit' => self::READ_LIMIT]) as $row) {
			$payout = ObjectIdentifier::recordWithId(candidate: $row);
			if ($payout === null || (string)($payout['state'] ?? '') !== 'booked' || trim((string)($payout['bankStatementLineId'] ?? '')) !== '') {
				continue;
			}

			$payouts[] = $payout;
		}

		return $payouts;
	}//end bookedPayouts()

	/**
	 * Whether the line text holds the settlement reference as a whole token.
	 *
	 * @param string $text      The lower-cased line text.
	 * @param string $reference The settlement reference.
	 *
	 * @return bool
	 */
	private function quotes(string $text, string $reference): bool {
		$needle = mb_strtolower(trim($reference));
		if ($needle === '') {
			return false;
		}

		return preg_match('/(?<![a-z0-9_])' . preg_quote($needle, '/') . '(?![a-z0-9_])/u', $text) === 1;
	}//end quotes()

	/**
	 * The object service scoped to the payout schema.
	 *
	 * @return ObjectServiceInterface
	 */
	private function scoped(): ObjectServiceInterface {
		return $this->objectService->setRegister($this->registerLocation->getRegisterSlug())->setSchema(PayoutIntakeService::SCHEMA);
	}//end scoped()
}//end class
