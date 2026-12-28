<?php

/**
 * Every lifecycle state of every schema is a value its state field accepts.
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
 * @spec openspec/changes/archive/2026-11-24-sales-invoice-issue-controls/specs/bookkeeping-accounts-receivable-core/spec.md
 * @spec openspec/changes/archive/2026-06-14-zzp-cashflow-13wk/tasks.md#task-5
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use OCA\Shillinq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * OpenRegister moves an object by writing the transition's `to` into the
 * lifecycle's `field` and validates the save against the merged schema, so a
 * state that is not a value of that field's `enum` makes the transition answer
 * a 500. Fragments merge onto the monolith (lists append, maps merge), so a
 * fragment that re-points `field` or adds a transition can leave states the
 * enum does not list. These tests merge the register the way SettingsService
 * does and check every schema.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class LifecycleStatesAreEnumValuesTest extends TestCase {

	/**
	 * The directory of the register fragments.
	 *
	 * @var string
	 */
	private const FRAGMENT_DIR = __DIR__ . '/../../../lib/Settings/register.d';

	/**
	 * The monolith register file.
	 *
	 * @var string
	 */
	private const REGISTER = __DIR__ . '/../../../lib/Settings/shillinq_register.json';

	/**
	 * The schemas as the import sees them: the monolith with every fragment merged in.
	 *
	 * @return array<string, array<string, mixed>> The merged schemas by key.
	 *
	 * @spec openspec/changes/archive/2026-06-14-zzp-cashflow-13wk/tasks.md#task-5
	 */
	private function mergedSchemas(): array {
		$merge = new ReflectionMethod(SettingsService::class, 'deepMergeConfig');
		$merge->setAccessible(true);

		$config = json_decode((string) file_get_contents(self::REGISTER), true);
		self::assertIsArray($config);

		$files = glob(self::FRAGMENT_DIR . '/*.json');
		self::assertIsArray($files);
		sort($files);
		foreach ($files as $file) {
			$fragment = json_decode((string) file_get_contents($file), true);
			if (is_array($fragment) === true) {
				$config = $merge->invoke(null, $config, $fragment);
			}
		}

		return $config['components']['schemas'];
	}//end mergedSchemas()

	/**
	 * Every state a lifecycle's transitions touch, both ends, in the named form
	 * (`name => {from, to}`) and in the map form (`from => [to, ...]`). Only a
	 * transition writes the field, so a declared state no transition reaches
	 * (such as ReconciliationMatch's monolith-era `candidate`, now `pending`)
	 * cannot fail a save and is left out.
	 *
	 * @param array<string, mixed> $lifecycle The x-openregister-lifecycle block.
	 *
	 * @return array<int, string> The state names.
	 *
	 * @spec openspec/changes/archive/2026-06-14-zzp-cashflow-13wk/tasks.md#task-5
	 */
	private function namedStates(array $lifecycle): array {
		$states = [];
		foreach (($lifecycle['transitions'] ?? []) as $key => $transition) {
			if (is_array($transition) === false) {
				continue;
			}

			if (array_is_list($transition) === true) {
				$states[] = (string) $key;
				foreach ($transition as $to) {
					$states[] = (string) $to;
				}

				continue;
			}

			foreach ((array) ($transition['from'] ?? []) as $from) {
				$states[] = (string) $from;
			}

			if (isset($transition['to']) === true) {
				$states[] = (string) $transition['to'];
			}
		}

		return array_values(array_unique(array_diff($states, ['*'])));
	}//end namedStates()

	/**
	 * For every schema whose lifecycle field carries an enum, no transition
	 * moves to or from a state outside it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-zzp-cashflow-13wk/tasks.md#task-5
	 */
	public function testEveryLifecycleStateIsAValueOfItsField(): void {
		$gaps = [];
		foreach ($this->mergedSchemas() as $name => $schema) {
			$lifecycle = ($schema['x-openregister-lifecycle'] ?? null);
			if (is_array($lifecycle) === false) {
				continue;
			}

			$field = (string) ($lifecycle['field'] ?? ($lifecycle['property'] ?? ''));
			$enum  = ($schema['properties'][$field]['enum'] ?? null);
			if ($field === '' || is_array($enum) === false) {
				continue;
			}

			$missing = array_values(array_diff($this->namedStates(lifecycle: $lifecycle), $enum));
			if ($missing !== []) {
				$gaps[$name] = $field . ': ' . implode(', ', $missing);
			}
		}

		self::assertSame([], $gaps, 'a transition to one of these states would fail OpenRegister validation');
	}//end testEveryLifecycleStateIsAValueOfItsField()

	/**
	 * The states the gaps of 30 Nov 2026 named are allowed now.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-zzp-cashflow-13wk/tasks.md#task-5
	 */
	public function testTheReachableTransitionsLandOnAllowedValues(): void {
		$schemas = $this->mergedSchemas();
		$cases   = [
			['BankReconciliation', 'reconciliationStatus', 'reconciled'],
			['BankStatementLine', 'status', 'candidate'],
			['ConsolidationGroup', 'state', 'archived'],
			['Delivery', 'status', 'cancelled'],
			['ExpenseClaimEntry', 'state', 'invoiced'],
			['engagement', 'state', 'blocked'],
		];
		foreach ($cases as [$schema, $field, $state]) {
			self::assertSame($field, $schemas[$schema]['x-openregister-lifecycle']['field'], $schema);
			self::assertContains($state, $schemas[$schema]['properties'][$field]['enum'], $schema);
		}
	}//end testTheReachableTransitionsLandOnAllowedValues()

	/**
	 * A recurring cashflow item is suspended and ended on its lifecycleState; its
	 * direction (IN/OUT) is never overwritten by a transition, and the save guard stays.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-zzp-cashflow-13wk/tasks.md#task-5
	 */
	public function testARecurringItemIsSuspendedOnItsLifecycleStateNotItsDirection(): void {
		$schema    = $this->mergedSchemas()['CashflowRecurring'];
		$lifecycle = $schema['x-openregister-lifecycle'];

		self::assertSame('lifecycleState', $lifecycle['field']);
		self::assertSame('suspended', $lifecycle['transitions']['suspend']['to']);
		self::assertSame(['active', 'suspended', 'ended'], $schema['properties']['lifecycleState']['enum']);
		self::assertArrayNotHasKey('IN', $lifecycle['states']);
		self::assertSame(['IN', 'OUT'], array_values(array_unique($schema['properties']['direction']['enum'])));
		self::assertSame(
			'OCA\\Shillinq\\Guard\\CashflowRecurringGuard::validateOnSave',
			$lifecycle['preconditions']['save']
		);
	}//end testARecurringItemIsSuspendedOnItsLifecycleStateNotItsDirection()
}//end class
