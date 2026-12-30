<?php

/**
 * LedgerIntegrityRetentionRulesTest — each ledger retention rule demands its own number of years.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Standards
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Standards;

use OCA\Shillinq\Standards\Support\LedgerIntegrityRetentionRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Covers the trait OCA\Shillinq\Standards\Support\LedgerIntegrityRetentionRules.
 */
final class LedgerIntegrityRetentionRulesTest extends TestCase {

	/**
	 * A host class with the `retainsYears()` helper the trait calls, as the checks class has it.
	 *
	 * @return object
	 */
	private function host(): object {
		return new class() {

			use LedgerIntegrityRetentionRules;

			/**
			 * The retention test: retention reaches posting date plus the years.
			 *
			 * @param array<string, mixed> $o     The object.
			 * @param int                  $years The years.
			 *
			 * @return bool
			 */
			protected static function retainsYears(array $o, int $years): bool {
				if (isset($o['postingDate'], $o['retentionUntil']) === false) {
					return false;
				}

				$required = (new \DateTimeImmutable((string)$o['postingDate']))->modify('+' . $years . ' years');
				return new \DateTimeImmutable((string)$o['retentionUntil']) >= $required;
			}//end retainsYears()

			/**
			 * Calls one rule.
			 *
			 * @param string               $rule The rule method.
			 * @param array<string, mixed> $o    The object.
			 *
			 * @return bool
			 */
			public function call(string $rule, array $o): bool {
				return self::$rule($o);
			}//end call()
		};
	}//end host()

	/**
	 * The rules and the years each one demands.
	 *
	 * @return array<string, array{0: string, 1: int}>
	 */
	public static function rules(): array {
		return [
			'de-ustg14b-invoice-8y'            => ['deUstg14bInvoice8y', 8],
			'fr-comm-l123-22-10y'              => ['frCommL1232210y', 10],
			'fr-lpf-l102b-6y'                  => ['frLpfL102b6y', 6],
			'be-wvv-3-65-10y'                  => ['beWvv36510y', 10],
			'be-vat-invoice-10y'               => ['beVatInvoice10y', 10],
			'es-ccom-30-6y'                    => ['esCcom306y', 6],
			'es-lgt-66-tax-4y'                 => ['esLgt66Tax4y', 4],
			'it-cc-2220-10y'                   => ['itCc222010y', 10],
			'it-dpr600-tax-records'            => ['itDpr600TaxRecords', 10],
			'us-irs-general-3y'                => ['usIrsGeneral3y', 3],
			'us-irs-substantial-omission-6y'   => ['usIrsSubstantialOmission6y', 6],
			'us-irs-worthless-security-7y'     => ['usIrsWorthlessSecurity7y', 7],
			'us-irs-employment-tax-4y'         => ['usIrsEmploymentTax4y', 4],
			'us-sox-103-auditor-workpapers-7y' => ['usSox103AuditorWorkpapers7y', 7],
			'us-sox-802-records-5y'            => ['usSox802Records5y', 5],
		];
	}//end rules()

	/**
	 * A rule holds when retention reaches exactly its years and fails one day short.
	 *
	 * @param string $rule  The rule method.
	 * @param int    $years The years it demands.
	 *
	 * @return void
	 */
	#[DataProvider('rules')]
	public function testARuleDemandsItsOwnYears(string $rule, int $years): void {
		$host = $this->host();
		$exact = ['postingDate' => '2020-03-01', 'retentionUntil' => (2020 + $years) . '-03-01'];
		$short = ['postingDate' => '2020-03-01', 'retentionUntil' => (2020 + $years) . '-02-28'];
		$this->assertTrue($host->call($rule, $exact), $rule . ' holds at exactly its years');
		$this->assertFalse($host->call($rule, $short), $rule . ' fails one day short');
		$this->assertFalse($host->call($rule, ['postingDate' => '2020-03-01']), $rule . ' fails without a retention date');
	}//end testARuleDemandsItsOwnYears()
}//end class
