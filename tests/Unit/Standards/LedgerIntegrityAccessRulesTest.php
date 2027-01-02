<?php

/**
 * Unit tests for the access, export and first retention rules of LedgerIntegrityAccessRules.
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
 * Covers the trait OCA\Shillinq\Standards\Support\LedgerIntegrityAccessRules.
 */
final class LedgerIntegrityAccessRulesTest extends TestCase {

	/**
	 * A posted, complete entry that satisfies every rule of the trait.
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
				'transactionNumber' => 'JE-2026-0007',
				'postingDate'       => '2026-03-31',
				'sourceReference'   => 'INV-2026-0042',
				'lines'             => [
					['accountNumber' => '1300', 'side' => 'debit', 'amount' => 60.50],
					['accountNumber' => '8000', 'side' => 'credit', 'amount' => 60.50],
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
	public static function accessRules(): array {
		$ids = [
			'be-wer-no-blank-no-alteration',
			'es-ccom-29-no-blank-no-gap',
			'it-cc-2219-orderly',
			'it-cad-digital-conservazione',
			'eu-vat-2006112-art233-integrity',
			'eu-vat-2006112-art244-storage',
			'eu-vat-2006112-art248a-access',
			'eu-saft-oecd-audit-file',
			'pt-saft-pt-mandatory',
			'pl-jpk-vat-mandatory',
			'ro-d406-saft-mandatory',
			'us-irs-electronic-records',
			'nl-awr52-general-7y',
			'nl-awr52-realestate-10y',
			'nl-bw2-10-retain-7y',
			'de-ao147-3-books-8y',
			'de-ao147-belege-8y-beg4',
			'de-ao147-commercial-letters-6y',
			'de-hgb257-4-books-8y',
			'de-hgb257-letters-6y',
		];

		$cases = [];
		foreach ($ids as $id) {
			$cases[$id] = [$id];
		}

		return $cases;
	}//end accessRules()

	/**
	 * A complete entry satisfies every rule of the trait.
	 *
	 * @param string $rule The rule id.
	 *
	 * @return void
	 */
	#[DataProvider('accessRules')]
	public function testACompleteEntrySatisfiesTheRule(string $rule): void {
		self::assertTrue(self::holds($rule, self::entry()), $rule . ' should hold for a complete entry.');
	}//end testACompleteEntrySatisfiesTheRule()

	/**
	 * The Belgian, Spanish and Italian orderly-books rules need an entry number, a posting date and two full lines.
	 *
	 * @return void
	 */
	public function testTheOrderlyBooksRulesRefuseABlankOrIncompleteEntry(): void {
		$halfLines = [['accountNumber' => '1300', 'side' => 'debit', 'amount' => 60.50]];

		foreach (['be-wer-no-blank-no-alteration', 'es-ccom-29-no-blank-no-gap', 'it-cc-2219-orderly'] as $rule) {
			self::assertFalse(self::holds($rule, self::entry(['transactionNumber' => ''])), $rule . ': no entry number');
			self::assertFalse(self::holds($rule, self::entry(['postingDate' => null])), $rule . ': no posting date');
			self::assertFalse(self::holds($rule, self::entry(['lines' => $halfLines])), $rule . ': one line');
		}
	}//end testTheOrderlyBooksRulesRefuseABlankOrIncompleteEntry()

	/**
	 * Digital conservation needs a verified integrity and a validation date; art. 233 needs the integrity alone.
	 *
	 * @return void
	 */
	public function testConservationAndIntegrityRules(): void {
		self::assertFalse(self::holds('it-cad-digital-conservazione', self::entry(['integrityVerified' => false])));
		self::assertFalse(self::holds('it-cad-digital-conservazione', self::entry(['validationDate' => ''])));

		self::assertFalse(self::holds('eu-vat-2006112-art233-integrity', self::entry(['integrityVerified' => 'yes'])));
		self::assertTrue(self::holds('eu-vat-2006112-art233-integrity', self::entry(['integrityVerified' => 1, 'validationDate' => null])));
	}//end testConservationAndIntegrityRules()

	/**
	 * Storage needs a source reference; access and electronic records need the archive available.
	 *
	 * @return void
	 */
	public function testStorageAndArchiveRules(): void {
		self::assertFalse(self::holds('eu-vat-2006112-art244-storage', self::entry(['sourceReference' => ' '])));

		self::assertFalse(self::holds('eu-vat-2006112-art248a-access', self::entry(['archiveAvailable' => false])));
		self::assertFalse(self::holds('us-irs-electronic-records', self::entry(['archiveAvailable' => null])));
	}//end testStorageAndArchiveRules()

	/**
	 * Every SAF-T style rule fails once the export is switched off.
	 *
	 * @return void
	 */
	public function testTheSaftRulesNeedTheExportSwitchedOn(): void {
		foreach (['eu-saft-oecd-audit-file', 'pt-saft-pt-mandatory', 'pl-jpk-vat-mandatory', 'ro-d406-saft-mandatory'] as $rule) {
			self::assertFalse(self::holds($rule, self::entry(['saftExportable' => false])), $rule);
			self::assertFalse(self::holds($rule, self::entry(['saftExportable' => null])), $rule);
		}
	}//end testTheSaftRulesNeedTheExportSwitchedOn()

	/**
	 * The retention rules of the trait, with the years each demands.
	 *
	 * @return array<string, array{0: string, 1: int}>
	 */
	public static function retentionRules(): array {
		return [
			'nl-awr52-general-7y'            => ['nl-awr52-general-7y', 7],
			'nl-awr52-realestate-10y'        => ['nl-awr52-realestate-10y', 10],
			'nl-bw2-10-retain-7y'            => ['nl-bw2-10-retain-7y', 7],
			'de-ao147-3-books-8y'            => ['de-ao147-3-books-8y', 8],
			'de-ao147-belege-8y-beg4'        => ['de-ao147-belege-8y-beg4', 8],
			'de-ao147-commercial-letters-6y' => ['de-ao147-commercial-letters-6y', 6],
			'de-hgb257-4-books-8y'           => ['de-hgb257-4-books-8y', 8],
			'de-hgb257-letters-6y'           => ['de-hgb257-letters-6y', 6],
		];
	}//end retentionRules()

	/**
	 * A retention rule holds on exactly its number of years and fails one day short.
	 *
	 * @param string $rule  The rule id.
	 * @param int    $years The years it demands.
	 *
	 * @return void
	 */
	#[DataProvider('retentionRules')]
	public function testARetentionRuleNeedsItsOwnNumberOfYears(string $rule, int $years): void {
		$posted = new \DateTimeImmutable('2026-03-31');
		$enough = $posted->modify('+' . $years . ' years')->format('Y-m-d');
		$short  = $posted->modify('+' . $years . ' years')->modify('-1 day')->format('Y-m-d');

		self::assertTrue(self::holds($rule, self::entry(['retentionUntil' => $enough])), $rule . ' on ' . $enough);
		self::assertFalse(self::holds($rule, self::entry(['retentionUntil' => $short])), $rule . ' on ' . $short);
		self::assertFalse(self::holds($rule, self::entry(['retentionUntil' => null])), $rule . ' without a retention date');
	}//end testARetentionRuleNeedsItsOwnNumberOfYears()
}//end class
