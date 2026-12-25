<?php

/**
 * The ledenraadpleging export of the rekenkamer audit pack (REQ-REK-003).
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
 * @spec openspec/specs/bookkeeping-rekenkamer-audit-pack/spec.md#requirement-council-members-get-the-posted-transactions-of-a-period-without-personal-details-req-rek-003
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\CouncilExportService;
use OCA\Shillinq\Service\Relation\RelationRecords;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/bookkeeping-rekenkamer-audit-pack/spec.md#requirement-council-members-get-the-posted-transactions-of-a-period-without-personal-details-req-rek-003
 */
final class CouncilExportServiceTest extends TestCase {

	private const SALARY = 'Salaris Jan Bakker maart 2026';

	private static function transactions(): array {
		return [
			['id' => 'tx-1', 'transactionNumber' => 'T1', 'postingDate' => '2026-03-25', 'currency' => 'EUR', 'description' => self::SALARY, 'sourceReference' => 'PAY-0042', 'state' => 'posted'],
			['id' => 'tx-2', 'transactionNumber' => 'T2', 'postingDate' => '2026-03-26', 'currency' => 'EUR', 'description' => '', 'sourceReference' => null, 'state' => 'posted'],
		];
	}

	private static function lines(): array {
		return [
			['transactionId' => 'tx-1', 'lineNumber' => 2, 'accountNumber' => '1100', 'side' => 'credit', 'amount' => 3200.10, 'description' => 'Bank', 'subLedgerType' => 'none'],
			['transactionId' => 'tx-1', 'lineNumber' => 1, 'accountNumber' => '4000', 'side' => 'debit', 'amount' => 3200.10, 'description' => self::SALARY, 'subLedgerType' => 'employee', 'subLedgerRef' => 'emp-jan-bakker'],
			['transactionId' => 'tx-2', 'lineNumber' => 1, 'accountNumber' => '4000', 'side' => 'debit', 'amount' => 99.90],
			['transactionId' => 'tx-2', 'lineNumber' => 2, 'accountNumber' => '1100', 'side' => 'credit', 'amount' => 99.90],
			['transactionId' => 'tx-draft', 'lineNumber' => 1, 'accountNumber' => '4000', 'side' => 'debit', 'amount' => 1000],
		];
	}

	public function testPersonalDetailsAreRedactedAndTheFiguresStay(): void {
		$export = CouncilExportService::redact(self::transactions(), self::lines());
		$first  = $export['transactions'][0];

		$this->assertSame('sha256:' . hash('sha256', self::SALARY), $first['description']);
		$this->assertSame(CouncilExportService::PLACEHOLDER, $first['sourceReference']);
		$this->assertSame([1, 2], array_column($first['lines'], 'lineNumber'));
		$this->assertSame('sha256:' . hash('sha256', self::SALARY), $first['lines'][0]['description']);
		$this->assertSame(CouncilExportService::PLACEHOLDER, $first['lines'][0]['subLedgerRef']);
		$this->assertSame(['4000', 'debit', 3200.10], [$first['lines'][0]['accountNumber'], $first['lines'][0]['side'], $first['lines'][0]['amount']]);
		$this->assertStringNotContainsString('Bakker', json_encode($export));
		$this->assertStringNotContainsString('PAY-0042', json_encode($export));
	}

	public function testTheSameTextGivesTheSameHash(): void {
		$export = CouncilExportService::redact(self::transactions(), self::lines());
		$this->assertSame($export['transactions'][0]['description'], $export['transactions'][0]['lines'][0]['description']);
	}

	public function testEmptyTextsAndReferencesStayEmpty(): void {
		$second = CouncilExportService::redact(self::transactions(), self::lines())['transactions'][1];
		$this->assertNull($second['description']);
		$this->assertNull($second['sourceReference']);
		$this->assertNull($second['lines'][0]['subLedgerRef']);
	}

	public function testTheTotalsPerAccountCountOnlyThePostedTransactions(): void {
		$totals = CouncilExportService::redact(self::transactions(), self::lines())['accountTotals'];
		$this->assertSame(
			[
				['accountNumber' => '1100', 'debit' => 0.0, 'credit' => 3300.0],
				['accountNumber' => '4000', 'debit' => 3300.0, 'credit' => 0.0],
			],
			$totals
		);
	}

	public function testThePostedTransactionsAndTheLinesOfThePeriodAreRead(): void {
		$records = $this->createMock(RelationRecords::class);
		$records->expects($this->exactly(2))->method('rows')
			->willReturnCallback(
				function (string $schema, string $administrationId, array $filters): array {
					$this->assertSame('adm-1', $administrationId);
					if ($schema === 'GLTransaction') {
						$this->assertSame(['periodId' => 'p-2026-03', 'state' => 'posted'], $filters);
						return self::transactions();
					}
					$this->assertSame('GLLine', $schema);
					$this->assertSame(['periodId' => 'p-2026-03'], $filters);
					return self::lines();
				}
			);

		$export = (new CouncilExportService($records))->export('adm-1', 'p-2026-03');

		$this->assertSame('p-2026-03', $export['periodId']);
		$this->assertCount(2, $export['transactions']);
	}
}
