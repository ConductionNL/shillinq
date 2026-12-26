<?php

/**
 * Unit tests for RegisterRecordFinder.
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
 * @spec openspec/specs/time-expense-invoice-intake/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use JsonSerializable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\RegisterRecordFinder;
use OCA\Shillinq\Support\RegisterSlug;
use OCA\Shillinq\Util\ObjectRows;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The finder answers payload arrays whether OpenRegister's findAll() hands back
 * arrays or entities, so a rate card read for a time-intake batch is an array
 * on the current OpenRegister too.
 *
 * @spec openspec/specs/time-expense-invoice-intake/spec.md
 */
#[CoversClass(RegisterRecordFinder::class)]
#[UsesClass(RegisterSlug::class)]
#[UsesClass(ObjectRows::class)]
final class RegisterRecordFinderTest extends TestCase {

	/**
	 * A row that is an entity answers its payload.
	 *
	 * @return void
	 */
	public function testEntityRowsAreReadAsPayloadArrays(): void {
		$entity = new class implements JsonSerializable {

			/**
			 * The entity's payload.
			 *
			 * @return array<string,mixed>
			 */
			public function jsonSerialize(): array {
				return ['id' => 'card-1', 'hourlyRate' => 100];
			}//end jsonSerialize()
		};

		$rows = $this->finder(rows: [$entity, ['id' => 'card-2']])->find(schema: 'RateCard', filters: ['administrationId' => 'adm-a']);

		$this->assertSame([['id' => 'card-1', 'hourlyRate' => 100], ['id' => 'card-2']], $rows);
	}//end testEntityRowsAreReadAsPayloadArrays()

	/**
	 * No rows answers an empty list.
	 *
	 * @return void
	 */
	public function testNoRowsIsAnEmptyList(): void {
		$this->assertSame([], $this->finder(rows: [])->find(schema: 'RateCard', filters: []));
	}//end testNoRowsIsAnEmptyList()

	/**
	 * A finder over an object service that answers the given rows.
	 *
	 * @param array<int,mixed> $rows What findAll() answers.
	 *
	 * @return RegisterRecordFinder
	 */
	private function finder(array $rows): RegisterRecordFinder {
		$service = $this->createMock(ObjectServiceInterface::class);
		$service->method('setRegister')->willReturnSelf();
		$service->method('setSchema')->willReturnSelf();
		$service->method('findAll')->willReturn($rows);

		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('shillinq');

		return new RegisterRecordFinder(objectService: $service, appConfig: $config);
	}//end finder()
}//end class
