<?php

/**
 * Shillinq AdministrationVatCodeLinker
 *
 * Links one administration's sales and purchase VAT codes to its VAT ledger: reads the codes and the
 * administration's accounts, plans the links with VatCodeLedgerLinks and saves each linked
 * copy. Used by the upgrade repair step for every administration, and by chart seeding for
 * the administration just seeded, so a new administration can book VAT at once (D7a).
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Ledger\Booking;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Kernel\Contracts\RegisterLocationInterface;
use OCA\Shillinq\Kernel\Support\ReadsSourceRowsInBatches;
use OCA\Shillinq\Util\ObjectIdentifier;

/**
 * Links the sales and purchase VAT codes of one administration, idempotently.
 *
 * @spec openspec/changes/ledger-booking-types/specs/bookkeeping-journal-entries/spec.md
 */
class AdministrationVatCodeLinker {
	use ReadsSourceRowsInBatches;

	/**
	 * Constructor.
	 *
	 * @param RegisterLocationInterface $registerLocation Where the register lives.
	 * @param ObjectServiceInterface    $objectService    OpenRegister's object service (ADR-083).
	 */
	public function __construct(
		private readonly RegisterLocationInterface $registerLocation,
		private readonly ObjectServiceInterface $objectService,
	) {
	}//end __construct()

	/**
	 * Every VatCode, to pass to link() for each administration in one pass.
	 *
	 * @return list<array<string,mixed>>
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function codes(): array {
		return $this->rows(schema: 'VatCode', filters: []);
	}//end codes()

	/**
	 * Link one administration's codes.
	 *
	 * @param string                         $administrationId The administration, as its accounts carry it.
	 * @param list<array<string,mixed>>|null $codes            Every VatCode (codes()), or null to read them.
	 *
	 * @return array{linked: int, unlinked: array<string,string>} How many were linked, and each unlinked code with its reason.
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function link(string $administrationId, ?array $codes=null): array {
		$plan = VatCodeLedgerLinks::plan(
			codes: self::split(codes: ($codes ?? $this->codes()), administrationId: $administrationId),
			accounts: $this->rows(schema: 'Account', filters: ['administrationId' => $administrationId])
		);
		foreach ($plan['link'] as $code) {
			$this->save(object: array_merge($code, ['administrationId' => $administrationId]));
		}

		return ['linked' => count($plan['link']), 'unlinked' => $plan['unlinked']];
	}//end link()

	/**
	 * The seeded codes and one administration's own codes.
	 *
	 * @param list<array<string,mixed>> $codes            Every VatCode.
	 * @param string                    $administrationId The administration.
	 *
	 * @return array{shared: list<array<string,mixed>>, own: list<array<string,mixed>>}
	 */
	private static function split(array $codes, string $administrationId): array {
		$owner = static fn (array $code): string => (string) ($code['administrationId'] ?? '');

		return [
			'shared' => array_values(array_filter($codes, static fn (array $code): bool => $owner($code) === '')),
			'own'    => array_values(array_filter($codes, static fn (array $code): bool => $owner($code) === $administrationId)),
		];
	}//end split()

	/**
	 * Every object of a schema as plain arrays.
	 *
	 * @param string              $schema  The schema slug.
	 * @param array<string,mixed> $filters The filters.
	 *
	 * @return list<array<string,mixed>> Each payload, with the object's identity under `id` when the payload has none.
	 */
	private function rows(string $schema, array $filters): array {
		$rows = $this->readAllRows(
			objectService: $this->objectService,
			registerSlug: $this->registerLocation->getRegisterSlug(),
			schema: $schema,
			filters: $filters
		);

		return array_values(array_map(fn (mixed $row): array => $this->rowPayload(row: $row) + ['id' => ObjectIdentifier::resolve(saved: $row)], $rows));
	}//end rows()

	/**
	 * Save one linked code as a new object.
	 *
	 * @param array<string,mixed> $object The code.
	 *
	 * @return void
	 */
	private function save(array $object): void {
		$this->objectService->saveObject(
			object: $object,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $this->registerLocation->getRegisterSlug(), schema: 'VatCode')),
			_rbac: false,
			_multitenancy: false
		);
	}//end save()
}//end class
