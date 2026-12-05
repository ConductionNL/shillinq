<?php

/**
 * The cancelled state of a counter sale is a value OpenRegister accepts.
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
 * @spec openspec/changes/archive/2026-11-24-receivables-provider-payouts/specs/ar-invoice-payment-links/spec.md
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
 * A counter sale whose payment cannot start, or whose customer walks away, is
 * moved from draft to cancelled (REQ-RPPO-006). OpenRegister validates every
 * save against the merged ARInvoice schema, so a lifecycle state that is not a
 * value of `lifecycleState.enum` makes the transition throw and the sale answer
 * a 500. These tests merge the register the way SettingsService does, every
 * fragment in file order, and read the result.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class CounterSaleCancelledStateTest extends TestCase {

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
	 * The ARInvoice schema as the import sees it: the monolith with every fragment merged in.
	 *
	 * @return array<string, mixed> The merged ARInvoice schema.
	 */
	private function mergedArInvoice(): array {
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

		$schema = $config['components']['schemas']['ARInvoice'] ?? null;
		self::assertIsArray($schema, 'the merged register has no ARInvoice');

		return $schema;
	}//end mergedArInvoice()

	/**
	 * The cancel transition of a counter sale lands on a value the schema allows.
	 *
	 * @return void
	 */
	public function testCancelTransitionTargetIsAnAllowedLifecycleState(): void {
		$schema = $this->mergedArInvoice();

		$transition = $schema['x-openregister-lifecycle']['transitions']['cancel'] ?? null;
		self::assertIsArray($transition, 'the counter-sale cancel transition is gone');
		self::assertSame('draft', $transition['from']);
		self::assertSame('cancelled', $transition['to']);

		self::assertContains(
			'cancelled',
			$schema['properties']['lifecycleState']['enum'],
			'a counter sale moved to cancelled would fail OpenRegister validation'
		);
	}//end testCancelTransitionTargetIsAnAllowedLifecycleState()

	/**
	 * Adding the value keeps every state the invoice already had, once.
	 *
	 * @return void
	 */
	public function testEnumKeepsTheExistingStatesWithoutDuplicates(): void {
		$enum = $this->mergedArInvoice()['properties']['lifecycleState']['enum'];

		foreach (['draft', 'issued', 'paid', 'overdue', 'disputed', 'written-off', 'declined'] as $state) {
			self::assertContains($state, $enum);
		}

		self::assertSame(array_values(array_unique($enum)), $enum, 'a lifecycle state is listed twice');
	}//end testEnumKeepsTheExistingStatesWithoutDuplicates()
}//end class
