<?php

/**
 * Unit tests for RecurringInvoiceGenerator (recurring-invoicing).
 *
 * Covers the testable core of REQ-RIN-002/003/004:
 *  - token expansion ({period}/{month}/{year}, en + nl localization);
 *  - nextRunDate month-end clamping (invoiceDay 31 across Feb/Apr) and the
 *    "clamp does not stick" rule;
 *  - due-period derivation across the five cadences;
 *  - a due profile generates one ordinary ARInvoice with provenance fields
 *    and standard inclusive BTW;
 *  - idempotent regeneration on the (profile, billingPeriod) key;
 *  - a cancelled invoice unblocks regeneration;
 *  - occurrence-count ending decrements + ends the profile.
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
 * @spec openspec/changes/recurring-invoicing/specs/recurring-invoicing/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\RecurringInvoiceGenerator;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

require_once __DIR__ . '/InMemoryObjectService.php';

/**
 * RecurringInvoiceGenerator unit tests.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class RecurringInvoiceGeneratorTest extends TestCase {
	/**
	 * Build a generator wired to an in-memory ObjectService.
	 *
	 * @param InMemoryObjectService $os The stub.
	 *
	 * @return RecurringInvoiceGenerator
	 */
	private function makeGenerator(InMemoryObjectService $os): RecurringInvoiceGenerator {
		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willReturn($os);

		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = ''): string {
				return $default;
			}
		);

		return new RecurringInvoiceGenerator(
			container: $container,
			appConfig: $appConfig,
			logger: $this->createStub(LoggerInterface::class),
		);

	}//end makeGenerator()

	/**
	 * A monthly hosting profile fixture.
	 *
	 * @param array<string,mixed> $overrides Field overrides.
	 *
	 * @return array<string,mixed>
	 */
	private function profile(array $overrides = []): array {
		return array_merge(
			[
				'id' => 'prof-1',
				'name' => 'Hosting Acme',
				'customerReference' => 'contact:acme',
				'frequency' => 'monthly',
				'interval' => 1,
				'invoiceDay' => 1,
				'startDate' => '2027-01-01',
				'issueMode' => 'draft-for-review',
				'deliveryChannel' => 'email',
				'paymentTermsDays' => 30,
				'status' => 'active',
				'currency' => 'EUR',
				'lines' => [
					[
						'description' => 'Hosting {month} {year}',
						'quantity' => 1,
						'unitPrice' => 99.0,
						'vatCode' => 21,
					],
				],
			],
			$overrides
		);

	}//end profile()

	/**
	 * Token expansion localizes the month name to the document language.
	 *
	 * @return void
	 */
	public function testTokenExpansionLocalized(): void {
		$this->assertSame(
			'Hosting January 2027',
			RecurringInvoiceGenerator::expandTokens('Hosting {month} {year}', '2027-01-15', 'en')
		);
		$this->assertSame(
			'Hosting januari 2027',
			RecurringInvoiceGenerator::expandTokens('Hosting {month} {year}', '2027-01-15', 'nl')
		);
		$this->assertSame(
			'Period: March 2027',
			RecurringInvoiceGenerator::expandTokens('Period: {period}', '2027-03-01', 'en')
		);

	}//end testTokenExpansionLocalized()

	/**
	 * The invoiceDay 31 clamps to the last day of short months and does not stick.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/recurring-invoicing/spec.md#scenario-invoice-day-31-clamps-in-short-months
	 * @spec openspec/specs/recurring-invoicing/spec.md#scenario-clamped-month-does-not-stick
	 */
	public function testNextRunDateClampsAndDoesNotStick(): void {
		// Last generated Jan 2027 → next monthly run clamps invoiceDay 31 to
		// 2027-02-28.
		$this->assertSame(
			'2027-02-28',
			RecurringInvoiceGenerator::nextRunDate(['frequency' => 'monthly', 'interval' => 1, 'invoiceDay' => 31], '2027-01-01', '2027-01')
		);
		// After Feb the clamp must not stick: Feb 2027 → 2027-03-31.
		$this->assertSame(
			'2027-03-31',
			RecurringInvoiceGenerator::nextRunDate(['frequency' => 'monthly', 'interval' => 1, 'invoiceDay' => 31], '2027-01-01', '2027-02')
		);
		// April is 30 days → clamp to 2027-04-30.
		$this->assertSame(
			'2027-04-30',
			RecurringInvoiceGenerator::nextRunDate(['frequency' => 'monthly', 'interval' => 1, 'invoiceDay' => 31], '2027-01-01', '2027-03')
		);

	}//end testNextRunDateClampsAndDoesNotStick()

	/**
	 * Cadence multipliers advance the right number of months / weeks.
	 *
	 * @return void
	 */
	public function testNextRunDateCadences(): void {
		$this->assertSame(
			'2027-04-01',
			RecurringInvoiceGenerator::nextRunDate(['frequency' => 'quarterly', 'interval' => 1, 'invoiceDay' => 1], '2027-01-01', '2027-01')
		);
		$this->assertSame(
			'2027-07-01',
			RecurringInvoiceGenerator::nextRunDate(['frequency' => 'semi-annually', 'interval' => 1, 'invoiceDay' => 1], '2027-01-01', '2027-01')
		);
		$this->assertSame(
			'2028-01-01',
			RecurringInvoiceGenerator::nextRunDate(['frequency' => 'annually', 'interval' => 1, 'invoiceDay' => 1], '2027-01-01', '2027-01')
		);
		$this->assertSame(
			'2027-03-01',
			RecurringInvoiceGenerator::nextRunDate(['frequency' => 'monthly', 'interval' => 2, 'invoiceDay' => 1], '2027-01-01', '2027-01')
		);
		$this->assertSame(
			'2027-01-15',
			RecurringInvoiceGenerator::nextRunDate(['frequency' => 'weekly', 'interval' => 2, 'invoiceDay' => 1], '2027-01-01', '2027-01')
		);

	}//end testNextRunDateCadences()

	/**
	 * A due profile generates one ordinary ARInvoice with provenance fields
	 * and standard inclusive BTW, and advances nextRunDate one month.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/recurring-invoicing/spec.md#scenario-due-profile-generates-one-ordinary-invoice
	 */
	public function testDueProfileGeneratesOrdinaryInvoice(): void {
		$os = new InMemoryObjectService();
		$generator = $this->makeGenerator($os);

		$result = $generator->generateForProfile($this->profile());

		$this->assertTrue($result['created']);
		$this->assertSame('2027-01', $result['billingPeriod']);

		$invoice = $result['invoice'];
		$this->assertSame('prof-1', $invoice['recurringProfileId']);
		$this->assertSame('2027-01', $invoice['billingPeriod']);
		$this->assertSame('draft', $invoice['lifecycleState']);
		$this->assertSame('contact:acme', $invoice['customerId']);
		$this->assertSame('2027-01-01', $invoice['invoiceDate']);
		$this->assertSame('2027-01-31', $invoice['dueDate']);
		$this->assertSame(99.0, $invoice['netAmount']);
		// 99.00 * 21% = 20.79 by the standard engine.
		$this->assertSame(20.79, $invoice['vatAmount']);
		$this->assertSame(119.79, $invoice['grossAmount']);
		$this->assertSame('Hosting January 2027', $invoice['invoiceLines'][0]['itemName']);

		// Profile advanced one month.
		$this->assertSame('2027-01', $result['profile']['lastBillingPeriod']);
		$this->assertSame('2027-02-01', $result['profile']['nextRunDate']);
		$this->assertSame('ok', $result['profile']['lastRunStatus']);

	}//end testDueProfileGeneratesOrdinaryInvoice()

	/**
	 * A profile linked to its CustomerMaster bills that customer; an unlinked
	 * one keeps billing its contact reference (sales-cancellation, REQ-SCX-003).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-sales-cancellation/tasks.md
	 */
	public function testTheGeneratedInvoiceBillsTheLinkedCustomer(): void {
		$payload = static fn (array $profile): array => RecurringInvoiceGenerator::buildArInvoicePayload(
			profile: $profile,
			profileId: 'prof-1',
			dates: [
				'billingPeriod' => '2026-10',
				'periodStart' => '2026-10-01',
				'issueDate' => '2026-10-01',
				'dueDate' => '2026-10-31',
				'language' => 'nl',
			]
		);

		$this->assertSame('cm-42', $payload($this->profile(['customerMasterId' => ' cm-42 ']))['customerId']);
		$this->assertSame('contact:acme', $payload($this->profile())['customerId']);
		$this->assertSame('contact:acme', $payload($this->profile(['customerMasterId' => '']))['customerId']);
	}//end testTheGeneratedInvoiceBillsTheLinkedCustomer()

	/**
	 * A generated invoice carries its lines as `invoiceLines` in the EN 16931
	 * shape ARInvoice declares. The former `lines` was dropped by OpenRegister,
	 * so every generated invoice arrived without lines (REQ-RIN-009).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/arinvoice-lines-and-portal-amounts/specs/recurring-invoicing/spec.md#requirement-req-rin-009-a-generated-invoice-shall-carry-its-lines-as-invoicelines
	 */
	public function testTheGeneratedInvoiceCarriesItsLinesAsInvoiceLines(): void {
		$payload = RecurringInvoiceGenerator::buildArInvoicePayload(
			profile: $this->profile(
				[
					'lines' => [
						['description' => 'Retainer {month}', 'quantity' => 1, 'unitPrice' => 500.0, 'vatCode' => 21, 'revenueAccount' => '8000'],
						['description' => 'Export levy', 'quantity' => 2, 'unitPrice' => 12.5, 'vatCode' => 0],
					],
				]
			),
			profileId: 'prof-1',
			dates: [
				'billingPeriod' => '2026-10',
				'periodStart' => '2026-10-01',
				'issueDate' => '2026-10-01',
				'dueDate' => '2026-10-31',
				'language' => 'nl',
			]
		);

		$this->assertArrayNotHasKey('lines', $payload);
		$this->assertSame('2026-10-31', $payload['dueDate']);
		$this->assertSame(
			[
				'lineId' => '1',
				'itemName' => 'Retainer oktober',
				'quantity' => 1.0,
				'unitCode' => 'C62',
				'netPrice' => 500.0,
				'netAmount' => 500.0,
				'vatRate' => 21,
				'vatCategory' => 'S',
				'glAccount' => '8000',
			],
			$payload['invoiceLines'][0]
		);
		$this->assertNull($payload['invoiceLines'][1]['glAccount']);
		$this->assertSame('Z', $payload['invoiceLines'][1]['vatCategory']);
		$this->assertSame(25.0, $payload['invoiceLines'][1]['netAmount']);
		$this->assertSame(525.0, $payload['netAmount']);
		$this->assertSame(105.0, $payload['vatAmount']);
		$this->assertSame(630.0, $payload['grossAmount']);
	}//end testTheGeneratedInvoiceCarriesItsLinesAsInvoiceLines()

	/**
	 * Scenario "A monthly retainer invoice keeps its line": one retainer line in Dutch for 2026-10.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/recurring-invoicing/spec.md#scenario-a-monthly-retainer-invoice-keeps-its-line
	 */
	public function testAMonthlyRetainerInvoiceKeepsItsLine(): void {
		$payload = RecurringInvoiceGenerator::buildArInvoicePayload(
			profile: $this->profile(
				[
					'lines' => [
						['description' => 'Retainer {month}', 'quantity' => 1, 'unitPrice' => 500.0, 'vatCode' => 21],
					],
				]
			),
			profileId: 'prof-1',
			dates: [
				'billingPeriod' => '2026-10',
				'periodStart' => '2026-10-01',
				'issueDate' => '2026-10-01',
				'dueDate' => '2026-10-31',
				'language' => 'nl',
			]
		);

		$this->assertArrayNotHasKey('lines', $payload);
		$this->assertCount(1, $payload['invoiceLines']);
		$line = $payload['invoiceLines'][0];
		$this->assertSame('Retainer oktober', $line['itemName']);
		$this->assertSame(500.0, $line['netPrice']);
		$this->assertSame(500.0, $line['netAmount']);
		$this->assertSame(21, $line['vatRate']);
		$this->assertSame('S', $line['vatCategory']);
		$this->assertSame(500.0, $payload['netAmount']);
		$this->assertSame(105.0, $payload['vatAmount']);
		$this->assertSame(605.0, $payload['grossAmount']);
	}//end testAMonthlyRetainerInvoiceKeepsItsLine()

	/**
	 * Auto-issue profiles produce an issued (not draft) invoice.
	 *
	 * @return void
	 */
	public function testAutoIssueProducesIssuedInvoice(): void {
		$os = new InMemoryObjectService();
		$generator = $this->makeGenerator($os);

		$result = $generator->generateForProfile(
			$this->profile(['issueMode' => 'auto-issue'])
		);

		$this->assertSame('issued', $result['invoice']['lifecycleState']);

	}//end testAutoIssueProducesIssuedInvoice()

	/**
	 * Regeneration for the same (profile, period) is a no-op (idempotent).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/recurring-invoicing/spec.md#scenario-double-fired-job-generates-nothing-twice
	 */
	public function testRegenerationIsIdempotent(): void {
		$os = new InMemoryObjectService();
		$generator = $this->makeGenerator($os);
		$profile = $this->profile();

		$first = $generator->generateForProfile($profile);
		$this->assertTrue($first['created']);

		// Re-run with the ORIGINAL (un-advanced) profile — same billingPeriod
		// key — must find the existing invoice and not create another.
		$second = $generator->generateForProfile($profile);
		$this->assertFalse($second['created']);
		$this->assertSame($first['invoice']['id'], $second['invoice']['id']);
		$this->assertCount(1, $os->dump('ARInvoice'));

	}//end testRegenerationIsIdempotent()

	/**
	 * A cancelled invoice for the period unblocks regeneration.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/recurring-invoicing/spec.md#scenario-cancelled-invoice-allows-regeneration
	 * @spec openspec/specs/recurring-invoicing/spec.md#scenario-a-regenerated-invoice-after-a-cancellation-gets-its-own-number
	 */
	public function testCancelledInvoiceUnblocksRegeneration(): void {
		$os = new InMemoryObjectService();
		$os->seed(
			'ARInvoice',
			[
				[
					'id' => 'inv-cancelled',
					'recurringProfileId' => 'prof-1',
					'billingPeriod' => '2027-01',
					'lifecycleState' => 'cancelled',
				],
			]
		);
		$generator = $this->makeGenerator($os);

		$result = $generator->generateForProfile($this->profile());
		$this->assertTrue($result['created']);
		$this->assertNotSame('inv-cancelled', $result['invoice']['id']);
		// The regenerated invoice gets its own number, not the cancelled one's (REQ-RIN-010).
		$this->assertStringEndsWith('-02', $result['invoice']['invoiceNumber']);
		$this->assertSame('2027-01', $result['invoice']['periodId']);

	}//end testCancelledInvoiceUnblocksRegeneration()

	/**
	 * The occurrenceCount ending: the last occurrence ends the profile.
	 *
	 * @return void
	 */
	public function testOccurrenceCountEndsProfile(): void {
		$os = new InMemoryObjectService();
		$generator = $this->makeGenerator($os);

		$result = $generator->generateForProfile(
			$this->profile(['remainingOccurrences' => 1])
		);

		$this->assertSame(0, $result['profile']['remainingOccurrences']);
		$this->assertSame('ended', $result['profile']['status']);

	}//end testOccurrenceCountEndsProfile()

	/**
	 * The first due period for a never-generated profile is its start period.
	 *
	 * @return void
	 */
	public function testDueBillingPeriodFirstRun(): void {
		$this->assertSame('2027-01', RecurringInvoiceGenerator::dueBillingPeriod($this->profile()));
		$this->assertSame(
			'2027-02',
			RecurringInvoiceGenerator::dueBillingPeriod($this->profile(['lastBillingPeriod' => '2027-01']))
		);

	}//end testDueBillingPeriodFirstRun()

	/**
	 * A profile without an id is refused.
	 *
	 * @return void
	 */
	public function testAProfileWithoutAnIdIsRefused(): void {
		$generator = $this->makeGenerator(new InMemoryObjectService());

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('RecurringInvoiceProfile is missing an id');
		$generator->generateForProfile($this->profile(['id' => '']));

	}//end testAProfileWithoutAnIdIsRefused()

	/**
	 * runScheduled generates only due active profiles and survives a failing one.
	 *
	 * @return void
	 */
	public function testRunScheduledGeneratesDueProfilesOnly(): void {
		$os = new class extends InMemoryObjectService {
			/**
			 * @param array<string,mixed> $data Record body.
			 *
			 * @return array<string,mixed>
			 */
			public function saveObject(array $data): array {
				if (($data['recurringProfileId'] ?? '') === 'boom') {
					throw new \RuntimeException('write refused');
				}

				return parent::saveObject($data);
			}
		};
		$os->seed('RecurringInvoiceProfile', [
			$this->profile(['id' => 'due', 'nextRunDate' => '2027-01-01']),
			$this->profile(['id' => 'future', 'nextRunDate' => '2027-02-01']),
			$this->profile(['id' => 'unscheduled']),
			$this->profile(['id' => 'paused', 'status' => 'paused', 'nextRunDate' => '2027-01-01']),
			$this->profile(['id' => 'ended', 'status' => 'ended', 'nextRunDate' => '2027-01-01']),
		]);
		$os->seed('RecurringInvoiceProfile', [
			$this->profile(['id' => 'boom', 'nextRunDate' => '2027-01-01']),
		]);
		$generator = $this->makeGenerator($os);

		$results = $generator->runScheduled('2027-01-15');

		$this->assertCount(1, $results);
		$this->assertSame('due', $results[0]['invoice']['recurringProfileId']);
		$this->assertTrue($results[0]['created']);
		$this->assertCount(1, $os->dump('ARInvoice'));

	}//end testRunScheduledGeneratesDueProfilesOnly()

	/**
	 * Three missed periods after an outage: one scheduled run issues exactly one
	 * of them (REQ-RIN-004, "Auto-issue catch-up is bounded"). The later periods
	 * wait for the following runs and are never mass-issued in one go.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/recurring-invoicing/spec.md#scenario-auto-issue-catch-up-is-bounded
	 */
	public function testAutoIssueCatchUpIsBoundedToOnePeriodPerRun(): void {
		$os = new InMemoryObjectService();
		$os->seed('RecurringInvoiceProfile', [
			$this->profile(['id' => 'late', 'issueMode' => 'auto-issue', 'nextRunDate' => '2027-01-01']),
		]);
		$generator = $this->makeGenerator($os);

		$first = $generator->runScheduled('2027-04-15');

		$this->assertCount(1, $first);
		$this->assertSame('2027-01', $first[0]['billingPeriod']);
		$this->assertSame('issued', $first[0]['invoice']['lifecycleState']);
		$this->assertCount(1, $os->dump('ARInvoice'));
		$this->assertSame('2027-02-01', $first[0]['profile']['nextRunDate']);

	}//end testAutoIssueCatchUpIsBoundedToOnePeriodPerRun()

	/**
	 * A paused profile generates nothing however many runs pass, and its
	 * nextRunDate stays frozen (REQ-RIN-005, "Pause stops generation").
	 *
	 * @return void
	 *
	 * @spec openspec/specs/recurring-invoicing/spec.md#scenario-pause-stops-generation
	 */
	public function testAPausedProfileGeneratesNothingAndKeepsItsNextRunDate(): void {
		$os = new InMemoryObjectService();
		$os->seed('RecurringInvoiceProfile', [
			$this->profile(['id' => 'resting', 'status' => 'paused', 'nextRunDate' => '2027-02-01']),
		]);
		$generator = $this->makeGenerator($os);

		$this->assertSame([], $generator->runScheduled('2027-02-01'));
		$this->assertSame([], $generator->runScheduled('2027-03-01'));
		$this->assertSame([], $os->dump('ARInvoice'));
		$kept = $os->dump('RecurringInvoiceProfile');
		$this->assertSame('2027-02-01', array_values($kept)[0]['nextRunDate']);

	}//end testAPausedProfileGeneratesNothingAndKeepsItsNextRunDate()

	/**
	 * A failing ObjectService lookup yields an empty run, not an exception.
	 *
	 * @return void
	 */
	public function testRunScheduledReturnsNothingWhenTheStoreIsDown(): void {
		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('down'));
		$appConfig = $this->createStub(IAppConfig::class);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')
			->with('RecurringInvoiceGenerator: failed to query OpenRegister', $this->callback(static fn (array $c): bool => $c['schema'] === 'RecurringInvoiceProfile' && $c['exception'] === 'down'));
		$generator = new RecurringInvoiceGenerator(container: $container, appConfig: $appConfig, logger: $logger);

		$this->assertSame([], $generator->runScheduled('2027-01-15'));

	}//end testRunScheduledReturnsNothingWhenTheStoreIsDown()

	/**
	 * Malformed dates fall back instead of throwing.
	 *
	 * @return void
	 */
	public function testMalformedDatesFallBack(): void {
		$today = (new \DateTimeImmutable('today'));

		$this->assertSame('Hosting {month}', RecurringInvoiceGenerator::expandTokens('Hosting {month}', 'soon', 'en'));
		$this->assertSame($today->format('Y-m'), RecurringInvoiceGenerator::dueBillingPeriod(['startDate' => 'nope']));
		$this->assertSame('2027-03', RecurringInvoiceGenerator::dueBillingPeriod(['startDate' => '2027-03']));
		$this->assertSame('garbled', RecurringInvoiceGenerator::dueBillingPeriod(['lastBillingPeriod' => 'garbled']));
		$this->assertSame($today->format('Y-m-d'), RecurringInvoiceGenerator::periodStartDate('nope'));
		$this->assertSame($today->format('Y-m-d'), RecurringInvoiceGenerator::clampedInvoiceDate(['invoiceDay' => 5], 'nope'));
		$this->assertSame('not-a-date', RecurringInvoiceGenerator::addDays('not-a-date', 3));

	}//end testMalformedDatesFallBack()

	/**
	 * nextRunDate for a schedule that has not generated yet, weekly bases and
	 * unparseable inputs.
	 *
	 * @return void
	 */
	public function testNextRunDateFirstRunWeeklyAndMalformed(): void {
		// No period generated: the start period's clamped invoice day.
		$this->assertSame('2027-02-28', RecurringInvoiceGenerator::nextRunDate(['frequency' => 'monthly', 'interval' => 1, 'invoiceDay' => 31], '2027-02-10', ''));
		// Weekly first run: the literal start date.
		$this->assertSame('2027-02-10', RecurringInvoiceGenerator::nextRunDate(['frequency' => 'weekly', 'interval' => 1, 'invoiceDay' => 31], '2027-02-10', ''));
		// Unparseable start date: no run date.
		$this->assertSame('', RecurringInvoiceGenerator::nextRunDate(['frequency' => 'monthly', 'interval' => 1, 'invoiceDay' => 1], 'nope', ''));
		// Weekly with a day-shaped last period advances from that day.
		$this->assertSame('2027-03-15', RecurringInvoiceGenerator::nextRunDate(['frequency' => 'weekly', 'interval' => 2, 'invoiceDay' => 1], '2027-01-01', '2027-03-01'));
		// Weekly with neither a parseable start nor a day-shaped key.
		$this->assertSame('', RecurringInvoiceGenerator::nextRunDate(['frequency' => 'weekly', 'interval' => 1, 'invoiceDay' => 1], 'nope', '2027-03'));
		// Month-based with an unparseable last period.
		$this->assertSame('', RecurringInvoiceGenerator::nextRunDate(['frequency' => 'monthly', 'interval' => 1, 'invoiceDay' => 1], '2027-01-01', 'garbled'));
		// An unknown cadence steps one month per interval.
		$this->assertSame('2027-03-01', RecurringInvoiceGenerator::nextRunDate(['frequency' => 'fortnightly', 'interval' => 2, 'invoiceDay' => 1], '2027-01-01', '2027-01'));

	}//end testNextRunDateFirstRunWeeklyAndMalformed()

}//end class
