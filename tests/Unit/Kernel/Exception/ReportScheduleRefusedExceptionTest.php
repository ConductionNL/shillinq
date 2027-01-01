<?php

/**
 * Unit tests for ReportScheduleRefusedException.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Kernel\Exception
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

namespace OCA\Shillinq\Tests\Unit\Kernel\Exception;

use InvalidArgumentException;
use OCA\Shillinq\Kernel\Exception\ReportScheduleRefusedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A refused schedule field carries its slug and its caller-facing message.
 */
#[CoversClass(\OCA\Shillinq\Kernel\Exception\ReportScheduleRefusedException::class)]
final class ReportScheduleRefusedExceptionTest extends TestCase {
	/**
	 * The slug and message are kept, and older InvalidArgumentException catches still match.
	 *
	 * @return void
	 */
	public function testItKeepsTheSlugAndTheMessage(): void {
		$refusal = new ReportScheduleRefusedException(slug: 'report-schedule-folder-missing', message: 'Choose a folder');

		$this->assertSame(expected: 'report-schedule-folder-missing', actual: $refusal->slug);
		$this->assertSame(expected: 'Choose a folder', actual: $refusal->getMessage());
		$this->assertInstanceOf(expected: InvalidArgumentException::class, actual: $refusal);
	}//end testItKeepsTheSlugAndTheMessage()
}//end class
