<?php

/**
 * PreSaveWrite Unit Tests
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://shillinq.nl
 *
 * @spec openspec/changes/archive/2026-11-24-tax-vat-rates-and-deductibility/tasks.md#task-1.3
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Shillinq\Listener\PreSaveWrite;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Reads the write a pre-save event carries.
 */
#[CoversClass(\OCA\Shillinq\Listener\PreSaveWrite::class)]
final class PreSaveWriteTest extends TestCase {

	/**
	 * An entity holding the payload.
	 *
	 * @param array<string, mixed> $data The payload.
	 *
	 * @return ObjectEntity
	 */
	private static function entity(array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setObject($data);
		return $entity;
	}//end entity()

	/**
	 * A create is a create with no stored version; an update is not, and
	 * names the version it replaces; any other event has neither.
	 *
	 * @return void
	 */
	public function testCreateAndStoredVersion(): void {
		$write = new PreSaveWrite();
		$old = self::entity(['rate' => 21]);
		$new = self::entity(['rate' => 22]);

		$create = new ObjectCreatingEvent($new);
		self::assertTrue($write->isCreate($create));
		self::assertNull($write->storedEntity($create));

		$update = new ObjectUpdatingEvent($new, $old);
		self::assertFalse($write->isCreate($update));
		self::assertSame($old, $write->storedEntity($update));
		self::assertSame($new, $write->incomingEntity($update));

		$other = new Event();
		self::assertFalse($write->isCreate($other));
		self::assertNull($write->storedEntity($other));
	}//end testCreateAndStoredVersion()

	/**
	 * The payload is the entity's object; an entity without one, or with a
	 * non-array one, has an empty payload.
	 *
	 * @return void
	 */
	public function testPayload(): void {
		$write = new PreSaveWrite();

		self::assertSame(['rate' => 21], $write->payload(self::entity(['rate' => 21])));
		self::assertSame([], $write->payload(new \stdClass()));
		self::assertSame(
			[],
			$write->payload(
				new class {
					/**
					 * Not an array.
					 *
					 * @return string
					 */
					public function getObject(): string {
						return 'scalar';
					}
				}
			)
		);
	}//end testPayload()
}//end class
