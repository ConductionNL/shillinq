<?php

/**
 * Unit tests for StoredMoney.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/security-endpoint-guards/spec.md#req-001
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\StoredMoney;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A stored money value is read as integer cents: an integer already is, euros are converted.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(StoredMoney::class)]
#[UsesClass(\OCA\Shillinq\Support\Cents::class)]
final class StoredMoneyTest extends TestCase {

	/**
	 * Stored values and the cents they stand for.
	 *
	 * @return array<string, array{mixed, int}>
	 */
	public static function values(): array {
		return [
			'an integer is already cents'          => [1250, 1250],
			'zero'                                 => [0, 0],
			'a negative integer stays as it is'    => [-300, -300],
			'euros as a float'                     => [12.5, 1250],
			'euros with a float rounding error'    => [0.29, 29],
			'euros as a numeric string'            => ['19.99', 1999],
			'a half cent rounds away from zero'    => [0.005, 1],
			'a negative half cent rounds away'     => [-0.005, -1],
			'null counts as nothing'               => [null, 0],
			'a word counts as nothing'             => ['ten', 0],
		];
	}//end values()

	/**
	 * The value is converted to whole cents.
	 *
	 * @param mixed $value    The stored value.
	 * @param int   $expected The cents.
	 *
	 * @return void
	 */
	#[DataProvider('values')]
	public function testCents(mixed $value, int $expected): void {
		$this->assertSame($expected, (new StoredMoney())->cents($value));
	}//end testCents()
}//end class
