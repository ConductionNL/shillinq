<?php

/**
 * Unit tests for the SAF-T audit file group checks.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Standards\Checks
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Standards\Checks;

use OCA\Shillinq\Standards\Checks\SaftFileGroups;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Each group check passes on a complete file and fails when one required field goes missing.
 */
#[CoversClass(SaftFileGroups::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\CheckFields::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\InvoiceParts::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\TailCheckValues::class)]
final class SaftFileGroupsTest extends TestCase {
	/**
	 * A SAF-T file with every group filled in.
	 *
	 * @return array<string, mixed>
	 */
	private static function completeFile(): array {
		$party = [
			'name'           => 'Acme B.V.',
			'vatNumber'      => 'NL123456789B01',
			'address'        => 'Straat 1, Utrecht',
			'openingBalance' => 0,
			'closingBalance' => '125.50',
		];

		return [
			'header'                => [
				'companyName'     => 'Acme B.V.',
				'companyId'       => '12345678',
				'currencyCode'    => 'EUR',
				'startDate'       => '2026-01-01',
				'endDate'         => '2026-12-31',
				'taxonomyVersion' => '2.00',
				'softwareId'      => 'shillinq',
			],
			'generalLedgerAccounts' => [
				['accountId' => '1000', 'description' => 'Bank', 'accountType' => 'asset', 'openingBalance' => 0, 'closingBalance' => 10],
			],
			'customers'             => [$party + ['customerId' => 'C1']],
			'suppliers'             => [$party + ['supplierId' => 'S1']],
			'taxTable'              => [['taxCode' => 'NL21', 'taxPercentage' => 21, 'description' => 'High rate']],
			'glEntries'             => [
				[
					'journalId'     => 'J1',
					'transactionId' => 'T1',
					'lines'         => [
						['accountId' => '1000', 'postingDate' => '2026-02-01', 'debitAmount' => 100, 'creditAmount' => 0, 'documentReference' => 'INV-1'],
					],
				],
			],
			'sourceDocuments'       => [['documentType' => 'invoice', 'documentReference' => 'INV-1', 'glTransactionId' => 'T1']],
			'xsdValid'              => true,
		];
	}//end completeFile()

	/**
	 * The header group needs every identification, period, currency and software field.
	 *
	 * @return void
	 */
	public function testHeaderGroup(): void {
		$file = self::completeFile();
		$this->assertTrue(condition: SaftFileGroups::headerGroupComplete(o: $file));

		foreach (array_keys($file['header']) as $key) {
			$broken = $file;
			$broken['header'][$key] = '  ';
			$this->assertFalse(condition: SaftFileGroups::headerGroupComplete(o: $broken), message: "Header without {$key}.");
		}

		$this->assertFalse(condition: SaftFileGroups::headerGroupComplete(o: ['header' => 'not an array']));
		$this->assertFalse(condition: SaftFileGroups::headerGroupComplete(o: []));
	}//end testHeaderGroup()

	/**
	 * The ledger accounts group needs one account with text fields and numeric balances.
	 *
	 * @return void
	 */
	public function testGeneralLedgerAccountsGroup(): void {
		$file = self::completeFile();
		$this->assertTrue(condition: SaftFileGroups::glAccountsGroupComplete(o: $file));

		$noAccounts = ['generalLedgerAccounts' => []];
		$this->assertFalse(condition: SaftFileGroups::glAccountsGroupComplete(o: $noAccounts));

		foreach (['accountId', 'description', 'accountType'] as $key) {
			$broken = $file;
			unset($broken['generalLedgerAccounts'][0][$key]);
			$this->assertFalse(condition: SaftFileGroups::glAccountsGroupComplete(o: $broken), message: "Account without {$key}.");
		}

		$textBalance = $file;
		$textBalance['generalLedgerAccounts'][0]['closingBalance'] = 'n/a';
		$this->assertFalse(condition: SaftFileGroups::glAccountsGroupComplete(o: $textBalance));

		$noOpening = $file;
		unset($noOpening['generalLedgerAccounts'][0]['openingBalance']);
		$this->assertFalse(condition: SaftFileGroups::glAccountsGroupComplete(o: $noOpening));
	}//end testGeneralLedgerAccountsGroup()

	/**
	 * Both the customers and the suppliers group must be complete.
	 *
	 * @return void
	 */
	public function testPartiesGroup(): void {
		$file = self::completeFile();
		$this->assertTrue(condition: SaftFileGroups::partiesGroupComplete(o: $file));

		$noSuppliers = $file;
		$noSuppliers['suppliers'] = [];
		$this->assertFalse(condition: SaftFileGroups::partiesGroupComplete(o: $noSuppliers));

		$noCustomers = $file;
		unset($noCustomers['customers']);
		$this->assertFalse(condition: SaftFileGroups::partiesGroupComplete(o: $noCustomers));

		foreach (['name', 'vatNumber', 'address', 'openingBalance', 'closingBalance', 'supplierId'] as $key) {
			$broken = $file;
			unset($broken['suppliers'][0][$key]);
			$this->assertFalse(condition: SaftFileGroups::partiesGroupComplete(o: $broken), message: "Supplier without {$key}.");
		}

		$wrongId = $file;
		$wrongId['customers'][0] = ['supplierId' => 'X'] + $wrongId['customers'][0];
		unset($wrongId['customers'][0]['customerId']);
		$this->assertFalse(condition: SaftFileGroups::partiesGroupComplete(o: $wrongId));
	}//end testPartiesGroup()

	/**
	 * The tax table needs a code, a numeric rate and a description per tax.
	 *
	 * @return void
	 */
	public function testTaxTableGroup(): void {
		$file = self::completeFile();
		$this->assertTrue(condition: SaftFileGroups::taxTableGroupComplete(o: $file));
		$this->assertFalse(condition: SaftFileGroups::taxTableGroupComplete(o: ['taxTable' => []]));

		foreach (['taxCode', 'taxPercentage', 'description'] as $key) {
			$broken = $file;
			unset($broken['taxTable'][0][$key]);
			$this->assertFalse(condition: SaftFileGroups::taxTableGroupComplete(o: $broken), message: "Tax without {$key}.");
		}

		$textRate = $file;
		$textRate['taxTable'][0]['taxPercentage'] = 'high';
		$this->assertFalse(condition: SaftFileGroups::taxTableGroupComplete(o: $textRate));
	}//end testTaxTableGroup()

	/**
	 * Ledger entries need journal and transaction ids and complete lines.
	 *
	 * @return void
	 */
	public function testGeneralLedgerEntriesGroup(): void {
		$file = self::completeFile();
		$this->assertTrue(condition: SaftFileGroups::glEntriesGroupComplete(o: $file));
		$this->assertFalse(condition: SaftFileGroups::glEntriesGroupComplete(o: ['glEntries' => []]));

		foreach (['journalId', 'transactionId'] as $key) {
			$broken = $file;
			unset($broken['glEntries'][0][$key]);
			$this->assertFalse(condition: SaftFileGroups::glEntriesGroupComplete(o: $broken), message: "Transaction without {$key}.");
		}

		$noLines = $file;
		$noLines['glEntries'][0]['lines'] = [];
		$this->assertFalse(condition: SaftFileGroups::glEntriesGroupComplete(o: $noLines));

		foreach (['accountId', 'postingDate', 'debitAmount', 'creditAmount', 'documentReference'] as $key) {
			$broken = $file;
			unset($broken['glEntries'][0]['lines'][0][$key]);
			$this->assertFalse(condition: SaftFileGroups::glEntriesGroupComplete(o: $broken), message: "Line without {$key}.");
		}

		$secondLineBroken = $file;
		$secondLineBroken['glEntries'][0]['lines'][] = ['accountId' => '2000'];
		$this->assertFalse(condition: SaftFileGroups::glEntriesGroupComplete(o: $secondLineBroken));
	}//end testGeneralLedgerEntriesGroup()

	/**
	 * Source documents need a type, a reference and a ledger transaction id.
	 *
	 * @return void
	 */
	public function testSourceDocumentsGroup(): void {
		$file = self::completeFile();
		$this->assertTrue(condition: SaftFileGroups::sourceDocumentsGroupComplete(o: $file));
		$this->assertFalse(condition: SaftFileGroups::sourceDocumentsGroupComplete(o: []));

		foreach (['documentType', 'documentReference', 'glTransactionId'] as $key) {
			$broken = $file;
			unset($broken['sourceDocuments'][0][$key]);
			$this->assertFalse(condition: SaftFileGroups::sourceDocumentsGroupComplete(o: $broken), message: "Document without {$key}.");
		}
	}//end testSourceDocumentsGroup()

	/**
	 * The schema validation flag follows the file's xsdValid value.
	 *
	 * @return void
	 */
	public function testXsdValidFollowsTheFlag(): void {
		$this->assertTrue(condition: SaftFileGroups::xsdValid(o: ['xsdValid' => true]));
		$this->assertFalse(condition: SaftFileGroups::xsdValid(o: ['xsdValid' => false]));
		$this->assertFalse(condition: SaftFileGroups::xsdValid(o: []));
	}//end testXsdValidFollowsTheFlag()
}//end class
