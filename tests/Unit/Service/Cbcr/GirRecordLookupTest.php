<?php

/**
 * GirRecordLookupTest — how the GloBE return reads an entity's TIN, residence and jurisdiction records.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Cbcr
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.3
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Cbcr;

use OCA\Shillinq\Service\Cbcr\GirRecordLookup;
use OCA\Shillinq\Service\Cbcr\GirXmlDocument;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\Cbcr\GirRecordLookup.
 */
final class GirRecordLookupTest extends TestCase {

	private GirRecordLookup $lookup;

	protected function setUp(): void {
		$this->lookup = new GirRecordLookup();
	}

	public function testAnEntityWithoutATinIsReportedAsHavingNoTinInItsIssuingJurisdiction(): void {
		$tin = $this->lookup->tinOf(['taxResidency' => 'de']);

		$this->assertSame(['value' => GirXmlDocument::NO_TIN, 'issuedBy' => 'DE', 'type' => ''], $tin);
	}

	public function testADutchTinIsPaddedToNineDigitsAndTyped(): void {
		$tin = $this->lookup->tinOf(['tin' => 'NL 1234567', 'tinIssuedBy' => 'nl']);

		$this->assertSame(['value' => '001234567', 'issuedBy' => 'NL', 'type' => GirXmlDocument::DUTCH_TIN_TYPE], $tin);
	}

	public function testADutchTinLongerThanNineDigitsOrWithoutDigitsIsKeptAsGiven(): void {
		$this->assertSame(
			['value' => '1234567890', 'issuedBy' => 'NL', 'type' => ''],
			$this->lookup->tinOf(['tin' => '1234567890', 'tinIssuedBy' => 'NL'])
		);
		$this->assertSame(
			['value' => 'ABC', 'issuedBy' => 'NL', 'type' => ''],
			$this->lookup->tinOf(['tin' => 'ABC', 'tinIssuedBy' => 'NL'])
		);
	}

	public function testAForeignTinIsKeptAsGivenAndTheIssuerFallsBackToTheResidence(): void {
		$tin = $this->lookup->tinOf(['tin' => ' 12/345 ', 'taxResidency' => 'be']);

		$this->assertSame(['value' => '12/345', 'issuedBy' => 'BE', 'type' => ''], $tin);
	}

	public function testTheJurisdictionIsTheTaxResidencyThenTheJurisdictionUppercased(): void {
		$this->assertSame('FR', $this->lookup->jurisdictionOf(['taxResidency' => ' fr ', 'jurisdiction' => 'de']));
		$this->assertSame('DE', $this->lookup->jurisdictionOf(['taxResidency' => '', 'jurisdiction' => 'de']));
		$this->assertSame('', $this->lookup->jurisdictionOf([]));
	}

	public function testThePassedSafeHarbourTestOfAJurisdictionIsFound(): void {
		$records = [
			'safeHarbours' => [
				['jurisdiction' => 'de', 'testResult' => 'fail', 'testApplied' => 'de-minimis'],
				['jurisdiction' => 'DE', 'testResult' => 'pass', 'testApplied' => 'simplified-etr'],
				['jurisdiction' => 'NL', 'testResult' => 'pass', 'testApplied' => 'routine-profits'],
			],
		];

		$this->assertSame('simplified-etr', $this->lookup->passedTest($records, 'DE'));
		$this->assertSame('routine-profits', $this->lookup->passedTest($records, 'NL'));
		$this->assertNull($this->lookup->passedTest($records, 'FR'));
		$this->assertNull($this->lookup->passedTest([], 'DE'));
	}

	public function testTheComputationOfAJurisdictionIsFoundCaseInsensitively(): void {
		$records = ['computations' => [['jurisdiction' => 'nl', 'topUpTaxAmount' => 5], ['jurisdiction' => 'DE', 'topUpTaxAmount' => 9]]];

		$this->assertSame(['jurisdiction' => 'DE', 'topUpTaxAmount' => 9], $this->lookup->computationOf($records, 'DE'));
		$this->assertSame(5, $this->lookup->computationOf($records, 'NL')['topUpTaxAmount']);
		$this->assertNull($this->lookup->computationOf($records, 'FR'));
		$this->assertNull($this->lookup->computationOf([], 'DE'));
	}

	public function testTheResidentsOfAJurisdictionAreTheEntitiesResidentThere(): void {
		$entities = [
			['id' => 'e1', 'taxResidency' => 'nl'],
			['id' => 'e2', 'jurisdiction' => 'DE'],
			['id' => 'e3', 'taxResidency' => 'NL'],
		];

		$this->assertSame(['e1', 'e3'], array_column($this->lookup->residentsOf($entities, 'NL'), 'id'));
		$this->assertSame([], $this->lookup->residentsOf($entities, 'FR'));
	}

	public function testAnEntityIsNamedByItsNameThenItsId(): void {
		$this->assertSame('Acme BV', $this->lookup->nameOf(['entityName' => ' Acme BV ', 'id' => 'e1']));
		$this->assertSame('e1', $this->lookup->nameOf(['entityName' => ' ', 'id' => 'e1']));
		$this->assertSame('', $this->lookup->nameOf([]));
	}
}
