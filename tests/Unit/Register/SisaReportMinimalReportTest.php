<?php

/**
 * Unit test for the minimal SiSa report the spec describes: the merged SisaReport schema accepts it.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Register
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-sisa-reporting/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Register;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class SisaReportMinimalReportTest extends TestCase {

	/**
	 * The minimal report of the scenario, as OpenRegister receives it on save.
	 *
	 * @param string $reportDate The report date.
	 *
	 * @return array<string,mixed>
	 */
	private function minimalReport(string $reportDate): array {
		return [
			'reportNumber' => 'SISA-2026-ADM001',
			'fiscalYear' => 2026,
			'administrationId' => 'adm-1',
			'reportDate' => $reportDate,
			'currency' => 'EUR',
			'auditOpinion' => 'unqualified',
			'complianceStatus' => 'compliant',
			'lifecycleState' => 'draft',
		];
	}//end minimalReport()

	/**
	 * Scenario: Schema validator accepts a minimal SiSa report.
	 *
	 * @spec openspec/specs/bookkeeping-sisa-reporting/spec.md#scenario-schema-validator-accepts-a-minimal-sisa-report
	 *
	 * @return void
	 */
	public function testTheMinimalReportPassesValidation(): void {
		$this->assertSame([], RegisterSchema::errors('SisaReport', $this->minimalReport(reportDate: '2026-12-31T00:00:00Z')));
	}//end testTheMinimalReportPassesValidation()

	/**
	 * The report date is stored as a date-time, so a bare date is refused.
	 *
	 * @spec openspec/specs/bookkeeping-sisa-reporting/spec.md#scenario-schema-validator-accepts-a-minimal-sisa-report
	 *
	 * @return void
	 */
	public function testABareDateIsNotAReportDate(): void {
		$this->assertNotSame([], RegisterSchema::errors('SisaReport', $this->minimalReport(reportDate: '2026-12-31')));
	}//end testABareDateIsNotAReportDate()
}//end class
