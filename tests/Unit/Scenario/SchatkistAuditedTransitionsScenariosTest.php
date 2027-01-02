<?php

/**
 * The treasury account's activation and suspension are audited lifecycle transitions.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Scenario
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-schatkistbankieren/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use PHPUnit\Framework\TestCase;

/**
 * OpenRegister writes the audit event for every lifecycle transition of an audited schema;
 * this test pins that the declaration gives it the before and after state to record.
 */
final class SchatkistAuditedTransitionsScenariosTest extends TestCase {

	/**
	 * The TreasuryAccount schema from the treasury banking fragment.
	 *
	 * @return array<string, mixed> The schema.
	 */
	private function schema(): array {
		$file     = __DIR__ . '/../../../lib/Settings/register.d/bookkeeping-schatkistbankieren.json';
		$fragment = json_decode((string) file_get_contents($file), true);
		self::assertIsArray($fragment);

		return $fragment['components']['schemas']['TreasuryAccount'];
	}//end schema()

	/**
	 * Activating a configured account is a declared transition on an audited schema.
	 *
	 * @return void
	 */
	public function testActivatingAConfiguredAccountIsAnAuditedTransition(): void {
		$schema   = $this->schema();
		$activate = $schema['x-openregister-lifecycle']['transitions']['activate'];

		self::assertSame(['configured', 'active'], [$activate['from'], $activate['to']]);
		self::assertTrue($schema['x-openregister-audit-trail']['enabled']);
		self::assertStringContainsString('Compliance-rule-evaluation results are recorded', $schema['x-openregister-audit-trail']['description']);
	}//end testActivatingAConfiguredAccountIsAnAuditedTransition()

	/**
	 * Suspending an active account is a declared transition on an audited schema.
	 *
	 * @return void
	 */
	public function testSuspendingAnActiveAccountIsAnAuditedTransition(): void {
		$schema  = $this->schema();
		$suspend = $schema['x-openregister-lifecycle']['transitions']['suspend'];

		self::assertSame(['active', 'suspended'], [$suspend['from'], $suspend['to']]);
		self::assertTrue($schema['x-openregister-audit-trail']['enabled']);
		self::assertStringContainsString('blocking reasons are recorded on suspend transitions', $schema['x-openregister-audit-trail']['description']);
	}//end testSuspendingAnActiveAccountIsAnAuditedTransition()
}//end class
