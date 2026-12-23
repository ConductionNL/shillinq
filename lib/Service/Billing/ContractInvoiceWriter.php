<?php

/**
 * Contract invoice writer
 *
 * Stores the draft ARInvoices ContractInvoices builds, once each: an invoice
 * whose provisional number already exists is not written again, so a repeated
 * signing event or a second yearly run bills nobody twice.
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
			if ($number === '') {
				continue;
			}

			$existing = $this->existing(register: $register, number: $number);
			if ($existing !== '') {
				$written[$number] = $existing;
				continue;
			}

			$saved = $this->objectService->saveObject(
				object: $invoice,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: 'ARInvoice'))
			);
			$id    = ObjectIdentifier::resolve(saved: $saved);
			if ($id === '') {
				throw new RuntimeException('The contract invoice '.$number.' was saved but OpenRegister answered without an id.');
			}

			$written[$number] = $id;
		}//end foreach

		return $written;
	}//end write()

	/**
	 * The id of the invoice that already has this number, or ''.
	 *
	 * @param string $register The register slug.
	 * @param string $number   The invoice number.
	 *
	 * @return string
	 */
	private function existing(string $register, string $number): string {
		$found = $this->objectService->setRegister($register)->setSchema('ARInvoice')->findAll(['filters' => ['invoiceNumber' => $number], 'limit' => 5]);
		foreach ($found as $row) {
			$data = $row;
			if (is_object($row) === true && method_exists($row, 'getObject') === true) {
				$data = (array) $row->getObject();
			}

			if (is_array($data) === true && (string) ($data['invoiceNumber'] ?? '') === $number) {
				$id = ObjectIdentifier::resolve(saved: $row);
				if ($id !== '') {
					return $id;
				}
			}
		}

		return '';
	}//end existing()
}//end class
