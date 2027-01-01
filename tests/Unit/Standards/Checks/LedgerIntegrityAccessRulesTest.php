<?php

/**
 * Unit tests for the access, export and first retention rules of LedgerIntegrityChecks.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Standards\Checks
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

namespace OCA\Shillinq\Tests\Unit\Standards\Checks;

use OCA\Shillinq\Standards\Checks\CheckFields;
use OCA\Shillinq\Standards\Checks\GlTransactionLines;
use OCA\Shillinq\Standards\Checks\LedgerIntegrityChecks;
use OCA\Shillinq\Standards\Support\LedgerIntegrityAccessRules;
use OCA\Shillinq\Support\Cents;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Each rule of the access trait holds on its own evidence and fails without it.
 */
#[CoversClass(LedgerIntegrityAccessRules::class)]
#[UsesClass(LedgerIntegrityChecks::class)]
#[UsesClass(CheckFields::class)]
#[UsesClass(GlTransactionLines::class)]
#[UsesClass(Cents::class)]
class LedgerIntegrityAccessRulesTest extends TestCase {

	/**
	 * The registered rule.
	 *
	 * @param string $ruleId The rule id.
	 *
	 * @return callable
	 */
	private static function rule(string $ruleId): callable {
		return LedgerIntegrityChecks::checks()['GLTransaction'][$ruleId];
	}//end rule()

	/**
	 * A complete, dated entry with two sided, non-zero lines.
	 *
	 * @return array<string, mixed>
	 */
	private static function completeEntry(): array {
		return [
			'transactionNumber' => 'GL-0001',
			'postingDate'       => '2026-03-15',
			'lines'             => [
				['accountNumber' => '1000', 'side' => 'debit', 'amount' => 100],
				['accountNumber' => '8000', 'side' => 'credit', 'amount' => 100],
			],
		];
	}//end completeEntry()

	/**
	 * The rules that need a numbered, dated, complete entry.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function noBlankNoGapRules(): array {
		return [
			'be-wer-no-blank-no-alteration' => ['be-wer-no-blank-no-alteration'],
			'es-ccom-29-no-blank-no-gap'    => ['es-ccom-29-no-blank-no-gap'],
			'it-cc-2219-orderly'            => ['it-cc-2219-orderly'],
		];
	}//end noBlankNoGapRules()

	/**
	 * A complete entry passes; a blank number, date, line count, account, side or amount fails.
	 *
	 * @param string $ruleId The rule id.
	 *
	 * @return void
	 */
	#[DataProvider('noBlankNoGapRules')]
	public function testNoBlankNoGapNeedsACompleteNumberedEntry(string $ruleId): void {
		$check = self::rule($ruleId);
		$this->assertTrue($check(self::completeEntry(), []));

		$noNumber = self::completeEntry();
		$noNumber['transactionNumber'] = '  ';
		$this->assertFalse($check($noNumber, []), 'blank number');

		$noDate = self::completeEntry();
		unset($noDate['postingDate']);
		$this->assertFalse($check($noDate, []), 'no posting date');

		$oneLine = self::completeEntry();
		array_pop($oneLine['lines']);
		$this->assertFalse($check($oneLine, []), 'one line');

		$noAccount = self::completeEntry();
		$noAccount['lines'][1]['accountNumber'] = '';
		$this->assertFalse($check($noAccount, []), 'line without account');

		$unsided = self::completeEntry();
		$unsided['lines'][0]['side'] = 'left';
		$this->assertFalse($check($unsided, []), 'line without a side');

		$zero = self::completeEntry();
		$zero['lines'][1]['amount'] = 0;
		$this->assertFalse($check($zero, []), 'zero amount');
	}//end testNoBlankNoGapNeedsACompleteNumberedEntry()

	/**
	 * The rules that hold on one true flag, and the flag.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function flagRules(): array {
		return [
			'eu-vat-2006112-art233-integrity' => ['eu-vat-2006112-art233-integrity', 'integrityVerified'],
			'eu-vat-2006112-art248a-access'   => ['eu-vat-2006112-art248a-access', 'archiveAvailable'],
			'eu-saft-oecd-audit-file'         => ['eu-saft-oecd-audit-file', 'saftExportable'],
			'pt-saft-pt-mandatory'            => ['pt-saft-pt-mandatory', 'saftExportable'],
			'pl-jpk-vat-mandatory'            => ['pl-jpk-vat-mandatory', 'saftExportable'],
			'ro-d406-saft-mandatory'          => ['ro-d406-saft-mandatory', 'saftExportable'],
			'us-irs-electronic-records'       => ['us-irs-electronic-records', 'archiveAvailable'],
		];
	}//end flagRules()

	/**
	 * An explicit true passes; false, absent and a non-boolean string fail.
	 *
	 * @param string $ruleId The rule id.
	 * @param string $flag   The flag it reads.
	 *
	 * @return void
	 */
	#[DataProvider('flagRules')]
	public function testAFlagRuleNeedsItsFlagExplicitlyTrue(string $ruleId, string $flag): void {
		$check = self::rule($ruleId);
		$this->assertTrue($check([$flag => true], []));
		$this->assertTrue($check([$flag => 'true'], []));
		$this->assertFalse($check([$flag => false], []), 'false');
		$this->assertFalse($check([$flag => 'yes'], []), 'not a boolean');
		$this->assertFalse($check([], []), 'absent');
	}//end testAFlagRuleNeedsItsFlagExplicitlyTrue()

	/**
	 * Digital conservation needs both the verified integrity and a validation date.
	 *
	 * @return void
	 */
	public function testDigitalConservazioneNeedsIntegrityAndAValidationDate(): void {
		$check = self::rule('it-cad-digital-conservazione');
		$this->assertTrue($check(['integrityVerified' => true, 'validationDate' => '2026-03-01'], []));
		$this->assertFalse($check(['integrityVerified' => true, 'validationDate' => ' '], []), 'blank date');
		$this->assertFalse($check(['integrityVerified' => true], []), 'no date');
		$this->assertFalse($check(['integrityVerified' => false, 'validationDate' => '2026-03-01'], []), 'not verified');
	}//end testDigitalConservazioneNeedsIntegrityAndAValidationDate()

	/**
	 * Article 244 storage needs a non-blank source reference.
	 *
	 * @return void
	 */
	public function testArticle244StorageNeedsASourceReference(): void {
		$check = self::rule('eu-vat-2006112-art244-storage');
		$this->assertTrue($check(['sourceReference' => 'INV-77'], []));
		$this->assertFalse($check(['sourceReference' => '   '], []), 'blank');
		$this->assertFalse($check([], []), 'absent');
	}//end testArticle244StorageNeedsASourceReference()

	/**
	 * The retention rules of this trait and the years each demands.
	 *
	 * @return array<string, array{0: string, 1: int}>
	 */
	public static function retentionRules(): array {
		return [
			'nl-awr52-general-7y'      => ['nl-awr52-general-7y', 7],
			'nl-awr52-realestate-10y'  => ['nl-awr52-realestate-10y', 10],
			'nl-bw2-10-retain-7y'      => ['nl-bw2-10-retain-7y', 7],
			'de-ao147-3-books-8y'      => ['de-ao147-3-books-8y', 8],
			'de-ao147-belege-8y-beg4'  => ['de-ao147-belege-8y-beg4', 8],
			'de-ao147-commercial-6y'   => ['de-ao147-commercial-letters-6y', 6],
			'de-hgb257-4-books-8y'     => ['de-hgb257-4-books-8y', 8],
			'de-hgb257-letters-6y'     => ['de-hgb257-letters-6y', 6],
		];
	}//end retentionRules()

	/**
	 * The exact anniversary passes, the day before fails, an unreadable date fails.
	 *
	 * @param string $ruleId The rule id.
	 * @param int    $years  The years it demands.
	 *
	 * @return void
	 */
	#[DataProvider('retentionRules')]
	public function testRetentionDemandsItsYears(string $ruleId, int $years): void {
		$check = self::rule($ruleId);
		$exact = (2026 + $years) . '-03-15';
		$short = (2026 + $years) . '-03-14';

		$this->assertTrue($check(['postingDate' => '2026-03-15', 'retentionUntil' => $exact], []), 'exactly ' . $years . ' years');
		$this->assertFalse($check(['postingDate' => '2026-03-15', 'retentionUntil' => $short], []), 'a day short');
		$this->assertFalse($check(['postingDate' => '2026-03-15'], []), 'no retention date');
		$this->assertFalse($check(['retentionUntil' => $exact], []), 'no posting date');
	}//end testRetentionDemandsItsYears()
}//end class
