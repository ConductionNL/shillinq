<?php

/**
 * Unit tests for CbcrFiguresService's fallbacks: a standalone entity, no
 * assessment, unstamped ledger lines, no humaniq headcount.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Cbcr
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/specs/bookkeeping-cbcr-pillar2/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\Shillinq\Tests\Unit\Service\Cbcr;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\Shillinq\Kernel\Contracts\HrmqCostRateAdapterInterface;
use OCA\Shillinq\Service\Cbcr\CbcrFiguresService;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\Shillinq\Support\RegisterSlug;

/**
 * The figures service over a standalone entity whose books are unstamped.
 */
#[CoversClass(CbcrFiguresService::class)]
#[UsesClass(ObjectIdentifier::class)]
#[UsesClass(RegisterSlug::class)]
#[UsesClass(\OCA\Shillinq\Kernel\Exception\CbcrFiguresRefusedException::class)]
final class CbcrFiguresServiceFallbacksTest extends TestCase {
	/**
	 * The in-memory register.
	 *
	 * @var InMemoryObjectServiceStub
	 */
	private InMemoryObjectServiceStub $store;

	/**
	 * The logger mock.
	 *
	 * @var LoggerInterface&\PHPUnit\Framework\MockObject\MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * A standalone entity (its own ultimate parent) with no assessment and
	 * ledger lines that carry neither a result stamp nor a signed amount.
	 *
	 * @param array<string,mixed> $extra    Extra rows per schema.
	 * @param string              $register The configured register slug.
	 * @param bool                $humaniqFails Whether the humaniq slug lookup throws.
	 *
	 * @return CbcrFiguresService
	 */
	private function service(array $extra = [], string $register = 'books', bool $humaniqFails = false): CbcrFiguresService {
		$rows = [
			'GroupEntityRegistry' => [
				['id' => 'ge-solo', 'entityName' => 'Solo B.V.', 'taxResidency' => 'NL', 'administrationId' => 'adm-solo'],
			],
			'Administration' => [['id' => 'adm-solo']],
			'Account' => [
				['id' => 'acc-8000', 'accountNumber' => '8000', 'accountType' => 'revenue', 'cbcrCategory' => 'revenue'],
				['id' => 'acc-4000', 'accountNumber' => '4000', 'accountType' => 'expense', 'cbcrCategory' => 'none'],
				['id' => 'acc-1000', 'accountNumber' => '1000', 'accountType' => 'asset', 'cbcrCategory' => 'none'],
			],
			'GLTransaction' => [
				['id' => 't-sale', 'postingDate' => '2026-03-01', 'state' => 'posted', 'administrationId' => 'adm-solo', 'journalEntryId' => 'je-sale'],
				['id' => 't-cost', 'postingDate' => '2026-04-01', 'state' => 'posted', 'administrationId' => 'adm-solo'],
				['id' => 't-draft', 'postingDate' => '2026-05-01', 'state' => 'draft', 'administrationId' => 'adm-solo'],
			],
			'GLLine' => [
				['id' => 'l1', 'transactionId' => 't-sale', 'accountNumber' => '8000', 'side' => 'credit', 'amount' => 100.0, 'administrationId' => 'adm-solo'],
				['id' => 'l2', 'transactionId' => 't-sale', 'accountNumber' => '1000', 'side' => 'debit', 'amount' => 100.0, 'administrationId' => 'adm-solo'],
				['id' => 'l3', 'transactionId' => 't-cost', 'accountNumber' => '4000', 'side' => 'debit', 'amount' => 30.0, 'administrationId' => 'adm-solo'],
				['id' => 'l4', 'transactionId' => 't-cost', 'accountNumber' => '1000', 'side' => 'credit', 'amount' => 30.0, 'administrationId' => 'adm-solo'],
				['id' => 'l5', 'transactionId' => 't-draft', 'accountNumber' => '8000', 'side' => 'credit', 'amount' => 999.0, 'administrationId' => 'adm-solo'],
			],
		];
		foreach ($extra as $schema => $more) {
			$rows[$schema] = array_merge(($rows[$schema] ?? []), $more);
		}

		$this->store = new InMemoryObjectServiceStub($rows);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($key === 'register' ? $register : $default)
		);
		$humaniq = $this->createMock(HrmqCostRateAdapterInterface::class);
		if ($humaniqFails === true) {
			$humaniq->method('registerSlug')->willThrowException(new RuntimeException('humaniq is not installed'));
		} else {
			$humaniq->method('registerSlug')->willReturn('humaniq');
		}

		$this->logger = $this->createMock(LoggerInterface::class);

		return new CbcrFiguresService($this->store, $appConfig, $humaniq, $this->logger);
	}//end service()

	/**
	 * A standalone entity without an assessment reads the calendar year in
	 * EUR; unstamped lines count when posted, signed by their side, and are
	 * classed by their account type; with no one in humaniq the headcount is
	 * the method "entered", and an intercompany journal makes revenue related.
	 *
	 * @return void
	 */
	public function testAStandaloneEntityFallsBackEverywhere(): void {
		$service = $this->service(
			[
				'IntercompanyJournalEntry' => [
					['id' => 'ic-1', 'sourceAdministrationId' => 'adm-solo', 'sourceJournalEntryId' => 'je-sale'],
					['id' => 'ic-2', 'destinationAdministrationId' => 'adm-solo', 'destinationJournalEntryId' => ''],
				],
				'CbcrEntityFigures' => [
					['id' => 'fig-old', 'entity' => 'ge-solo', 'fiscalYear' => 2026, 'numberOfEmployees' => 12],
				],
			]
		);

		$figures = $service->readFromBooks('ge-solo', 2026, new DateTimeImmutable('2027-01-15T00:00:00+00:00'));

		$this->assertSame('EUR', $figures['currency']);
		$this->assertSame(0.0, $figures['unrelatedPartyRevenue']);
		$this->assertSame(100.0, $figures['relatedPartyRevenue']);
		$this->assertSame(70.0, $figures['profitBeforeTax']);
		$this->assertSame(12, $figures['numberOfEmployees']);
		$this->assertSame('entered', $figures['employeeMethod']);
		$this->assertSame([], $figures['topCounterparties']);
		$this->assertSame('fig-old', $figures['id']);
	}//end testAStandaloneEntityFallsBackEverywhere()

	/**
	 * Without an intercompany entry the same sale is unrelated revenue, and an
	 * unreadable humaniq is logged and read as no headcount.
	 *
	 * @return void
	 */
	public function testAnUnreadableHumaniqIsLoggedAndRevenueIsUnrelated(): void {
		$service = $this->service([], '', true);
		$this->logger->expects($this->once())->method('info')->with(
			'CbcrFiguresService: humaniq headcount not readable',
			['exception' => 'humaniq is not installed']
		);

		$figures = $service->readFromBooks('ge-solo', 2026);

		$this->assertSame(100.0, $figures['unrelatedPartyRevenue']);
		$this->assertSame(0.0, $figures['relatedPartyRevenue']);
		$this->assertNull($figures['numberOfEmployees']);
		$this->assertSame('entered', $figures['employeeMethod']);
		$this->assertSame('shillinq', $this->store->getCurrentRegisterEntity()?->getSlug(), 'an empty register setting falls back to shillinq');
	}//end testAnUnreadableHumaniqIsLoggedAndRevenueIsUnrelated()

	/**
	 * An entity whose ultimate parent keeps no books presents in EUR, whatever
	 * its own administration's currency.
	 *
	 * @return void
	 */
	public function testAParentWithoutBooksPresentsInEur(): void {
		$service = $this->service(
			[
				'GroupEntityRegistry' => [
					['id' => 'ge-top', 'entityName' => 'Top', 'taxResidency' => 'NL'],
					['id' => 'ge-sub', 'entityName' => 'Sub', 'taxResidency' => 'NL', 'ultimateParentEntity' => 'ge-top', 'administrationId' => 'adm-solo'],
				],
			]
		);

		$figures = $service->readFromBooks('ge-sub', 2026);

		$this->assertSame('EUR', $figures['currency']);
		$this->assertSame('ge-sub', $figures['entity']);
	}//end testAParentWithoutBooksPresentsInEur()

	/**
	 * An unknown entity is refused.
	 *
	 * @return void
	 */
	public function testAnUnknownEntityIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Unknown group entity: ge-nobody');
		$this->service()->readFromBooks('ge-nobody', 2026);
	}//end testAnUnknownEntityIsRefused()

	/**
	 * Summarising for an unknown ultimate parent is refused.
	 *
	 * @return void
	 */
	public function testSummarisingAnUnknownParentIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Unknown ultimate parent entity: ge-nobody');
		$this->service()->summarise('ge-nobody', 2026);
	}//end testSummarisingAnUnknownParentIsRefused()
}//end class
