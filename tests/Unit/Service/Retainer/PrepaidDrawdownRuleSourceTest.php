<?php

/**
 * Unit tests for loading the prepaid drawdown rules from a register fragment.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Retainer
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

namespace OCA\Shillinq\Tests\Unit\Service\Retainer;

use OCA\Shillinq\Service\Retainer\PrepaidDrawdownRuleSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * REQ-RETN-015: the rules of a source schema come from the shipped fragment.
 */
#[CoversClass(PrepaidDrawdownRuleSource::class)]
#[UsesClass(\OCA\Shillinq\Service\Retainer\PrepaidDrawdownRules::class)]
final class PrepaidDrawdownRuleSourceTest extends TestCase {
	/**
	 * Fragment files this test wrote, removed afterwards.
	 *
	 * @var array<int, string>
	 */
	private array $files = [];

	/**
	 * Remove the fragments the test wrote.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ($this->files as $file) {
			if (is_file($file) === true) {
				unlink($file);
			}
		}

		$this->files = [];
	}//end tearDown()

	/**
	 * Write a fragment file that declares the given sources.
	 *
	 * @param array<string, mixed> $sources The sources by schema.
	 *
	 * @return string The file path.
	 */
	private function fragmentWith(array $sources): string {
		$path = tempnam(sys_get_temp_dir(), 'drawdown');
		file_put_contents(
			filename: $path,
			data: json_encode(['components' => ['schemas' => ['RetainerDrawdown' => [PrepaidDrawdownRuleSource::KEY => $sources]]]])
		);
		$this->files[] = $path;

		return $path;
	}//end fragmentWith()

	/**
	 * A declared source becomes rules with its fields, filter and match list.
	 *
	 * @return void
	 */
	public function testADeclaredSourceBecomesRules(): void {
		$path  = $this->fragmentWith(
			sources: [
				'TimeEntry' => [
					'app'        => 'humaniq',
					'when'       => ['approvalState' => 'approved'],
					'hoursField' => 'worked',
					'dateField'  => 'day',
					'match'      => [['poolField' => 'projectId', 'entryField' => 'projectId']],
				],
			]
		);
		$rules = (new PrepaidDrawdownRuleSource())->forSchema(schema: 'TimeEntry', path: $path);

		$this->assertNotNull(actual: $rules);
		$this->assertSame(expected: 'TimeEntry', actual: $rules->schema);
		$this->assertSame(expected: 'humaniq', actual: $rules->app);
		$this->assertSame(expected: ['approvalState' => 'approved'], actual: $rules->when);
		$this->assertSame(expected: 'worked', actual: $rules->hoursField);
		$this->assertSame(expected: 'day', actual: $rules->dateField);
		$this->assertSame(expected: [['poolField' => 'projectId', 'entryField' => 'projectId']], actual: $rules->match);
	}//end testADeclaredSourceBecomesRules()

	/**
	 * A schema the fragment does not declare, or an unreadable file, gives no rules.
	 *
	 * @return void
	 */
	public function testAnUndeclaredSchemaOrMissingFileGivesNoRules(): void {
		$source = new PrepaidDrawdownRuleSource();
		$path   = $this->fragmentWith(sources: ['TimeEntry' => ['app' => 'humaniq']]);

		$this->assertNull(actual: $source->forSchema(schema: 'Expense', path: $path));
		$this->assertNull(actual: $source->forSchema(schema: 'TimeEntry', path: $path.'.missing'));
	}//end testAnUndeclaredSchemaOrMissingFileGivesNoRules()

	/**
	 * Missing parts fall back to the defaults, values are cast to strings and non-array match entries are dropped.
	 *
	 * @return void
	 */
	public function testDefaultsCastsAndMatchFiltering(): void {
		$rules = (new PrepaidDrawdownRuleSource())->fromArray(
			schema: 'Expense',
			source: ['when' => ['flag' => 1], 'match' => [['poolField' => 'a'], 'junk', ['poolField' => 'b']]]
		);

		$this->assertSame(expected: '', actual: $rules->app);
		$this->assertSame(expected: ['flag' => '1'], actual: $rules->when);
		$this->assertSame(expected: 'hours', actual: $rules->hoursField);
		$this->assertSame(expected: 'date', actual: $rules->dateField);
		$this->assertSame(expected: [['poolField' => 'a'], ['poolField' => 'b']], actual: $rules->match);
	}//end testDefaultsCastsAndMatchFiltering()

	/**
	 * The shipped fragment declares the TimeEntry source that is read by default.
	 *
	 * @return void
	 */
	public function testTheShippedFragmentDeclaresTimeEntry(): void {
		$rules = (new PrepaidDrawdownRuleSource())->forSchema(schema: 'TimeEntry');

		$this->assertNotNull(actual: $rules);
		$this->assertSame(expected: 'humaniq', actual: $rules->app);
		$this->assertSame(expected: ['approvalState' => 'approved'], actual: $rules->when);
	}//end testTheShippedFragmentDeclaresTimeEntry()
}//end class
