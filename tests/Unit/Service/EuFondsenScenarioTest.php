<?php

/**
 * Scenario tests for the bookkeeping-single-audit-eu-fondsen register declarations.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/bookkeeping-single-audit-eu-fondsen/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use PHPUnit\Framework\TestCase;

/**
 * Proves three scenarios of the EU funds spec against the register fragment.
 */
final class EuFondsenScenarioTest extends TestCase {

	/**
	 * Absolute path to the change fragment.
	 *
	 * @var string
	 */
	private string $fragmentPath = __DIR__ . '/../../../lib/Settings/register.d/bookkeeping-single-audit-eu-fondsen.json';

	/**
	 * The schemas the fragment declares.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private function schemas(): array {
		$data = json_decode((string)file_get_contents($this->fragmentPath), true);
		self::assertIsArray($data);
		return $data['components']['schemas'];
	}//end schemas()

	/**
	 * A project leader creates an ERDF project, it starts in preparation, starting it
	 * runs it, and an auditor can read it but not change it.
	 *
	 * @spec openspec/specs/bookkeeping-single-audit-eu-fondsen/spec.md#requirement-an-eu-project-records-its-fund-configuration-req-euf-001
	 *
	 * @return void
	 */
	public function testAProjectLeaderSetsUpAnErdfProject(): void {
		$project   = $this->schemas()['EuProject'];
		$lifecycle = $project['x-openregister-lifecycle'];

		self::assertSame('in_voorbereiding', $lifecycle['initialState']);
		self::assertSame('in_voorbereiding', $project['properties']['state']['default']);
		self::assertSame('uitvoering', $lifecycle['transitions']['start']['to']);
		self::assertSame('in_voorbereiding', $lifecycle['transitions']['start']['from']);
		self::assertContains('ERDF', $project['properties']['fonds']['enum']);
		self::assertSame(['shillinq_eu_projectleider'], $project['authorization']['create']);
		self::assertContains('shillinq_auditor', $project['authorization']['read']);
		self::assertNotContains('shillinq_auditor', $project['authorization']['update']);
		self::assertNotContains('shillinq_auditor', $project['authorization']['create']);
	}//end testAProjectLeaderSetsUpAnErdfProject()

	/**
	 * An audited expenditure takes the correct transition to gecorrigeerd, and the
	 * correction links back to it through correctionOfExpenditureId.
	 *
	 * @spec openspec/specs/bookkeeping-single-audit-eu-fondsen/spec.md#requirement-a-financial-correction-links-the-corrected-expenditure-req-euf-008
	 *
	 * @return void
	 */
	public function testAnAuditedExpenditureIsCorrected(): void {
		$expenditure = $this->schemas()['EuExpenditure'];
		$lifecycle   = $expenditure['x-openregister-lifecycle'];
		$correct     = $lifecycle['transitions']['correct'];

		self::assertSame('in_audit', $correct['from']);
		self::assertSame('gecorrigeerd', $correct['to']);
		self::assertArrayHasKey('gecorrigeerd', $lifecycle['states']);
		self::assertArrayHasKey('correctionOfExpenditureId', $expenditure['properties']);
		self::assertSame('string', $expenditure['properties']['correctionOfExpenditureId']['type']);
		self::assertTrue($expenditure['properties']['correctionOfExpenditureId']['nullable']);
	}//end testAnAuditedExpenditureIsCorrected()

	/**
	 * A billboard photo with capture date and GPS coordinates links to the project
	 * through a supporting document.
	 *
	 * @spec openspec/specs/bookkeeping-single-audit-eu-fondsen/spec.md#requirement-visibility-evidence-is-a-supporting-document-type-req-euf-010
	 *
	 * @return void
	 */
	public function testABillboardPhotoIsLinkedToAProject(): void {
		$properties = $this->schemas()['SupportingDocument']['properties'];

		self::assertContains('billboard_photo', $properties['documentType']['enum']);
		self::assertSame('date-time', $properties['capturedAt']['format']);
		self::assertSame('string', $properties['gpsCoordinates']['type']);
		self::assertSame('string', $properties['euProjectId']['type']);
		self::assertTrue($properties['euProjectId']['nullable']);
		self::assertArrayHasKey('sourceUri', $properties);
	}//end testABillboardPhotoIsLinkedToAProject()
}//end class
