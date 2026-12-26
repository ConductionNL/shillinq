<?php

/**
 * Tests for the e-invoicing mandate predicates of NationalExtraMandateRules.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Standards\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Standards\Support;

use OCA\Shillinq\Standards\Checks\NationalExtraTailChecks;
use OCA\Shillinq\Standards\Support\NationalExtraMandateRules;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The predicates of the trait, called through the check class that uses it.
 *
 * @covers \OCA\Shillinq\Standards\Support\NationalExtraMandateRules
 */
final class NationalExtraMandateRulesTest extends TestCase {

	/**
	 * Run one predicate of NationalExtraMandateRules on an object.
	 *
	 * @param string               $name The predicate's method name.
	 * @param array<string, mixed> $o    The object.
	 *
	 * @return bool
	 */
	private function check(string $name, array $o): bool {
		$this->assertContains(NationalExtraMandateRules::class, class_uses(NationalExtraTailChecks::class));
		$method = new ReflectionMethod(NationalExtraTailChecks::class, $name);

		return (bool)$method->invoke(null, $o);
	}

	/**
	 * The SdI mandate holds for an enabled profile that names FatturaPA or SdI, and fails when disabled or without a structured format.
	 *
	 * @return void
	 */
	public function testItalyNeedsAnEnabledProfileWithAFormat(): void {
		$ok = ['enabled' => true, 'structuredFormat' => 'FatturaPA', 'transmissionChannel' => 'SdI'];
		$this->assertTrue($this->check('itEinvoiceSdiB2b', $ok));
		$this->assertFalse($this->check('itEinvoiceSdiB2b', ['enabled' => false] + $ok));
		$this->assertFalse($this->check('itEinvoiceSdiB2b', ['structuredFormat' => ''] + $ok));
		$this->assertFalse($this->check('itEinvoiceSdiB2b', ['structuredFormat' => 'PDF', 'transmissionChannel' => 'email'] + $ok));
	}

	/**
	 * VERI*FACTU also needs chained records.
	 *
	 * @return void
	 */
	public function testSpainVerifactuNeedsChainedRecords(): void {
		$ok = ['enabled' => 'yes', 'structuredFormat' => 'VERIFACTU', 'transmissionChannel' => 'AEAT', 'chainedRecords' => true];
		$this->assertTrue($this->check('esVerifactuCertifiedSoftware', $ok));
		$this->assertFalse($this->check('esVerifactuCertifiedSoftware', ['chainedRecords' => false] + $ok));
		$this->assertFalse($this->check('esVerifactuCertifiedSoftware', ['chainedRecords' => 'no'] + $ok));
	}

	/**
	 * The Hungarian RTIR rule needs the real-time flag.
	 *
	 * @return void
	 */
	public function testHungaryNeedsRealTimeReporting(): void {
		$ok = ['enabled' => 1, 'structuredFormat' => 'NAV-XML', 'transmissionChannel' => 'OnlineSzamla', 'realTime' => 'true'];
		$this->assertTrue($this->check('huRtirOnlineSzamla', $ok));
		$this->assertFalse($this->check('huRtirOnlineSzamla', ['realTime' => false] + $ok));
	}

	/**
	 * Belgium and Germany need a liveFrom date on or before their statutory date.
	 *
	 * @return void
	 */
	public function testGoLiveDateRulesCompareTheLiveFromDate(): void {
		$be = ['enabled' => true, 'structuredFormat' => 'Peppol-BIS', 'transmissionChannel' => 'Peppol'];
		$this->assertTrue($this->check('beEinvoiceB2bPeppol', ['liveFrom' => '2026-01-01'] + $be));
		$this->assertTrue($this->check('beEinvoiceB2bPeppol', ['liveFrom' => '2025-06-30'] + $be));
		$this->assertFalse($this->check('beEinvoiceB2bPeppol', ['liveFrom' => '2026-01-02'] + $be));
		$this->assertFalse($this->check('beEinvoiceB2bPeppol', $be));

		$de = ['enabled' => true, 'structuredFormat' => 'XRechnung', 'transmissionChannel' => 'EN16931'];
		$this->assertTrue($this->check('deEinvoiceB2b2025', ['liveFrom' => '2025-01-01'] + $de));
		$this->assertFalse($this->check('deEinvoiceB2b2025', ['liveFrom' => 'not a date'] + $de));
	}
}
