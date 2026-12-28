<?php

/**
 * StatementIntakeBuildersTest — the statement and line records the bank intake writes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Bank
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-bank-connectors/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Bank;

use OCA\Shillinq\Service\Bank\StatementIntakeService;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\Bank\StatementIntakeService::buildStatement and ::buildLine.
 */
final class StatementIntakeBuildersTest extends TestCase {

	public function testAFileStatementWithoutAConnectionUsesTheNilConnectionAndItsOwnFormat(): void {
		$statement = StatementIntakeService::buildStatement('adm-1', 'NL91BANK0417164300', 3, ['source' => 'file']);

		$this->assertSame(StatementIntakeService::NO_CONNECTION, $statement['bankConnectionId']);
		$this->assertSame('file', $statement['statementSource']);
		$this->assertSame('file', $statement['importFormat']);
		$this->assertSame('camt.053.001.08', $statement['statementFormat']);
		$this->assertSame(3, $statement['transactionCount']);
		$this->assertSame('adm-1', $statement['administrationId']);
		$this->assertSame('NL91BANK0417164300', $statement['bankAccountIban']);
		$this->assertSame('EUR', $statement['currency']);
	}

	public function testTheFormatOfAFeedIsKeptApartFromItsSource(): void {
		$statement = StatementIntakeService::buildStatement('adm-1', '', 1, ['source' => 'feed', 'format' => 'camt.053', 'bankConnectionId' => 'conn-1']);

		$this->assertSame('feed', $statement['statementSource']);
		$this->assertSame('camt.053', $statement['importFormat']);
		$this->assertSame('conn-1', $statement['bankConnectionId']);
	}

	public function testBlankOptionalFieldsAreLeftOutAndGivenOnesKept(): void {
		$blank = StatementIntakeService::buildStatement('adm-1', '', 0, []);
		$given = StatementIntakeService::buildStatement('adm-1', 'NL01', 0, ['sourceBatchUri' => 'batch://1', 'glAccountId' => 'gl-1']);

		$this->assertArrayNotHasKey('bankAccountIban', $blank);
		$this->assertArrayNotHasKey('sourceBatchUri', $blank);
		$this->assertArrayNotHasKey('glAccountId', $blank);
		$this->assertSame('batch://1', $given['sourceBatchUri']);
		$this->assertSame('gl-1', $given['glAccountId']);
	}

	public function testTheStatementDateIsMadeADateTimeAndTheClosingBalanceMustBeNumeric(): void {
		$dated = StatementIntakeService::buildStatement('adm-1', '', 0, ['statementDate' => '2026-12-01', 'closingBalance' => '125.5']);
		$full  = StatementIntakeService::buildStatement('adm-1', '', 0, ['statementDate' => '2026-12-01T10:00:00Z', 'closingBalance' => 'n/a']);

		$this->assertSame('2026-12-01T00:00:00Z', $dated['statementDate']);
		$this->assertSame(125.5, $dated['closingBalance']);
		$this->assertSame('2026-12-01T10:00:00Z', $full['statementDate']);
		$this->assertArrayNotHasKey('closingBalance', $full);
	}

	public function testALineGetsANumberedIdAndStartsUnmatched(): void {
		$line = StatementIntakeService::buildLine(
			['valueDate' => '2026-12-01T00:00:00Z', 'amount' => '-12.345', 'counterpartyName' => 'Acme', 'counterpartyIban' => 'NL02'],
			'abcdef1234567890',
			'adm-1',
			7
		);

		$this->assertSame('abcdef12-0007', $line['lineId']);
		$this->assertSame('abcdef1234567890', $line['statementId']);
		$this->assertSame(7, $line['lineNumber']);
		$this->assertSame('2026-12-01', $line['valueDate']);
		$this->assertSame(-12.35, $line['amount']);
		$this->assertSame('EUR', $line['currency']);
		$this->assertSame('unmatched', $line['status']);
		$this->assertSame('unmatched', $line['matchState']);
		$this->assertSame('adm-1', $line['administrationId']);
		$this->assertSame('Acme', $line['counterpartyName']);
		$this->assertSame('NL02', $line['counterpartyIban']);
	}

	public function testAReferenceAndRemittanceAreTrimmedAndCopiedToTheirAliases(): void {
		$line = StatementIntakeService::buildLine(['endToEndRef' => ' E2E-1 ', 'remittanceInfo' => ' factuur 7 '], 'stmt-0001', 'adm-1', 1);

		$this->assertSame('E2E-1', $line['endToEndRef']);
		$this->assertSame('E2E-1', $line['reference']);
		$this->assertSame('factuur 7', $line['remittanceInfo']);
		$this->assertSame('factuur 7', $line['narrative']);
	}

	public function testALineWithoutReferenceOrRemittanceCarriesNeitherField(): void {
		$line = StatementIntakeService::buildLine(['endToEndRef' => '  '], 'stmt-0001', 'adm-1', 1);

		foreach (['endToEndRef', 'reference', 'remittanceInfo', 'narrative'] as $field) {
			$this->assertArrayNotHasKey($field, $line);
		}
	}

	public function testTheRawPayloadIsTheSourceTextOfTheLine(): void {
		$withRaw = StatementIntakeService::buildLine(['raw' => 'MT940 :61: line'], 'stmt-0001', 'adm-1', 1);
		$without = StatementIntakeService::buildLine(['amount' => 5], 'stmt-0001', 'adm-1', 2);

		$this->assertSame('MT940 :61: line', $withRaw['rawPayload']);
		$this->assertSame('amount: 5', $without['rawPayload']);
	}
}
