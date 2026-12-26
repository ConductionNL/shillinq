<?php

/**
 * LeaseAuditPackController: an auditor exports a lease's audit pack.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Controller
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

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\Shillinq\Controller\LeaseAuditPackController;
use OCA\Shillinq\Service\AdministrationContextService;
use OCA\Shillinq\Service\LeaseAuditPackExportRecorder;
use OCA\Shillinq\Service\LeaseAuditPackGenerator;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The three scenarios of the export: the pack, the lease outside the administration, the audit entry.
 *
 * @covers \OCA\Shillinq\Controller\LeaseAuditPackController
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class LeaseAuditPackControllerTest extends TestCase {

	/**
	 * The generator double.
	 *
	 * @var LeaseAuditPackGenerator&MockObject
	 */
	private LeaseAuditPackGenerator&MockObject $generator;

	/**
	 * The audit recorder double.
	 *
	 * @var LeaseAuditPackExportRecorder&MockObject
	 */
	private LeaseAuditPackExportRecorder&MockObject $recorder;

	/**
	 * The administration context double.
	 *
	 * @var AdministrationContextService&MockObject
	 */
	private AdministrationContextService&MockObject $context;

	/**
	 * Set up the doubles: a signed-in operator who is a member of adm-1 only.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->generator = $this->createMock(LeaseAuditPackGenerator::class);
		$this->recorder  = $this->createMock(LeaseAuditPackExportRecorder::class);
		$this->context   = $this->createMock(AdministrationContextService::class);
		$this->context->method('currentUserId')->willReturn('auditor');
		$this->context->method('canAccess')->willReturnCallback(static fn (string $id): bool => $id === 'adm-1');
	}//end setUp()

	/**
	 * The controller over the given query parameters.
	 *
	 * @param array<string, mixed> $params The query parameters.
	 *
	 * @return LeaseAuditPackController The controller.
	 */
	private function controller(array $params): LeaseAuditPackController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, $default = null) => ($params[$key] ?? $default)
		);

		return new LeaseAuditPackController(
			request: $request,
			generator: $this->generator,
			recorder: $this->recorder,
			context: $this->context,
			logger: $this->createMock(LoggerInterface::class),
		);
	}//end controller()

	/**
	 * The auditor receives the pack index as a JSON download, and the export is recorded for the operator and the lease.
	 *
	 * @return void
	 */
	public function testTheAuditorExportsALeasesAuditPack(): void {
		$pack = ['leaseContractId' => 'l-1', 'paymentSchedule' => [['period' => '2026-01']], 'reassessmentEvents' => [], 'ibrEvidence' => ['doc-1']];
		$this->generator->expects($this->once())->method('generate')->with('l-1', 'adm-1', 'auditor')->willReturn($pack);
		$this->recorder->expects($this->once())->method('record')->with('l-1', 'adm-1', 'auditor');

		$response = $this->controller(['lease_id' => ' l-1 ', 'administration_id' => 'adm-1'])->export();

		$this->assertInstanceOf(DataDownloadResponse::class, $response);
		$this->assertSame('application/json', $response->getHeaders()['Content-Type'] ?? null);
		$this->assertSame($pack, json_decode($response->render(), true));
	}//end testTheAuditorExportsALeasesAuditPack()

	/**
	 * A lease the generator does not find in the administration is "not found" and is not recorded.
	 *
	 * @return void
	 */
	public function testALeaseOutsideTheAdministrationIsNotFound(): void {
		$this->generator->method('generate')->willReturn(null);
		$this->recorder->expects($this->never())->method('record');

		$response = $this->controller(['lease_id' => 'l-9', 'administration_id' => 'adm-1'])->export();

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['error' => 'Not found'], $response->getData());
	}//end testALeaseOutsideTheAdministrationIsNotFound()

	/**
	 * An administration the caller is not a member of is "not found" and nothing is read.
	 *
	 * @return void
	 */
	public function testAnAdministrationOfAnotherIsNotFound(): void {
		$this->generator->expects($this->never())->method('generate');
		$this->recorder->expects($this->never())->method('record');

		$response = $this->controller(['lease_id' => 'l-1', 'administration_id' => 'adm-2'])->export();

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}//end testAnAdministrationOfAnotherIsNotFound()

	/**
	 * Malformed identifiers are refused before anything is read.
	 *
	 * @return void
	 */
	public function testMalformedIdentifiersAreARefusal(): void {
		$this->generator->expects($this->never())->method('generate');

		foreach ([[], ['lease_id' => 'l 1', 'administration_id' => 'adm-1'], ['lease_id' => 'l-1']] as $params) {
			$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller($params)->export()->getStatus());
		}
	}//end testMalformedIdentifiersAreARefusal()

	/**
	 * An export that cannot be recorded is not handed over.
	 *
	 * @return void
	 */
	public function testAnExportThatCannotBeRecordedIsNotHandedOver(): void {
		$this->generator->method('generate')->willReturn(['leaseContractId' => 'l-1']);
		$this->recorder->method('record')->willThrowException(new RuntimeException('audit trail down'));

		$response = $this->controller(['lease_id' => 'l-1', 'administration_id' => 'adm-1'])->export();

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		$this->assertSame(['error' => 'Failed to export the audit pack'], $response->getData());
	}//end testAnExportThatCannotBeRecordedIsNotHandedOver()
}//end class
