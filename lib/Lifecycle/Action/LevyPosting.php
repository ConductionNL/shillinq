<?php

/**
 * Shillinq LevyPosting
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Maps a posted water board levy assessment (a WaterBoardLevyPosting) onto the
 * two lines of its journal entry: the assessment amount debited to the
 * receivable account and credited to the revenue account the posting names.
 * The posting carries no ledger lines of its own (REQ-WSB-004); the entry is
 * written by MaterialiseGlTransactionAction, which refuses an unbalanced one.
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
 * @spec openspec/changes/levy-posting-journal-entry/tasks.md#task-2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Lifecycle\Action;

use OCA\Shillinq\Support\Cents;
use RuntimeException;

/**
 * Maps a WaterBoardLevyPosting onto balanced posting lines.
 *
 * @spec openspec/changes/levy-posting-journal-entry/tasks.md#task-2
 */
final class LevyPosting {

	/**
	 * The header and the two lines of the levy's journal entry.
	 *
	 * @param array<string, mixed> $posting  The WaterBoardLevyPosting.
	 * @param string               $sourceId The posting id.
	 *
	 * @return array{header: array<string, mixed>, lines: list<array<string, mixed>>}
	 *
	 * @throws RuntimeException When the amount is not above zero or an account is missing.
	 *
	 * @spec openspec/changes/levy-posting-journal-entry/tasks.md#task-2
	 */
	public function map(array $posting, string $sourceId): array {
		$label = sprintf('Levy posting %s %s', (string)($posting['levyType'] ?? ''), (string)($posting['assessmentYear'] ?? $sourceId));
		$cents = $this->amountOf(posting: $posting, label: $label);
		$accounts = $this->accountsOf(posting: $posting, label: $label);

		return [
			'header' => ['transactionNumber' => 'LEVY-' . $sourceId, 'postingDate' => date('Y-m-d'), 'description' => $label, 'journalType' => 'manual'],
			'lines' => [
				['accountNumber' => $accounts['debit'], 'side' => 'debit', 'cents' => $cents, 'description' => $label],
				['accountNumber' => $accounts['credit'], 'side' => 'credit', 'cents' => $cents, 'description' => $label],
			],
		];
	}//end map()

	/**
	 * The assessment amount in cents.
	 *
	 * @param array<string, mixed> $posting The WaterBoardLevyPosting.
	 * @param string               $label   The posting label, for the message.
	 *
	 * @return int Cents above zero.
	 *
	 * @throws RuntimeException When the amount is not above zero.
	 */
	private function amountOf(array $posting, string $label): int {
		$cents = Cents::fromEuros(amount: ($posting['assessmentAmount'] ?? 0));
		if ($cents <= 0) {
			throw new RuntimeException("{$label} has no assessment amount above zero and was not posted.");
		}

		return $cents;
	}//end amountOf()

	/**
	 * The debit and credit account the posting names.
	 *
	 * @param array<string, mixed> $posting The WaterBoardLevyPosting.
	 * @param string               $label   The posting label, for the message.
	 *
	 * @return array{debit: string, credit: string}
	 *
	 * @throws RuntimeException When an account is missing.
	 */
	private function accountsOf(array $posting, string $label): array {
		$debit = trim((string)($posting['debitAccountNumber'] ?? ''));
		$credit = trim((string)($posting['creditAccountNumber'] ?? ''));
		if ($debit === '' || $credit === '') {
			throw new RuntimeException("{$label} names no debit and credit account and was not posted.");
		}

		return ['debit' => $debit, 'credit' => $credit];
	}//end accountsOf()
}//end class
