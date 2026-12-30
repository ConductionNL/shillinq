<?php

/**
 * Unit tests for SoftCloseExecutor — accrual calculation methods.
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
 * @spec openspec/changes/archive/2026-06-14-bookkeeping-soft-close-flux/tasks.md#task-30
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\SoftCloseExecutor;
use OCA\Shillinq\Service\TrialBalanceService;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\AbstractLogger;
use Psr\Log\NullLogger;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Validates the five accrual calculation methods on SoftCloseExecutor (REQ-CLS-003)
 * plus the FX-delegate correctness fix (fx-period-end-revaluation).
 *
 * Calculations are pure functions — no DI required beyond a stub container +
 * stub config — they only consume the rule + run context.
 *
 * @spec openspec/changes/archive/2026-06-14-bookkeeping-soft-close-flux/tasks.md#task-30
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class SoftCloseExecutorTest extends TestCase {
	/**
	 * Build an executor with stub DI.
	 *
	 * @return SoftCloseExecutor
	 */
	private function executor(): SoftCloseExecutor {
		$container = $this->createStub(ContainerInterface::class);
		$config = $this->createStub(IAppConfig::class);
		$config->method('getValueString')->willReturn('shillinq');
		return new SoftCloseExecutor($container, $config, new NullLogger(),
			objectService: $this->createMock(ObjectServiceInterface::class),
		);
	}//end executor()

	/**
	 * Fixed amount accrual: 12K EUR rent = 1,200,000 cents.
	 *
	 * @return void
	 */
	public function testFixedAmountAccrualReturnsConfiguredCents(): void {
		$e = $this->executor();
		$rule = ['calculationMethod' => 'fixed-amount', 'calculationParameters' => ['amountCents' => 1200000]];
		self::assertSame(1200000, $e->computeAccrualCents(rule: $rule, context: []));

	}//end testFixedAmountAccrualReturnsConfiguredCents()

	/**
	 * Percentage-of-revenue: 3% of EUR 450,000 MTD revenue = EUR 13,500.
	 *
	 * @return void
	 */
	public function testPercentageOfRevenueAccrual(): void {
		$e = $this->executor();
		$rule = ['calculationMethod' => 'percentage-of-revenue', 'calculationParameters' => ['rate' => 0.03, 'sourceField' => 'revenue_mtd']];
		$context = ['revenueMtdCents' => 45000000];
		self::assertSame(1350000, $e->computeAccrualCents(rule: $rule, context: $context));

	}//end testPercentageOfRevenueAccrual()

	/**
	 * Straight-line-from-contract: EUR 100K loan × 5% annual / 365 days × 17 days ≈ EUR 232.88.
	 *
	 * @return void
	 */
	public function testStraightLineFromContractAccrual(): void {
		$e = $this->executor();
		$rule = [
			'calculationMethod' => 'straight-line-from-contract',
			'calculationParameters' => ['principalCents' => 10000000, 'annualRate' => 0.05, 'dayCount' => 365],
		];
		$context = ['daysElapsed' => 17];
		// 10000000 × 0.05 × 17 / 365 = 23287.67 -> round = 23288 cents.
		self::assertSame(23288, $e->computeAccrualCents(rule: $rule, context: $context));

	}//end testStraightLineFromContractAccrual()

	/**
	 * Days-elapsed: monthly 12K, 17 days of 31 = 6,580 EUR.
	 *
	 * @return void
	 */
	public function testDaysElapsedOfPeriodAccrual(): void {
		$e = $this->executor();
		$rule = ['calculationMethod' => 'days-elapsed-of-period', 'calculationParameters' => ['monthlyAmountCents' => 1200000]];
		$context = ['daysElapsed' => 17, 'daysInPeriod' => 31];
		// 1200000 × 17 / 31 = 658064.5 → 658065 cents.
		self::assertSame(658065, $e->computeAccrualCents(rule: $rule, context: $context));

	}//end testDaysElapsedOfPeriodAccrual()

	/**
	 * External-lookup: amount injected via run context.
	 *
	 * @return void
	 */
	public function testExternalLookupAccrualReadsContext(): void {
		$e = $this->executor();
		$rule = ['calculationMethod' => 'external-lookup', 'calculationParameters' => ['source' => 'payroll-calendar']];
		$context = ['lookupAmountCents' => 820000];
		self::assertSame(820000, $e->computeAccrualCents(rule: $rule, context: $context));

	}//end testExternalLookupAccrualReadsContext()

	/**
	 * Unknown calculation method returns 0 cents (fail-closed).
	 *
	 * @return void
	 */
	public function testUnknownMethodReturnsZero(): void {
		$e = $this->executor();
		self::assertSame(0, $e->computeAccrualCents(rule: ['calculationMethod' => 'bogus'], context: []));

	}//end testUnknownMethodReturnsZero()

	/**
	 * Negative parameters are clamped to 0 (REQ-CLS-003 — no negative accruals).
	 *
	 * @return void
	 */
	public function testNegativeFixedAmountClampsToZero(): void {
		$e = $this->executor();
		$rule = ['calculationMethod' => 'fixed-amount', 'calculationParameters' => ['amountCents' => -500]];
		self::assertSame(0, $e->computeAccrualCents(rule: $rule, context: []));

	}//end testNegativeFixedAmountClampsToZero()

	/**
	 * Every computed method accrues nothing without a positive basis.
	 *
	 * @return void
	 */
	public function testComputedMethodsAccrueNothingWithoutABasis(): void {
		$e = $this->executor();
		$cases = [
			['percentage-of-revenue', ['rate' => 0.05], ['revenueMtdCents' => 0]],
			['percentage-of-revenue', ['rate' => 0.0], ['revenueMtdCents' => 100000]],
			['straight-line-from-contract', ['principalCents' => 100000, 'annualRate' => 0.05, 'dayCount' => 365], ['daysElapsed' => 0]],
			['straight-line-from-contract', ['principalCents' => 100000, 'annualRate' => 0.05, 'dayCount' => 0], ['daysElapsed' => 10]],
			['days-elapsed-of-period', ['monthlyAmountCents' => 31000], ['daysElapsed' => 5, 'daysInPeriod' => 0]],
			['days-elapsed-of-period', ['monthlyAmountCents' => 0], ['daysElapsed' => 5, 'daysInPeriod' => 30]],
		];
		foreach ($cases as [$method, $parameters, $context]) {
			self::assertSame(0, $e->computeAccrualCents(rule: ['calculationMethod' => $method, 'calculationParameters' => $parameters], context: $context), $method);
		}

	}//end testComputedMethodsAccrueNothingWithoutABasis()

	/**
	 * Build a fake OpenRegister ObjectService supporting the fluent
	 * setRegister/setSchema/findAll/saveObject shape `SoftCloseExecutor`
	 * consumes for every step (accruals, PeriodStatus, alerts). Every
	 * `findAll()` returns empty (no accrual rules, no prior PeriodStatus)
	 * so `execute()` can run all the way to `status: completed` and
	 * `fxPostings` reflects only the FX delegate's contribution.
	 *
	 * @return object
	 */
	private function fakeObjectService(): object {
		return new class {
			/**
			 * Objects saved during the run, keyed by schema.
			 *
			 * @var array<string,array<int,array<string,mixed>>>
			 */
			public array $saved = [];

			/**
			 * Fluent register selector (no-op fake).
			 *
			 * @param string $register Register slug.
			 *
			 * @return self
			 */
			public function setRegister(string $register): self {
				return $this;
			}//end setRegister()

			/**
			 * Fluent schema selector (no-op fake).
			 *
			 * @param string $schema Schema slug.
			 *
			 * @return self
			 */
			public function setSchema(string $schema): self {
				return $this;
			}//end setSchema()

			/**
			 * Always empty — no accrual rules, no prior PeriodStatus.
			 *
			 * @param array<string,mixed> $options Query options (ignored).
			 *
			 * @return array<int,mixed>
			 */
			public function findAll(array $options): array {
				return [];
			}//end findAll()

			/**
			 * Record the saved object under its schema.
			 *
			 * @param array<string,mixed> $object Object payload.
			 * @param string $register Register slug.
			 * @param string $schema Schema slug.
			 *
			 * @return array<string,mixed>
			 */
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array {
				$register = $options->target->register;
				$schema = $options->target->schema;
				$this->saved[$schema][] = $object;
				return $object;
			}//end saveObject()
		};

	}//end fakeObjectService()

	/**
	 * Correctness fix proof (fx-period-end-revaluation): before this
	 * change, `container->has('OCA\Shillinq\Service\Treasury\FxRevaluationService')`
	 * was unconditionally `false` because the class did not exist, so
	 * `delegateFxRevaluation()` always returned 0 and
	 * `execute()['fxPostings']` was permanently 0. With the delegate now
	 * bound and resolving a material posting, `fxPostings` MUST be > 0.
	 *
	 * @return void
	 */
	public function testExecuteReportsNonZeroFxPostingsWhenDelegatePresent(): void {
		$objectService = $this->fakeObjectService();
		$fxDelegate = new class {
			/**
			 * Fake FxRevaluationService::reval() returning a fixed material posting.
			 *
			 * @param string $administrationId The administration scope.
			 * @param string $periodId The yyyy-mm period.
			 *
			 * @return array<string,mixed>
			 */
			public function reval(string $administrationId, string $periodId): array {
				return [
					'postingCount' => 2,
					'positionsEvaluated' => 2,
					'functionalCurrency' => 'EUR',
					'periodId' => $periodId,
				];
			}//end reval()
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('has')->willReturnCallback(
			static fn (string $id): bool => $id === 'OCA\Shillinq\Service\Treasury\FxRevaluationService'
		);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($objectService, $fxDelegate): object {
				if ($id === 'OCA\Shillinq\Service\Treasury\FxRevaluationService') {
					return $fxDelegate;
				}

				return $objectService;
			}
		);

		$config = $this->createStub(IAppConfig::class);
		$config->method('getValueString')->willReturn('shillinq');

		$executor = new SoftCloseExecutor($container, $config, new NullLogger(),
			objectService: $this->createMock(ObjectServiceInterface::class),
		);
		$report = $executor->execute(
			administrationId: 'adm-holding-nl',
			periodId: '2026-03',
			asOf: new DateTimeImmutable('2026-03-31T23:30:00+02:00')
		);

		self::assertSame('completed', $report['status']);
		self::assertSame(
			2,
			$report['fxPostings'],
			'fxPostings must reflect the delegate postingCount — was unconditionally 0 before FxRevaluationService existed'
		);
		self::assertGreaterThan(0, $report['fxPostings']);
		self::assertGreaterThanOrEqual($report['fxPostings'], $report['postingCount']);

	}//end testExecuteReportsNonZeroFxPostingsWhenDelegatePresent()

	/**
	 * Companion regression check: with no delegate bound (the pre-fix
	 * state — `container->has()` false for every optional delegate),
	 * `fxPostings` stays exactly 0 and the run still completes. Documents
	 * the exact behaviour this change replaces.
	 *
	 * @return void
	 */
	public function testExecuteReportsZeroFxPostingsWhenDelegateAbsent(): void {
		$objectService = $this->fakeObjectService();

		$container = $this->createMock(ContainerInterface::class);
		$container->method('has')->willReturn(false);
		$container->method('get')->willReturn($objectService);

		$config = $this->createStub(IAppConfig::class);
		$config->method('getValueString')->willReturn('shillinq');

		$executor = new SoftCloseExecutor($container, $config, new NullLogger(),
			objectService: $this->createMock(ObjectServiceInterface::class),
		);
		$report = $executor->execute(
			administrationId: 'adm-holding-nl',
			periodId: '2026-03',
			asOf: new DateTimeImmutable('2026-03-31T23:30:00+02:00')
		);

		self::assertSame('completed', $report['status']);
		self::assertSame(0, $report['fxPostings']);

	}//end testExecuteReportsZeroFxPostingsWhenDelegateAbsent()

	/**
	 * The trial balance is computed through TrialBalanceService for the administration and
	 * period, and every step whose service is not bound is listed as skipped with its reason
	 * (and not counted as done); the run still completes.
	 *
	 * @return void
	 */
	public function testAStepWithoutItsServiceIsReportedSkipped(): void {
		$computed = [];
		$trialBalance = new class($computed) {
			/**
			 * @param array<int,array{0:string,1:string}> $computed Calls sink.
			 */
			public function __construct(private array &$computed) {
			}

			/**
			 * Record the computation.
			 *
			 * @param string $administrationId The administration.
			 * @param string $periodId         The period.
			 *
			 * @return array<string,array<int,mixed>>
			 */
			public function compute(string $administrationId, string $periodId): array {
				$this->computed[] = [$administrationId, $periodId];
				return ['data' => []];
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('has')->willReturnCallback(static fn (string $id): bool => $id === TrialBalanceService::class);
		$container->method('get')->willReturnCallback(static fn (string $id): object => $trialBalance);
		$config = $this->createStub(IAppConfig::class);
		$config->method('getValueString')->willReturn('shillinq');

		$report = (new SoftCloseExecutor($container, $config, new NullLogger(), objectService: $this->createMock(ObjectServiceInterface::class)))
			->execute(administrationId: 'adm-1', periodId: '2026-03', asOf: new DateTimeImmutable('2026-03-31T23:30:00+02:00'));

		self::assertSame('completed', $report['status']);
		self::assertSame(0, $report['postingCount']);
		self::assertTrue($report['trialBalanceComplete']);
		self::assertSame([['adm-1', '2026-03']], $computed);
		self::assertSame(
			[
				['step' => 'fx-revaluation', 'reason' => 'no FX revaluation service'],
				['step' => 'revenue-cutoff', 'reason' => 'no revenue recognition service'],
				['step' => 'lease-postings', 'reason' => 'no lease posting service'],
				['step' => 'intercompany-matching', 'reason' => 'no intercompany matching service'],
			],
			$report['skippedSteps']
		);

	}//end testAStepWithoutItsServiceIsReportedSkipped()

	/**
	 * The trial balance counts as complete only when the service returned a trial balance;
	 * without the service the step is skipped and the run does not claim it.
	 *
	 * @return void
	 */
	public function testTheTrialBalanceIsCompleteOnlyWhenTheServiceReturnedOne(): void {
		$config = $this->createStub(IAppConfig::class);
		$config->method('getValueString')->willReturn('shillinq');
		$empty = new class {
			/**
			 * Return no trial balance.
			 *
			 * @param string $administrationId The administration.
			 * @param string $periodId         The period.
			 *
			 * @return array<string,mixed>
			 */
			public function compute(string $administrationId, string $periodId): array {
				return [];
			}
		};

		$withEmpty = $this->createMock(ContainerInterface::class);
		$withEmpty->method('has')->willReturnCallback(static fn (string $id): bool => $id === TrialBalanceService::class);
		$withEmpty->method('get')->willReturn($empty);
		$none = $this->createMock(ContainerInterface::class);
		$none->method('has')->willReturn(false);

		foreach ([$withEmpty, $none] as $container) {
			$report = (new SoftCloseExecutor($container, $config, new NullLogger(), objectService: $this->createMock(ObjectServiceInterface::class)))
				->execute(administrationId: 'adm-1', periodId: '2026-03', asOf: new DateTimeImmutable('2026-03-31T23:30:00+02:00'));
			self::assertSame('completed', $report['status']);
			self::assertFalse($report['trialBalanceComplete']);
		}

	}//end testTheTrialBalanceIsCompleteOnlyWhenTheServiceReturnedOne()

	/**
	 * A period id that is not a month writes no period status.
	 *
	 * @return void
	 */
	public function testAPeriodThatIsNotAMonthIsNotMarked(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('has')->willReturn(false);
		$config = $this->createStub(IAppConfig::class);
		$config->method('getValueString')->willReturn('shillinq');

		foreach (['2026-13', 'Q1-2026'] as $periodId) {
			$objects = $this->createMock(ObjectServiceInterface::class);
			$objects->method('setRegister')->willReturnSelf();
			$objects->method('setSchema')->willReturnSelf();
			$objects->expects(self::never())->method('saveObject');

			$report = (new SoftCloseExecutor($container, $config, new NullLogger(), objectService: $objects))
				->execute(administrationId: 'adm-1', periodId: $periodId, asOf: new DateTimeImmutable('2026-03-31T23:30:00+02:00'));

			self::assertSame('completed', $report['status'], $periodId);
		}

	}//end testAPeriodThatIsNotAMonthIsNotMarked()

	/**
	 * Build an executor over a store that returns the given accrual rules and
	 * a container that serves the given delegates.
	 *
	 * @param array<int,array<string,mixed>> $rules The active AutoAccrualRule rows.
	 * @param array<string,object> $delegates Delegates keyed by container id.
	 *
	 * @return array{0: SoftCloseExecutor, 1: object, 2: AbstractLogger}
	 */
	private function executorWith(array $rules, array $delegates): array {
		$store = new class($rules) {

			/**
			 * Saved rows keyed by schema.
			 *
			 * @var array<string,array<int,array<string,mixed>>>
			 */
			public array $saved = [];

			/**
			 * The schema being addressed.
			 *
			 * @var string
			 */
			private string $schema = '';

			/**
			 * Hold the rules.
			 *
			 * @param array<int,array<string,mixed>> $rules The rules.
			 */
			public function __construct(private array $rules) {
			}//end __construct()

			/**
			 * Address a register.
			 *
			 * @param mixed $register The register.
			 *
			 * @return self
			 */
			public function setRegister($register): self {
				return $this;
			}//end setRegister()

			/**
			 * Address a schema.
			 *
			 * @param mixed $schema The schema.
			 *
			 * @return self
			 */
			public function setSchema($schema): self {
				$this->schema = (string)$schema;
				return $this;
			}//end setSchema()

			/**
			 * Find rows: the rules for AutoAccrualRule, nothing else.
			 *
			 * @param array<string,mixed> $config The query.
			 *
			 * @return array<int,array<string,mixed>>
			 */
			public function findAll(array $config = []): array {
				if ($this->schema === 'AutoAccrualRule') {
					return $this->rules;
				}

				if ($this->schema === 'IntercompanyRelation') {
					// Five relations, so the matching step has five to match (ledger-group-close REQ-ICE-011).
					return array_map(static fn (int $n): array => ['relationId' => 'rel-' . $n], range(1, 5));
				}

				return [];
			}//end findAll()

			/**
			 * Record a save.
			 *
			 * @param array<string,mixed> $object The row.
			 * @param mixed $register The register.
			 * @param mixed $schema The schema.
			 *
			 * @return array<string,mixed>
			 */
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array {
				$register = $options->target->register;
				$schema = $options->target->schema;
				$this->saved[(string)($schema ?? $this->schema)][] = $object;
				return $object;
			}//end saveObject()
		};
		$logger = new class extends AbstractLogger {

			/**
			 * Every logged line as [level, message, context].
			 *
			 * @var array<int,array{0:mixed,1:string,2:array<mixed>}>
			 */
			public array $lines = [];

			/**
			 * Record one log line.
			 *
			 * @param mixed $level The level.
			 * @param string|\Stringable $message The message.
			 * @param array<mixed> $context The context.
			 *
			 * @return void
			 */
			public function log($level, string|\Stringable $message, array $context = []): void {
				$this->lines[] = [$level, (string)$message, $context];
			}//end log()
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('has')->willReturnCallback(static fn (string $id): bool => isset($delegates[$id]));
		$container->method('get')->willReturnCallback(static fn (string $id): object => $delegates[$id]);
		$config = $this->createStub(IAppConfig::class);
		$config->method('getValueString')->willReturn('shillinq');

		$executor = new SoftCloseExecutor($container, $config, $logger, objectService: new DuckObjectServiceAdapter($store));
		return [$executor, $store, $logger];

	}//end executorWith()

	/**
	 * A delegate whose one method throws.
	 *
	 * @param string $method The delegate method.
	 * @param string $message The failure message.
	 *
	 * @return object
	 */
	private function throwing(string $method, string $message): object {
		$delegates = [
			'reval' => new class($message) {
				/**
				 * Hold the failure message.
				 *
				 * @param string $message The message.
				 */
				public function __construct(private string $message) {
				}//end __construct()

				/**
				 * Fail.
				 *
				 * @param string $administrationId The administration.
				 * @param string $periodId The period.
				 *
				 * @return array<string,int>
				 */
				public function reval(string $administrationId, string $periodId): array {
					throw new \RuntimeException($this->message);
				}//end reval()
			},
			'matchRelationPeriod' => new class($message) {
				/**
				 * Hold the failure message.
				 *
				 * @param string $message The message.
				 */
				public function __construct(private string $message) {
				}//end __construct()

				/**
				 * Fail.
				 *
				 * @param string $relationId The relation.
				 * @param string $periodId The period.
				 *
				 * @return array<string,int>
				 */
				public function matchRelationPeriod(string $relationId, string $periodId): array {
					throw new \RuntimeException($this->message);
				}//end matchRelationPeriod()
			},
			'compute' => new class($message) {
				/**
				 * Hold the failure message.
				 *
				 * @param string $message The message.
				 */
				public function __construct(private string $message) {
				}//end __construct()

				/**
				 * Fail.
				 *
				 * @param string $administrationId The administration.
				 * @param string $periodId The period.
				 *
				 * @return array<string,int>
				 */
				public function compute(string $administrationId, string $periodId): array {
					throw new \RuntimeException($this->message);
				}//end compute()
			},
			'postCutoff' => new class($message) {
				/**
				 * Hold the failure message.
				 *
				 * @param string $message The message.
				 */
				public function __construct(private string $message) {
				}//end __construct()

				/**
				 * Fail.
				 *
				 * @param string $administrationId The administration.
				 * @param string $periodId The period.
				 *
				 * @return array<string,int>
				 */
				public function postCutoff(string $administrationId, string $periodId): array {
					throw new \RuntimeException($this->message);
				}//end postCutoff()
			},
		];

		return $delegates[$method];

	}//end throwing()

	/**
	 * The delegates of a full run keyed by container id.
	 *
	 * @return array<string,object>
	 */
	private function allDelegates(): array {
		return [
			'OCA\Shillinq\Service\Treasury\FxRevaluationService' => new class {
				/**
				 * Revalue.
				 *
				 * @param string $administrationId The administration.
				 * @param string $periodId The period.
				 *
				 * @return array<string,int>
				 */
				public function reval(string $administrationId, string $periodId): array {
					return ['postingCount' => 2];
				}//end reval()
			},
			'OCA\Shillinq\Service\RevenueRecognitionService' => new class {
				/**
				 * Post the period's cut-off: three entries.
				 *
				 * @param string $administrationId The administration.
				 * @param string $periodId The period.
				 *
				 * @return array{posted:int, skipped:string}
				 */
				public function postCutoff(string $administrationId, string $periodId): array {
					return ['posted' => 3, 'skipped' => ''];
				}//end postCutoff()
			},
			'OCA\Shillinq\Service\TrialBalanceService' => new class {
				/**
				 * Compute a trial balance.
				 *
				 * @param string $administrationId The administration.
				 * @param string $periodId The period.
				 *
				 * @return array<string,array<int,mixed>>
				 */
				public function compute(string $administrationId, string $periodId): array {
					return ['data' => []];
				}//end compute()
			},
			'OCA\Shillinq\Service\IntercompanyMatchingService' => new class {
				/**
				 * Match one relation, within tolerance.
				 *
				 * @param string $relationId The relation.
				 * @param string $periodId The period.
				 *
				 * @return array<string,string>
				 */
				public function matchRelationPeriod(string $relationId, string $periodId): array {
					return ['relationId' => $relationId, 'matchStatus' => 'perfect-match'];
				}//end matchRelationPeriod()
			},
		];

	}//end allDelegates()

	/**
	 * Pins the whole report, the accrual postings, the period status and the
	 * completion log of a full run.
	 *
	 * @return void
	 */
	public function testACompleteRunReportsEveryStepAndWritesItsRecords(): void {
		$rules = [
			['id' => 'r-1', 'ruleName' => 'Huur', 'calculationMethod' => 'fixed-amount', 'calculationParameters' => ['amountCents' => 1500]],
			['id' => 'r-2', 'ruleName' => 'Nul', 'calculationMethod' => 'fixed-amount', 'calculationParameters' => ['amountCents' => 0]],
			[
				'id' => 'r-3',
				'ruleName' => 'Rente dag',
				'ruleVersion' => 2,
				'calculationMethod' => 'days-elapsed-of-period',
				'calculationParameters' => ['monthlyAmountCents' => 3100],
			],
		];
		[$executor, $store, $logger] = $this->executorWith(rules: $rules, delegates: $this->allDelegates());

		$report = $executor->execute(administrationId: 'adm-1', periodId: '2026-03', asOf: new DateTimeImmutable('2026-03-15T10:00:00+00:00'));

		self::assertSame(
			[
				'status' => 'completed',
				'administrationId' => 'adm-1',
				'periodId' => '2026-03',
				'postingCount' => 7,
				'accrualPostings' => 2,
				'deferralReleases' => 0,
				'fxPostings' => 2,
				'revenuePostings' => 3,
				'leasePostings' => 0,
				'intercompanyMatches' => 5,
				'trialBalanceComplete' => true,
				'completedAt' => '2026-03-15T10:00:00+00:00',
				'alerts' => [],
				'skippedSteps' => [
					['step' => 'lease-postings', 'reason' => 'no lease posting service'],
				],
			],
			$report
		);
		$posting = static fn (string $ruleId, int $version, string $journalEntryId): array => [
			'ruleId' => $ruleId,
			'ruleVersion' => $version,
			'periodId' => '2026-03',
			'amountCents' => 1500,
			'journalEntryId' => $journalEntryId,
			'postedAt' => '2026-03-15T10:00:00+00:00',
			'postedBy' => 'SYSTEM:SoftCloseExecutor',
			'reversalId' => null,
			'reversalState' => 'posted',
		];
		self::assertSame(
			[
				$posting('r-1', 1, 'je-2026-03-15-huur'),
				$posting('r-3', 2, 'je-2026-03-15-rente-dag'),
			],
			$store->saved['AutoAccrualPosting']
		);
		self::assertSame('soft-closed', $store->saved['PeriodStatus'][0]['stage']);
		self::assertSame(
			[
				['warning', 'SoftCloseExecutor: step skipped', ['administrationId' => 'adm-1', 'periodId' => '2026-03', 'step' => 'lease-postings', 'reason' => 'no lease posting service']],
				['info', 'SoftCloseExecutor: soft-close completed', ['administrationId' => 'adm-1', 'periodId' => '2026-03', 'postingCount' => 7]],
			],
			$logger->lines
		);

	}//end testACompleteRunReportsEveryStepAndWritesItsRecords()

	/**
	 * A failing step stops the run with the report as it stood before
	 * that step and one alert.
	 *
	 * @return void
	 */
	public function testAFailingStepStopsTheRun(): void {
		$cases = [
			'fx-revaluation' => ['OCA\Shillinq\Service\Treasury\FxRevaluationService', 'reval', 0],
			'revenue-cutoff' => ['OCA\Shillinq\Service\RevenueRecognitionService', 'postCutoff', 2],
			'intercompany-matching' => ['OCA\Shillinq\Service\IntercompanyMatchingService', 'matchRelationPeriod', 5],
			'trial-balance' => ['OCA\Shillinq\Service\TrialBalanceService', 'compute', 5],
		];
		foreach ($cases as $step => [$id, $method, $postingCount]) {
			$delegates = $this->allDelegates();
			$delegates[$id] = $this->throwing(method: $method, message: 'boom');
			[$executor, $store, $logger] = $this->executorWith(rules: [], delegates: $delegates);

			$report = $executor->execute(administrationId: 'adm-1', periodId: '2026-03', asOf: new DateTimeImmutable('2026-03-15T10:00:00+00:00'));

			self::assertSame('failed', $report['status'], $step);
			self::assertSame($postingCount, $report['postingCount'], $step);
			self::assertSame('2026-03-15T10:00:00+00:00', $report['completedAt'], $step);
			self::assertSame('Soft-close failed at step "' . $step . '": boom', $report['alerts'][0]['message'], $step);
			self::assertCount(1, $store->saved['ContinuousCloseAlert'], $step);
			self::assertArrayNotHasKey('PeriodStatus', $store->saved, $step);
			self::assertSame(
				[
					'error',
					'SoftCloseExecutor: soft-close failed',
					['administrationId' => 'adm-1', 'periodId' => '2026-03', 'step' => $step, 'exception' => 'boom'],
				],
				$logger->lines[array_key_last($logger->lines)],
				$step
			);
		}

	}//end testAFailingStepStopsTheRun()
	/**
	 * A run on a period id that is not a month completes with a trial balance service bound;
	 * an alert that cannot be persisted is logged and still reported.
	 *
	 * @return void
	 */
	public function testAnAlertThatCannotBeSavedIsLoggedAndStillReported(): void {
		$container = $this->createMock(ContainerInterface::class);
		$trialBalance = $this->allDelegates()['OCA\Shillinq\Service\TrialBalanceService'];
		$container->method('has')->willReturnCallback(static fn (string $id): bool => $id === TrialBalanceService::class);
		$container->method('get')->willReturn($trialBalance);
		$config = $this->createStub(IAppConfig::class);
		$config->method('getValueString')->willReturn('shillinq');
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('setRegister')->willReturnSelf();
		$objects->method('setSchema')->willReturnSelf();

		$report = (new SoftCloseExecutor($container, $config, new NullLogger(), objectService: $objects))
			->execute(administrationId: 'adm-1', periodId: 'Q1-2026', asOf: new DateTimeImmutable('2026-03-31T23:30:00+02:00'));
		self::assertSame('completed', $report['status']);

		$delegates = ['OCA\Shillinq\Service\Treasury\FxRevaluationService' => $this->throwing(method: 'reval', message: 'boom')];
		$failing = $this->createMock(ContainerInterface::class);
		$failing->method('has')->willReturnCallback(static fn (string $id): bool => isset($delegates[$id]));
		$failing->method('get')->willReturnCallback(static fn (string $id): object => $delegates[$id]);
		$refusing = $this->createMock(ObjectServiceInterface::class);
		$refusing->method('setRegister')->willReturnSelf();
		$refusing->method('setSchema')->willReturnSelf();
		$refusing->expects(self::once())->method('saveObject')->willThrowException(new \RuntimeException('store down'));
		$logged = [];
		$logger = new class($logged) extends AbstractLogger {
			/**
			 * @param array<int,array{0:mixed,1:string,2:array<mixed>}> $lines Sink.
			 */
			public function __construct(private array &$lines) {
			}

			/**
			 * @param mixed              $level   Level.
			 * @param string|\Stringable $message Message.
			 * @param array<mixed>       $context Context.
			 *
			 * @return void
			 */
			public function log($level, string|\Stringable $message, array $context = []): void {
				$this->lines[] = [$level, (string)$message, $context];
			}
		};

		$report = (new SoftCloseExecutor($failing, $config, $logger, objectService: $refusing))
			->execute(administrationId: 'adm-1', periodId: '2026-03', asOf: new DateTimeImmutable('2026-03-15T10:00:00+00:00'));

		self::assertSame('failed', $report['status']);
		self::assertSame('Soft-close failed at step "fx-revaluation": boom', $report['alerts'][0]['message']);
		self::assertContains(['error', 'SoftCloseExecutor: failed to persist ContinuousCloseAlert', ['exception' => 'store down']], $logged);

	}//end testAnAlertThatCannotBeSavedIsLoggedAndStillReported()
}//end class
