<?php

/**
 * Unit tests for StampVatReturnBoxes.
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

use OCA\Shillinq\Kernel\Contracts\VatLineBackfillInterface;
use OCA\Shillinq\Repair\StampVatReturnBoxes;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The repair step names itself and never lets a backfill failure escape.
 *
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(\OCA\Shillinq\Repair\StampVatReturnBoxes::class)]
final class StampVatReturnBoxesTest extends TestCase {

	/**
	 * The step's name says what it stamps.
	 *
	 * @return void
	 */
	public function testTheStepNamesItself(): void {
		$step = new StampVatReturnBoxes($this->createMock(VatLineBackfillInterface::class), $this->createMock(LoggerInterface::class));

		self::assertSame('Shillinq: stamp the VAT tariff and return box on posted ledger lines', $step->getName());
	}//end testTheStepNamesItself()

	/**
	 * A failing backfill warns the output and the log, and does not throw.
	 *
	 * @return void
	 */
	public function testAFailingBackfillWarnsAndDoesNotThrow(): void {
		$backfill = $this->createMock(VatLineBackfillInterface::class);
		$backfill->method('run')->willThrowException(new \RuntimeException('register down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with(
			'Shillinq: stamping the VAT return boxes failed',
			['exception' => 'register down']
		);
		$output = $this->createMock(IOutput::class);
		$output->expects(self::never())->method('info');
		$output->expects(self::once())->method('warning')->with('Shillinq: stamping the VAT return boxes failed: register down');

		(new StampVatReturnBoxes($backfill, $logger))->run($output);
	}//end testAFailingBackfillWarnsAndDoesNotThrow()
}//end class
