<?php

/**
 * A reconciliation match written outside a reconciliation session can be confirmed.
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
 * @spec openspec/changes/archive/2026-11-24-receivables-object-request-settlement/specs/object-payment-requests/spec.md (REQ-ORS-003)
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use OCA\Shillinq\Service\Bank\ManualMatchService;
use OCA\Shillinq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * A bank line that quotes an object request, or a line matched by hand, gets a
 * ReconciliationMatch with no BankReconciliation session behind it: buildMatch()
 * writes `reconId` as ''. OpenRegister drops the empty value on save, and the
 * `confirm` transition then validates the stored match, so a required `reconId`
 * made every such confirmation throw and the match stay pending (live, 30 Nov
 * 2026: "Property 'reconId' should be type 'string' but is 'null'"). These
 * tests merge the register the way SettingsService does and read the result.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class ReconciliationMatchOutsideASessionTest extends TestCase {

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
	 * The ReconciliationMatch schema as the import sees it: the monolith with every fragment merged in.
	 *
	 * @return array<string, mixed> The merged schema.
	 */
	private function mergedMatch(): array {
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

		$schema = $config['components']['schemas']['ReconciliationMatch'] ?? null;
		self::assertIsArray($schema, 'the merged register has no ReconciliationMatch');

		return $schema;
	}//end mergedMatch()

	/**
	 * The session reference stays a declared string, but a match may have none.
	 *
	 * @return void
	 */
	public function testAMatchNeedsNoReconciliationSession(): void {
		$schema = $this->mergedMatch();

		self::assertSame('string', $schema['properties']['reconId']['type']);
		self::assertNotContains('reconId', ($schema['required'] ?? []), 'a match outside a session could never be confirmed');
	}//end testAMatchNeedsNoReconciliationSession()

	/**
	 * Every field the merged schema requires is one buildMatch() fills with a value.
	 *
	 * @return void
	 */
	public function testEveryRequiredFieldIsWrittenByBuildMatch(): void {
		$line    = ['id' => 'line-1', 'lineId' => 'L-1', 'amount' => 85.0, 'administrationId' => 'adm-1'];
		$payload = ManualMatchService::buildMatch(line: $line, target: ['type' => 'payment-request', 'ids' => ['req-1']], matchedAmount: 85.0);

		foreach (($this->mergedMatch()['required'] ?? []) as $field) {
			self::assertArrayHasKey($field, $payload, "buildMatch() leaves the required '$field' out");
			self::assertNotSame('', $payload[$field], "buildMatch() writes the required '$field' empty, which OpenRegister stores as null");
		}
	}//end testEveryRequiredFieldIsWrittenByBuildMatch()
}//end class
