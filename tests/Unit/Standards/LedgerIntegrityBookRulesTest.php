<?php

/**
 * Unit tests for the ledger book rules of LedgerIntegrityBookRules.
 *
 * Each rule is reached through LedgerIntegrityChecks::checks(), the registry
 * that hosts the trait, so the shared field helpers it calls run for real.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Standards
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Standards;

use OCA\Shillinq\Standards\Checks\LedgerIntegrityChecks;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Covers the trait OCA\Shillinq\Standards\Support\LedgerIntegrityBookRules.
 */
final class LedgerIntegrityBookRulesTest extends TestCase {

	/**
	 * A posted, balanced, locked entry that satisfies every book rule.
	 *
	 * @param array<string, mixed> $overrides Fields to change; null removes one.
	 *
	 * @return array<string, mixed>
	 */
	private static function entry(array $overrides = []): array {
		$entry = array_merge(
			LedgerIntegrityChecks::seedSpec()['GLTransaction'],
			[
				'state'             => 'posted',
				'transactionNumber' => 'JE-2026-0001',
				'postingDate'       => '2026-03-31',
				'sourceReference'   => 'INV-2026-0042',
				'lines'             => [
					['accountNumber' => '1300', 'side' => 'debit', 'amount' => 121.00],
					['accountNumber' => '8000', 'side' => 'credit', 'amount' => 100.00],
					['accountNumber' => '1630', 'side' => 'credit', 'amount' => 21.00],
				],
			],
			$overrides
		);

		return array_filter($entry, static fn ($value): bool => $value !== null);
	}//end entry()

	/**
	 * Runs one rule of the GLTransaction registry.
	 *
	 * @param string               $rule The rule id.
	 * @param array<string, mixed> $o    The entry.
	 *
	 * @return bool
	 */
	private static function holds(string $rule, array $o): bool {
		$check = LedgerIntegrityChecks::checks()['GLTransaction'][$rule];
		return $check($o, ['jurisdiction' => 'NL']);
	}//end holds()

	/**
	 * Every rule id the trait backs.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function bookRules(): array {
		$ids = [
			'gl-double-entry-balanced',
			'gl-trial-balance-reconciles',
			'gl-no-deletion-only-reversal',
			'gl-period-locking',
			'gl-change-audit-trail',
			'de-hgb239-2-timely-orderly',
			'de-ao146-1-timely-complete',
			'de-gobd-vollstaendigkeit',
			'de-gobd-zeitgerechte-buchungen',
			'de-hgb239-3-no-undetectable-change',
			'de-ao146-4-no-unrecorded-change',
			'de-gobd-unveraenderbarkeit',
			'de-gobd-belegfunktion',
			'de-gobd-datenzugriff-z3',
			'fr-fec-mandatory-export',
			'fr-fec-validated-entries',
			'fr-fec-18-fields',
			'fr-pcg-chronological-irreversible',
			'fr-nf525-inalterability',
			'fr-comm-l123-22-no-blank-no-gap',
		];

		$cases = [];
		foreach ($ids as $id) {
			$cases[$id] = [$id];
		}

		return $cases;
	}//end bookRules()

	/**
	 * A complete posted entry satisfies every book rule.
	 *
	 * @param string $rule The rule id.
	 *
	 * @return void
	 */
	#[DataProvider('bookRules')]
	public function testACompletePostedEntrySatisfiesTheRule(string $rule): void {
		self::assertTrue(self::holds($rule, self::entry()), $rule . ' should hold for a complete posted entry.');
	}//end testACompletePostedEntrySatisfiesTheRule()

	/**
	 * An entry whose debits and credits do not net to zero fails both balance rules.
	 *
	 * @return void
	 */
	public function testAnUnbalancedEntryFailsTheBalanceRules(): void {
		$lines = [
			['accountNumber' => '1300', 'side' => 'debit', 'amount' => 121.00],
			['accountNumber' => '8000', 'side' => 'credit', 'amount' => 100.00],
		];

		self::assertFalse(self::holds('gl-double-entry-balanced', self::entry(['lines' => $lines])));
		self::assertFalse(self::holds('gl-trial-balance-reconciles', self::entry(['lines' => $lines])));
		self::assertFalse(self::holds('gl-double-entry-balanced', self::entry(['lines' => []])));
	}//end testAnUnbalancedEntryFailsTheBalanceRules()

	/**
	 * A posted entry must be locked, a reversal must name what it reverses, a draft is still editable.
	 *
	 * @return void
	 */
	public function testImmutabilityDependsOnTheEntryState(): void {
		self::assertFalse(self::holds('gl-no-deletion-only-reversal', self::entry(['postingLocked' => false])));
		self::assertFalse(self::holds('fr-nf525-inalterability', self::entry(['postingLocked' => null])));

		self::assertFalse(self::holds('gl-no-deletion-only-reversal', self::entry(['state' => 'reversed'])));
		self::assertTrue(
			self::holds('gl-no-deletion-only-reversal', self::entry(['state' => 'reversed', 'reversesTransactionId' => 'JE-2026-0000']))
		);

		self::assertTrue(self::holds('gl-no-deletion-only-reversal', self::entry(['state' => 'draft', 'postingLocked' => false])));
	}//end testImmutabilityDependsOnTheEntryState()

	/**
	 * The period lock needs a boolean-shaped flag, not merely a truthy value.
	 *
	 * @return void
	 */
	public function testThePeriodLockNeedsABooleanFlag(): void {
		self::assertTrue(self::holds('gl-period-locking', self::entry(['periodLocked' => false])));
		self::assertTrue(self::holds('gl-period-locking', self::entry(['periodLocked' => '1'])));
		self::assertFalse(self::holds('gl-period-locking', self::entry(['periodLocked' => 'yes'])));
		self::assertFalse(self::holds('gl-period-locking', self::entry(['periodLocked' => null])));
	}//end testThePeriodLockNeedsABooleanFlag()

	/**
	 * Every audit trail entry needs a user and a timestamp; an empty trail fails.
	 *
	 * @return void
	 */
	public function testTheAuditTrailNeedsUserAndTimestampOnEveryEntry(): void {
		self::assertFalse(self::holds('gl-change-audit-trail', self::entry(['auditTrail' => []])));
		self::assertFalse(self::holds('gl-change-audit-trail', self::entry(['auditTrail' => [['user' => 'anne']]])));
		self::assertFalse(
			self::holds(
				'gl-change-audit-trail',
				self::entry(['auditTrail' => [['user' => 'anne', 'timestamp' => '2026-03-31T10:00:00+00:00'], 'not-an-entry']])
			)
		);

		// The rules that combine the lock with the trail fail on a missing trail too.
		self::assertFalse(self::holds('de-hgb239-3-no-undetectable-change', self::entry(['auditTrail' => null])));
		self::assertFalse(self::holds('de-ao146-4-no-unrecorded-change', self::entry(['auditTrail' => null])));
		self::assertFalse(self::holds('de-gobd-unveraenderbarkeit', self::entry(['auditTrail' => null])));

		// And on a missing lock while the trail is fine.
		self::assertFalse(self::holds('de-gobd-unveraenderbarkeit', self::entry(['postingLocked' => false])));
	}//end testTheAuditTrailNeedsUserAndTimestampOnEveryEntry()

	/**
	 * The completeness rules need at least two lines, each with an account, a side and a non-zero amount, and a posting date.
	 *
	 * @return void
	 */
	public function testCompletenessNeedsTwoFullLinesAndAPostingDate(): void {
		$rules = ['de-hgb239-2-timely-orderly', 'de-ao146-1-timely-complete', 'de-gobd-vollstaendigkeit'];
		$oneLine = [['accountNumber' => '1300', 'side' => 'debit', 'amount' => 0.0]];
		$zeroLine = [
			['accountNumber' => '1300', 'side' => 'debit', 'amount' => 0],
			['accountNumber' => '8000', 'side' => 'credit', 'amount' => 0],
		];
		$noSide = [
			['accountNumber' => '1300', 'amount' => 10],
			['accountNumber' => '8000', 'side' => 'credit', 'amount' => 10],
		];
		$noAccount = [
			['accountNumber' => ' ', 'side' => 'debit', 'amount' => 10],
			['accountNumber' => '8000', 'side' => 'credit', 'amount' => 10],
		];

		foreach ($rules as $rule) {
			self::assertFalse(self::holds($rule, self::entry(['lines' => $oneLine])), $rule . ': one line');
			self::assertFalse(self::holds($rule, self::entry(['lines' => $zeroLine])), $rule . ': zero amounts');
			self::assertFalse(self::holds($rule, self::entry(['lines' => $noSide])), $rule . ': no side');
			self::assertFalse(self::holds($rule, self::entry(['lines' => $noAccount])), $rule . ': blank account');
			self::assertFalse(self::holds($rule, self::entry(['postingDate' => '  '])), $rule . ': blank posting date');
		}

		self::assertFalse(self::holds('de-gobd-zeitgerechte-buchungen', self::entry(['postingDate' => null])));
	}//end testCompletenessNeedsTwoFullLinesAndAPostingDate()

	/**
	 * The voucher rule needs a source reference; the data-access and FEC export rules need SAF-T export switched on.
	 *
	 * @return void
	 */
	public function testVoucherAndExportRules(): void {
		self::assertFalse(self::holds('de-gobd-belegfunktion', self::entry(['sourceReference' => ''])));

		self::assertFalse(self::holds('de-gobd-datenzugriff-z3', self::entry(['saftExportable' => false])));
		self::assertFalse(self::holds('fr-fec-mandatory-export', self::entry(['saftExportable' => '0'])));
		self::assertTrue(self::holds('fr-fec-mandatory-export', self::entry(['saftExportable' => 'true'])));
	}//end testVoucherAndExportRules()

	/**
	 * A validated FEC entry is posted or reversed, carries a validation date and is irreversible.
	 *
	 * @return void
	 */
	public function testAValidatedEntryIsPostedDatedAndIrreversible(): void {
		self::assertFalse(self::holds('fr-fec-validated-entries', self::entry(['state' => 'draft'])));
		self::assertFalse(self::holds('fr-fec-validated-entries', self::entry(['validationDate' => null])));
		self::assertFalse(self::holds('fr-fec-validated-entries', self::entry(['irreversible' => false])));
		self::assertTrue(
			self::holds('fr-fec-validated-entries', self::entry(['state' => 'reversed', 'reversesTransactionId' => 'JE-2026-0000']))
		);

		self::assertFalse(self::holds('fr-pcg-chronological-irreversible', self::entry(['irreversible' => false])));
		self::assertFalse(self::holds('fr-pcg-chronological-irreversible', self::entry(['postingDate' => null])));
	}//end testAValidatedEntryIsPostedDatedAndIrreversible()

	/**
	 * The FEC field rule needs the entry number, date, source and on every line an account, a side and a numeric amount.
	 *
	 * @return void
	 */
	public function testTheFecFieldRuleNeedsEveryMandatoryField(): void {
		self::assertFalse(self::holds('fr-fec-18-fields', self::entry(['transactionNumber' => null])));
		self::assertFalse(self::holds('fr-fec-18-fields', self::entry(['sourceReference' => null])));
		self::assertFalse(self::holds('fr-fec-18-fields', self::entry(['lines' => []])));
		self::assertFalse(
			self::holds('fr-fec-18-fields', self::entry(['lines' => [['accountNumber' => '1300', 'side' => 'debit', 'amount' => 'n/a']]]))
		);

		// A zero amount is still a numeric FEC amount, unlike in the completeness rules.
		self::assertTrue(
			self::holds('fr-fec-18-fields', self::entry(['lines' => [['accountNumber' => '1300', 'side' => 'debit', 'amount' => 0]]]))
		);
	}//end testTheFecFieldRuleNeedsEveryMandatoryField()

	/**
	 * The no-blank-no-gap rule needs an entry number on top of a complete, dated entry.
	 *
	 * @return void
	 */
	public function testNoBlankNoGapNeedsAnEntryNumber(): void {
		self::assertFalse(self::holds('fr-comm-l123-22-no-blank-no-gap', self::entry(['transactionNumber' => ''])));
		self::assertFalse(
			self::holds('fr-comm-l123-22-no-blank-no-gap', self::entry(['lines' => [['accountNumber' => '1300', 'side' => 'debit', 'amount' => 5]]]))
		);
	}//end testNoBlankNoGapNeedsAnEntryNumber()
}//end class
