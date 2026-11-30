<?php

/**
 * The approval states of a sales invoice are values OpenRegister accepts.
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
 * An invoice above the administration's approval threshold moves from draft to
 * awaiting-approval and on to approved before it is issued (REQ-SIIC-003).
 * OpenRegister validates every save against the merged ARInvoice schema, so a
 * lifecycle state that is not a value of `lifecycleState.enum` makes the
 * transition throw and the request answer a 500. These tests merge the register
 * the way SettingsService does, every fragment in file order, and read the result.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class SalesInvoiceApprovalStatesTest extends TestCase {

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
	 * The approval transitions land on values the schema allows.
	 *
	 * @return void
	 */
	public function testApprovalStatesAreAllowedLifecycleStates(): void {
		$schema = $this->mergedArInvoice();
		$enum   = $schema['properties']['lifecycleState']['enum'];

		self::assertSame('awaiting-approval', $schema['x-openregister-lifecycle']['transitions']['requestApproval']['to']);
		self::assertSame('approved', $schema['x-openregister-lifecycle']['transitions']['approve']['to']);

		self::assertContains('awaiting-approval', $enum, 'requestApproval would fail OpenRegister validation');
		self::assertContains('approved', $enum, 'approve would fail OpenRegister validation');
	}//end testApprovalStatesAreAllowedLifecycleStates()

	/**
	 * Every state the ARInvoice lifecycle names, as a state or as either end of a
	 * transition, is a value of the lifecycleState enum.
	 *
	 * @return void
	 */
	public function testEveryLifecycleStateIsInTheEnum(): void {
		$schema    = $this->mergedArInvoice();
		$lifecycle = $schema['x-openregister-lifecycle'];
		$enum      = $schema['properties']['lifecycleState']['enum'];

		$states = array_keys($lifecycle['states'] ?? []);
		foreach (($lifecycle['transitions'] ?? []) as $transition) {
			foreach ((array) ($transition['from'] ?? []) as $from) {
				$states[] = $from;
			}

			if (isset($transition['to']) === true) {
				$states[] = $transition['to'];
			}
		}

		self::assertSame([], array_values(array_diff(array_unique($states), $enum)));
	}//end testEveryLifecycleStateIsInTheEnum()
}//end class
