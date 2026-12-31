<?php

/**
 * Tests for CashflowHorizonRun::field().
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-06-14-zzp-cashflow-13wk/tasks.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\BackgroundJob;

use OCA\Shillinq\BackgroundJob\CashflowHorizonRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A field is read off the row OpenRegister's ObjectService::findAll() actually answers.
 */
#[CoversClass(\OCA\Shillinq\BackgroundJob\CashflowHorizonRun::class)]
final class CashflowHorizonRunTest extends TestCase {

	/**
	 * An ObjectEntity row: the schema's fields live in getObject(), and a getter for a
	 * schema field does not exist (Entity::__call throws for it).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-zzp-cashflow-13wk/tasks.md
	 */
	public function testAFieldIsReadFromTheObjectEntityPayload(): void {
		$run = new CashflowHorizonRun(objectService: new \stdClass(), register: 'shillinq');
		$row = self::objectEntity(data: ['horizonId' => 'h1', 'administrationId' => 'adm-1', 'closingBalance' => -250.5]);

		self::assertSame(expected: 'h1', actual: $run->field(entity: $row, field: 'horizonId'));
		self::assertSame(expected: 'adm-1', actual: $run->field(entity: $row, field: 'administrationId'));
		self::assertSame(expected: -250.5, actual: $run->field(entity: $row, field: 'closingBalance'));
		self::assertNull(actual: $run->field(entity: $row, field: 'missing'));
	}//end testAFieldIsReadFromTheObjectEntityPayload()

	/**
	 * Arrays and getter-backed objects still read as before.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-zzp-cashflow-13wk/tasks.md
	 */
	public function testArraysAndGettersStillRead(): void {
		$run    = new CashflowHorizonRun(objectService: new \stdClass(), register: 'shillinq');
		$getter = new class {
			/**
			 * @return string The horizon.
			 */
			public function getHorizonId(): string {
				return 'h9';
			}
		};

		self::assertSame(expected: 'h2', actual: $run->field(entity: ['horizonId' => 'h2'], field: 'horizonId'));
		self::assertSame(expected: 'h9', actual: $run->field(entity: $getter, field: 'horizonId'));
		self::assertNull(actual: $run->field(entity: null, field: 'horizonId'));
	}//end testArraysAndGettersStillRead()

	/**
	 * An object shaped like OpenRegister's ObjectEntity.
	 *
	 * @param array<string, mixed> $data The object's data.
	 *
	 * @return object The entity.
	 */
	private static function objectEntity(array $data): object {
		return new class ($data) {
			/**
			 * @param array<string, mixed> $object The data, a protected column as on ObjectEntity.
			 */
			public function __construct(protected array $object) {
			}

			/**
			 * The object's data (declared on ObjectEntity).
			 *
			 * @return array<string, mixed>
			 */
			public function getObject(): array {
				return $this->object;
			}

			/**
			 * Entity::__call: a getter for anything but a column throws.
			 *
			 * @param string            $name      The method.
			 * @param array<int, mixed> $arguments The arguments.
			 *
			 * @return mixed
			 */
			public function __call(string $name, array $arguments): mixed {
				throw new \BadFunctionCallException(lcfirst(substr($name, 3)) . ' is not a valid attribute');
			}
		};
	}//end objectEntity()
}//end class
