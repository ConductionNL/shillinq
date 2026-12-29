<?php

/**
 * Relation Link Service
 *
 * Links the customer record and the supplier record of one organisation
 * (reporting-relation-both-sides REQ-RRBS-001). A pair is suggested when the
 * KvK numbers or the VAT numbers are equal after normalisation; it becomes a
 * link only when a user confirms it, and a dismissed pair is not suggested
 * again. One customer links to at most one supplier, and a supplier to at
 * most one customer, within an administration.
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Relation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-reconciliation-reports/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Relation;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\Shillinq\Kernel\Contracts\RelationLinkServiceInterface;
use OCA\Shillinq\Kernel\Exception\RelationRefusedException;

/**
 * Suggests, confirms, dismisses and removes customer-supplier links.
 *
 * @spec openspec/specs/bookkeeping-reconciliation-reports/spec.md
 */
class RelationLinkService implements RelationLinkServiceInterface {

	/**
	 * Constructor.
	 *
	 * @param RelationRecords $records The administration-scoped reads.
	 */
	public function __construct(
		private readonly RelationRecords $records,
	) {

	}//end __construct()

	/**
	 * A KvK or VAT number without spaces, dots and dashes, in capitals.
	 *
	 * @param mixed $number The number as typed.
	 *
	 * @return string The normalised number, empty when there is none.
	 *
 * @spec openspec/specs/bookkeeping-reconciliation-reports/spec.md
	 */
	public function normalise(mixed $number): string {
		if (is_scalar($number) === false) {
			return '';
		}

		return strtoupper((string)preg_replace('/[\s.\-]/', '', (string)$number));

	}//end normalise()

	/**
	 * The unlinked customer and supplier pairs with an equal KvK or VAT number.
	 *
	 * @param string $administrationId The administration.
	 *
	 * @return array<int, array<string, string>> customerId, customerName, payeeId, payeeName, matchedOn (kvk or vat), number.
	 *
 * @spec openspec/specs/bookkeeping-reconciliation-reports/spec.md
	 */
	public function suggestions(string $administrationId): array {
		$customers = $this->records->rows(schema: 'CustomerMaster', administrationId: $administrationId);
		$linked    = array_filter(array_map(static fn (array $customer): string => (string)($customer['payeeId'] ?? ''), $customers));
		$payees    = $this->unlinkedPayees(administrationId: $administrationId, linked: $linked);
		$suggestions = [];
		foreach ($customers as $customer) {
			if ((string)($customer['payeeId'] ?? '') !== '') {
				continue;
			}

			foreach ($this->matches(customer: $customer, payees: $payees) as $suggestion) {
				$suggestions[$suggestion['customerId'] . '|' . $suggestion['payeeId']] ??= $suggestion;
			}
		}

		return array_values($suggestions);

	}//end suggestions()

	/**
	 * The payees not linked yet, by kind and normalised number.
	 *
	 * @param string             $administrationId The administration.
	 * @param array<int, string> $linked           Ids of the payees already linked.
	 *
	 * @return array<string, array<string, array<int, array<string, mixed>>>>
	 */
	private function unlinkedPayees(string $administrationId, array $linked): array {
		$payees = ['kvk' => [], 'vat' => []];
		foreach ($this->records->rows(schema: 'Payee', administrationId: $administrationId) as $payee) {
			if (in_array($payee['id'], $linked, true) === true) {
				continue;
			}

			foreach (['kvk' => ($payee['kvkNumber'] ?? null), 'vat' => ($payee['vatNumber'] ?? null)] as $kind => $number) {
				$key = $this->normalise(number: $number);
				if ($key !== '') {
					$payees[$kind][$key][] = $payee;
				}
			}
		}

		return $payees;
	}//end unlinkedPayees()

	/**
	 * Link a customer to a supplier; refused when either side is linked already.
	 *
	 * @param string $administrationId The administration.
	 * @param array{customerId: string, payeeId: string, matchedOn: string} $pair The customer, the supplier,
	 *                                                                         and kvk, vat or manual.
	 * @param string $userId           Who confirms the link.
	 *
	 * @return array<string, mixed> The link as written.
	 *
	 * @throws RelationRefusedException When a record is not found or a side is linked already.
	 *
 * @spec openspec/specs/bookkeeping-reconciliation-reports/spec.md
	 */
	public function link(string $administrationId, array $pair, string $userId): array {
		$customerId = (string)$pair['customerId'];
		$payeeId    = (string)$pair['payeeId'];
		$matchedOn  = (string)$pair['matchedOn'];
		$customer = $this->records->one(schema: 'CustomerMaster', administrationId: $administrationId, id: $customerId);
		$payee    = $this->records->one(schema: 'Payee', administrationId: $administrationId, id: $payeeId);
		if ($customer === null || $payee === null) {
			throw new RelationRefusedException(slug: 'relation-not-found', message: 'Not found');
		}

		if (in_array($matchedOn, ['kvk', 'vat', 'manual'], true) === false) {
			throw new RelationRefusedException(slug: 'relation-invalid-match', message: 'A link is matched on kvk, vat or manual');
		}

		self::requireCustomerFree(customer: $customer, payeeId: $payeeId);
		$this->requirePayeeFree(administrationId: $administrationId, payeeId: $payeeId, customerId: $customerId);

		return $this->writeLink(customerId: $customerId, fields: self::linkFields(payeeId: $payeeId, matchedOn: $matchedOn, userId: $userId));

	}//end link()

	/**
	 * Patch the link fields onto the customer.
	 *
	 * @param string               $customerId The customer.
	 * @param array<string, mixed> $fields     The link fields.
	 *
	 * @return array<string, mixed> The fields as written.
	 */
	private function writeLink(string $customerId, array $fields): array {
		$this->records->patch(schema: 'CustomerMaster', id: $customerId, fields: $fields);

		return $fields;
	}//end writeLink()

	/**
	 * Refuse a customer that is linked to another supplier already.
	 *
	 * @param array<string, mixed> $customer The CustomerMaster.
	 * @param string               $payeeId  The supplier to link.
	 *
	 * @return void
	 *
	 * @throws RelationRefusedException When the customer has another supplier.
	 *
	 * @spec openspec/specs/bookkeeping-reconciliation-reports/spec.md
	 */
	private static function requireCustomerFree(array $customer, string $payeeId): void {
		$current = (string)($customer['payeeId'] ?? '');
		if ($current !== '' && $current !== $payeeId) {
			throw new RelationRefusedException(slug: 'relation-customer-already-linked', message: 'This customer is already linked to another supplier');
		}
	}//end requireCustomerFree()

	/**
	 * Refuse a supplier that another customer is linked to already.
	 *
	 * @param string $administrationId The administration.
	 * @param string $payeeId          The supplier to link.
	 * @param string $customerId       The customer being linked.
	 *
	 * @return void
	 *
	 * @throws RelationRefusedException When another customer has the supplier.
	 *
	 * @spec openspec/specs/bookkeeping-reconciliation-reports/spec.md
	 */
	private function requirePayeeFree(string $administrationId, string $payeeId, string $customerId): void {
		foreach ($this->records->rows(schema: 'CustomerMaster', administrationId: $administrationId, filters: ['payeeId' => $payeeId]) as $other) {
			if ($other['id'] !== $customerId) {
				throw new RelationRefusedException(slug: 'relation-supplier-already-linked', message: 'This supplier is already linked to another customer');
			}
		}
	}//end requirePayeeFree()

	/**
	 * The fields that record the confirmed link on the customer.
	 *
	 * @param string $payeeId   The supplier.
	 * @param string $matchedOn kvk, vat or manual.
	 * @param string $userId    Who confirms the link.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/bookkeeping-reconciliation-reports/spec.md
	 */
	private static function linkFields(string $payeeId, string $matchedOn, string $userId): array {
		return [
			'payeeId'   => $payeeId,
			'payeeLink' => [
				'matchedOn'   => $matchedOn,
				'confirmedBy' => $userId,
				'confirmedAt' => (new DateTimeImmutable())->format(DateTimeInterface::ATOM),
			],
		];
	}//end linkFields()

	/**
	 * Stop suggesting one pair.
	 *
	 * @param string $administrationId The administration.
	 * @param string $customerId       The customer.
	 * @param string $payeeId          The supplier.
	 *
	 * @return void
	 *
	 * @throws RelationRefusedException When the customer is not found.
	 *
 * @spec openspec/specs/bookkeeping-reconciliation-reports/spec.md
	 */
	public function dismiss(string $administrationId, string $customerId, string $payeeId): void {
		$customer = $this->records->one(schema: 'CustomerMaster', administrationId: $administrationId, id: $customerId);
		if ($customer === null || $payeeId === '') {
			throw new RelationRefusedException(slug: 'relation-not-found', message: 'Not found');
		}

		$dismissed = array_values(array_unique(array_merge((array)($customer['dismissedPayeeSuggestions'] ?? []), [$payeeId])));
		$this->records->patch(schema: 'CustomerMaster', id: $customerId, fields: ['dismissedPayeeSuggestions' => $dismissed]);

	}//end dismiss()

	/**
	 * Remove a customer's link.
	 *
	 * @param string $administrationId The administration.
	 * @param string $customerId       The customer.
	 *
	 * @return void
	 *
	 * @throws RelationRefusedException When the customer is not found.
	 *
 * @spec openspec/specs/bookkeeping-reconciliation-reports/spec.md
	 */
	public function unlink(string $administrationId, string $customerId): void {
		if ($this->records->one(schema: 'CustomerMaster', administrationId: $administrationId, id: $customerId) === null) {
			throw new RelationRefusedException(slug: 'relation-not-found', message: 'Not found');
		}

		$this->records->patch(schema: 'CustomerMaster', id: $customerId, fields: ['payeeId' => null, 'payeeLink' => null]);

	}//end unlink()

	/**
	 * The suggestions for one customer.
	 *
	 * @param array<string, mixed>                                          $customer The customer.
	 * @param array<string, array<string, array<int, array<string, mixed>>>> $payees   Unlinked payees by kind and number.
	 *
	 * @return array<int, array<string, string>> The suggestions.
	 */
	private function matches(array $customer, array $payees): array {
		$dismissed = (array)($customer['dismissedPayeeSuggestions'] ?? []);
		$numbers   = [
			'kvk' => $this->normalise(number: ($customer['kvkNumber'] ?? null)),
			'vat' => $this->normalise(number: ($customer['vatID'] ?? $customer['vatId'] ?? null)),
		];
		$found     = [];
		foreach ($numbers as $kind => $number) {
			foreach (($payees[$kind][$number] ?? []) as $payee) {
				if ($number === '' || in_array($payee['id'], $dismissed, true) === true) {
					continue;
				}

				$found[] = $this->suggestion(customer: $customer, payee: $payee, kind: $kind, number: $number);
			}
		}

		return $found;

	}//end matches()

	/**
	 * One suggestion row.
	 *
	 * @param array<string, mixed> $customer The customer.
	 * @param array<string, mixed> $payee    The matching payee.
	 * @param string               $kind     kvk or vat.
	 * @param string               $number   The normalised number matched on.
	 *
	 * @return array<string, string>
	 */
	private function suggestion(array $customer, array $payee, string $kind, string $number): array {
		return [
			'customerId'   => (string)$customer['id'],
			'customerName' => (string)($customer['legalName'] ?? $customer['tradeName'] ?? ''),
			'payeeId'      => (string)$payee['id'],
			'payeeName'    => (string)($payee['name'] ?? $payee['tradingName'] ?? ''),
			'matchedOn'    => $kind,
			'number'       => $number,
		];
	}//end suggestion()
}//end class
