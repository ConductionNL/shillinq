<?php

/**
 * Unit tests for ImportBatchGuard.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-15-administration-import-migration/tasks.md#task-3
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Lifecycle;

use OCA\Shillinq\Lifecycle\ImportBatchGuard;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins every fail-closed precondition of the ImportBatch guards.
 */
#[CoversClass(\OCA\Shillinq\Lifecycle\ImportBatchGuard::class)]
final class ImportBatchGuardTest extends TestCase {

	/**
	 * Batches with whether they may be parsed.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: bool}>
	 */
	public static function batches(): array {
		$ok = [
			'sourceFiles' => ['a.csv'],
			'administrationId' => 'adm-1',
			'migrationDate' => '2026-01-01',
			'scope' => ['openItems' => true],
		];

		return [
			'complete' => [$ok, true],
			'no source files' => [array_merge($ok, ['sourceFiles' => []]), false],
			'source files not a list' => [array_merge($ok, ['sourceFiles' => 'a.csv']), false],
			'no administration' => [array_merge($ok, ['administrationId' => '']), false],
			'no migration date' => [array_merge($ok, ['migrationDate' => null]), false],
			'scope not an array' => [array_merge($ok, ['scope' => 'all']), false],
			'no scope flag true' => [array_merge($ok, ['scope' => ['openItems' => 'yes', 'relations' => false]]), false],
		];

	}//end batches()

	/**
	 * Each missing precondition denies parsing.
	 *
	 * @param array<string, mixed> $batch    The batch.
	 * @param bool                 $expected Whether it may be parsed.
	 *
	 * @return void
	 */
	#[DataProvider('batches')]
	public function testCanParse(array $batch, bool $expected): void {
		self::assertSame($expected, (new ImportBatchGuard())->canParse(batch: $batch));

	}//end testCanParse()

	/**
	 * Only a posted batch in an open period may be reversed.
	 *
	 * @return void
	 */
	public function testCanReverse(): void {
		$guard = new ImportBatchGuard();

		self::assertTrue($guard->canReverse(batch: ['status' => 'posted'], periodOpen: true));
		self::assertFalse($guard->canReverse(batch: ['status' => 'posted'], periodOpen: false));
		self::assertFalse($guard->canReverse(batch: ['status' => 'parsed'], periodOpen: true));
		self::assertFalse($guard->canReverse(batch: [], periodOpen: true));

	}//end testCanReverse()
}//end class
