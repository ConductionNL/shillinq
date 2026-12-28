<?php

/**
 * Unit tests for the BackfillAssignmentHours repair step.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-consultancy-project-accounting/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Repair;

use OCA\Shillinq\Kernel\Contracts\AssignmentHoursInterface;
use OCA\Shillinq\Repair\BackfillAssignmentHours;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The step re-sums every assignment and never fails the upgrade.
 */
#[CoversClass(\OCA\Shillinq\Repair\BackfillAssignmentHours::class)]
final class BackfillAssignmentHoursTest extends TestCase {

	/**
	 * The step names what it does.
	 *
	 * @return void
	 */
	public function testTheStepNamesWhatItDoes(): void {
		$step = new BackfillAssignmentHours($this->createStub(AssignmentHoursInterface::class), $this->createStub(LoggerInterface::class));

		self::assertSame('Shillinq: sum the hours booked on every project assignment', $step->getName());
	}//end testTheStepNamesWhatItDoes()

	/**
	 * Every assignment is re-summed and the count of written ones reported.
	 *
	 * @return void
	 */
	public function testEveryAssignmentIsResummedAndCounted(): void {
		$hours = $this->createMock(AssignmentHoursInterface::class);
		$hours->method('assignmentIds')->willReturn(['as-1', 'as-2', 'as-3']);
		$hours->expects(self::exactly(3))->method('recalculate')->willReturnCallback(
			static fn (string $assignmentId): bool => $assignmentId !== 'as-2'
		);
		$output = $this->createMock(IOutput::class);
		$output->expects(self::once())->method('info')->with('Shillinq: logged hours written on 2 of 3 project assignment(s).');
		$output->expects(self::never())->method('warning');

		(new BackfillAssignmentHours($hours, $this->createStub(LoggerInterface::class)))->run($output);
	}//end testEveryAssignmentIsResummedAndCounted()

	/**
	 * A failure is reported and logged, not thrown.
	 *
	 * @return void
	 */
	public function testAFailureIsReportedAndLoggedNotThrown(): void {
		$hours = $this->createMock(AssignmentHoursInterface::class);
		$hours->method('assignmentIds')->willThrowException(new RuntimeException('register offline'));
		$output = $this->createMock(IOutput::class);
		$output->expects(self::once())->method('warning')->with('Shillinq: summing the assignment hours failed: register offline');
		$output->expects(self::never())->method('info');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with(
			'Shillinq: summing the assignment hours failed',
			['exception' => 'register offline']
		);

		(new BackfillAssignmentHours($hours, $logger))->run($output);
	}//end testAFailureIsReportedAndLoggedNotThrown()
}//end class
