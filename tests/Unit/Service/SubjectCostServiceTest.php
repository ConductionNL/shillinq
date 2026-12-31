<?php

/**
 * SubjectCostService Unit Tests
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Service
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

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\HrmqCostRateAdapter;
use OCA\Shillinq\Service\SubjectCostAggregator;
use OCA\Shillinq\Service\SubjectCostService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * The composition step that was missing: hours in, cost out.
 *
 * The aggregation policy itself is covered by SubjectCostAggregatorTest and
 * the wage half by HrmqCostRateAdapterTest. What is asserted here is the part
 * neither of those could reach: that an hour set is read for a subject at all,
 * and that the caller's administration scope is applied to it.
 *
 * The aggregator below is REAL, not a double: the composition is only worth
 * asserting against the policy it actually delegates to. That is why the class
 * is declared on the annotation beneath this text, because the configs set
 * beStrictAboutCoverageMetadata, which makes an undeclared execution a RISKY
 * test, and failOnRisky turns that into a failed job. It bites only when
 * coverage is enabled, so a run passing --no-coverage cannot show it.
 *
 * Do not name an annotation in this prose. PHPUnit scans the whole docblock,
 * so the bare word in a sentence parses as an annotation carrying no value and
 * warns once per test method in the class.
 *
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(\OCA\Shillinq\Service\SubjectCostService::class)]
#[UsesClass(\OCA\Shillinq\Service\SubjectCostAggregator::class)]
class SubjectCostServiceTest extends TestCase {
	/**
	 * The filters the last findAll() received, for asserting the read is
	 * narrowed to the subject rather than scanning the whole ledger.
	 *
	 * @var array<string, mixed>
	 */
	private array $lastFilters = [];

	/**
	 * Build a service over a stub ObjectService returning the given rows.
	 *
	 * @param array<int, mixed> $rows Rows findAll() answers with.
	 * @param array<string, int> $rates personId => cents per hour.
	 * @param bool $readThrows Whether the read blows up.
	 *
	 * @return SubjectCostService The service.
	 */
	private function service(mixed $rows, array $rates = [], bool $readThrows = false): SubjectCostService {
		$test = $this;
		$objectService = new class($rows, $readThrows, $test) {
			/**
			 * @param array<int, mixed> $rows Rows to answer with.
			 * @param bool $readThrows Whether to blow up.
			 * @param SubjectCostServiceTest $test The test, for filter capture.
			 */
			public function __construct(
				private mixed $rows,
				private bool $readThrows,
				private SubjectCostServiceTest $test,
			) {
			}

			/**
			 * @param string $register The register slug.
			 *
			 * @return self Fluent.
			 */
			public function setRegister(string $register): self {
				return $this;
			}

			/**
			 * @param string $schema The schema slug.
			 *
			 * @return self Fluent.
			 */
			public function setSchema(string $schema): self {
				return $this;
			}

			/**
			 * @param array<string, mixed> $query The query.
			 *
			 * @return mixed The rows.
			 */
			public function findAll(array $query): mixed {
				if ($this->readThrows === true) {
					throw new RuntimeException('register unreachable');
				}

				$this->test->captureFilters(($query['filters'] ?? []));
				return $this->rows;
			}
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objectService);

		$adapter = $this->createMock(HrmqCostRateAdapter::class);
		$adapter->method('ratesFor')->willReturn($rates);
		$adapter->method('registerSlug')->willReturn('humaniq');

		return new SubjectCostService(
			$container,
			$adapter,
			new SubjectCostAggregator(new NullLogger()),
			new NullLogger()
		);
	}

	/**
	 * Record the filters the stub was queried with.
	 *
	 * @param array<string, mixed> $filters The filters.
	 *
	 * @return void
	 */
	public function captureFilters(array $filters): void {
		$this->lastFilters = $filters;
	}

	/**
	 * Hours in scope are summed and priced.
	 *
	 * @return void
	 */
	public function testInScopeHoursAreSummedAndPriced(): void {
		$service = $this->service(
			[
				['employeeId' => 'p1', 'hours' => 2.0, 'administrationId' => 'adm-1'],
				['employeeId' => 'p1', 'hours' => 1.5, 'administrationId' => 'adm-1'],
			],
			['p1' => 5000]
		);

		$result = $service->costFor('dossiq', 'case-1', ['adm-1']);

		self::assertSame(3.5, $result['hours']);
		self::assertTrue($result['complete']);
		self::assertSame(17500, $result['costCents']);
		self::assertSame('dossiq', $result['subjectApp']);
		self::assertSame('case-1', $result['subjectId']);
	}

	/**
	 * Humaniq absent: the hours are named unavailable, never reported as 0 (REQ-H2H-002).
	 *
	 * @return void
	 */
	public function testAbsentHumaniqIsNamedNotZero(): void {
		$result = $this->service([], ['p1' => 5000], readThrows: true)->costFor('dossiq', 'case-1', ['adm-1']);

		self::assertSame('Humaniq', $result['missingApp']);
		self::assertNull($result['hours']);
		self::assertNull($result['costCents']);
		self::assertFalse($result['complete']);
		self::assertSame('case-1', $result['subjectId']);
	}

	/**
	 * Humaniq present with no hours on the case: 0 hours, nothing named missing.
	 *
	 * @return void
	 */
	public function testPresentHumaniqWithoutHoursIsZero(): void {
		$result = $this->service([], ['p1' => 5000])->costFor('dossiq', 'case-1', ['adm-1']);

		self::assertNull($result['missingApp']);
		self::assertSame(0.0, $result['hours']);
	}

	/**
	 * Hours handed in are costed without a read, dropping another app's rows
	 * and rows outside the caller's administrations.
	 *
	 * @return void
	 */
	public function testHandedInHoursAreCostedWithoutARead(): void {
		$service = $this->service([], ['p1' => 5000], readThrows: true);

		$result = $service->costForHours(
			['app' => 'dossiq', 'id' => 'case-1'],
			[
				['employeeId' => 'p1', 'hours' => 2.0, 'administrationId' => 'adm-1', 'domainObjectType' => 'dossiq:case'],
				['employeeId' => 'p1', 'hours' => 9.0, 'administrationId' => 'adm-1', 'domainObjectType' => 'pipelinq:lead'],
				['employeeId' => 'p1', 'hours' => 4.0, 'administrationId' => 'adm-2', 'domainObjectType' => 'dossiq:case'],
				['employeeId' => 'p1', 'hours' => 1.0, 'domainObjectType' => 'dossiq:case'],
				'junk',
			],
			['adm-1']
		);

		self::assertSame(2.0, $result['hours']);
		self::assertSame(10000, $result['costCents']);
		self::assertTrue($result['complete']);
		self::assertSame(1, $result['unscopedRowsExcluded']);
		self::assertSame('case-1', $result['subjectId']);
		self::assertSame([], $this->lastFilters);
	}

	/**
	 * The read is narrowed to the subject, not scanned and matched in PHP.
	 *
	 * @return void
	 */
	public function testTheReadIsFilteredToTheSubject(): void {
		$this->service([])->costFor('dossiq', 'case-1', ['adm-1']);

		self::assertSame(
			['domainObjectRef' => 'case-1'],
			$this->lastFilters,
			'the hour read must be narrowed by subject, or it grows with the ledger'
		);
	}

	/**
	 * A row in another administration is not the caller's to see.
	 *
	 * @return void
	 */
	public function testRowsOutsideTheScopeAreExcluded(): void {
		$service = $this->service(
			[
				['employeeId' => 'p1', 'hours' => 2.0, 'administrationId' => 'adm-1'],
				['employeeId' => 'p2', 'hours' => 8.0, 'administrationId' => 'adm-2'],
			],
			['p1' => 1000, 'p2' => 1000]
		);

		$result = $service->costFor('dossiq', 'case-1', ['adm-1']);

		self::assertSame(2.0, $result['hours'], 'the other tenant\'s eight hours must not appear');
		self::assertSame(2000, $result['costCents']);
	}

	/**
	 * A row with no administration is excluded, and the caller is told.
	 *
	 * @return void
	 */
	public function testUnattributableRowsAreExcludedAndCounted(): void {
		$service = $this->service(
			[
				['employeeId' => 'p1', 'hours' => 2.0, 'administrationId' => 'adm-1'],
				['employeeId' => 'p1', 'hours' => 4.0],
				['employeeId' => 'p1', 'hours' => 1.0, 'administrationId' => ''],
			],
			['p1' => 1000]
		);

		$result = $service->costFor('dossiq', 'case-1', ['adm-1']);

		self::assertSame(2.0, $result['hours']);
		self::assertSame(2, $result['unscopedRowsExcluded']);
	}

	/**
	 * An unpriced person withholds the total, as the aggregator requires,
	 * and the composition must not paper over it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/subject-cost-aggregation/spec.md#scenario-one-unpriced-person-withholds-the-whole-total
	 */
	public function testAnUnpricedPersonWithholdsTheTotal(): void {
		$service = $this->service(
			[
				['employeeId' => 'p1', 'hours' => 2.0, 'administrationId' => 'adm-1'],
				['employeeId' => 'p2', 'hours' => 3.0, 'administrationId' => 'adm-1'],
			],
			['p1' => 1000]
		);

		$result = $service->costFor('dossiq', 'case-1', ['adm-1']);

		self::assertFalse($result['complete']);
		self::assertNull($result['costCents']);
		self::assertContains('p2', $result['unpricedPersonIds']);
		self::assertSame(5.0, $result['hours'], 'hours are effort and are reported regardless');
	}

	/**
	 * An ObjectEntity-shaped row is normalised rather than fatally indexed.
	 *
	 * @return void
	 */
	public function testObjectRowsAreNormalised(): void {
		$row = new class {
			/**
			 * @return array<string, mixed> The serialised row.
			 */
			public function jsonSerialize(): array {
				return ['employeeId' => 'p1', 'hours' => 2.0, 'administrationId' => 'adm-1'];
			}
		};

		$result = $this->service([$row], ['p1' => 1000])->costFor('dossiq', 'case-1', ['adm-1']);

		self::assertSame(2.0, $result['hours']);
	}

	/**
	 * An entity row exposing only getObject() is normalised too; a row that
	 * serialises to a non-array falls through to getObject().
	 *
	 * @return void
	 */
	public function testGetObjectRowsAreNormalised(): void {
		$entity = new class {
			/**
			 * @return array<string, mixed> The object.
			 */
			public function getObject(): array {
				return ['employeeId' => 'p1', 'hours' => 3.0, 'administrationId' => 'adm-1'];
			}
		};
		$both = new class {
			/**
			 * @return string Not an array.
			 */
			public function jsonSerialize(): string {
				return 'x';
			}

			/**
			 * @return array<string, mixed> The object.
			 */
			public function getObject(): array {
				return ['employeeId' => 'p1', 'hours' => 1.5, 'administrationId' => 'adm-1'];
			}
		};

		$result = $this->service([$entity, $both], ['p1' => 1000])->costFor('dossiq', 'case-1', ['adm-1']);

		self::assertSame(4.5, $result['hours']);
	}

	/**
	 * A register answering something other than a list is treated as unavailable.
	 *
	 * @return void
	 */
	public function testANonArrayReadYieldsAnUnavailableAggregate(): void {
		$result = $this->service('not rows', ['p1' => 1000])->costFor('dossiq', 'case-1', ['adm-1']);

		self::assertNull($result['hours']);
	}

	/**
	 * An unreadable register yields an unavailable aggregate, not an exception
	 * and not zero hours (REQ-H2H-002).
	 *
	 * @return void
	 */
	public function testAnUnreadableRegisterYieldsAnUnavailableAggregate(): void {
		$result = $this->service([], [], true)->costFor('dossiq', 'case-1', ['adm-1']);

		self::assertNull($result['hours']);
		self::assertSame(0, $result['unscopedRowsExcluded']);
	}

	/**
	 * A null scope is unrestricted, for the Nextcloud-admin read.
	 *
	 * Unrestricted still excludes a row with no administration: unattributable
	 * is not the same as everyone's.
	 *
	 * @return void
	 */
	public function testANullScopeReadsEveryAdministration(): void {
		$service = $this->service(
			[
				['employeeId' => 'p1', 'hours' => 2.0, 'administrationId' => 'adm-1'],
				['employeeId' => 'p1', 'hours' => 8.0, 'administrationId' => 'adm-2'],
				['employeeId' => 'p1', 'hours' => 1.0],
			],
			['p1' => 1000]
		);

		$result = $service->costFor('dossiq', 'case-1', null);

		self::assertSame(10.0, $result['hours']);
		self::assertSame(1, $result['unscopedRowsExcluded']);
	}

	/**
	 * An hour row booked against a DIFFERENT app's object is not this
	 * subject's, even when the uuid matches.
	 *
	 * @return void
	 */
	public function testRowsBelongingToAnotherAppAreExcluded(): void {
		$service = $this->service(
			[
				['employeeId' => 'p1', 'hours' => 2.0, 'administrationId' => 'adm-1', 'domainObjectType' => 'dossiq:case'],
				['employeeId' => 'p1', 'hours' => 8.0, 'administrationId' => 'adm-1', 'domainObjectType' => 'planninq:project'],
			],
			['p1' => 1000]
		);

		$result = $service->costFor('dossiq', 'case-1', ['adm-1']);

		self::assertSame(2.0, $result['hours'], 'planninq\'s eight hours are not this case\'s');
	}

	/**
	 * A row with no domainObjectType is kept: the uuid matched, and the
	 * writer may legitimately have left the type unset.
	 *
	 * @return void
	 */
	public function testRowsWithNoDomainObjectTypeAreKept(): void {
		$service = $this->service(
			[['employeeId' => 'p1', 'hours' => 2.0, 'administrationId' => 'adm-1']],
			['p1' => 1000]
		);

		self::assertSame(2.0, $service->costFor('dossiq', 'case-1', ['adm-1'])['hours']);
	}
}//end class
