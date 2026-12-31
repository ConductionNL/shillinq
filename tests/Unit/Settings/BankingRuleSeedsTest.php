<?php

/**
 * BankingRuleSeedsTest — the schatkistbankieren fragment seeds its three starting rules once.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-schatkistbankieren/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Reads the seed objects of lib/Settings/register.d/bookkeeping-schatkistbankieren.json.
 */
final class BankingRuleSeedsTest extends TestCase {

	/**
	 * The BankingRule seed objects.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function seeds(): array {
		$file    = dirname(__DIR__, 3) . '/lib/Settings/register.d/bookkeeping-schatkistbankieren.json';
		$d       = json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
		$objects = $d['components']['objects'];
		return array_values(array_filter($objects, static fn(array $o): bool => ($o['@self']['schema'] ?? '') === 'BankingRule'));
	}//end seeds()

	/**
	 * The fragment seeds exactly the IBAN format, segregation and approval rules, active and blocking.
	 *
	 * @return void
	 */
	public function testTheThreeStartingRulesAreSeeded(): void {
		$byNumber = [];
		foreach ($this->seeds() as $seed) {
			$byNumber[$seed['ruleNumber']] = $seed;
		}

		$this->assertEqualsCanonicalizing(['rule-iban-format', 'rule-segregation', 'rule-approval-required'], array_keys($byNumber));
		$this->assertSame('iban-format', $byNumber['rule-iban-format']['ruleType']);
		$this->assertSame('segregation', $byNumber['rule-segregation']['ruleType']);
		$this->assertSame('approval-required', $byNumber['rule-approval-required']['ruleType']);
		foreach ($byNumber as $number => $seed) {
			$this->assertSame('blocking', $seed['severity'], $number . ' blocks activation');
			$this->assertTrue($seed['isActive'], $number . ' is active');
		}
	}//end testTheThreeStartingRulesAreSeeded()

	/**
	 * A re-import finds each seed by its slug, which equals its rule number and is unique, so it adds no duplicate.
	 *
	 * @return void
	 */
	public function testEachSeedHasAUniqueSlugEqualToItsRuleNumber(): void {
		$slugs = [];
		foreach ($this->seeds() as $seed) {
			$this->assertSame($seed['ruleNumber'], $seed['@self']['slug']);
			$slugs[] = $seed['@self']['slug'];
		}

		$this->assertCount(3, $slugs);
		$this->assertSame($slugs, array_values(array_unique($slugs)));
	}//end testEachSeedHasAUniqueSlugEqualToItsRuleNumber()
}//end class
