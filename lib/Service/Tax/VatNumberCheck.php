<?php

/**
 * VAT number check
 *
 * Checks the VAT number on a customer, a supplier or an incoming supplier
 * invoice against the EU VIES register through ViesService, and writes the
 * outcome onto the record: valid, invalid or not reachable, with the date of
 * the last valid result (tax-vat-number-check).
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Tax
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-17-tax-vat-number-check/tasks.md#task-2.1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Tax;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCA\Shillinq\Kernel\Contracts\VatNumberCheckInterface;
use OCA\Shillinq\Kernel\Exception\VatNumberCheckRefusedException;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Service\ViesService;
use Psr\Log\LoggerInterface;

/**
 * Validates a record's VAT number through VIES and keeps the outcome on the record.
 */
class VatNumberCheck implements VatNumberCheckInterface {

	/**
	 * The VIES member state prefixes (Greece is EL, Northern Ireland XI).
	 *
	 * @var list<string>
	 */
	public const EU_PREFIXES = [
		'AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'EL', 'ES', 'FI', 'FR', 'HR', 'HU',
		'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK', 'XI',
	];

	/**
	 * Constructor.
	 *
	 * @param ViesService            $vies          The VIES client and evidence store.
	 * @param ObjectServiceInterface $objectService OpenRegister's object service.
	 * @param RegisterLocation        $settings Where the register lives (slug + OpenRegister availability).
	 * @param LoggerInterface        $logger        Logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ViesService $vies,
		private readonly ObjectServiceInterface $objectService,
		private readonly RegisterLocation $settings,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * Check a customer's or supplier's VAT number and write the outcome onto it (REQ-TVNC-001).
	 *
	 * A valid answer sets the status, the check date and the validity; an
	 * invalid one sets the status and the check date. When VIES cannot be
	 * reached the status reads not reachable and the date of the last valid
	 * result is kept, so the page shows when the number was last confirmed.
	 *
	 * @param string              $type   `customer` or `supplier`.
	 * @param array<string,mixed> $record The record, with `id` and `administrationId`.
	 *
	 * @return array{status:string,vatId:string,checkedAt:string,lastValidAt:?string,name:string,address:string}
	 *
	 * @throws VatNumberCheckRefusedException When the record carries no VAT number.
	 *
	 * @spec openspec/changes/archive/2026-11-17-tax-vat-number-check/tasks.md#task-2.1
	 */
	public function checkRecord(string $type, array $record): array {
		$target = self::RECORDS[$type];
		$number = trim((string)($record[$target['field']] ?? ''));
		if ($number === '') {
			throw new VatNumberCheckRefusedException(slug: 'vat-number-missing', message: 'This record has no VAT number to check.');
		}

		$administrationId = (string)($record['administrationId'] ?? '');
		$result = $this->vies->validate(administrationId: $administrationId, vatId: $number);
		$status = $this->status(result: $result);
		$lastValidAt = $this->lastValidAt(record: $record, check: ['prefix' => 'vatId', 'result' => $result, 'status' => $status]);

		$fields = ['vatIdValidationStatus' => $status, 'vatIdValidatedAt' => $lastValidAt];
		if ($status === 'valid') {
			$fields['vatIdValidUntil'] = $result['validUntil'];
		}

		$this->patch(schema: $target['schema'], id: (string)$record['id'], fields: $fields);

		return [
			'status' => $status,
			'vatId' => $result['vatId'],
			'checkedAt' => $result['validationTimestamp'],
			'lastValidAt' => $lastValidAt,
			'name' => $result['name'],
			'address' => $result['address'],
		];

	}//end checkRecord()

	/**
	 * Check the seller's number of an arrived supplier invoice when it is from another EU country (REQ-TVNC-003).
	 *
	 * Dutch and non-EU numbers are left alone. A failure is logged and never
	 * stops the intake.
	 *
	 * @param array<string,mixed> $invoice The saved supplier invoice, with `id`, `administrationId` and `sellerVatId`.
	 *
	 * @return array<string,string|null>|null The fields written, or null when no check applies.
	 *
	 * @spec openspec/changes/archive/2026-11-17-tax-vat-number-check/tasks.md#task-2.2
	 */
	public function checkSellerOnArrival(array $invoice): ?array {
		$number = $this->vies->canonicalVatId(vatId: (string)($invoice['sellerVatId'] ?? ''));
		if (self::isForeignEuVatId(number: $number) === false) {
			return null;
		}

		$invoiceId = (string)($invoice['id'] ?? '');
		if ($invoiceId === '') {
			return null;
		}

		try {
			$result = $this->vies->validate(administrationId: (string)($invoice['administrationId'] ?? ''), vatId: $number);
			$status = $this->status(result: $result);
			$fields = [
				'sellerVatIdValidationStatus' => $status,
				'sellerVatIdValidatedAt' => $this->lastValidAt(record: $invoice, check: ['prefix' => 'sellerVatId', 'result' => $result, 'status' => $status]),
			];
			$this->patch(schema: 'SupplierInvoice', id: $invoiceId, fields: $fields);

			return $fields;
		} catch (\Throwable $e) {
			$this->logger->warning(
				'VatNumberCheck: the seller VAT number of an arrived invoice was not checked',
				['invoiceId' => $invoiceId, 'exception' => $e->getMessage()]
			);

			return null;
		}

	}//end checkSellerOnArrival()

	/**
	 * Whether a canonical VAT number is one of another EU member state.
	 *
	 * @param string $number The canonical VAT number.
	 *
	 * @return bool
	 */
	private static function isForeignEuVatId(string $number): bool {
		$prefix = substr($number, 0, 2);
		return (strlen($number) < 4 || $prefix === 'NL' || in_array($prefix, self::EU_PREFIXES, true) === false) === false;
	}//end isForeignEuVatId()

	/**
	 * Map a VIES outcome onto the record's status enum.
	 *
	 * @param array<string,mixed> $result The ViesService outcome.
	 *
	 * @return string valid, invalid or vies_outage.
	 */
	private function status(array $result): string {
		if ((bool)$result['outage'] === true) {
			return 'vies_outage';
		}

		if ((bool)$result['valid'] === true) {
			return 'valid';
		}

		return 'invalid';

	}//end status()

	/**
	 * The date of the last valid result after this check.
	 *
	 * A valid answer is today's. Otherwise the record's earlier date stays, or,
	 * when VIES is down and the record has none, the last valid evidence VIES
	 * gave for this number in the administration.
	 *
	 * @param array<string,mixed> $record The record before the check.
	 * @param array<string,mixed> $check  Keys: prefix (`vatId` or `sellerVatId`), result (the ViesService outcome), status (the status written).
	 *
	 * @return string|null The date, or null when the number was never valid.
	 */
	private function lastValidAt(array $record, array $check): ?string {
		$prefix = (string)$check['prefix'];
		$result = $check['result'];
		$status = (string)$check['status'];
		if ($status === 'valid') {
			return (string)$result['validationTimestamp'];
		}

		$earlier = trim((string)($record[$prefix . 'ValidatedAt'] ?? ''));
		if ($earlier !== '') {
			return $earlier;
		}

		if ($status !== 'vies_outage') {
			return null;
		}

		$prior = $this->vies->findRecentValid(administrationId: (string)($record['administrationId'] ?? ''), vatId: (string)$result['vatId']);
		if ($prior === null) {
			return null;
		}

		return (string)($prior['validationTimestamp'] ?? '');

	}//end lastValidAt()

	/**
	 * Write the outcome fields onto the record (a partial write).
	 *
	 * @param string              $schema The schema slug.
	 * @param string              $id     The record id.
	 * @param array<string,mixed> $fields The fields to write.
	 *
	 * @return void
	 */
	private function patch(string $schema, string $id, array $fields): void {
		$this->objectService->patchObject(
			new ObjectPatch(
				objectId: $id,
				data: $fields,
				target: new ObjectFindTarget(register: $this->settings->getRegisterSlug(), schema: $schema)
			)
		);

	}//end patch()
}//end class
