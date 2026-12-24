<?php

/**
 * Unit tests for ObjectRows::flat().
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Util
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

namespace OCA\Shillinq\Tests\Unit\Util;

use OCA\Shillinq\Util\ObjectRows;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * ObjectRows::flat() reads one record as a flat array.
 */
final class ObjectRowsFlatTest extends TestCase {

	/**
	 * An array is returned as it is.
	 *
	 * @return void
	 */
	public function testArrayPassesThrough(): void {
		self::assertSame(expected: ['a' => 1], actual: ObjectRows::flat(object: ['a' => 1]));
	}//end testArrayPassesThrough()

	/**
	 * A scalar or null reads as no fields.
	 *
	 * @return void
	 */
	public function testNonObjectReadsEmpty(): void {
		self::assertSame(expected: [], actual: ObjectRows::flat(object: null));
		self::assertSame(expected: [], actual: ObjectRows::flat(object: 'text'));
	}//end testNonObjectReadsEmpty()

	/**
	 * A jsonSerialize() payload wins.
	 *
	 * @return void
	 */
	public function testJsonSerializeIsRead(): void {
		$record = new class () implements \JsonSerializable {
			/**
			 * @return array<string,int>
			 */
			public function jsonSerialize(): array {
				return ['id' => 7];
			}//end jsonSerialize()
		};
		self::assertSame(expected: ['id' => 7], actual: ObjectRows::flat(object: $record));
	}//end testJsonSerializeIsRead()

	/**
	 * getObject() is the fallback when jsonSerialize() is absent or not an array.
	 *
	 * @return void
	 */
	public function testGetObjectIsTheFallback(): void {
		$record = new class () {
			/**
			 * @return array<string,int>
			 */
			public function getObject(): array {
				return ['id' => 9];
			}//end getObject()
		};
		self::assertSame(expected: ['id' => 9], actual: ObjectRows::flat(object: $record));
	}//end testGetObjectIsTheFallback()

	/**
	 * A plain object falls back to its property cast.
	 *
	 * @return void
	 */
	public function testPlainObjectIsCast(): void {
		$record     = new stdClass();
		$record->id = 3;
		self::assertSame(expected: ['id' => 3], actual: ObjectRows::flat(object: $record));
	}//end testPlainObjectIsCast()

	/**
	 * serialised() keeps arrays and array payloads, and reads anything else as null.
	 *
	 * @return void
	 */
	public function testSerialisedReadsArraysOrNull(): void {
		$record = new class () implements \JsonSerializable {
			/**
			 * @return array<string,int>
			 */
			public function jsonSerialize(): array {
				return ['id' => 1];
			}//end jsonSerialize()
		};
		self::assertSame(expected: ['id' => 1], actual: ObjectRows::serialised(record: $record));
		self::assertSame(expected: ['a' => 2], actual: ObjectRows::serialised(record: ['a' => 2]));
		self::assertNull(actual: ObjectRows::serialised(record: 'text'));
		self::assertNull(actual: ObjectRows::serialised(record: new stdClass()));
	}//end testSerialisedReadsArraysOrNull()
}//end class
