<?php

/**
 * Hours record source test
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://shillinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/hours-to-humaniq/tasks.md#4-repoint-each-consumer-statutory-ones-last
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Guard\UrencriteriumGuard;
use OCA\Shillinq\Service\HoursQuery;
use OCA\Shillinq\Service\HoursRecordSource;
use OCA\Shillinq\Service\HoursSourceSetting;
use OCA\Shillinq\Service\HumaniqGuardRecords;
use OCA\Shillinq\Service\HumaniqHoursReader;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

#[CoversClass(HoursRecordSource::class)]
#[UsesClass(HoursSourceSetting::class)]
#[UsesClass(HoursQuery::class)]
#[UsesClass(HumaniqGuardRecords::class)]
#[UsesClass(UrencriteriumGuard::class)]
class HoursRecordSourceTest extends TestCase {

	/**
	 * Build a source whose administration `adm-1` reads the given source and humaniq answers the given entries.
	 *
	 * @param string                    $source  `humaniq` or `UrenRegistratie`.
	 * @param array<string, mixed>|null $entries What humaniq answers; null for no answer.
	 *
	 * @return HoursRecordSource
	 */
	private function sourceReading(string $source, ?array $entries): HoursRecordSource {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn($source);
		$reader = $this->createMock(HumaniqHoursReader::class);
		$reader->method('entriesInPeriod')->willReturn($entries);

		return new HoursRecordSource(setting: new HoursSourceSetting(appConfig: $config), reader: $reader);
	}

	/**
	 * Hours of one person on one day, as HumaniqHoursReader normalises them.
	 *
	 * @param float  $hours The hours.
	 * @param string $state The approval state.
	 *
	 * @return array<string, mixed>
	 */
	private function entry(float $hours, string $state): array {
		return ['userId' => 'daan', 'personId' => 'emp-1', 'date' => '2026-02-03', 'hours' => $hours, 'approvalState' => $state];
	}

	/**
	 * One approved and one rejected entry.
	 *
	 * @return array<string, mixed>
	 */
	private function twoEntries(): array {
		return ['a' => $this->entry(hours: 6.0, state: 'approved'), 'b' => $this->entry(hours: 2.0, state: 'rejected')];
	}

	/**
	 * An administration on the default keeps the records it was handed.
	 *
	 * @return void
	 */
	public function testTheDefaultKeepsTheRecordsHanded(): void {
		$registered = [['personId' => 'daan', 'workDate' => '2026-02-03', 'hours' => 8.0]];
		$source     = $this->sourceReading(source: 'UrenRegistratie', entries: []);

		$query = new HoursQuery(administrationId: 'adm-1', personId: 'daan', year: 2026);

		self::assertSame(expected: $registered, actual: $source->recordsFor(query: $query, registered: $registered));
	}

	/**
	 * An administration on humaniq counts humaniq's hours, rejected ones excluded.
	 *
	 * @return void
	 */
	public function testHumaniqRecordsReplaceTheHandedOnes(): void {
		$source     = $this->sourceReading(source: 'humaniq', entries: $this->twoEntries());
		$registered = [['personId' => 'daan', 'workDate' => '2026-02-03', 'hours' => 99.0]];
		$records    = $source->recordsFor(query: new HoursQuery(administrationId: 'adm-1', personId: 'daan', year: 2026), registered: $registered);

		self::assertCount(expectedCount: 2, haystack: $records);
		self::assertSame(expected: 'daan', actual: $records[0]['personId']);
		self::assertSame(expected: '', actual: $records[0]['category']);
		self::assertSame(expected: 'excluded', actual: $records[1]['category']);
	}

	/**
	 * Without humaniq the choice fails; it never counts zero or the other source.
	 *
	 * @return void
	 */
	public function testAnAbsentHumaniqRefusesTheCount(): void {
		$source = $this->sourceReading(source: 'humaniq', entries: null);

		$this->expectException(exception: RuntimeException::class);
		$source->recordsFor(query: new HoursQuery(administrationId: 'adm-1', personId: 'daan', year: 2026), registered: []);
	}

	/**
	 * The guard counts humaniq's hours for a switched administration and only a named administration switches.
	 *
	 * @return void
	 */
	public function testTheGuardCountsTheChosenSource(): void {
		$guard = new UrencriteriumGuard(
			logger: new NullLogger(),
			source: $this->sourceReading(source: 'humaniq', entries: $this->twoEntries())
		);
		$registered = [['personId' => 'daan', 'workDate' => '2026-02-03', 'hours' => 99.0]];

		$switched = new HoursQuery(administrationId: 'adm-1', personId: 'daan', year: 2026);
		$unnamed  = new HoursQuery(administrationId: '', personId: 'daan', year: 2026);

		self::assertSame(expected: 6.0, actual: $guard->currentYtdHoursFor(query: $switched, hourRecords: $registered));
		self::assertSame(expected: 99.0, actual: $guard->currentYtdHoursFor(query: $unnamed, hourRecords: $registered));
	}
}
