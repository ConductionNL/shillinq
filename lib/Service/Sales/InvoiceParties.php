<?php

/**
 * Invoice Parties
 *
 * The EN 16931 seller and buyer fields of a sales invoice, read from the
 * administration that sends it and the customer it is sent to.
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Sales
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/shillinq-invoice-quick-draft/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Sales;

/**
 * Maps an Administration and a CustomerMaster onto the party fields of an
 * ARInvoice (BG-4 seller, BG-7 buyer). A value the record does not hold is
 * left out, so the issue guard names what is missing instead of judging an
 * empty string.
 *
 * @spec openspec/specs/shillinq-invoice-quick-draft/spec.md
 */
final class InvoiceParties {

	/**
	 * The seller fields of an invoice sent by this administration.
	 *
	 * @param array<string, mixed> $administration The Administration record, or [] when unreadable.
	 *
	 * @return array<string, string> sellerName (BT-27), sellerIdentifier (BT-29), sellerVatId (BT-31),
	 *                               sellerAddress (BG-5) and sellerCountryCode (BT-40), where known.
	 *
	 * @spec openspec/specs/shillinq-invoice-quick-draft/spec.md
	 */
	public static function seller(array $administration): array {
		$address = ($administration['address'] ?? null);
		$country = self::text(value: $administration['jurisdiction'] ?? null);
		if ($country === '') {
			$country = self::countryOf(address: $address);
		}

		return self::known(
			fields: [
				'sellerName' => self::text(value: $administration['name'] ?? null),
				'sellerIdentifier' => self::text(value: $administration['kvkNumber'] ?? null),
				'sellerVatId' => self::text(value: $administration['vatNumber'] ?? null),
				'sellerAddress' => self::addressLine(address: $address),
				'sellerCountryCode' => strtoupper($country),
			]
		);
	}//end seller()

	/**
	 * The buyer fields of an invoice sent to this customer.
	 *
	 * @param array<string, mixed> $customer The CustomerMaster record.
	 *
	 * @return array<string, string> buyerName (BT-44), buyerVatId (BT-48), buyerAddress (BG-8)
	 *                               and buyerCountryCode (BT-55), where known.
	 *
	 * @spec openspec/specs/shillinq-invoice-quick-draft/spec.md
	 */
	public static function buyer(array $customer): array {
		$name = self::text(value: $customer['legalName'] ?? null);
		if ($name === '') {
			$name = self::text(value: $customer['tradeName'] ?? null);
		}

		$address = ($customer['address'] ?? null);

		return self::known(
			fields: [
				'buyerName' => $name,
				'buyerVatId' => self::text(value: $customer['vatId'] ?? null),
				'buyerAddress' => self::addressLine(address: $address),
				'buyerCountryCode' => strtoupper(self::countryOf(address: $address)),
			]
		);
	}//end buyer()

	/**
	 * A postal address object on one line: "Lindelaan 14, 3312 AB Zuiddrecht".
	 * A plain string is kept as it is; anything else, or an address without a
	 * street or city, gives ''.
	 *
	 * @param mixed $address The address object (street, houseNumber, postcode, city, country) or a string.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/shillinq-invoice-quick-draft/spec.md
	 */
	public static function addressLine(mixed $address): string {
		if (is_string($address) === true) {
			return trim($address);
		}

		if (is_array($address) === false) {
			return '';
		}

		$street = trim(self::text(value: $address['street'] ?? null) . ' ' . self::text(value: $address['houseNumber'] ?? null));
		$place = trim(self::text(value: $address['postcode'] ?? null) . ' ' . self::text(value: $address['city'] ?? null));
		if ($street === '' || self::text(value: $address['city'] ?? null) === '') {
			return '';
		}

		return $street . ', ' . $place;
	}//end addressLine()

	/**
	 * The ISO 3166-1 alpha-2 country of an address object, or ''.
	 *
	 * @param mixed $address The address object.
	 *
	 * @return string
	 */
	private static function countryOf(mixed $address): string {
		if (is_array($address) === false) {
			return '';
		}

		return self::text(value: $address['country'] ?? null);
	}//end countryOf()

	/**
	 * A scalar as trimmed text; anything else as ''.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	private static function text(mixed $value): string {
		if (is_scalar($value) === false) {
			return '';
		}

		return trim((string)$value);
	}//end text()

	/**
	 * The fields that hold a value.
	 *
	 * @param array<string, string> $fields The fields.
	 *
	 * @return array<string, string>
	 */
	private static function known(array $fields): array {
		return array_filter($fields, static fn (string $value): bool => $value !== '');
	}//end known()
}//end class
