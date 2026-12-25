<?php

/**
 * Shillinq LedgerAccountIndex
 *
 * The target account number of each staged ledger, by the ledger's identity (design D4).
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-5
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Import;

/**
 * Joins a staged ledger, by its source reference, to the account its code is mapped onto.
 *
 * A booking line names its ledger by identity; the account number on the journal line is
 * for display and for the existing readers. A ledger whose code has no target account is
 * left out, so a line on it is refused rather than booked on a guessed account.
 *
 * @spec openspec/changes/ledger-booking-types/specs/bookkeeping-journal-entries/spec.md
 */
final class LedgerAccountIndex {

	/**
	 * Account number by ledger identity for the batch's staged ledgers.
	 *
	 * @param array<string,mixed> $batch The ImportBatch object data.
	 *
	 * @return array<string,string>
	 *
	 * @spec openspec/changes/ledger-booking-types/specs/bookkeeping-journal-entries/spec.md
	 */
	public static function fromBatch(array $batch): array {
		$targets = self::targetsByCode(mappings: (array) ($batch['mappings'] ?? []));
		$index   = [];
		foreach ((array) ($batch['stagingPayload']['ledgerAccounts'] ?? []) as $ledger) {
			$identity = (string) ($ledger['sourceRef'] ?? '');
			$target   = ($targets[(string) ($ledger['code'] ?? '')] ?? '');
			if ($identity !== '' && $target !== '') {
				$index[$identity] = $target;
			}
		}

		return $index;
	}//end fromBatch()

	/**
	 * The target account of each mapped source code.
	 *
	 * @param array<int,array<string,mixed>> $mappings The batch's account mappings.
	 *
	 * @return array<string,string>
	 */
	private static function targetsByCode(array $mappings): array {
		$targets = [];
		foreach ($mappings as $mapping) {
			$target = trim((string) ($mapping['targetAccount'] ?? ''));
			if ($target !== '') {
				$targets[(string) ($mapping['sourceCode'] ?? '')] = $target;
			}
		}

		return $targets;
	}//end targetsByCode()
}//end class
