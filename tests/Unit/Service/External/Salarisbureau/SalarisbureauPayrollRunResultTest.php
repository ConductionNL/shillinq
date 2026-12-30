<?php

/**
 * Unit tests for SalarisbureauPayrollRunResult.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\External\Salarisbureau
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

namespace OCA\Shillinq\Tests\Unit\Service\External\Salarisbureau;

use OCA\Shillinq\Service\External\Salarisbureau\SalarisbureauPayrollRunResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The outcome of a payroll run handed to a salarisbureau.
 */
#[CoversClass(\OCA\Shillinq\Service\External\Salarisbureau\SalarisbureauPayrollRunResult::class)]
final class SalarisbureauPayrollRunResultTest extends TestCase {
	/**
	 * The constructor keeps every field and defaults extras to empty.
	 *
	 * @return void
	 */
	public function testItKeepsItsFields(): void {
		$result = new SalarisbureauPayrollRunResult(deliveryStatus: 'delivered', runId: 'run-1', dormant: false);
		$dormant = new SalarisbureauPayrollRunResult(deliveryStatus: 'skipped', runId: '', dormant: true, extras: ['reason' => 'no adapter']);

		$this->assertSame('delivered', $result->deliveryStatus);
		$this->assertSame('run-1', $result->runId);
		$this->assertFalse($result->dormant);
		$this->assertSame([], $result->extras);
		$this->assertTrue($dormant->dormant);
		$this->assertSame(['reason' => 'no adapter'], $dormant->extras);
	}//end testItKeepsItsFields()
}//end class
