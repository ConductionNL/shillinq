<?php

/**
 * Missed period hold test
 *
 * An auto-issue profile that missed several periods issues the newest and holds the older ones
 * (REQ-RIN-004, shillinq#4474).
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
 * @spec openspec/specs/recurring-invoicing/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\MissedPeriodHold;
use OCA\Shillinq\Service\RecurringInvoiceGenerator;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

require_once __DIR__ . '/InMemoryObjectService.php';

/**
 * Pins what the scheduled run issues and holds after an outage.
 */
// phpcs:disable CustomSniffs.Functions.NamedParameters
final class MissedPeriodHoldTest extends TestCase {

	/**
	 * A monthly profile whose first period was never issued.
	 *
	 * @param array<string,mixed> $overrides Field overrides.
	 *
	 * @return array<string,mixed>
	 */
	private function profile(array $overrides = []): array {
		return array_merge(
			[
				'id' => 'prof-1',
				'customerReference' => 'contact:acme',
				'frequency' => 'monthly',
				'interval' => 1,
				'invoiceDay' => 1,
				'startDate' => '2027-01-01',
				'nextRunDate' => '2027-01-01',
				'issueMode' => 'auto-issue',
				'paymentTermsDays' => 30,
				'status' => 'active',
				'currency' => 'EUR',
				'lines' => [['description' => 'Hosting {month} {year}', 'quantity' => 1, 'unitPrice' => 99.0, 'vatCode' => 21]],
			],
			$overrides
		);

	}//end profile()

	/**
	 * The generator on an in-memory store.
	 *
	 * @param InMemoryObjectService $os The store.
	 *
	 * @return RecurringInvoiceGenerator
	 */
	private function generator(InMemoryObjectService $os): RecurringInvoiceGenerator {
		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willReturn($os);
		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $default
		);

		return new RecurringInvoiceGenerator(container: $container, appConfig: $appConfig, logger: $this->createStub(LoggerInterface::class));

	}//end generator()

	/**
	 * Three missed periods: one is issued, the two older are held, and a later run issues nothing.
	 *
	 * @return void
	 */
	public function testOneMissedPeriodIsIssuedAndTheOlderTwoAreHeld(): void {
		$os = new InMemoryObjectService();
		$os->seed('RecurringInvoiceProfile', [$this->profile()]);
		$generator = $this->generator($os);

		$results = $generator->runScheduled('2027-03-15');

		self::assertCount(1, $results);
		self::assertSame('2027-03', $results[0]['billingPeriod']);
		self::assertCount(1, $os->dump('ARInvoice'));
		$profile = $os->dump('RecurringInvoiceProfile')[0];
		self::assertSame('2027-03', $profile['lastBillingPeriod']);
		self::assertSame('2027-04-01', $profile['nextRunDate']);
		self::assertSame(
			[
				['billingPeriod' => '2027-01', 'periodStart' => '2027-01-01', 'periodEnd' => '2027-01-31', 'heldAt' => '2027-03-15'],
				['billingPeriod' => '2027-02', 'periodStart' => '2027-02-01', 'periodEnd' => '2027-02-28', 'heldAt' => '2027-03-15'],
			],
			$profile['heldPeriods']
		);

		self::assertSame([], $generator->runScheduled('2027-03-20'));
		self::assertCount(1, $os->dump('ARInvoice'));
		self::assertCount(2, $os->dump('RecurringInvoiceProfile')[0]['heldPeriods']);

	}//end testOneMissedPeriodIsIssuedAndTheOlderTwoAreHeld()

	/**
	 * A profile with one due period holds nothing.
	 *
	 * @return void
	 */
	public function testASinglePeriodHoldsNothing(): void {
		$profile = $this->profile();

		self::assertSame($profile, MissedPeriodHold::apply($profile, '2027-01-15'));

	}//end testASinglePeriodHoldsNothing()

	/**
	 * A draft-for-review profile keeps catching up through its drafts.
	 *
	 * @return void
	 */
	public function testADraftProfileIsLeftAlone(): void {
		$profile = $this->profile(['issueMode' => 'draft-for-review']);

		self::assertSame($profile, MissedPeriodHold::apply($profile, '2027-06-15'));

	}//end testADraftProfileIsLeftAlone()

	/**
	 * Periods already held stay on the list when more are held.
	 *
	 * @return void
	 */
	public function testEarlierHeldPeriodsStay(): void {
		$earlier = ['billingPeriod' => '2026-11', 'periodStart' => '2026-11-01', 'periodEnd' => '2026-11-30', 'heldAt' => '2026-12-15'];
		$held = MissedPeriodHold::apply($this->profile(['heldPeriods' => [$earlier]]), '2027-02-15');

		self::assertSame('2027-01', $held['heldPeriods'][1]['billingPeriod']);
		self::assertSame($earlier, $held['heldPeriods'][0]);
		self::assertSame('2027-01', $held['lastBillingPeriod']);

	}//end testEarlierHeldPeriodsStay()
}
