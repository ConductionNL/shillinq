<?php

/**
 * Unit tests for the revenue cut-off the nightly soft close posts.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Revenue
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/revenue-cutoff-posting/specs/bookkeeping-ifrs15-revenue/spec.md#requirement-the-soft-close-posts-the-periods-recognised-revenue-once
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Revenue;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Kernel\Contracts\ObjectTransitionRunnerInterface;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Service\Revenue\RevenueCutoff;
use OCA\Shillinq\Service\Revenue\RevenueCutoffBooking;
use OCA\Shillinq\Service\RevenueRecognitionService;
use OCA\Shillinq\Service\SoftCloseExecutor;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\Shillinq\Service\Revenue\RevenueCutoffBooking::class)]
#[CoversClass(\OCA\Shillinq\Service\Revenue\RevenueCutoff::class)]
#[CoversClass(\OCA\Shillinq\Service\RevenueRecognitionService::class)]
#[CoversClass(\OCA\Shillinq\Service\SoftCloseExecutor::class)]
#[UsesClass(\OCA\Shillinq\Service\SoftCloseRun::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectIdentifier::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectRows::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
#[UsesClass(\OCA\Shillinq\Support\Cents::class)]
#[UsesClass(\OCA\Shillinq\Service\RecognitionRun::class)]
#[UsesClass(\OCA\Shillinq\Service\RecognitionLine::class)]
#[UsesClass(\OCA\Shillinq\Service\RecognitionTerm::class)]
final class RevenueCutoffPostingTest extends TestCase {

	/**
	 * The accrued-revenue account the tests configure.
	 */
	private const ACCRUED = '1250';

	/**
	 * The revenue account the tests configure.
	 */
	private const REVENUE = '8000';

	/**
	 * Stored rows per schema, keyed by id.
	 *
	 * @var array<string, array<string, array<string,mixed>>>
	 */
	private array $rows = [];

	/**
	 * The schema the store is scoped to.
	 *
	 * @var string
	 */
	private string $schema = '';

	/**
	 * Ids handed out.
	 *
	 * @var int
	 */
	private int $next = 0;

	/**
	 * The journal entries postDirect ran on.
	 *
	 * @var list<string>
	 */
	private array $posted = [];

	/**
	 * Whether the transition runner throws instead of posting.
	 *
	 * @var bool
	 */
	private bool $failPosting = false;

	/**
	 * Seed one order with a monthly line of 1500 over 2026.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->rows   = [
			'SalesOrder' => [
				'o-1' => ['id' => 'o-1', 'orderId' => 'ORDER-1', 'administrationId' => 'adm-1', 'currency' => 'EUR', 'termStart' => '2026-01-01', 'termEnd' => '2026-12-31'],
			],
			'SalesOrderLine' => [
				'l-1' => ['id' => 'l-1', 'lineId' => 'A', 'orderId' => 'ORDER-1', 'administrationId' => 'adm-1', 'nature' => 'RECURRING', 'frequency' => 'MONTHLY', 'amount' => 1500.0],
			],
		];
		$this->posted      = [];
		$this->failPosting = false;
		$this->next        = 0;

	}//end setUp()

	/**
	 * The period's recognised revenue is posted once, debit accrued revenue and credit revenue,
	 * counted in revenuePostings, and the step is not skipped.
	 *
	 * @return void
	 */
	public function testTheSoftClosePostsThePeriodsRecognition(): void {
		$report = $this->executor(accounts: true)->execute(administrationId: 'adm-1', periodId: '2026-03', asOf: new DateTimeImmutable('2026-04-01T01:00:00+02:00'));

		self::assertSame('completed', $report['status']);
		self::assertSame(1, $report['revenuePostings']);
		self::assertNotContains('revenue-cutoff', array_column($report['skippedSteps'], 'step'));
		$journals = $this->journals();
		self::assertCount(1, $journals);
		self::assertSame([self::ACCRUED, self::REVENUE, 1500.0], self::movement(journal: $journals[0]));
		self::assertSame('2026-03-31', $journals[0]['entryDate']);
		self::assertSame('revenue-cutoff/adm-1/2026-03', $journals[0]['sourceDocumentUri']);
		self::assertSame($this->ids(), $this->posted);

	}//end testTheSoftClosePostsThePeriodsRecognition()

	/**
	 * A rerun of the same period writes no second entry.
	 *
	 * @return void
	 */
	public function testARerunPostsNothingTwice(): void {
		$asOf = new DateTimeImmutable('2026-04-01T01:00:00+02:00');
		$this->executor(accounts: true)->execute(administrationId: 'adm-1', periodId: '2026-03', asOf: $asOf);
		$report = $this->executor(accounts: true)->execute(administrationId: 'adm-1', periodId: '2026-03', asOf: $asOf);

		self::assertSame(0, $report['revenuePostings']);
		self::assertCount(1, $this->journals());
		self::assertCount(1, $this->posted);

	}//end testARerunPostsNothingTwice()

	/**
	 * When the recognition changed since the last run, the earlier amount is reversed and the new one posted.
	 *
	 * @return void
	 */
	public function testAChangedAmountIsReversedAndPostedFresh(): void {
		$booking = $this->booking(accounts: true);
		self::assertSame(1, $booking->post(cutoff: new RevenueCutoff('adm-1', '2026-03', '2026-03-31', 150000)));
		self::assertSame(2, $booking->post(cutoff: new RevenueCutoff('adm-1', '2026-03', '2026-03-31', 120000)));
		self::assertSame(0, $booking->post(cutoff: new RevenueCutoff('adm-1', '2026-03', '2026-03-31', 120000)));

		$journals = $this->journals();
		self::assertCount(3, $journals);
		self::assertSame([self::REVENUE, self::ACCRUED, 1500.0], self::movement(journal: $journals[1]));
		self::assertSame([self::ACCRUED, self::REVENUE, 1200.0], self::movement(journal: $journals[2]));
		self::assertSame(
			['REVCUT-2026-03-adm-1-1', 'REVCUT-2026-03-adm-1-2', 'REVCUT-2026-03-adm-1-3'],
			array_column($journals, 'journalNumber')
		);

	}//end testAChangedAmountIsReversedAndPostedFresh()

	/**
	 * A draft left by a failed posting is not counted as live, and the next run posts it instead of writing a second entry.
	 *
	 * @return void
	 */
	public function testADraftLeftByAFailedPostingIsPostedOnTheNextRun(): void {
		$this->failPosting = true;
		$booking           = $this->booking(accounts: true);
		$cutoff            = new RevenueCutoff('adm-1', '2026-03', '2026-03-31', 150000);
		try {
			$booking->post(cutoff: $cutoff);
			self::fail('The failing runner should have thrown.');
		} catch (\RuntimeException $e) {
			self::assertSame('postDirect failed', $e->getMessage());
		}

		self::assertSame('draft', $this->journals()[0]['state']);
		self::assertSame([], $this->posted);

		$this->failPosting = false;
		self::assertSame(0, $booking->post(cutoff: $cutoff));
		self::assertCount(1, $this->journals());
		self::assertSame('posted', $this->journals()[0]['state']);
		self::assertSame($this->ids(), $this->posted);

	}//end testADraftLeftByAFailedPostingIsPostedOnTheNextRun()

	/**
	 * A stuck draft of an earlier amount is posted, then reversed when the amount changed, so the period carries one live amount.
	 *
	 * @return void
	 */
	public function testAStuckDraftOfAnOldAmountIsReversedWhenTheAmountChanged(): void {
		$this->failPosting = true;
		$booking           = $this->booking(accounts: true);
		try {
			$booking->post(cutoff: new RevenueCutoff('adm-1', '2026-03', '2026-03-31', 150000));
		} catch (\RuntimeException $e) {
			self::assertSame('postDirect failed', $e->getMessage());
		}

		$this->failPosting = false;
		self::assertSame(2, $booking->post(cutoff: new RevenueCutoff('adm-1', '2026-03', '2026-03-31', 120000)));
		self::assertSame(['posted', 'posted', 'posted'], array_column($this->journals(), 'state'));
		self::assertSame(
			['REVCUT-2026-03-adm-1-1', 'REVCUT-2026-03-adm-1-2', 'REVCUT-2026-03-adm-1-3'],
			array_column($this->journals(), 'journalNumber')
		);

	}//end testAStuckDraftOfAnOldAmountIsReversedWhenTheAmountChanged()

	/**
	 * Another period or administration is not read as already posted.
	 *
	 * @return void
	 */
	public function testOtherPeriodsAreTheirOwn(): void {
		$booking = $this->booking(accounts: true);
		self::assertSame(1, $booking->post(cutoff: new RevenueCutoff('adm-1', '2026-03', '2026-03-31', 150000)));
		self::assertSame(1, $booking->post(cutoff: new RevenueCutoff('adm-1', '2026-04', '2026-04-30', 150000)));
		self::assertSame(1, $booking->post(cutoff: new RevenueCutoff('adm-2', '2026-03', '2026-03-31', 150000)));
		self::assertCount(3, $this->journals());

	}//end testOtherPeriodsAreTheirOwn()

	/**
	 * Without the two accounts configured nothing is posted and the step says why.
	 *
	 * @return void
	 */
	public function testWithoutAccountsTheStepIsSkippedWithItsReason(): void {
		$report = $this->executor(accounts: false)->execute(administrationId: 'adm-1', periodId: '2026-03', asOf: new DateTimeImmutable('2026-04-01T01:00:00+02:00'));

		self::assertSame(0, $report['revenuePostings']);
		self::assertContains(
			['step' => 'revenue-cutoff', 'reason' => 'no accrued-revenue and revenue accounts configured for the revenue cut-off'],
			$report['skippedSteps']
		);
		self::assertSame([], $this->journals());

	}//end testWithoutAccountsTheStepIsSkippedWithItsReason()

	/**
	 * The recognition service without a booking, or for a period that is not a month, posts nothing.
	 *
	 * @return void
	 */
	public function testPostCutoffReportsWhyItCouldNotPost(): void {
		$withoutBooking = new RevenueRecognitionService($this->container(service: null), $this->config(accounts: true), new NullLogger());
		self::assertSame(['posted' => 0, 'skipped' => 'no revenue cut-off booking'], $withoutBooking->postCutoff('adm-1', '2026-03'));

		$service = new RevenueRecognitionService($this->container(service: null), $this->config(accounts: true), new NullLogger(), $this->booking(accounts: true));
		self::assertSame(['posted' => 0, 'skipped' => 'the period is not a yyyy-mm month'], $service->postCutoff('adm-1', '2026-Q1'));
		self::assertSame([], $this->journals());

	}//end testPostCutoffReportsWhyItCouldNotPost()

	/**
	 * The nightly executor with the recognition service in its container.
	 *
	 * @param bool $accounts Whether the cut-off accounts are configured.
	 *
	 * @return SoftCloseExecutor
	 */
	private function executor(bool $accounts): SoftCloseExecutor {
		$config  = $this->config(accounts: $accounts);
		$service = new RevenueRecognitionService($this->container(service: null), $config, new NullLogger(), $this->booking(accounts: $accounts));

		return new SoftCloseExecutor($this->container(service: $service), $config, new NullLogger(), $this->store());

	}//end executor()

	/**
	 * The booking over the in-memory store.
	 *
	 * @param bool $accounts Whether the cut-off accounts are configured.
	 *
	 * @return RevenueCutoffBooking
	 */
	private function booking(bool $accounts): RevenueCutoffBooking {
		$location = $this->createConfiguredMock(RegisterLocation::class, ['getRegisterSlug' => 'shillinq']);

		return new RevenueCutoffBooking($this->store(), $this->transitions(), $location, $this->config(accounts: $accounts));

	}//end booking()

	/**
	 * App config: the register slug, and the two accounts when configured.
	 *
	 * @param bool $accounts Whether the cut-off accounts are configured.
	 *
	 * @return IAppConfig
	 */
	private function config(bool $accounts): IAppConfig {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use ($accounts): string {
				return match ($key) {
					RevenueCutoffBooking::ACCRUED_REVENUE_ACCOUNT_KEY => $accounts === true ? self::ACCRUED : '',
					RevenueCutoffBooking::REVENUE_ACCOUNT_KEY => $accounts === true ? self::REVENUE : '',
					default => 'shillinq',
				};
			}
		);

		return $config;

	}//end config()

	/**
	 * A container that serves the recognition service (when given) and otherwise the store.
	 *
	 * @param RevenueRecognitionService|null $service The recognition service.
	 *
	 * @return ContainerInterface
	 */
	private function container(?RevenueRecognitionService $service): ContainerInterface {
		$store     = $this->store();
		$container = $this->createMock(ContainerInterface::class);
		$container->method('has')->willReturnCallback(static fn (string $id): bool => $service !== null && $id === RevenueRecognitionService::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => ($id === RevenueRecognitionService::class && $service !== null) ? $service : $store
		);

		return $container;

	}//end container()

	/**
	 * An in-memory object service with equality filters.
	 *
	 * @return ObjectServiceInterface
	 */
	private function store(): ObjectServiceInterface {
		$store = $this->createMock(ObjectServiceInterface::class);
		$store->method('setRegister')->willReturnSelf();
		$store->method('setSchema')->willReturnCallback(
			function (string|int $schema) use ($store) {
				$this->schema = (string)$schema;
				return $store;
			}
		);
		$store->method('findAll')->willReturnCallback(
			function (array $config = []): array {
				$filters = (array)($config['filters'] ?? []);
				return array_values(
					array_filter(
						($this->rows[$this->schema] ?? []),
						static function (array $row) use ($filters): bool {
							foreach ($filters as $field => $value) {
								if (($row[$field] ?? null) !== $value) {
									return false;
								}
							}

							return true;
						}
					)
				);
			}
		);
		$store->method('saveObject')->willReturnCallback(
			function (array $object, ?ObjectSaveOptions $options = null): ObjectEntityInterface {
				$slug         = (string)($options?->target->schema ?? $this->schema);
				$object['id'] = ($object['id'] ?? (strtolower($slug) . '-' . (++$this->next)));
				$this->rows[$slug][$object['id']] = $object;
				$entity = $this->createMock(ObjectEntityInterface::class);
				$entity->method('jsonSerialize')->willReturn($object);
				return $entity;
			}
		);

		return $store;

	}//end store()

	/**
	 * The transition runner, recording postDirect.
	 *
	 * @return ObjectTransitionRunnerInterface
	 */
	private function transitions(): ObjectTransitionRunnerInterface {
		$transitions = $this->createMock(ObjectTransitionRunnerInterface::class);
		$transitions->method('run')->willReturnCallback(
			function (string $objectId, string $action): void {
				$this->assertSame('postDirect', $action);
				if ($this->failPosting === true) {
					throw new \RuntimeException('postDirect failed');
				}

				$this->posted[] = $objectId;
				$this->rows['JournalEntry'][$objectId]['state'] = 'posted';
			}
		);

		return $transitions;

	}//end transitions()

	/**
	 * The journal entries written, in order.
	 *
	 * @return list<array<string,mixed>>
	 */
	private function journals(): array {
		return array_values($this->rows['JournalEntry'] ?? []);

	}//end journals()

	/**
	 * The ids of the journal entries written, in order.
	 *
	 * @return list<string>
	 */
	private function ids(): array {
		return array_map('strval', array_keys($this->rows['JournalEntry'] ?? []));

	}//end ids()

	/**
	 * Debit account, credit account and amount of an entry.
	 *
	 * @param array<string,mixed> $journal The entry.
	 *
	 * @return array{0: string, 1: string, 2: float}
	 */
	private static function movement(array $journal): array {
		$lines = array_column($journal['lines'], null, 'side');
		return [$lines['debit']['accountNumber'], $lines['credit']['accountNumber'], $lines['debit']['amount']];

	}//end movement()
}//end class
