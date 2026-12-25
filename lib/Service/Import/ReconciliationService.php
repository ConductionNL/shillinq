<?php

/**
 * Reconciliation Service
 *
 * The parallel-run acceptance check of an accounting source (REQ-AIM-013): per
 * ledger code, the balance the source reports for a period, the balance
 * shillinq holds for the same period, and the difference. Codes found on one
 * side only are listed, and a period reads reconciled only when every
 * difference is 0.00. Amounts are compared in cents, debit positive.
 *
 * The source side is integriq's `balances` answer (`GET /v1/ledger/balances`
 * for the period). shillinq's side is the period movement of its trial balance
 * (debit minus credit). Which basis e-Boekhouden reports for balance-sheet
 * accounts is pinned on the first recorded answer (integriq
 * accounting-source-eboekhouden task 1.2); until then the basis is the
 * period movement.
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
 * @spec openspec/specs/administration-import-migration/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Import;

use OCA\Shillinq\Kernel\Contracts\TrialBalanceServiceInterface;

/**
 * Compares an accounting source's balances with shillinq's for one period.
 *
 * @spec openspec/specs/administration-import-migration/spec.md
 */
class ReconciliationService {

	/**
	 * The code is on both sides.
	 */
	public const SIDE_BOTH = 'both';

	/**
	 * The code is only in the source.
	 */
	public const SIDE_SOURCE_ONLY = 'source-only';

	/**
	 * The code is only in shillinq.
	 */
	public const SIDE_SHILLINQ_ONLY = 'shillinq-only';

	/**
	 * Constructor.
	 *
	 * @param TrialBalanceServiceInterface $trialBalance shillinq's trial balance.
	 *
	 * @spec openspec/specs/administration-import-migration/spec.md
	 */
	public function __construct(
		private readonly TrialBalanceServiceInterface $trialBalance,
	) {
	}//end __construct()

	/**
	 * The reconciliation of one period of an administration against the source's balances.
	 *
	 * @param array{administrationId:string,periodId:string} $period         The administration and its fiscal period.
	 * @param array<string,mixed>                             $sourceBalances Ledger code => balance, as the source reports it.
	 *
	 * @return array{periodId:string,reconciled:bool,rows:list<array<string,mixed>>}
	 *
	 * @spec openspec/specs/administration-import-migration/spec.md
	 */
	public function reconcile(array $period, array $sourceBalances): array {
		$own = [];
		foreach ($this->trialBalance->compute($period['administrationId'], $period['periodId'])['data'] as $row) {
			$code = (string)($row['accountNumber'] ?? '');
			if ($code !== '') {
				$own[$code] = (self::cents(amount: ($row['debitMovement'] ?? 0)) - self::cents(amount: ($row['creditMovement'] ?? 0)));
			}
		}

		$source = [];
		foreach ($sourceBalances as $code => $amount) {
			$source[(string)$code] = self::cents(amount: $amount);
		}

		return array_merge(['periodId' => $period['periodId']], $this->compare(source: $source, own: $own));

	}//end reconcile()

	/**
	 * Compare two maps of ledger code => cents.
	 *
	 * A code that is missing on one side and zero on the other is not listed:
	 * an unused account is not a difference.
	 *
	 * @param array<string,int> $source The source's balances in cents.
	 * @param array<string,int> $own    shillinq's balances in cents.
	 *
	 * @return array{reconciled:bool,rows:list<array<string,mixed>>}
	 *
	 * @spec openspec/specs/administration-import-migration/spec.md
	 */
	public function compare(array $source, array $own): array {
		$rows       = [];
		$reconciled = true;
		foreach (self::codes(source: $source, own: $own) as $code) {
			$row = self::row(code: $code, pair: [($source[$code] ?? null), ($own[$code] ?? null)]);
			if ($row !== null) {
				$reconciled = ($reconciled === true && $row['difference'] === 0.0 && $row['side'] === self::SIDE_BOTH);
				$rows[]     = $row;
			}
		}

		return ['reconciled' => $reconciled, 'rows' => $rows];

	}//end compare()

	/**
	 * Every ledger code on either side, sorted.
	 *
	 * @param array<string,int> $source The source's balances in cents.
	 * @param array<string,int> $own    shillinq's balances in cents.
	 *
	 * @return list<string>
	 */
	private static function codes(array $source, array $own): array {
		$codes = array_unique(array_merge(array_map('strval', array_keys($source)), array_map('strval', array_keys($own))));
		sort($codes, SORT_STRING);
		return $codes;

	}//end codes()

	/**
	 * One report row, or null for a code that is zero on the only side that has it.
	 *
	 * @param string                     $code The ledger code.
	 * @param array{0:int|null,1:int|null} $pair The source's and shillinq's cents; null where a side lacks the code.
	 *
	 * @return array<string,mixed>|null
	 */
	private static function row(string $code, array $pair): ?array {
		[$source, $own] = $pair;
		$side           = self::side(source: $source, own: $own);
		if ($side !== self::SIDE_BOTH && (int)($source ?? $own) === 0) {
			return null;
		}

		return [
			'code'            => $code,
			'side'            => $side,
			'sourceBalance'   => round((($source ?? 0) / 100), 2),
			'shillinqBalance' => round((($own ?? 0) / 100), 2),
			'difference'      => round(((($source ?? 0) - ($own ?? 0)) / 100), 2),
		];

	}//end row()

	/**
	 * Which side has the code.
	 *
	 * @param int|null $source The source's cents, or null.
	 * @param int|null $own    shillinq's cents, or null.
	 *
	 * @return string
	 */
	private static function side(?int $source, ?int $own): string {
		if ($source === null) {
			return self::SIDE_SHILLINQ_ONLY;
		}

		if ($own === null) {
			return self::SIDE_SOURCE_ONLY;
		}

		return self::SIDE_BOTH;

	}//end side()

	/**
	 * An amount in whole cents.
	 *
	 * @param mixed $amount The amount.
	 *
	 * @return int
	 */
	private static function cents(mixed $amount): int {
		return (int)round(((float)$amount) * 100);

	}//end cents()
}//end class
