<?php

/**
 * Scenario tests for the filing freeze of the IB-aangifte of bookkeeping-ib-aangifte-zzp.
 *
 * The test reads the lifecycle and audit trail the register ships.
 *
 * @category Test
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-ib-aangifte-zzp/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * A filed IB-aangifte leaves only the correction route, and its audit trail records the freeze.
 */
final class IbAangifteFilingFreezeScenariosTest extends TestCase {

	/**
	 * Scenario: Freeze post-filing prevents GL change backfill (the declared part).
	 *
	 * @return void
	 */
	public function testAFiledReturnOnlyLeavesTheCorrectionRouteAndItsAuditTrailRecordsTheFreeze(): void {
		$lifecycle = RegisterSchema::schema(slug: 'IBAangifte')['x-openregister-lifecycle'];

		$this->assertArrayHasKey(key: 'INGEDIEND', array: $lifecycle['states']);

		$out = [];
		foreach ($lifecycle['transitions'] as $name => $transition) {
			if ($transition['from'] === 'INGEDIEND') {
				$out[$name] = $transition['to'];
			}
		}

		$this->assertSame(expected: ['correctie-starten' => 'CORRECTIE_SUPPLETIE'], actual: $out, message: 'only a supplement corrects it');
		$this->assertStringContainsString(needle: 'correctieaangifte', haystack: $lifecycle['states']['INGEDIEND']['description']);

		$trail = RegisterSchema::schema(slug: 'IBAuditTrail');
		$this->assertSame(expected: 'date-time', actual: $trail['properties']['freezeMoment']['format']);
		$this->assertTrue(condition: $trail['properties']['freezeMoment']['nullable'], message: 'an open return has no freeze moment yet');
		$this->assertSame(expected: 'string', actual: $trail['properties']['frozenBy']['type']);
	}//end testAFiledReturnOnlyLeavesTheCorrectionRouteAndItsAuditTrailRecordsTheFreeze()
}//end class
