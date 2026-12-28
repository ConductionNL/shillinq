<?php

/**
 * Unit tests for the retention periods of LedgerIntegrityChecks.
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

use OCA\Shillinq\Standards\Checks\LedgerIntegrityChecks;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Each retention rule passes when retentionUntil is its number of years after
 * the posting date, and fails one day short.
 */
class LedgerIntegrityRetentionYearsTest extends TestCase {

	/**
	 * Rule id and the years it requires.
	 *
	 * @return array<string, array{0: string, 1: int}>
	 */
	public static function rules(): array {
		$years = [
			'de-ustg14b-invoice-8y' => 8,
			'fr-comm-l123-22-10y' => 10,
			'fr-lpf-l102b-6y' => 6,
			'be-wvv-3-65-10y' => 10,
			'be-vat-invoice-10y' => 10,
			'es-ccom-30-6y' => 6,
			'es-lgt-66-tax-4y' => 4,
			'it-cc-2220-10y' => 10,
			'it-dpr600-tax-records' => 10,
			'us-irs-general-3y' => 3,
			'us-irs-substantial-omission-6y' => 6,
			'us-irs-worthless-security-7y' => 7,
			'us-irs-employment-tax-4y' => 4,
			'us-sox-103-auditor-workpapers-7y' => 7,
			'us-sox-802-records-5y' => 5,
		];
		$cases = [];
		foreach ($years as $id => $n) {
			$cases[$id] = [$id, $n];
		}

		return $cases;
	}//end rules()

	/**
	 * The exact anniversary passes, the day before fails.
	 *
	 * @param string $ruleId The rule.
	 * @param int    $years  The years it requires.
	 *
	 * @return void
	 */
	#[DataProvider('rules')]
	public function testRuleDemandsItsYears(string $ruleId, int $years): void {
		$check = LedgerIntegrityChecks::checks()['GLTransaction'][$ruleId];
		$ctx   = ['jurisdiction' => 'NL'];
		$exact = (2026 + $years) . '-03-15';
		$short = (2026 + $years) . '-03-14';

		$this->assertTrue($check(['postingDate' => '2026-03-15', 'retentionUntil' => $exact], $ctx), 'exactly ' . $years . ' years');
		$this->assertFalse($check(['postingDate' => '2026-03-15', 'retentionUntil' => $short], $ctx), 'a day short');
		$this->assertFalse($check(['postingDate' => '2026-03-15'], $ctx), 'no retention date');
		$this->assertFalse($check(['retentionUntil' => $exact], $ctx), 'no posting date');
	}//end testRuleDemandsItsYears()
}//end class
