<?php

/**
 * Shillinq LedgerCodeCollisions
 *
 * Reports ledger codes shared by more than one ledger (REQ-LBT-005, design D4).
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Ledger\Booking
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-6
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Ledger\Booking;

/**
 * Ledgers are joined by identity, so a code two ledgers share is a finding, not an error.
 *
 * @spec openspec/changes/ledger-booking-types/specs/bookkeeping-journal-entries/spec.md
 */
final class LedgerCodeCollisions {

	public const CODE = 'ledger-code-not-unique';

	/**
	 * One warning per code that more than one ledger carries.
	 *
	 * @param array<int,array<string,mixed>> $ledgers Ledgers with a code and an identity (sourceRef or id).
	 *
	 * @return list<array<string,mixed>> Findings: severity, code, message, context with the code and the ledgers.
	 *
	 * @spec openspec/changes/ledger-booking-types/specs/bookkeeping-journal-entries/spec.md
	 */
	public function findings(array $ledgers): array {
		$findings = [];
		foreach (self::identitiesByCode(ledgers: $ledgers) as $code => $identities) {
			if (count(value: $identities) > 1) {
				$findings[] = self::finding(code: (string) $code, identities: $identities);
			}
		}

		return $findings;
	}//end findings()

	/**
	 * The distinct ledger identities per code.
	 *
	 * @param array<int,array<string,mixed>> $ledgers The ledgers.
	 *
	 * @return array<string,list<string>> Identities keyed by code.
	 */
	private static function identitiesByCode(array $ledgers): array {
		$byCode = [];
		foreach ($ledgers as $ledger) {
			$code     = (string) ($ledger['code'] ?? '');
			$identity = (string) ($ledger['sourceRef'] ?? ($ledger['id'] ?? ''));
			if ($code !== '' && $identity !== '') {
				$byCode[$code][$identity] = $identity;
			}
		}

		return array_map(callback: 'array_values', array: $byCode);
	}//end identitiesByCode()

	/**
	 * The warning for one shared code.
	 *
	 * @param string       $code       The shared code.
	 * @param list<string> $identities The ledgers carrying it.
	 *
	 * @return array<string,mixed>
	 */
	private static function finding(string $code, array $identities): array {
		return [
			'severity' => 'warning',
			'code'     => self::CODE,
			'message'  => sprintf(
				'%d ledgers share code %s; lines are joined to their ledger by identity, never by this code.',
				count(value: $identities),
				$code
			),
			'context'  => ['ledgerCode' => $code, 'ledgers' => $identities],
		];
	}//end finding()
}//end class
