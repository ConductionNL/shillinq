<?php

/**
 * Scenario tests for the audit declarations of the Rekenkamer audit pack spec.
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
 * @spec openspec/specs/bookkeeping-rekenkamer-audit-pack/spec.md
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
 * Proves the financial schemas switch OpenRegister's audit trail on.
 */
final class BookkeepingRekenkamerAuditPackScenariosTest extends TestCase {

	/**
	 * Scenario: Every financial register declares audit on.
	 *
	 * The register declares it as `x-openregister-audit-trail` with `enabled: true`, the
	 * OR-canonical form the spec allows.
	 *
	 * @spec openspec/specs/bookkeeping-rekenkamer-audit-pack/spec.md#scenario-every-financial-register-declares-audit-on
	 *
	 * @return void
	 */
	public function testEveryFinancialSchemaDeclaresTheAuditTrailOn(): void {
		$financial = [
			'GLTransaction', 'GLLine', 'JournalEntry', 'ARInvoice', 'APInvoice', 'PurchaseOrder',
			'VatReturn', 'CustomerMaster', 'FixedAsset', 'BankStatementLine',
		];

		foreach ($financial as $slug) {
			$trail = RegisterSchema::schema(slug: $slug)['x-openregister-audit-trail'] ?? null;
			$this->assertIsArray(actual: $trail, message: $slug . ' declares an audit trail');
			$this->assertTrue(condition: $trail['enabled'] ?? false, message: $slug . ' has its audit trail enabled');
		}
	}//end testEveryFinancialSchemaDeclaresTheAuditTrailOn()

	/**
	 * Scenario: Reviewer confirms no parallel audit storage (drift pinned).
	 *
	 * The app has no audit mapper under lib/Db, but it does ship `Audit*` classes in lib/Service, which the
	 * spec says must not exist.
	 *
	 * @spec openspec/specs/bookkeeping-rekenkamer-audit-pack/spec.md#scenario-reviewer-confirms-no-parallel-audit-storage
	 *
	 * @return void
	 */
	public function testTheAppHasNoAuditMapperButShipsAuditServices(): void {
		$root = dirname(__DIR__, 3);

		$this->assertSame(expected: [], actual: glob($root . '/lib/Db/*Mapper*.php'));
		$this->assertSame(expected: [], actual: glob($root . '/lib/Db/{Audit,EventLog,ChangeLog}*.php', GLOB_BRACE));
		$this->assertSame(
			expected: ['AuditExportService.php', 'AuditLedger.php', 'AuditPackageRun.php'],
			actual: array_map('basename', glob($root . '/lib/Service/Audit*.php'))
		);
	}//end testTheAppHasNoAuditMapperButShipsAuditServices()
}
