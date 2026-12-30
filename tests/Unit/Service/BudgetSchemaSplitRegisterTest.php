<?php

/**
 * BudgetSchemaSplitRegisterTest — the merged register has no colliding Budget schema.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Merges the monolith register with every register.d fragment, the way the app
 * does on import, and checks the Budget split.
 *
 * @spec openspec/specs/budget-core-schema/spec.md
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class BudgetSchemaSplitRegisterTest extends TestCase {

	/**
	 * Merge the monolith register with all fragments in file-name order.
	 *
	 * @return array<string, mixed> The effective register.
	 */
	private function effectiveRegister(): array {
		$root = __DIR__ . '/../../../lib/Settings';
		$register = json_decode((string)file_get_contents($root . '/shillinq_register.json'), true);
		self::assertIsArray($register);

		$files = glob($root . '/register.d/*.json');
		self::assertNotEmpty($files);
		sort($files);

		$merge = new ReflectionMethod(SettingsService::class, 'deepMergeConfig');
		$merge->setAccessible(true);
		foreach ($files as $file) {
			$fragment = json_decode((string)file_get_contents($file), true);
			self::assertIsArray($fragment, $file);
			$register = $merge->invoke(null, $register, $fragment);
		}

		return $register;
	}//end effectiveRegister()

	/**
	 * No `Budget` schema slug survives; the two renamed schemas keep their own required list.
	 *
	 * @return void
	 */
	public function testMergedRegisterHasNoCollidingBudgetSchema(): void {
		$schemas = $this->effectiveRegister()['components']['schemas'];

		self::assertArrayNotHasKey('Budget', $schemas);
		self::assertSame(
			['budgetName', 'totalAmount', 'programmeStructure', 'status', 'fiscalYear', 'administrationId'],
			$schemas['BbvProgrammeBudget']['required']
		);
		self::assertSame(
			['administrationId', 'financialYear', 'authorised_amount'],
			$schemas['CommitmentBudget']['required']
		);
	}//end testMergedRegisterHasNoCollidingBudgetSchema()

	/**
	 * A create with only the BBV fields satisfies the BbvProgrammeBudget required list.
	 *
	 * @return void
	 */
	public function testBbvShapedCreateSatisfiesRequiredFields(): void {
		$budget = $this->effectiveRegister()['components']['schemas']['BbvProgrammeBudget'];
		$submitted = ['budgetName', 'totalAmount', 'programmeStructure', 'status', 'fiscalYear', 'administrationId'];

		self::assertSame([], array_values(array_diff($budget['required'], $submitted)));
		self::assertNotContains('financialYear', $budget['required']);
		self::assertNotContains('authorised_amount', $budget['required']);
	}//end testBbvShapedCreateSatisfiesRequiredFields()
}//end class
