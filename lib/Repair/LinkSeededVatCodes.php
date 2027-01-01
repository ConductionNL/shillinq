<?php

/**
 * Link Seeded VAT Codes
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The seeded sales and purchase VAT codes carry no ledger, so an invoice booked
 * through the journal cannot place its VAT (ledger-booking-types D7). This
 * step gives every administration its own copy of each seeded sales and purchase code,
 * linked to the VAT ledger its ledger hint names (2110 for sales, 1230 for purchases), where exactly one VAT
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
 */

declare(strict_types=1);

namespace OCA\Shillinq\Repair;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Kernel\Contracts\RegisterLocationInterface;
use OCA\Shillinq\Kernel\Support\ReadsSourceRowsInBatches;
use OCA\Shillinq\Service\Ledger\Booking\AdministrationVatCodeLinker;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Links each administration's sales and purchase VAT codes to its VAT ledgers, once.
 *
 * @spec openspec/changes/ledger-booking-types/specs/bookkeeping-journal-entries/spec.md
 */
class LinkSeededVatCodes implements IRepairStep {
	use ReadsSourceRowsInBatches;

	/**
	 * The repair-step display name.
	 *
	 * @return string The display name.
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function getName(): string {
		return 'Shillinq: link the VAT codes to each administration\'s VAT ledgers';
	}//end getName()

	/**
	 * Wire the register location, logger and object service.
	 *
	 * @param RegisterLocationInterface $settingsService The register location, read for the register slug.
	 * @param LoggerInterface           $logger          The logger.
	 * @param ObjectServiceInterface    $objectService   OpenRegister's object service (ADR-083).
	 */
	public function __construct(
		private readonly RegisterLocationInterface $settingsService,
		private readonly LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
	) {
	}//end __construct()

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
			$linker = new AdministrationVatCodeLinker(registerLocation: $this->settingsService, objectService: $this->objectService);
			$codes  = $linker->codes();
			$linked = 0;
			foreach ($this->administrations() as $administration) {
				$linked += $this->linkAdministration(output: $output, link: ['linker' => $linker, 'administration' => $administration, 'codes' => $codes]);
			}

			$output->info(sprintf('Shillinq: %d VAT code(s) linked to a VAT ledger.', $linked));
		} catch (Throwable $e) {
			$output->warning('Shillinq: linking the VAT codes failed: '.$e->getMessage());
			$this->logger->warning('Shillinq: linking the VAT codes failed', ['exception' => $e->getMessage()]);
		}
	}//end run()

	/**
	 * Link one administration's codes and list the ones it cannot link.
	 *
	 * @param IOutput                                                                                  $output The repair-step output.
	 * @param array{linker: AdministrationVatCodeLinker, administration: mixed, codes: list<array>} $link   The linker,
	 *                                                                                                   the administration
	 *                                                                                                   and every VatCode.
	 *
	 * @return int The number of codes linked.
	 */
	private function linkAdministration(IOutput $output, array $link): int {
		$administrationId = ObjectIdentifier::resolve(saved: $link['administration']);
		$result = $link['linker']->link(administrationId: $administrationId, codes: $link['codes']);
		foreach ($result['unlinked'] as $code => $reason) {
			$message = sprintf('Shillinq: VAT code %s of administration %s is not linked: %s.', $code, $administrationId, $reason);
			$output->warning($message.' Link its VAT ledger by hand.');
		}

		return $result['linked'];
	}//end linkAdministration()

	/**
	 * Every administration.
	 *
	 * @return array<int,mixed>
	 */
	private function administrations(): array {
		return $this->readAllRows(
			objectService: $this->objectService,
			registerSlug: $this->settingsService->getRegisterSlug(),
			schema: 'Administration',
			filters: []
		);
	}//end administrations()
}//end class
