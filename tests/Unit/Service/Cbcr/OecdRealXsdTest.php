<?php

/**
 * Validation of rendered files against the real OECD schema sets.
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Service\Cbcr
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
 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.1
 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.2
 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.3
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\Shillinq\Tests\Unit\Service\Cbcr;

use OCA\Shillinq\Service\Cbcr\CbcXmlDocument;
use OCA\Shillinq\Service\Cbcr\CbcXsdSet;
use OCA\Shillinq\Service\Cbcr\GirRecordLookup;
use OCA\Shillinq\Service\Cbcr\GirXmlBuilder;
use OCA\Shillinq\Service\Cbcr\GirXmlDocument;
use OCA\Shillinq\Service\Cbcr\OecdXsdFolders;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The OECD sets are not bundled (task 2.1), so these tests read them from the
 * folder named by the environment variable SHILLINQ_OECD_XSD_FOLDER, laid out
 * as the admin-set schema folder (oecd-cbc-v2.0/ and oecd-gir-2025-01/, or the
 * files directly). Without it every test is skipped.
 */
#[CoversClass(CbcXmlDocument::class)]
#[CoversClass(GirXmlDocument::class)]
#[UsesClass(CbcXsdSet::class)]
#[UsesClass(OecdXsdFolders::class)]
#[UsesClass(GirXmlBuilder::class)]
#[UsesClass(GirRecordLookup::class)]
final class OecdRealXsdTest extends TestCase {

	/**
	 * The schema folders, through the same lookup the app uses.
	 *
	 * @return OecdXsdFolders
	 */
	private function folders(): OecdXsdFolders {
		$folder = (string)getenv('SHILLINQ_OECD_XSD_FOLDER');
		if ($folder === '') {
			self::markTestSkipped('SHILLINQ_OECD_XSD_FOLDER does not name a folder holding the OECD schema sets.');
		}

		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn($folder);

		return new OecdXsdFolders($config, sys_get_temp_dir() . '/no-bundled-oecd-sets');
	}//end folders()

	/**
	 * The CbC set from the folder, skipped when it is not there.
	 *
	 * @return CbcXsdSet
	 */
	private function cbcSet(): CbcXsdSet {
		$set = $this->folders()->cbc();
		if ($set->isBundled() === false) {
			self::markTestSkipped('The folder holds no ' . CbcXsdSet::MAIN_XSD . '.');
		}

		return $set;
	}//end cbcSet()

	/**
	 * The validation errors as one readable string.
	 *
	 * @param array{errors:array<int,array{line:int,element:string,message:string}>} $result The validation.
	 *
	 * @return string
	 */
	private static function errors(array $result): string {
		return implode("\n", array_map(static fn (array $e): string => $e['line'] . ' ' . $e['element'] . ' ' . trim($e['message']), $result['errors']));
	}//end errors()

	/**
	 * The Voorbeeld 2026 report is a valid CbC v2.0 file.
	 *
	 * @return void
	 */
	public function testTheVoorbeeldReportIsAValidCbcFile(): void {
		$set    = $this->cbcSet();
		$result = (new CbcXmlDocument($set))->validate((new CbcXmlDocument($set))->render(CbcXmlDocumentTest::file()));

		self::assertTrue($result['valid'], self::errors($result));
		self::assertSame('urn:oecd:ties:cbc:v2', $set->targetNamespace());
	}//end testTheVoorbeeldReportIsAValidCbcFile()

	/**
	 * An entity without an address country fails the real schema.
	 *
	 * @return void
	 */
	public function testAMissingAddressCountryFails(): void {
		$set  = $this->cbcSet();
		$file = CbcXmlDocumentTest::file();
		$file['entities'][0]['address']['country'] = '';
		$result = (new CbcXmlDocument($set))->validate((new CbcXmlDocument($set))->render($file));

		self::assertFalse($result['valid']);
		self::assertStringContainsString('CountryCode', self::errors($result));
	}//end testAMissingAddressCountryFails()

	/**
	 * A one-jurisdiction correction (CBC402, OECD2 with CorrDocRefId) is a valid file.
	 *
	 * @return void
	 */
	public function testAOneJurisdictionCorrectionIsAValidCbcFile(): void {
		$set  = $this->cbcSet();
		$file = CbcXmlDocumentTest::file();
		$file['correction'] = [
			'previousDocRefIds' => [
				'reporting-entity:cbc-2026' => 'NL2025001234567-old-1',
				'sum-nl' => 'NL2025001234567-old-2',
				'sum-de' => 'NL2025001234567-old-3',
			],
			'changed' => ['sum-de'],
		];
		$xml    = (new CbcXmlDocument($set))->render($file);
		$result = (new CbcXmlDocument($set))->validate($xml);

		self::assertTrue($result['valid'], self::errors($result));
		self::assertStringContainsString('CBC402', $xml);
		self::assertStringContainsString('NL2025001234567-old-3', $xml);
	}//end testAOneJurisdictionCorrectionIsAValidCbcFile()
	/**
	 * A group whose every jurisdiction passes a safe harbour test is a valid GIR file;
	 * a computed IE jurisdiction lists the elements its entity lacks.
	 *
	 * @return void
	 */
	public function testASafeHarbourGroupIsAValidGirFile(): void {
		$folder = $this->folders()->girFolder();
		$set    = new CbcXsdSet($folder, CbcXsdSet::GIR_MAIN_XSD, CbcXsdSet::GIR_FOLDER, GirXmlDocument::VERSION);
		if ($set->isBundled() === false) {
			self::markTestSkipped('The folder holds no ' . CbcXsdSet::GIR_MAIN_XSD . '.');
		}

		$document = new GirXmlDocument($folder);
		$file     = GirXmlDocumentTest::safeHarbourRecords() + [
			'return' => ['id' => 'g-2026', 'period' => 'FY2026', 'accountingStandard' => 'IFRS'],
			'year' => '2026',
			'messageRefId' => 'NL2026GIR001234567-abc',
			'timestamp' => '2027-03-01T10:00:00',
			'docRefIds' => [
				'filing-info:g-2026' => 'NL2026GIR-1',
				'general-section:g-2026' => 'NL2026GIR-2',
				'summary:DE' => 'NL2026GIR-3',
				'summary:NL' => 'NL2026GIR-5',
			],
			'currency' => 'EUR',
		];
		$result = $document->validate($document->render($file));

		self::assertTrue($result['valid'], self::errors($result));
		self::assertSame([], $document->missingElements($file));

		$records                  = $file;
		$records['entities'][]    = GirXmlDocumentTest::IRELAND;
		$records['computations']  = [['jurisdiction' => 'IE', 'state' => 'draft']];
		$records['jurisdictions'] = ['DE', 'IE', 'NL'];
		self::assertContains(GirXmlDocument::OVERALL_PATH . 'FANIL', array_column($document->missingElements($records), 'element'));
	}//end testASafeHarbourGroupIsAValidGirFile()

	/**
	 * A computed NL jurisdiction under the simplified jurisdictional reporting, with its
	 * QDMTT and substance exclusion, is a valid file; per-entity figures are not needed.
	 *
	 * @return void
	 */
	public function testAComputedDutchJurisdictionIsAValidGirFile(): void {
		$folder = $this->folders()->girFolder();
		$set    = new CbcXsdSet($folder, CbcXsdSet::GIR_MAIN_XSD, CbcXsdSet::GIR_FOLDER, GirXmlDocument::VERSION);
		if ($set->isBundled() === false) {
			self::markTestSkipped('The folder holds no ' . CbcXsdSet::GIR_MAIN_XSD . '.');
		}

		$document = new GirXmlDocument($folder);
		$records  = GirXmlDocumentTest::safeHarbourRecords();
		$records['safeHarbours']  = [['jurisdiction' => 'DE', 'testApplied' => 'simplified-etr', 'testResult' => 'pass']];
		$records['computations']  = [
			[
				'payroll' => 2000000, 'tangibleAssetsNbv' => 1000000, 'carveOutRatePayroll' => 0.096, 'carveOutRateTangible' => 0.074,
				'substanceBasedIncomeExclusion' => 266000, 'excessProfit' => 5234000, 'topUpTaxAmount' => 157020, 'qdmttAmount' => 157020,
			] + GirXmlDocumentTest::computedDutchComputation(),
		];
		$file = $records + [
			'return' => ['id' => 'g-2026', 'period' => 'FY2026', 'accountingStandard' => 'IFRS'],
			'year' => '2026',
			'messageRefId' => 'NL2026GIR001234567-abd',
			'timestamp' => '2027-03-01T10:00:00',
			'docRefIds' => [
				'filing-info:g-2026' => 'NL2026GIR-11',
				'general-section:g-2026' => 'NL2026GIR-12',
				'summary:DE' => 'NL2026GIR-13',
				'summary:NL' => 'NL2026GIR-14',
				'jurisdiction:NL' => 'NL2026GIR-15',
			],
			'currency' => 'EUR',
		];

		self::assertSame([], $document->missingElements($file));
		$result = $document->validate($document->render($file));
		self::assertTrue($result['valid'], self::errors($result));

		$file['computations'][0]['adjustedCoveredTaxes']     = -20000;
		$file['computations'][0]['excessNegativeTaxExpense'] = ['priorYearBalance' => 5000, 'generatedInYear' => 20000, 'utilizedInYear' => 0];
		$result = $document->validate($document->render($file));
		self::assertTrue($result['valid'], self::errors($result));
	}//end testAComputedDutchJurisdictionIsAValidGirFile()
}//end class
