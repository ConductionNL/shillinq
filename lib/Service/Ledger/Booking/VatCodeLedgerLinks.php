<?php

/**
 * Shillinq VatCodeLedgerLinks
 *
 * Which seeded sales and purchase VAT codes an administration can link to its VAT ledger by the code's
 * ledger hint, and which stay unlinked (design D7a of ledger-booking-types).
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
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Ledger\Booking;

/**
 * Plans the administration's own copies of the seeded sales and purchase VAT codes, each linked to a ledger.
 *
 * A seeded code is shared and carries no ledger (D7). For an administration it is linked
 * only when exactly one of its accounts carries the code's ledger hint as account number
 * and is marked as a VAT control account, so a chart where that number means something
 * else is left alone. A code the administration already has its own copy of is never
 * touched, so a link a bookkeeper made is never overwritten and the plan is idempotent.
 * Every code that stays unlinked is listed with the reason.
 *
 * @spec openspec/changes/ledger-booking-types/specs/bookkeeping-journal-entries/spec.md
 */
final class VatCodeLedgerLinks {

	/**
	 * Plan the links for one administration.
	 *
	 * @param array{shared: list<array<string,mixed>>, own: list<array<string,mixed>>} $codes    The seeded codes and the administration's own codes.
	 * @param list<array<string,mixed>>                                                $accounts The administration's accounts.
	 *
	 * @return array{link: list<array<string,mixed>>, unlinked: array<string,string>} The codes to create, each a copy
	 *                                                                                  with `ledgerId` set, and the
	 *                                                                                  unlinked codes with their reason.
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public static function plan(array $codes, array $accounts): array {
		$owned = array_column(array: $codes['own'], column_key: 'code');
		$plan  = ['link' => [], 'unlinked' => []];
		foreach ($codes['shared'] as $code) {
			if (self::needsLink(code: $code) === true && in_array(needle: $code['code'], haystack: $owned, strict: true) === false) {
				$plan = self::add(plan: $plan, link: ['code' => $code, 'ledger' => self::ledgerFor(code: $code, accounts: $accounts)]);
			}
		}

		return $plan;
	}//end plan()

	/**
	 * Whether a seeded code books VAT on one ledger and has no ledger yet: a sales or a
	 * purchase code with a rate. A reverse-charge code also needs the ledger the owed VAT
	 * goes to, which no hint names, so it is left for a bookkeeper.
	 *
	 * @param array<string,mixed> $code The VatCode object.
	 *
	 * @return bool
	 */
	private static function needsLink(array $code): bool {
		$unset  = trim(string: (string) ($code['ledgerId'] ?? '')) === '';
		$books  = in_array(needle: ($code['direction'] ?? ''), haystack: ['output', 'input'], strict: true) && (float) ($code['rate'] ?? 0) > 0.0;
		$single = ($code['reverseCharge'] ?? false) !== true;

		return $unset && $books && $single && ($code['active'] ?? true) !== false;
	}//end needsLink()

	/**
	 * The ledger identity a code's hint names, or the reason there is none.
	 *
	 * @param array<string,mixed>       $code     The VatCode object.
	 * @param list<array<string,mixed>> $accounts The administration's accounts.
	 *
	 * @return array{0: string, 1: string} The identity (empty when unlinked) and the reason.
	 */
	private static function ledgerFor(array $code, array $accounts): array {
		$hint = trim(string: (string) ($code['ledgerHint'] ?? ''));
		if ($hint === '') {
			return ['', 'the code names no ledger hint'];
		}

		$isLedger = static fn (array $account): bool => self::isVatLedger(account: $account, hint: $hint);

		return self::onlyLedger(matching: array_values(array: array_filter(array: $accounts, callback: $isLedger)), hint: $hint);
	}//end ledgerFor()

	/**
	 * The identity of the one matching VAT ledger, or why there is none.
	 *
	 * @param list<array<string,mixed>> $matching The VAT ledgers carrying the hint.
	 * @param string                    $hint     The ledger hint.
	 *
	 * @return array{0: string, 1: string} The identity (empty when unlinked) and the reason.
	 */
	private static function onlyLedger(array $matching, string $hint): array {
		if (count(value: $matching) === 1) {
			$identity = (string) ($matching[0]['id'] ?? ($matching[0]['uuid'] ?? ''));
			return [$identity, 'the VAT ledger has no identity'];
		}

		if ($matching === []) {
			return ['', sprintf('no VAT ledger carries account number %s', $hint)];
		}

		return ['', sprintf('more than one VAT ledger carries account number %s', $hint)];
	}//end onlyLedger()

	/**
	 * Whether an account carries the hint and is a VAT control account.
	 *
	 * @param array<string,mixed> $account The account.
	 * @param string              $hint    The ledger hint.
	 *
	 * @return bool
	 */
	private static function isVatLedger(array $account, string $hint): bool {
		return trim(string: (string) ($account['accountNumber'] ?? '')) === $hint && ($account['controlAccountFor'] ?? '') === 'vat';
	}//end isVatLedger()

	/**
	 * Add one code to the plan: as a linked copy, or as unlinked with its reason.
	 *
	 * @param array{link: list<array<string,mixed>>, unlinked: array<string,string>} $plan The plan so far.
	 * @param array{code: array<string,mixed>, ledger: array{0: string, 1: string}}    $link The code and its ledger.
	 *
	 * @return array{link: list<array<string,mixed>>, unlinked: array<string,string>}
	 */
	private static function add(array $plan, array $link): array {
		[$ledgerId, $reason] = $link['ledger'];
		if ($ledgerId === '') {
			$plan['unlinked'][(string) $link['code']['code']] = $reason;
			return $plan;
		}

		$plan['link'][] = array_merge(self::withoutIdentity(object: $link['code']), ['ledgerId' => $ledgerId]);
		return $plan;
	}//end add()

	/**
	 * A seeded object without its id and OpenRegister metadata, so it saves as a new object.
	 *
	 * @param array<string,mixed> $object The seeded object.
	 *
	 * @return array<string,mixed>
	 */
	private static function withoutIdentity(array $object): array {
		$keep = static fn (string|int $key): bool => in_array(needle: $key, haystack: ['id', 'uuid'], strict: true) === false
			&& str_starts_with(haystack: (string) $key, needle: '@') === false;

		return array_filter(array: $object, callback: $keep, mode: ARRAY_FILTER_USE_KEY);
	}//end withoutIdentity()
}//end class
