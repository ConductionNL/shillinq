<?php

/**
 * Unit tests for SavedObjectId.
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

use JsonSerializable;
use OCA\Shillinq\Util\SavedObjectId;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The id of a saved object, in the order the timeline retry queue reads it.
 */
#[CoversClass(SavedObjectId::class)]
final class SavedObjectIdTest extends TestCase {

	/**
	 * An array answers its id; an empty id and a non-object answer null.
	 *
	 * @return void
	 */
	public function testAnArrayAnswersItsId(): void {
		self::assertSame('a-1', SavedObjectId::read(result: ['id' => 'a-1']));
		self::assertNull(SavedObjectId::read(result: ['id' => '']));
		self::assertNull(SavedObjectId::read(result: []));
		self::assertNull(SavedObjectId::read(result: 42));
		self::assertNull(SavedObjectId::read(result: null));
	}//end testAnArrayAnswersItsId()

	/**
	 * getUuid() wins over the payload and getId().
	 *
	 * @return void
	 */
	public function testTheUuidComesFirst(): void {
		$entity = new class implements JsonSerializable {
			public function getUuid(): string {
				return 'uuid-1';
			}

			public function getId(): int {
				return 7;
			}

			public function jsonSerialize(): array {
				return ['id' => 'payload-1'];
			}
		};
		self::assertSame('uuid-1', SavedObjectId::read(result: $entity));
	}//end testTheUuidComesFirst()

	/**
	 * An empty uuid falls through to the payload id, then to its @self id.
	 *
	 * @return void
	 */
	public function testThePayloadIsReadWhenTheUuidIsEmpty(): void {
		$entity = new class implements JsonSerializable {
			public function getUuid(): ?string {
				return null;
			}

			public function jsonSerialize(): array {
				return ['id' => 'payload-1'];
			}
		};
		self::assertSame('payload-1', SavedObjectId::read(result: $entity));

		$nested = new class implements JsonSerializable {
			public function jsonSerialize(): array {
				return ['@self' => ['id' => 'self-1']];
			}
		};
		self::assertSame('self-1', SavedObjectId::read(result: $nested));
	}//end testThePayloadIsReadWhenTheUuidIsEmpty()

	/**
	 * getId() is the last resort; an object with nothing answers null.
	 *
	 * @return void
	 */
	public function testGetIdIsTheLastResort(): void {
		$entity = new class implements JsonSerializable {
			public function getId(): int {
				return 7;
			}

			public function jsonSerialize(): string {
				return 'not an array';
			}
		};
		self::assertSame('7', SavedObjectId::read(result: $entity));
		self::assertNull(SavedObjectId::read(result: new \stdClass()));
	}//end testGetIdIsTheLastResort()
}//end class
