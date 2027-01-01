<?php

/**
 * LeaseAuditPackExporter: a pack is recorded only when there is one.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/lease-audit-pack-export/specs/bookkeeping-lease-disclosures/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\LeaseAuditPackExporter;
use OCA\Shillinq\Service\LeaseAuditPackExportRecorder;
use OCA\Shillinq\Service\LeaseAuditPackGenerator;
use OCA\Shillinq\Service\LeaseAuditPackRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(\OCA\Shillinq\Service\LeaseAuditPackExporter::class)]
#[CoversClass(\OCA\Shillinq\Service\LeaseAuditPackRequest::class)]
final class LeaseAuditPackExporterTest extends TestCase {

	/**
	 * The pack is built for the operator's administration and then recorded.
	 *
	 * @return void
	 */
	public function testAPackIsBuiltAndRecorded(): void {
		$export    = new LeaseAuditPackRequest('l-1', 'adm-1', 'auditor');
		$generator = $this->createMock(LeaseAuditPackGenerator::class);
		$generator->expects($this->once())->method('generate')->with('l-1', 'adm-1', 'auditor')->willReturn(['leaseContractId' => 'l-1']);
		$recorder = $this->createMock(LeaseAuditPackExportRecorder::class);
		$recorder->expects($this->once())->method('record')->with($export);

		$this->assertSame(['leaseContractId' => 'l-1'], (new LeaseAuditPackExporter($generator, $recorder))->export($export));
	}//end testAPackIsBuiltAndRecorded()

	/**
	 * A lease outside the administration gives no pack and no audit entry.
	 *
	 * @return void
	 */
	public function testALeaseOutsideTheAdministrationIsNotRecorded(): void {
		$generator = $this->createMock(LeaseAuditPackGenerator::class);
		$generator->method('generate')->willReturn(null);
		$recorder = $this->createMock(LeaseAuditPackExportRecorder::class);
		$recorder->expects($this->never())->method('record');

		$this->assertNull((new LeaseAuditPackExporter($generator, $recorder))->export(new LeaseAuditPackRequest('l-9', 'adm-1', 'auditor')));
	}//end testALeaseOutsideTheAdministrationIsNotRecorded()

	/**
	 * Only short slugs are well-formed.
	 *
	 * @return void
	 */
	public function testOnlyShortSlugsAreWellFormed(): void {
		$this->assertTrue((new LeaseAuditPackRequest('l-1', 'adm_1', 'a'))->isWellFormed());
		$this->assertFalse((new LeaseAuditPackRequest('l 1', 'adm-1', 'a'))->isWellFormed());
		$this->assertFalse((new LeaseAuditPackRequest('', 'adm-1', 'a'))->isWellFormed());
		$this->assertFalse((new LeaseAuditPackRequest('l-1', str_repeat('a', 65), 'a'))->isWellFormed());
	}//end testOnlyShortSlugsAreWellFormed()
}//end class
