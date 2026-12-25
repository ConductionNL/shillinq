<?php

/**
 * Contract invoice writer
 *
 * Stores the draft ARInvoices ContractInvoices builds, once each: an invoice
 * whose provisional number already exists is not written again, so a repeated
 * signing event or a second yearly run bills nobody twice.
 *
 * Reads and writes in system context (no RBAC, no multitenancy): billing is
 * the administration's act, not the acting user's. A deferred signing runs as
 * the portal client who accepted the quote, and that client must neither
 * decide whether the invoice is found nor own it.
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Billing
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

namespace OCA\Shillinq\Service\Billing;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Support\RegisterSlug;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCP\IAppConfig;
use RuntimeException;

/**
 * Writes contract invoices that do not exist yet.
 *
 * @spec openspec/specs/recurring-invoicing/spec.md
 */
class ContractInvoiceWriter {

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object service.
	 * @param IAppConfig             $appConfig     App config for the register slug.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * Write the invoices whose number is not taken yet.
	 *
	 * @param list<array<string, mixed>> $invoices The ARInvoice payloads.
	 *
	 * @return array<string, string> Invoice number to the id of the invoice written or found.
	 *
	 * @spec openspec/specs/recurring-invoicing/spec.md
	 */
	public function write(array $invoices): array {
		$register = RegisterSlug::fromConfig(config: $this->appConfig);
		$written  = [];
		foreach ($invoices as $invoice) {
			$number = (string) ($invoice['invoiceNumber'] ?? '');
			if ($number !== '') {
				$written[$number] = $this->writeOnce(register: $register, invoice: $invoice);
			}
		}

		return $written;
	}//end write()

	/**
	 * The id of the invoice with this payload's number: the existing one, or the one written now.
	 *
	 * @param string               $register The register slug.
	 * @param array<string, mixed> $invoice  The payload, with its invoiceNumber.
	 *
	 * @return string
	 */
	private function writeOnce(string $register, array $invoice): string {
		$existing = $this->existing(register: $register, number: (string) $invoice['invoiceNumber']);
		if ($existing !== '') {
			return $existing;
		}

		return $this->save(register: $register, invoice: $invoice);
	}//end writeOnce()

	/**
	 * Save a new invoice and answer its id.
	 *
	 * @param string               $register The register slug.
	 * @param array<string, mixed> $invoice  The payload.
	 *
	 * @return string
	 *
	 * @throws RuntimeException When OpenRegister saves the invoice without an id.
	 */
	private function save(string $register, array $invoice): string {
		$saved = $this->objectService->saveObject(
			object: $invoice,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: 'ARInvoice')),
			_rbac: false,
			_multitenancy: false
		);
		$id    = ObjectIdentifier::resolve(saved: $saved);
		if ($id === '') {
			throw new RuntimeException('The contract invoice '.$invoice['invoiceNumber'].' was saved but OpenRegister answered without an id.');
		}

		return $id;
	}//end save()

	/**
	 * The id of the invoice that already has this number, or ''.
	 *
	 * @param string $register The register slug.
	 * @param string $number   The invoice number.
	 *
	 * @return string
	 */
	private function existing(string $register, string $number): string {
		$query = ['filters' => ['invoiceNumber' => $number], 'limit' => 5];
		$found = $this->objectService->setRegister($register)->setSchema('ARInvoice')->findAll($query, _rbac: false, _multitenancy: false);
		foreach ($found as $row) {
			$id = ObjectIdentifier::resolve(saved: $row);
			if ($id !== '' && self::numberOf(row: $row) === $number) {
				return $id;
			}
		}

		return '';
	}//end existing()

	/**
	 * The invoice number of a found row, array or entity.
	 *
	 * @param mixed $row The row.
	 *
	 * @return string
	 */
	private static function numberOf(mixed $row): string {
		if (is_object($row) === true && method_exists($row, 'getObject') === true) {
			$row = $row->getObject();
		}

		if (is_array($row) === false) {
			return '';
		}

		return (string) ($row['invoiceNumber'] ?? '');
	}//end numberOf()
}//end class
