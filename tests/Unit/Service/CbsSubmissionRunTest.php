<?php

/**
 * CbsSubmissionRunTest — the CBS submission run formats its period dates.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Shillinq\Service\CbsSubmissionRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\CbsSubmissionRun.
 */
#[CoversClass(CbsSubmissionRun::class)]
final class CbsSubmissionRunTest extends TestCase {

	/**
	 * Administration, period and organisation are kept; number and lines start empty.
	 *
	 * @return void
	 */
	public function testConstructedValuesAndDefaults(): void {
		$start = new DateTimeImmutable('2026-10-01');
		$end = new DateTimeImmutable('2026-12-31');
		$run = new CbsSubmissionRun(administrationId: 'adm-1', periodStart: $start, periodEnd: $end, organization: ['kvk' => '1']);

		self::assertSame(expected: 'adm-1', actual: $run->administrationId);
		self::assertSame(expected: $start, actual: $run->periodStart);
		self::assertSame(expected: $end, actual: $run->periodEnd);
		self::assertSame(expected: ['kvk' => '1'], actual: $run->organization);
		self::assertSame(expected: '', actual: $run->submissionNumber);
		self::assertSame(expected: [], actual: $run->lines);
	}//end testConstructedValuesAndDefaults()

	/**
	 * Start and end are formatted as Y-m-d.
	 *
	 * @return void
	 */
	public function testStartAndEndDateAreIsoDates(): void {
		$run = new CbsSubmissionRun(
			administrationId: 'adm-1',
			periodStart: new DateTimeImmutable('2026-10-01 13:45:00'),
			periodEnd: new DateTimeImmutable('2026-12-31 23:59:59'),
			organization: []
		);

		self::assertSame(expected: '2026-10-01', actual: $run->startDate());
		self::assertSame(expected: '2026-12-31', actual: $run->endDate());
	}//end testStartAndEndDateAreIsoDates()
}//end class
