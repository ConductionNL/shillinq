<?php

/**
 * SAF-T File Groups
 *
 * The readers the compliance tail checks judge a SAF-T audit file by: whether
 * its header, general-ledger accounts, customers and suppliers, tax table,
 * general-ledger entries and source-documents groups are complete, and
 * whether the file passed XML schema validation. Moved out of
 * ComplianceTailChecks unchanged so that class keeps only its rules (phpmd
 * TooManyMethods).
 *
 * @category Standards
 * @package  OCA\Shillinq\Standards\Checks
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Standards\Checks;

/**
 * Reads the groups of a SAF-T audit file for the compliance tail checks.
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 */
final class SaftFileGroups {

	/**
	 * The Header group is present with company identification, the fiscal/selection
	 * period, currency, taxonomy/schema version and producing-software details
	 * (SAF-T Header group).
	 *
	 * @param array<string, mixed> $o The SaftFile.
	 *
	 * @return bool
	 */
	public static function headerGroupComplete(array $o): bool {
		$h = ($o['header'] ?? null);
		if (is_array($h) === false) {
			return false;
		}

		foreach (['companyName', 'companyId', 'currencyCode', 'startDate', 'endDate', 'taxonomyVersion', 'softwareId'] as $key) {
			if (CheckFields::present($h, $key) === false) {
				return false;
			}
		}

		return true;
	}//end headerGroupComplete()

	/**
	 * The GeneralLedgerAccounts master-file group lists at least one account, each
	 * with an id, description, type and opening/closing balances (SAF-T
	 * MasterFiles/GeneralLedgerAccounts).
	 *
	 * @param array<string, mixed> $o The SaftFile.
	 *
	 * @return bool
	 */
	public static function glAccountsGroupComplete(array $o): bool {
		$accounts = InvoiceParts::items($o, 'generalLedgerAccounts');
		if ($accounts === []) {
			return false;
		}

		foreach ($accounts as $account) {
			if (CheckFields::present($account, 'accountId') === false
				|| CheckFields::present($account, 'description') === false
				|| CheckFields::present($account, 'accountType') === false
				|| TailCheckValues::numericPresent($account, 'openingBalance') === false
				|| TailCheckValues::numericPresent($account, 'closingBalance') === false
			) {
				return false;
			}
		}

		return true;
	}//end glAccountsGroupComplete()

	/**
	 * The Customers and Suppliers master-file groups are present, each listing at
	 * least one party with identification, a VAT registration number, an address and
	 * balances (SAF-T MasterFiles/Customers,Suppliers).
	 *
	 * @param array<string, mixed> $o The SaftFile.
	 *
	 * @return bool
	 */
	public static function partiesGroupComplete(array $o): bool {
		return self::partyListComplete(o: $o, key: 'customers', idKey: 'customerId')
			&& self::partyListComplete(o: $o, key: 'suppliers', idKey: 'supplierId');

	}//end partiesGroupComplete()

	/**
	 * A party master-file list under $key has at least one party, each with the id
	 * field $idKey, a VAT number, an address and opening/closing balances.
	 *
	 * @param array<string, mixed> $o The SaftFile.
	 * @param string $key The party collection property.
	 * @param string $idKey The party id field name.
	 *
	 * @return bool
	 */
	private static function partyListComplete(array $o, string $key, string $idKey): bool {
		$parties = InvoiceParts::items($o, $key);
		if ($parties === []) {
			return false;
		}

		foreach ($parties as $party) {
			if (self::partyComplete(party: $party, idKey: $idKey) === false) {
				return false;
			}
		}

		return true;
	}//end partyListComplete()

	/**
	 * A single party has its id, name, VAT number, address and numeric opening/closing balances.
	 *
	 * @param array<string, mixed> $party The party entry.
	 * @param string $idKey The party id field name.
	 *
	 * @return bool
	 */
	private static function partyComplete(array $party, string $idKey): bool {
		return CheckFields::present($party, $idKey) === true
			&& CheckFields::present($party, 'name') === true
			&& CheckFields::present($party, 'vatNumber') === true
			&& CheckFields::present($party, 'address') === true
			&& TailCheckValues::numericPresent($party, 'openingBalance') === true
			&& TailCheckValues::numericPresent($party, 'closingBalance') === true;

	}//end partyComplete()

	/**
	 * The TaxTable master-file group defines at least one tax (VAT) code with a code,
	 * a numeric rate and a description (SAF-T MasterFiles/TaxTable).
	 *
	 * @param array<string, mixed> $o The SaftFile.
	 *
	 * @return bool
	 */
	public static function taxTableGroupComplete(array $o): bool {
		$taxes = InvoiceParts::items($o, 'taxTable');
		if ($taxes === []) {
			return false;
		}

		foreach ($taxes as $tax) {
			if (CheckFields::present($tax, 'taxCode') === false
				|| TailCheckValues::numericPresent($tax, 'taxPercentage') === false
				|| CheckFields::present($tax, 'description') === false
			) {
				return false;
			}
		}

		return true;
	}//end taxTableGroupComplete()

	/**
	 * The GeneralLedgerEntries group has at least one journal/transaction, each
	 * carrying transaction lines with an account, posting date, debit/credit amount
	 * and a document reference (SAF-T GeneralLedgerEntries).
	 *
	 * @param array<string, mixed> $o The SaftFile.
	 *
	 * @return bool
	 */
	public static function glEntriesGroupComplete(array $o): bool {
		$transactions = InvoiceParts::items($o, 'glEntries');
		if ($transactions === []) {
			return false;
		}

		foreach ($transactions as $transaction) {
			if (self::isCompleteGlTransaction(transaction: $transaction) === false) {
				return false;
			}
		}

		return true;
	}//end glEntriesGroupComplete()

	/**
	 * One SAF-T journal transaction carries a journal and transaction id and at
	 * least one transaction line, each of them complete.
	 *
	 * @param array<string, mixed> $transaction The journal transaction.
	 *
	 * @return bool
	 */
	private static function isCompleteGlTransaction(array $transaction): bool {
		if (CheckFields::present($transaction, 'journalId') === false
			|| CheckFields::present($transaction, 'transactionId') === false
		) {
			return false;
		}

		$lines = InvoiceParts::items($transaction, 'lines');
		if ($lines === []) {
			return false;
		}

		return self::allCompleteGlLines(lines: $lines);
	}//end isCompleteGlTransaction()

	/**
	 * Every SAF-T transaction line in $lines is complete.
	 *
	 * @param array<int, array<string, mixed>> $lines The transaction lines.
	 *
	 * @return bool
	 */
	private static function allCompleteGlLines(array $lines): bool {
		foreach ($lines as $line) {
			if (self::isCompleteGlLine(line: $line) === false) {
				return false;
			}
		}

		return true;
	}//end allCompleteGlLines()

	/**
	 * One SAF-T transaction line carries an account, posting date, debit and
	 * credit amount and a document reference.
	 *
	 * @param array<string, mixed> $line The transaction line.
	 *
	 * @return bool
	 */
	private static function isCompleteGlLine(array $line): bool {
		return CheckFields::present($line, 'accountId') === true
			&& CheckFields::present($line, 'postingDate') === true
			&& TailCheckValues::numericPresent($line, 'debitAmount') === true
			&& TailCheckValues::numericPresent($line, 'creditAmount') === true
			&& CheckFields::present($line, 'documentReference') === true;
	}//end isCompleteGlLine()

	/**
	 * The SourceDocuments group has at least one source document, each carrying a
	 * document type, a document reference and a link to a ledger transaction (SAF-T
	 * SourceDocuments).
	 *
	 * @param array<string, mixed> $o The SaftFile.
	 *
	 * @return bool
	 */
	public static function sourceDocumentsGroupComplete(array $o): bool {
		$documents = InvoiceParts::items($o, 'sourceDocuments');
		if ($documents === []) {
			return false;
		}

		foreach ($documents as $document) {
			if (CheckFields::present($document, 'documentType') === false
				|| CheckFields::present($document, 'documentReference') === false
				|| CheckFields::present($document, 'glTransactionId') === false
			) {
				return false;
			}
		}

		return true;
	}//end sourceDocumentsGroupComplete()

	/**
	 * The export asserts it is a valid XML document conforming to the applicable
	 * national SAF-T XSD schema version (SAF-T xml-schema-validity).
	 *
	 * @param array<string, mixed> $o The SaftFile.
	 *
	 * @return bool
	 */
	public static function xsdValid(array $o): bool {
		return TailCheckValues::truthy($o, 'xsdValid');
	}//end xsdValid()
}//end class
