<?php

/**
 * Unit test for DepreciationScheduleService::postMissed() over a vanished line.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Asset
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

namespace OCA\Shillinq\Tests\Unit\Asset;

use OCA\Shillinq\Service\Asset\AssetRecords;
use OCA\Shillinq\Service\Asset\DepreciationPlanner;
use OCA\Shillinq\Service\Asset\DepreciationScheduleService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A missed line that can no longer be read back when it is about to be
 * posted is skipped: no journal is posted and no line is patched, but it is
 * still reported as missed.
 */
#[CoversClass(\OCA\Shillinq\Service\Asset\DepreciationScheduleService::class)]
#[UsesClass(\OCA\Shillinq\Support\Cents::class)]
final class DepreciationScheduleMissedLineTailTest extends TestCase {

	/**
	 * A vanished missed line is reported but not posted.
	 *
	 * @return void
	 */
	public function testAMissedLineThatVanishedIsReportedButNotPosted(): void {
		$line = [
			'id' => 'l-1',
			'assetRef' => 'fa-1',
			'status' => 'planned',
			'periodStartDate' => '2026-01-01',
			'periodEndDate' => '2026-01-31',
			'depreciationAmount' => 125.5,
		];

		$records = $this->createMock(AssetRecords::class);
		$records->method('records')->with(DepreciationScheduleService::SCHEDULE, ['assetRef' => 'fa-1'])->willReturn([$line]);
		$records->expects($this->once())->method('find')->with(DepreciationScheduleService::SCHEDULE, 'l-1')->willReturn(null);
		$records->expects($this->never())->method('postJournal');
		$records->expects($this->never())->method('patch');

		$missed = (new DepreciationScheduleService($records, new DepreciationPlanner()))->postMissed(
			['id' => 'fa-1', 'status' => 'active', 'administrationId' => 'adm-1'],
			'2026-03'
		);

		$this->assertSame([['period' => '2026-01', 'amount' => 125.5, 'lineId' => 'l-1']], $missed);
	}//end testAMissedLineThatVanishedIsReportedButNotPosted()
}//end class
