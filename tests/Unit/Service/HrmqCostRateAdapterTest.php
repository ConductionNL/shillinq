<?php

/**
 * HrmqCostRateAdapter Unit Tests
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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use ReflectionClass;
use RuntimeException;

// shillinq's CI does not install hrmq, so the class the adapter probes for
// with class_exists() is genuinely absent here. Two of the tests below need it
// PRESENT to exercise the resolved path at all — without this they skip, and a
// test that always skips is a test that never protects anything.
//
// Aliasing a stub into hrmq's namespace makes class_exists() answer true while
// keeping the real dependency absent, which is exactly the shape the adapter
// has to cope with. Guarded so that an environment where hrmq IS installed
// uses the real class instead of colliding with it.
if (class_exists('OCA\\Hrmq\\Service\\EmployeeCostRateService') === false) {
	class_alias(HrmqCostRateServiceStub::class, 'OCA\\Hrmq\\Service\\EmployeeCostRateService');
}

/**
 * Stand-in for hrmq's cost-rate service. Never used directly — the container
 * stub returns the per-test double; this exists only so class_exists() passes.
 */
class HrmqCostRateServiceStub {
	/**
	 * @return array<string, mixed> An empty resolution.
	 */
	public function resolve(...$args): array {
		return [];
	}
}

/**
 * The adapter must degrade to "no rates", never to "zero".
 *
 * The distinction is the whole safety property. An absent key makes
 * SubjectCostAggregator withhold the total; a zero would be multiplied
 * happily, producing a cost that silently excludes that person.
 *
 * The hrmq-absent case is also the one this fleet has been bitten by: naming a
 * missing app's type anywhere the container resolves eagerly is fatal, so the
 * structural test below pins that no hrmq type appears in the constructor.
 */
#[CoversClass(\OCA\Shillinq\Service\HrmqCostRateAdapter::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectIdentifier::class)]
class HrmqCostRateAdapterTest extends TestCase {

	/**
	 * Build an adapter over a stub container.
	 *
	 * @param mixed $costRateService The hrmq service double, or null to omit it.
	 * @param array<string, mixed> $objects Object id => row returned by find().
	 * @param array<int, mixed> $contracts Rows returned by findAll().
	 *
	 * @return HrmqCostRateAdapter The adapter.
	 */
	private function adapter(mixed $costRateService, array $objects = [], array $contracts = []): HrmqCostRateAdapter {
		$objectService = new class($objects, $contracts) {
			/**
			 * @param array<string, mixed> $objects Rows by id.
			 * @param array<int, mixed> $contracts Contract rows.
			 */
			public function __construct(
				private array $objects,
				private array $contracts,
			) {
			}

			/**
			 * @return self
			 */
			public function setRegister(string $register): self {
				return $this;
			}

			/**
			 * @return self
			 */
			public function setSchema(string $schema): self {
				return $this;
			}

			/**
			 * @return mixed The stubbed row.
			 */
			public function find(string $id): mixed {
				if (array_key_exists($id, $this->objects) === false) {
					throw new RuntimeException('not found');
				}

				return $this->objects[$id];
			}

			/**
			 * @return array<int, mixed> The stubbed contracts.
			 */
			public function findAll(array $config = [], bool $_rbac = true, bool $_multitenancy = true): array {
				$employee = (string)($config['filters']['employee'] ?? '');
				return array_values(array_filter($this->contracts, static fn (array $row): bool => $row['employee'] === $employee));
			}
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use ($objectService, $costRateService) {
				if (str_contains($id, 'ObjectService') === true) {
					return $objectService;
				}

				if ($costRateService === null) {
					throw new RuntimeException('hrmq absent');
				}

				return $costRateService;
			}
		);

		return new HrmqCostRateAdapter($container, new NullLogger());
	}

	/**
	 * A resolvable person is priced from hrmq's total.
	 *
	 * @return void
	 */
	public function testPricesAPersonFromHrmqsTotal(): void {
		$service = new class {
			/**
			 * @return array<string, mixed> The resolved rate.
			 */
			public function resolve(...$args): array {
				return ['totalCentsPerHour' => 6250];
			}
		};

		$rates = $this->adapter($service, ['alice' => ['id' => 'alice']])->ratesFor(['alice']);

		self::assertSame(['alice' => 6250], $rates);
	}

	/**
	 * Hrmq receives the person's own active contract, read with OpenRegister's findAll signature.
	 *
	 * @return void
	 */
	public function testHrmqReceivesThePersonsActiveContract(): void {
		$service = new class {
			/**
			 * The contract hrmq was given.
			 *
			 * @var array<string, mixed>|null
			 */
			public ?array $contract = null;

			/**
			 * @return array<string, mixed> The resolved rate.
			 */
			public function resolve(array $employee, ?array $contract, string $period, array $extraAdditions): array {
				$this->contract = $contract;
				return ['totalCentsPerHour' => 6250];
			}
		};
		$contracts = [['id' => 'c-bob', 'employee' => 'bob'], ['id' => 'c-alice', 'employee' => 'alice']];

		$this->adapter($service, ['alice' => ['id' => 'alice']], $contracts)->ratesFor(['alice']);

		self::assertSame('c-alice', $service->contract['id'] ?? null);
	}

	/**
	 * With hrmq absent the map is EMPTY — never zeros.
	 *
	 * An empty map makes the aggregator withhold the cost. A map of zeros
	 * would be multiplied into a confident €0.00.
	 *
	 * @return void
	 */
	public function testAbsentHrmqYieldsNoRatesRatherThanZeroes(): void {
		$rates = $this->adapter(null, ['alice' => ['id' => 'alice']])->ratesFor(['alice', 'bob']);

		self::assertSame([], $rates);
		self::assertNotContains(0, $rates, 'a zero rate would be silently multiplied into a wrong total');
	}

	/**
	 * No hrmq type may appear in the constructor.
	 *
	 * This is the structural guard, and it exists because the fleet has
	 * already paid for the alternative: openregister named a ContextChat type
	 * in a constructor, `SimpleContainer::resolve()` reflected it, and that
	 * reflection loaded a class that does not exist on servers without the
	 * dependency — throwing on every occ invocation and every object write.
	 *
	 * @return void
	 */
	public function testNoHrmqTypeIsNamedInTheConstructor(): void {
		$constructor = (new ReflectionClass(HrmqCostRateAdapter::class))->getConstructor();
		self::assertNotNull(actual: $constructor);

		foreach ($constructor->getParameters() as $parameter) {
			$type = $parameter->getType();
			if ($type === null || $type->isBuiltin() === true) {
				continue;
			}

			self::assertStringNotContainsString(
				needle: 'Hrmq',
				haystack: $type->getName(),
				message: sprintf(
					'%s is typed to %s. shillinq does not depend on hrmq, so the container '
					. 'resolving this class would fatal wherever hrmq is absent. Resolve it '
					. 'lazily behind class_exists() instead.',
					$parameter->getName(),
					$type->getName()
				)
			);
		}
	}

	/**
	 * The hrmq class is referenced as a STRING, never `::class`.
	 *
	 * `Foo::class` on an imported name is compile-time and safe, but on an
	 * IMPORTED symbol it also requires the `use` statement — and a `use` of a
	 * missing class is itself harmless while being an invitation to typehint
	 * it later. Keeping the name a string keeps the boundary obvious.
	 *
	 * @return void
	 */
	public function testTheHrmqClassNameStaysAString(): void {
		$source = (string)file_get_contents(
			__DIR__ . '/../../../lib/Service/HrmqCostRateAdapter.php'
		);

		foreach (['use OCA\\Hrmq\\', 'use OCA\\Humaniq\\'] as $import) {
			self::assertStringNotContainsString(
				needle: $import,
				haystack: $source,
				message: $import . ' makes it one edit away from a fatal constructor typehint'
			);
		}

		self::assertStringContainsString(
			needle: 'class_exists(class: $candidate)',
			haystack: $source,
			message: 'the cost-rate service must be probed before it is resolved'
		);

		// BOTH names, newest first. The app renamed hrmq to humaniq and its
		// namespace moved with it, so the single old name matched nothing and
		// ratesFor() returned an empty map on every instance without ever
		// erroring. Pinning the pair here is what stops that returning.
		self::assertStringContainsString(
			needle: "'OCA\\\\Humaniq\\\\Service\\\\EmployeeCostRateService'",
			haystack: $source,
			message: 'the CURRENT humaniq service name must be probed, or no rate ever resolves'
		);
		self::assertStringContainsString(
			needle: "'OCA\\\\Hrmq\\\\Service\\\\EmployeeCostRateService'",
			haystack: $source,
			message: 'the pre-rename name stays as a fallback: the two apps update independently'
		);
		self::assertStringContainsString(
			needle: "private const REGISTERS = ['humaniq', 'hrmq'];",
			haystack: $source,
			message: 'the register slug moved with the app id (humaniq#160) and both must be probed'
		);
	}

	/**
	 * A person hrmq refuses is OMITTED, not defaulted.
	 *
	 * @return void
	 */
	public function testARefusedPersonIsOmittedFromTheMap(): void {
		$service = new class {
			/**
			 * @return array<string, mixed> Never returned — always throws.
			 */
			public function resolve(...$args): array {
				throw new RuntimeException('addition "overhead" has no basis');
			}
		};

		$rates = $this->adapter($service, ['alice' => ['id' => 'alice']])->ratesFor(['alice']);

		self::assertArrayNotHasKey('alice', $rates);
	}

	/**
	 * Pin the whole rate map and every hrmq call over duplicates, blanks,
	 * unknown people, refusals, unusable totals and every row shape.
	 *
	 * @return void
	 */
	public function testRateMapAndHrmqCallsAreExact(): void {
		$service = new class {
			/**
			 * Every resolve() call.
			 *
			 * @var array<int,array<int,mixed>>
			 */
			public array $calls = [];

			/**
			 * @return array<string, mixed> The resolved rate.
			 */
			public function resolve(array $employee, ?array $contract, string $period, array $extraAdditions): array {
				$this->calls[] = [$employee, $contract, $period, $extraAdditions];
				return match ((string)($employee['id'] ?? '')) {
					'refuse' => throw new RuntimeException('no basis'),
					'neg' => ['totalCentsPerHour' => -1],
					'float' => ['totalCentsPerHour' => 12.5],
					'zero' => ['totalCentsPerHour' => 0],
					'none' => [],
					default => ['totalCentsPerHour' => 100 + count($this->calls)],
				};
			}
		};
		$serialised = new class {
			public function jsonSerialize(): array {
				return ['id' => 'ser'];
			}
		};
		$wrappedOnly = new class {
			public function jsonSerialize(): string {
				return 'x';
			}

			public function getObject(): array {
				return ['id' => 'wrap'];
			}
		};
		$objects = [
			'alice' => ['id' => 'alice'],
			'refuse' => ['id' => 'refuse'],
			'neg' => ['id' => 'neg'],
			'float' => ['id' => 'float'],
			'zero' => ['id' => 'zero'],
			'none' => ['id' => 'none'],
			'ser' => $serialised,
			'wrap' => $wrappedOnly,
			'scalar' => 'not-a-row',
		];
		$contracts = [['id' => 'c-alice', 'employee' => 'alice'], ['id' => 'c-wrap', 'employee' => 'wrap']];
		$additions = [['code' => 'pension']];

		$rates = $this->adapter($service, $objects, $contracts)->ratesFor(
			['alice', ' alice', 'alice', '', '  ', 'ghost', 'refuse', 'neg', 'float', 'zero', 'none', 'ser', 'wrap', 'scalar'],
			'2026-03',
			$additions
		);

		self::assertSame(['alice' => 102, 'zero' => 0, 'ser' => 108, 'wrap' => 109], $rates);
		self::assertSame(
			[
				[['id' => 'alice'], ['id' => 'c-alice', 'employee' => 'alice'], '2026-03', $additions],
				[['id' => 'alice'], ['id' => 'c-alice', 'employee' => 'alice'], '2026-03', $additions],
				[['id' => 'refuse'], null, '2026-03', $additions],
				[['id' => 'neg'], null, '2026-03', $additions],
				[['id' => 'float'], null, '2026-03', $additions],
				[['id' => 'zero'], null, '2026-03', $additions],
				[['id' => 'none'], null, '2026-03', $additions],
				[['id' => 'ser'], null, '2026-03', $additions],
				[['id' => 'wrap'], ['id' => 'c-wrap', 'employee' => 'wrap'], '2026-03', $additions],
			],
			$service->calls
		);

	}//end testRateMapAndHrmqCallsAreExact()
	/**
	 * The register is the first candidate the ObjectService accepts; when
	 * none does, the newest name is assumed. The answer is cached.
	 *
	 * @return void
	 */
	public function testTheRegisterIsTheFirstThatAnswers(): void {
		$probed = [];
		$objectService = new class($probed) {
			/**
			 * @param array<int,string> $probed Every slug probed.
			 * @param array<int,string> $accept Slugs accepted.
			 */
			public function __construct(public array &$probed, public array $accept = ['hrmq']) {
			}

			/**
			 * @return self
			 */
			public function setRegister(string $register): self {
				$this->probed[] = $register;
				if (in_array($register, $this->accept, true) === false) {
					throw new RuntimeException('no register ' . $register);
				}

				return $this;
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objectService);
		$adapter = new HrmqCostRateAdapter($container, new NullLogger());

		self::assertSame('hrmq', $adapter->registerSlug());
		self::assertSame('hrmq', $adapter->registerSlug());
		self::assertSame(['humaniq', 'hrmq'], $probed);

		$objectService->accept = [];
		$probed = [];
		$fresh = new HrmqCostRateAdapter($container, new NullLogger());
		self::assertSame('humaniq', $fresh->registerSlug());
		self::assertSame(['humaniq', 'hrmq'], $probed);
	}//end testTheRegisterIsTheFirstThatAnswers()

	/**
	 * A contract read that fails prices the person without a contract; an
	 * Employee whose payload is no array is not priced at all.
	 *
	 * @return void
	 */
	public function testAFailedContractReadAndAnUnreadableEmployee(): void {
		$service = new class {
			/**
			 * Every resolve() call.
			 *
			 * @var array<int,array<int,mixed>>
			 */
			public array $calls = [];

			/**
			 * @return array<string, mixed> The resolved rate.
			 */
			public function resolve(array $employee, ?array $contract, string $period, array $extraAdditions): array {
				$this->calls[] = [$employee, $contract];
				return ['totalCentsPerHour' => 4100];
			}
		};
		$odd = new class {
			public function getObject(): string {
				return 'not a payload';
			}
		};
		$objectService = new class(['carol' => ['id' => 'carol'], 'odd' => $odd]) {
			/**
			 * @param array<string,mixed> $objects Rows by id.
			 */
			public function __construct(private array $objects) {
			}

			/**
			 * @return self
			 */
			public function setRegister(string $register): self {
				return $this;
			}

			/**
			 * @return self
			 */
			public function setSchema(string $schema): self {
				return $this;
			}

			/**
			 * @return mixed The row.
			 */
			public function find(string $id): mixed {
				return $this->objects[$id];
			}

			/**
			 * @return array<int,mixed> Never: the contract store is down.
			 */
			public function findAll(array $config = []): array {
				throw new RuntimeException('contracts unavailable');
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => (str_contains($id, 'ObjectService') === true ? $objectService : $service)
		);

		$rates = (new HrmqCostRateAdapter($container, new NullLogger()))->ratesFor(['carol', 'odd']);

		self::assertSame(['carol' => 4100], $rates);
		self::assertSame([[['id' => 'carol'], null]], $service->calls);
	}//end testAFailedContractReadAndAnUnreadableEmployee()
}
