<?php

/**
 * Shillinq VatCodeLedgerLinks
 *
 * Which seeded VAT codes an administration can link to its VAT ledger by the code's ledger
 * hint, and which stay unlinked (design D7a of ledger-booking-types): the sales codes to the
 * output-VAT ledger, the purchase codes to the input-VAT ledger.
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
 * Plans the administration's own copies of the seeded VAT codes, each linked to a ledger.
 *
 * A seeded code is shared and carries no ledger (D7). For an administration it is linked
 * only when exactly one of its accounts carries the code's ledger hint as account number
 * and is marked as a VAT control account, so a chart where that number means something
 * else is left alone. A code the administration already has its own copy of is never
 * touched, so a link a bookkeeper made is never overwritten and the plan is idempotent.
 * Every code that stays unlinked is listed with the reason. A reverse-charge code also needs
 * the ledger its owed VAT posts to, which no hint names, so it is always listed for a
 * bookkeeper to link.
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
				$plan = self::add(plan: $plan, link: ['code' => $code, 'ledger' => self::linkFor(code: $code, accounts: $accounts)]);
			}
		}

		return $plan;
	}//end plan()

	/**
	 * Whether a seeded code is an active sales or purchase code that books VAT and has no ledger yet.
	 *
	 * @param array<string,mixed> $code The VatCode object.
	 *
	 * @return bool
	 */
	private static function needsLink(array $code): bool {
		$unset = trim(string: (string) ($code['ledgerId'] ?? '')) === '';
		$books = in_array(needle: $code['direction'] ?? '', haystack: ['output', 'input'], strict: true) && (float) ($code['rate'] ?? 0) > 0.0;

		return $unset && $books && ($code['active'] ?? true) !== false;
	}//end needsLink()

	/**
	 * The ledger a code links to, or the reason it stays unlinked. A reverse-charge code also
	 * needs the ledger its owed VAT posts to, which no hint names, so it is never linked here.
	 *
	 * @param array<string,mixed>       $code     The VatCode object.
	 * @param list<array<string,mixed>> $accounts The administration's accounts.
	 *
	 * @return array{0: string, 1: string} The identity (empty when unlinked) and the reason.
	 */
	private static function linkFor(array $code, array $accounts): array {
		if (($code['reverseCharge'] ?? false) === true) {
			return ['', 'a reverse-charge code also needs the ledger its owed VAT posts to, which a bookkeeper links'];
		}

		return self::ledgerFor(code: $code, accounts: $accounts);
	}//end linkFor()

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
		$matching = array_values(array: array_filter(array: $accounts, callback: $isLedger));
		if (count(value: $matching) === 1) {
			$identity = (string) ($matching[0]['id'] ?? ($matching[0]['uuid'] ?? ''));
			return [$identity, 'the VAT ledger has no identity'];
		}

		return ['', self::noLedger(matching: $matching, hint: $hint)];
	}//end ledgerFor()

	/**
	 * Why no single VAT ledger carries a hint.
	 *
	 * @param list<array<string,mixed>> $matching The VAT ledgers carrying the hint (none, or more than one).
	 * @param string                    $hint     The ledger hint.
	 *
	 * @return string
	 */
	private static function noLedger(array $matching, string $hint): string {
		if ($matching === []) {
			return sprintf('no VAT ledger carries account number %s', $hint);
		}

		return sprintf('more than one VAT ledger carries account number %s', $hint);
	}//end noLedger()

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
