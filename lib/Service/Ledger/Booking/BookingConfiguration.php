<?php

/**
 * Shillinq BookingConfiguration
 *
 * An administration's VAT codes and ledgers, read from the register, as the booking journal reads them (design D7, D8).
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Ledger\Booking
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Ledger\Booking;

use OCA\OpenRegister\Contract\ObjectServiceInterface;

/**
 * Reads the configuration a native booking needs: the VAT codes (shared
 * defaults first, then the administration's own) and the administration's
 * accounts by identity.
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */
final class BookingConfiguration {

	/**
	 * Wire the object service.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object service (ADR-083).
	 * @param string                 $register      The register slug.
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly string $register,
	) {
	}//end __construct()

	/**
	 * The bookable VAT codes of an administration.
	 *
	 * @param string $administrationId The administration.
	 *
	 * @return array<string,array<string,mixed>> As VatCodeTable::fromObjects answers them under `codes`.
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function vatCodes(string $administrationId): array {
		return $this->vatTable(administrationId: $administrationId)['codes'];
	}//end vatCodes()

	/**
	 * The VAT code table of an administration: the bookable codes and those still waiting for their ledger.
	 *
	 * @param string $administrationId The administration.
	 *
	 * @return array{codes:array<string,array<string,mixed>>,unlinked:list<string>,awaitingLink:array<string,array<string,mixed>>}
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function vatTable(string $administrationId): array {
		$shared = [];
		$own    = [];
		foreach ($this->rows(schema: 'VatCode', query: ['limit' => 1000]) as $object) {
			$owner = (string) ($object['administrationId'] ?? '');
			if ($owner === '') {
				$shared[] = $object;
			} else if ($owner === $administrationId) {
				$own[] = $object;
			}
		}

		return VatCodeTable::fromObjects(objects: array_merge($shared, $own));
	}//end vatTable()

	/**
	 * The administration's accounts by identity.
	 *
	 * @param string $administrationId The administration.
	 *
	 * @return AccountLedgers
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function ledgers(string $administrationId): AccountLedgers {
		return new AccountLedgers(accounts: $this->rows(schema: 'Account', query: ['filters' => ['administrationId' => $administrationId]]));
	}//end ledgers()

	/**
	 * The objects of a schema as plain arrays.
	 *
	 * @param string              $schema The schema slug.
	 * @param array<string,mixed> $query  The findAll query.
	 *
	 * @return list<array<string,mixed>>
	 */
	private function rows(string $schema, array $query): array {
		$found = $this->objectService->setRegister($this->register)->setSchema($schema)->findAll($query);

		return array_values(array_map(static fn (mixed $row): array => self::toArray(row: $row), $found));
	}//end rows()

	/**
	 * An ObjectEntity or array as a plain array.
	 *
	 * @param mixed $row A findAll row.
	 *
	 * @return array<string,mixed>
	 */
	private static function toArray(mixed $row): array {
		if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
			return (array) $row->jsonSerialize();
		}

		return (array) $row;
	}//end toArray()
}//end class
