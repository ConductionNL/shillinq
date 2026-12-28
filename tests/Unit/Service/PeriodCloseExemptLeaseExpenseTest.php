<?php

/**
 * PeriodCloseExemptLeaseExpenseTest — closing a period books its exempt-lease expense first.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Kernel\Exception\PeriodCloseException;
use OCA\Shillinq\Service\ExemptLeaseAccountMissingException;
use OCA\Shillinq\Service\ExemptLeaseExpenseBooking;
use OCA\Shillinq\Service\PeriodCloseService;
use OCA\Shillinq\Service\SuspenseAgeingService;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCA\Shillinq\Support\RegisterSlug;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Covers the exempt-lease step of OCA\Shillinq\Service\PeriodCloseService.
 */
#[CoversClass(PeriodCloseService::class)]
#[UsesClass(ExemptLeaseAccountMissingException::class)]
#[UsesClass(PeriodCloseException::class)]
#[UsesClass(RegisterSlug::class)]
final class PeriodCloseExemptLeaseExpenseTest extends TestCase {

	/**
	 * The register.
	 *
	 * @var InMemoryObjectServiceStub
	 */
	private InMemoryObjectServiceStub $store;

	/**
	 * Seed a first quarter that is being closed.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->store = new InMemoryObjectServiceStub(
			data: [
				'FiscalPeriod' => [
					[
						'id'                 => 'fp-2026-Q1',
						'periodId'           => '2026-Q1',
						'administrationId'   => 'adm-1',
						'startDate'          => '2026-01-01',
						'endDate'            => '2026-03-31',
						'fiscalYear'         => 2026,
						'state'              => 'closing',
						'taskChecklistItems' => [],
						'reopenedHistory'    => [],
					],
				],
			]
		);
	}//end setUp()

	/**
	 * The period-close service with the given booking step.
	 *
	 * @param ExemptLeaseExpenseBooking $booking The booking step.
	 *
	 * @return PeriodCloseService
	 */
	private function periodClose(ExemptLeaseExpenseBooking $booking): PeriodCloseService {
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturn('shillinq');
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('isInGroup')->willReturn(true);
		$ageing = $this->createMock(originalClassName: SuspenseAgeingService::class);
		$ageing->method('hasUnresolvedItems')->willReturn(false);

		return new PeriodCloseService(
			appConfig: $config,
			groupManager: $groups,
			suspenseAgeing: $ageing,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			objectService: $this->store,
			exemptLeaseExpense: $booking,
		);
	}//end periodClose()

	/**
	 * Closing a quarter books the exempt-lease expense of each of its three months, then closes it.
	 *
	 * @return void
	 */
	public function testClosingAQuarterBooksEachMonth(): void {
		$months  = [];
		$booking = $this->createMock(originalClassName: ExemptLeaseExpenseBooking::class);
		$booking->method('bookMonth')->willReturnCallback(
			static function (string $administrationId, string $month) use (&$months): array {
				$months[] = $administrationId.' '.$month;
				return [];
			}
		);

		$closed = $this->periodClose(booking: $booking)->closePeriod(periodId: '2026-Q1', administrationId: 'adm-1', userId: 'alice');

		self::assertSame(expected: 'closed', actual: $closed['state']);
		self::assertSame(expected: ['adm-1 2026-01', 'adm-1 2026-02', 'adm-1 2026-03'], actual: $months);
	}//end testClosingAQuarterBooksEachMonth()

	/**
	 * Scenario: without the expense account the close is refused with the error the spec names.
	 *
	 * @return void
	 */
	public function testMissingExpenseAccountRefusesTheClose(): void {
		$booking = $this->createMock(originalClassName: ExemptLeaseExpenseBooking::class);
		$booking->method('bookMonth')->willThrowException(new ExemptLeaseAccountMissingException(subtype: 'short-term-lease-expense'));

		try {
			$this->periodClose(booking: $booking)->closePeriod(periodId: '2026-Q1', administrationId: 'adm-1', userId: 'alice');
			self::fail(message: 'The close must be refused while the expense account is missing.');
		} catch (PeriodCloseException $e) {
			self::assertStringContainsString(needle: 'GL account for short-term lease expense not found', haystack: $e->getMessage());
		}

		$period = (array) $this->store->setSchema('FiscalPeriod')->findAll()[0];
		self::assertSame(expected: 'closing', actual: $period['state']);
	}//end testMissingExpenseAccountRefusesTheClose()
}//end class
