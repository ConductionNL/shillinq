<?php

/**
 * Coverage tail tests for FoldExpensesAndHoursIntoProject.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Repair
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

namespace OCA\Shillinq\Tests\Unit\Repair;

use OCA\Shillinq\Repair\FoldExpensesAndHoursIntoProject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * A touched project key without a loaded project is skipped and nothing is saved.
 */
#[CoversClass(\OCA\Shillinq\Repair\FoldExpensesAndHoursIntoProject::class)]
final class FoldExpensesAndHoursIntoProjectCoverageTailTest extends TestCase {

	/**
	 * A touched project key without a loaded project is skipped and nothing is saved.
	 *
	 * @return void
	 */
	public function testTouchedKeyWithoutProjectIsSkipped(): void {
		$subject = (new ReflectionClass(FoldExpensesAndHoursIntoProject::class))->newInstanceWithoutConstructor();
		$method  = new ReflectionMethod($subject, 'saveTouchedProjects');
		$output = $this->createMock(\OCP\Migration\IOutput::class);
		$output->expects($this->never())->method('warning');
		$this->assertSame(0, $method->invoke($subject, ['p-missing' => true], ['register' => 'shillinq', 'projects' => [], 'output' => $output]));
	}
}
