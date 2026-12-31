<?php

/**
 * Coverage tail tests for SbrXbrlReportGenerator.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Reporting\Generator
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

namespace OCA\Shillinq\Tests\Unit\Reporting\Generator;

use OCA\Shillinq\Reporting\Generator\SbrXbrlReportGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Without a named statement and without a period there is no statement to export.
 */
#[CoversClass(\OCA\Shillinq\Reporting\Generator\SbrXbrlReportGenerator::class)]
final class SbrXbrlReportGeneratorCoverageTailTest extends TestCase {

	/**
	 * Without a named statement and without a period there is no statement to export.
	 *
	 * @return void
	 */
	public function testNoStatementIdAndNoPeriodFindsNothing(): void {
		$subject = (new ReflectionClass(SbrXbrlReportGenerator::class))->newInstanceWithoutConstructor();
		$method  = new ReflectionMethod($subject, 'statement');
		$this->assertNull($method->invoke($subject, ['statementId' => '  '], 'adm-1', ''));
	}
}
