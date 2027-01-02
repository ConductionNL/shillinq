<?php

/**
 * GirXmlBuilderCodesTest — the OECD GIR code mapping and the top-up tax figure of the GloBE return builder.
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

use OCA\Shillinq\Service\Cbcr\GirXmlBuilder;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\Cbcr\GirXmlBuilder: safeHarbourCode, excludedCode, accountingStandard and jurisdictionalTopUpTax.
 */
final class GirXmlBuilderCodesTest extends TestCase {

	public function testEachSafeHarbourTestMapsToItsGirCode(): void {
		$this->assertSame('GIR1203', GirXmlBuilder::safeHarbourCode('de-minimis'));
		$this->assertSame('GIR1204', GirXmlBuilder::safeHarbourCode('simplified-etr'));
		$this->assertSame('GIR1205', GirXmlBuilder::safeHarbourCode('routine-profits'));
	}

	public function testAnUnknownSafeHarbourTestIsPassedThroughAsGiven(): void {
		$this->assertSame('GIR1299', GirXmlBuilder::safeHarbourCode('GIR1299'));
	}

	public function testEachExcludedEntityTypeMapsToItsGirCode(): void {
		foreach (GirXmlBuilder::EXCLUDED_ENTITY_CODES as $type => $code) {
			$this->assertSame($code, GirXmlBuilder::excludedCode(['excludedEntityType' => $type]), $type);
		}

		$this->assertSame('GIR1003', GirXmlBuilder::excludedCode(['excludedEntityType' => ' non-profit ']));
	}

	public function testAnEntityThatIsNotExcludedHasNoCode(): void {
		$this->assertSame('', GirXmlBuilder::excludedCode([]));
		$this->assertSame('', GirXmlBuilder::excludedCode(['excludedEntityType' => '']));
		$this->assertSame('', GirXmlBuilder::excludedCode(['excludedEntityType' => 'none']));
	}

	public function testAnUnknownExcludedEntityTypeIsPassedThroughAsGiven(): void {
		$this->assertSame('GIR1099', GirXmlBuilder::excludedCode(['excludedEntityType' => 'GIR1099']));
	}

	public function testTheAccountingStandardIsReadFromTheReturnAndTrimmed(): void {
		$this->assertSame('IFRS', GirXmlBuilder::accountingStandard(['return' => ['accountingStandard' => ' IFRS ']]));
		$this->assertSame('', GirXmlBuilder::accountingStandard([]));
		$this->assertSame('', GirXmlBuilder::accountingStandard(['return' => 'x']));
	}

	public function testTheTopUpTaxIsTheAmountLessAnApplicableQdmtt(): void {
		$this->assertSame(70.0, GirXmlBuilder::jurisdictionalTopUpTax(['topUpTaxAmount' => 100, 'qdmttApplicable' => true, 'qdmttAmount' => 30]));
		$this->assertSame(100.0, GirXmlBuilder::jurisdictionalTopUpTax(['topUpTaxAmount' => 100, 'qdmttApplicable' => false, 'qdmttAmount' => 30]));
		$this->assertSame(100.0, GirXmlBuilder::jurisdictionalTopUpTax(['topUpTaxAmount' => 100, 'qdmttAmount' => 30]));
	}

	public function testTheTopUpTaxNeverGoesBelowZero(): void {
		$this->assertSame(0.0, GirXmlBuilder::jurisdictionalTopUpTax(['topUpTaxAmount' => 20, 'qdmttApplicable' => true, 'qdmttAmount' => 30]));
		$this->assertSame(0.0, GirXmlBuilder::jurisdictionalTopUpTax([]));
	}
}
