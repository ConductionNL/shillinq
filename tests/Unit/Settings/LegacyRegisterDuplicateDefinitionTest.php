<?php

/**
 * Guards that a schema is not defined twice with different required lists.
 *
 * `shillinq_register.json` and the `register.d/` fragments are merged at load, and the loader
 * concatenates `required` lists, so a stale copy of a schema in the legacy register keeps
 * demanding fields its fragment no longer wants. This test lists the schemas that still have
 * such a copy and fails when one is added, or when a listed one has been fixed but not removed.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-14-bookkeeping-cost-centers-dimensions/tasks.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Counts schemas that the legacy register and a fragment both define with different required lists.
 */
final class LegacyRegisterDuplicateDefinitionTest extends TestCase {

	/**
	 * The schemas still waiting for their one-definition story (ConductionNL/shillinq#4373 to #4376).
	 * Remove a name here in the same change that removes its legacy definition.
	 *
	 * @var array<int,string>
	 */
	private const WAITING = [
		'BalanceSheet',
		'BankAccount',
		'BankStatementLine',
		'BbvAccountMapping',
		'BbvTaakveld',
		'Begrotingswijziging',
		'ConsolidationGroup',
		'DepreciationSchedule',
		'IbAangifteExport',
		'IcpStatement',
		'MatchingRule',
		'Paragraaf',
		'Programma',
		'ReconciliationMatch',
		'RepaymentInstallment',
		'Reserve',
		'SBRDocumentType',
		'SalesOrder',
		'SalesOrderLine',
		'Taakveld',
		'TreasuryAccount',
		'VatCorrection',
		'VatReturn',
		'Voorziening',
		'ZzpDeduction',
	];

	/**
	 * No schema outside the waiting list is defined in the legacy register and in a fragment with different required lists.
	 *
	 * @return void
	 */
	public function testNoNewSchemaIsDefinedTwiceWithDifferentRequiredLists(): void {
		$duplicated = array_keys(self::duplicatedSchemas());
		sort($duplicated);

		self::assertSame(
			[],
			array_values(array_diff($duplicated, self::WAITING)),
			'These schemas are defined in shillinq_register.json and in a register.d fragment with different required lists; keep one definition.'
		);
	}//end testNoNewSchemaIsDefinedTwiceWithDifferentRequiredLists()

	/**
	 * Every schema on the waiting list is still duplicated, so the list shrinks as the stories land.
	 *
	 * @return void
	 */
	public function testTheWaitingListHoldsOnlySchemasThatAreStillDuplicated(): void {
		$duplicated = array_keys(self::duplicatedSchemas());

		self::assertSame(
			[],
			array_values(array_diff(self::WAITING, $duplicated)),
			'These schemas are no longer duplicated; remove them from WAITING.'
		);
	}//end testTheWaitingListHoldsOnlySchemasThatAreStillDuplicated()

	/**
	 * The schemas with a non-empty required list in the legacy register that differs from a fragment's non-empty list.
	 *
	 * @return array<string,true> Schema name => true.
	 */
	private static function duplicatedSchemas(): array {
		$settings = __DIR__ . '/../../../lib/Settings';
		$legacy   = self::schemasOf(file: $settings . '/shillinq_register.json');
		$found    = [];
		foreach ((array)glob($settings . '/register.d/*.json') as $fragmentFile) {
			foreach (self::schemasOf(file: (string)$fragmentFile) as $name => $schema) {
				$ours   = self::requiredOf(schema: ($legacy[$name] ?? []));
				$theirs = self::requiredOf(schema: $schema);
				if ($ours !== [] && $theirs !== [] && $ours !== $theirs) {
					$found[$name] = true;
				}
			}
		}

		return $found;
	}//end duplicatedSchemas()

	/**
	 * The schemas of a register file.
	 *
	 * @param string $file The file.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function schemasOf(string $file): array {
		$data = json_decode((string)file_get_contents($file), true);
		if (is_array($data) === false) {
			return [];
		}

		$schemas = ($data['components']['schemas'] ?? []);

		return is_array($schemas) === true ? $schemas : [];
	}//end schemasOf()

	/**
	 * The sorted required list of a schema.
	 *
	 * @param array<string,mixed> $schema The schema.
	 *
	 * @return array<int,string>
	 */
	private static function requiredOf(array $schema): array {
		$required = array_values(array_map('strval', (array)($schema['required'] ?? [])));
		sort($required);

		return $required;
	}//end requiredOf()
}//end class
