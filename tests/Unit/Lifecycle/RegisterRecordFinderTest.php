<?php

/**
 * Unit tests for the lifecycle RegisterRecordFinder.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Lifecycle;

use JsonSerializable;
use OCA\Shillinq\Lifecycle\RecordQuery;
use OCA\Shillinq\Lifecycle\RegisterRecordFinder;
use OCA\Shillinq\Tests\Support\BacksObjectService;
use OCA\Shillinq\Support\RegisterSlug;
use OCA\Shillinq\Util\ObjectRows;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * OpenRegister's findAll() returns ObjectEntity rows (JsonSerializable), while every caller
 * (BudgetBlocker, MandateEnforcer) reads plain arrays and first() is typed `array|null`.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(RegisterRecordFinder::class)]
#[UsesClass(RecordQuery::class)]
#[UsesClass(RegisterSlug::class)]
#[UsesClass(ObjectRows::class)]
class RegisterRecordFinderTest extends TestCase {
	use BacksObjectService;


	/**
	 * Build a finder whose ObjectService answers the given rows.
	 *
	 * @param mixed $rows What findAll() returns.
	 *
	 * @return RegisterRecordFinder The finder.
	 */
	private function finderAnswering(mixed $rows): RegisterRecordFinder {
		$service = new class ($rows) {

			public function __construct(private readonly mixed $rows) {
			}

			public function setRegister(string $register): static {
				return $this;
			}

			public function setSchema(string $schema): static {
				return $this;
			}

			public function findAll(array $config): mixed {
				return $this->rows;
			}
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($service);

		return new RegisterRecordFinder(objectService: $this->objectServiceBackedBy($container), appConfig: $this->createMock(IAppConfig::class));
	}//end finderAnswering()

	/**
	 * Entity rows are returned as plain arrays, so first() hands one to a typed caller.
	 *
	 * @return void
	 */
	public function testEntityRowsComeBackAsArrays(): void {
		$entity = new class implements JsonSerializable {

			public function jsonSerialize(): array {
				return ['id' => 'a-1', 'authorised_amount' => 5000];
			}
		};
		$finder = $this->finderAnswering([$entity]);

		$records = $finder->records(schema: 'CommitmentBudget', query: new RecordQuery(filters: ['x' => 1]));

		$this->assertSame([['id' => 'a-1', 'authorised_amount' => 5000]], $records);
		$this->assertSame(['id' => 'a-1', 'authorised_amount' => 5000], $finder->first(records: $records));
	}//end testEntityRowsComeBackAsArrays()

	/**
	 * Plain array rows pass through and a non-list answer reads as no records.
	 *
	 * @return void
	 */
	public function testArrayRowsPassThroughAndAnythingElseIsEmpty(): void {
		$query = new RecordQuery(filters: []);

		$this->assertSame([['id' => 'b']], $this->finderAnswering([['id' => 'b']])->records(schema: 'S', query: $query));
		$this->assertSame([], $this->finderAnswering(null)->records(schema: 'S', query: $query));
		$this->assertNull($this->finderAnswering([])->first(records: []));
	}//end testArrayRowsPassThroughAndAnythingElseIsEmpty()
}//end class
