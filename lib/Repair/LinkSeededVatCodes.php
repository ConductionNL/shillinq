<?php

/**
 * Link Seeded VAT Codes
 *
 * The seeded VAT codes carry no ledger, so an invoice booked through the
 * journal cannot place its VAT (ledger-booking-types D7). This step gives
 * every administration its own copy of each seeded sales and purchase code,
 * linked to the VAT ledger its ledger hint names, where exactly one VAT
 * control account carries that number (D7a). A code the administration
 * already has its own copy of is left alone, so a link a bookkeeper made is
 * never overwritten and the step can run on every upgrade. Codes it cannot
 * link are listed per administration, for the administrator to link by hand.
 *
 * Runs post-migration, after BackfillControlAccountRoles has marked the VAT
 * accounts. Best-effort: a failure warns and never blocks the upgrade.
 *
 * @category Repair
 * @package  OCA\Shillinq\Repair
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

namespace OCA\Shillinq\Repair;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget as SaveTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Kernel\Contracts\RegisterLocationInterface;
use OCA\Shillinq\Kernel\Support\ReadsSourceRowsInBatches;
use OCA\Shillinq\Service\Ledger\Booking\VatCodeLedgerLinks;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;

/**
 * Links each administration's sales and purchase VAT codes to its VAT ledgers, once.
 *
 * @spec openspec/changes/ledger-booking-types/specs/bookkeeping-journal-entries/spec.md
 */
class LinkSeededVatCodes implements IRepairStep {
	use ReadsSourceRowsInBatches;

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface    $objectService   OpenRegister's object service (ADR-083).
	 * @param RegisterLocationInterface $settingsService Where the register lives.
	 * @param LoggerInterface           $logger          The logger.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly RegisterLocationInterface $settingsService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The repair-step display name.
	 *
	 * @return string The display name.
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function getName(): string {
		return 'Shillinq: link the sales and purchase VAT codes to each administration\'s VAT ledgers';
	}//end getName()

	/**
	 * Link the codes of every administration.
	 *
	 * @param IOutput $output The repair-step output.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function run(IOutput $output): void {
		try {
			$codes  = $this->rows(schema: 'VatCode', filters: []);
			$linked = 0;
			foreach ($this->rows(schema: 'Administration', filters: []) as $administration) {
				$linked += $this->linkAdministration(output: $output, scope: ['administration' => $administration, 'codes' => $codes]);
			}

			$output->info(sprintf('Shillinq: %d VAT code(s) linked to a VAT ledger.', $linked));
		} catch (\Throwable $e) {
			$output->warning('Shillinq: linking the VAT codes failed: '.$e->getMessage());
			$this->logger->warning('Shillinq: linking the VAT codes failed', ['exception' => $e->getMessage()]);
		}
	}//end run()

	/**
	 * Link one administration's codes and list the ones it cannot link.
	 *
	 * @param IOutput                                                                          $output The repair-step output.
	 * @param array{administration: array<string,mixed>, codes: list<array<string,mixed>>} $scope  The administration and every VatCode.
	 *
	 * @return int The number of codes linked.
	 */
	private function linkAdministration(IOutput $output, array $scope): int {
		$administrationId = ObjectIdentifier::resolve(saved: $scope['administration']);
		$plan = VatCodeLedgerLinks::plan(
			codes: self::split(codes: $scope['codes'], administrationId: $administrationId),
			accounts: $this->rows(schema: 'Account', filters: ['administrationId' => $administrationId])
		);
		foreach ($plan['link'] as $code) {
			$this->save(object: array_merge($code, ['administrationId' => $administrationId]));
		}

		foreach ($plan['unlinked'] as $code => $reason) {
			$message = sprintf('Shillinq: VAT code %s of administration %s is not linked: %s.', $code, $administrationId, $reason);
			$output->warning($message.' Link its VAT ledger by hand.');
		}

		return count($plan['link']);
	}//end linkAdministration()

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
			registerSlug: $this->settingsService->getRegisterSlug(),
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
			options: new ObjectSaveOptions(target: new SaveTarget(register: $this->settingsService->getRegisterSlug(), schema: 'VatCode')),
			_rbac: false,
			_multitenancy: false
		);
	}//end save()
}//end class
