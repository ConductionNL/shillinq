<?php

/**
 * Unit tests for the GIR element builder's range codes and fallbacks.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Cbcr
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.4
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Cbcr;

use DOMDocument;
use DOMElement;
use DOMXPath;
use OCA\Shillinq\Service\Cbcr\GirRecordLookup;
use OCA\Shillinq\Service\Cbcr\GirXmlBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The Summary's range codes and the OverallComputation's fallbacks.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(GirXmlBuilder::class)]
#[UsesClass(GirRecordLookup::class)]
final class GirXmlBuilderTest extends TestCase {

	private const NS = 'urn:test:gir:v1';

	/**
	 * The document the builder writes into.
	 *
	 * @var DOMDocument
	 */
	private DOMDocument $doc;

	/**
	 * The builder under test.
	 *
	 * @var GirXmlBuilder
	 */
	private GirXmlBuilder $builder;

	/**
	 * Set up the builder.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->doc     = new DOMDocument();
		$this->builder = new GirXmlBuilder($this->doc, self::NS, new GirRecordLookup());
	}//end setUp()

	/**
	 * The text of the first match under the element.
	 *
	 * @param DOMElement $element The element.
	 * @param string     $query   The XPath, relative to the element.
	 *
	 * @return string|null
	 */
	private function text(DOMElement $element, string $query): ?string {
		$this->doc->appendChild($element);
		$xpath = new DOMXPath($this->doc);
		$xpath->registerNamespace('gir', self::NS);

		return $xpath->query($query, $element)->item(0)?->textContent;
	}//end text()

	/**
	 * An uncomputed ETR is GIR1314; top-up tax of 250 million or more is the last range.
	 *
	 * @return void
	 */
	public function testSummaryRangesAtTheEnds(): void {
		$file = [
			'computations' => [
				['jurisdiction' => 'NL', 'qdmttApplicable' => false, 'qdmttAmount' => 300000000, 'topUpTaxAmount' => 250000000],
			],
		];

		$summary = $this->builder->summary($file, 'NL');

		self::assertSame('GIR1314', $this->text($summary, 'gir:ETRRange'));
		self::assertSame('GIR1409', $this->text($summary, 'gir:QDMTTut'));
		self::assertSame('GIR1509', $this->text($summary, 'gir:GLoBETut'));
	}//end testSummaryRangesAtTheEnds()

	/**
	 * An adjustment without a code is left out, and a file without a currency reports in EUR.
	 *
	 * @return void
	 */
	public function testOverallComputationSkipsUncodedAdjustmentsAndDefaultsTheCurrency(): void {
		$overall = $this->builder->overallComputation(
			['currency' => ' '],
			'NL',
			[
				'globeIncome' => 100,
				'globeIncomeAdjustments' => [['type' => 'mystery', 'amount' => 5], ['type' => 'asymmetric-fx', 'amount' => 7]],
				'qdmttApplicable' => true,
				'qdmttAmount' => 10,
			]
		);

		self::assertSame('GIR2007', $this->text($overall, 'gir:NetGlobeIncome/gir:Adjustments/gir:AdjustmentItem'));
		self::assertSame(1, (new DOMXPath($this->doc))->query('//*[local-name()="Adjustments"]')->length);
		self::assertSame('EUR', $this->text($overall, 'gir:QDMTT/gir:Currency'));
	}//end testOverallComputationSkipsUncodedAdjustmentsAndDefaultsTheCurrency()
}//end class
