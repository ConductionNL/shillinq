<?php

/**
 * Task Field Rollup Test
 *
 * Unit tests for the taakveld roll-up read from the catalogue seed.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Reporting\CostSource
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://shillinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Reporting\CostSource;

use OCA\Shillinq\Reporting\CostSource\TaskFieldRollup;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A taakveld is reported under its parent when the catalogue says it rolls up.
 *
 * @spec openspec/changes/archive/2026-11-24-iv3-report-takes-case-costs-by-case-type/specs/bookkeeping-iv3-reporting/spec.md#requirement-the-iv3-report-shows-case-costs-per-taakveld-from-the-case-type-classification-req-iv3-010
 */
#[CoversClass(TaskFieldRollup::class)]
class TaskFieldRollupTest extends TestCase {

	/**
	 * The seed files made by the tests, removed afterwards.
	 *
	 * @var list<string>
	 */
	private array $files = [];

	/**
	 * Remove the seed files.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ($this->files as $file) {
			@unlink($file);
		}

		$this->files = [];
	}//end tearDown()

	/**
	 * A seed file holding the given contents.
	 *
	 * @param string $contents The file contents.
	 *
	 * @return string The path.
	 */
	private function seed(string $contents): string {
		$path = tempnam(sys_get_temp_dir(), 'rollup');
		file_put_contents($path, $contents);
		$this->files[] = $path;

		return $path;
	}//end seed()

	/**
	 * Only entries with both a code and a parent roll up, and codes are trimmed.
	 *
	 * @return void
	 */
	public function testOnlyCompleteEntriesRollUp(): void {
		$path = $this->seed(contents: json_encode(['taskFields' => [
			['code' => '0.1', 'aggregatesUnder' => '0'],
			['code' => ' 2.3 ', 'aggregatesUnder' => ' 2 '],
			['code' => '3.1'],
			['code' => '4.1', 'aggregatesUnder' => ''],
			['aggregatesUnder' => '5'],
		]]));

		self::assertSame(expected: ['0.1' => '0', '2.3' => '2'], actual: (new TaskFieldRollup(file: $path))->parents());
	}//end testOnlyCompleteEntriesRollUp()

	/**
	 * A code that rolls up is reported under its parent, any other under itself.
	 *
	 * @return void
	 */
	public function testReportedUnderTheParentOrItself(): void {
		$rollup = new TaskFieldRollup(file: $this->seed(contents: json_encode(['taskFields' => [['code' => '0.1', 'aggregatesUnder' => '0']]])));

		self::assertSame(expected: '0', actual: $rollup->reportedUnder(code: '0.1'));
		self::assertSame(expected: '0', actual: $rollup->reportedUnder(code: ' 0.1 '));
		self::assertSame(expected: '7.2', actual: $rollup->reportedUnder(code: '7.2'));
	}//end testReportedUnderTheParentOrItself()

	/**
	 * A missing or unreadable-as-JSON seed rolls nothing up.
	 *
	 * @return void
	 */
	public function testMissingOrBrokenSeedRollsNothingUp(): void {
		self::assertSame(expected: [], actual: (new TaskFieldRollup(file: '/nonexistent/seed.json'))->parents());
		self::assertSame(expected: [], actual: (new TaskFieldRollup(file: $this->seed(contents: 'not json')))->parents());
		self::assertSame(expected: [], actual: (new TaskFieldRollup(file: $this->seed(contents: '{"taskFields": "x"}')))->parents());
		self::assertSame(expected: '1.1', actual: (new TaskFieldRollup(file: '/nonexistent/seed.json'))->reportedUnder(code: '1.1'));
	}//end testMissingOrBrokenSeedRollsNothingUp()

	/**
	 * The seed is read once, so a later change to the file is not seen.
	 *
	 * @return void
	 */
	public function testSeedIsReadOnce(): void {
		$path   = $this->seed(contents: json_encode(['taskFields' => [['code' => '0.1', 'aggregatesUnder' => '0']]]));
		$rollup = new TaskFieldRollup(file: $path);
		self::assertSame(expected: ['0.1' => '0'], actual: $rollup->parents());

		file_put_contents($path, json_encode(['taskFields' => []]));
		self::assertSame(expected: ['0.1' => '0'], actual: $rollup->parents());
	}//end testSeedIsReadOnce()

	/**
	 * The shipped municipal seed is read when no file is given, and its parents are not codes of their own to roll up.
	 *
	 * @return void
	 */
	public function testShippedSeedIsReadByDefault(): void {
		$parents = (new TaskFieldRollup())->parents();

		self::assertNotSame(expected: [], actual: $parents);
		foreach ($parents as $code => $parent) {
			self::assertNotSame(expected: $code, actual: $parent);
		}
	}//end testShippedSeedIsReadByDefault()
}//end class
