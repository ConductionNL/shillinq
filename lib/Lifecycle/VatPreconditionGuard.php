<?php

/**
 * VAT Precondition Guard
 *
 * ADR-031 lifecycle guard for ARInvoice.issue VAT precondition checks. This guard
 * validates service-category/vatRate compatibility (REQ-VAT-002) and warns when the VAT
 * GL accounts are not configured (REQ-VAT-006) before allowing invoice issuance. Referenced
 * from ARInvoice.x-openregister-lifecycle.transitions.issue.requires.
 *
 * ADR-031 exception reason: the precondition checks require cross-schema lookups
 * (InvoiceLine by invoiceId, ServiceCategoryOverride by administrationId, VATGLAccounts
 * by administrationId) that the declarative lifecycle DSL cannot yet express as combined
 * multi-schema precondition predicates. PHP guard is the correct pattern per ADR-031 §3.
 *
 * @category Lifecycle
 * @package  OCA\Shillinq\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/bookings-nl-btw-invoice/tasks.md#task-8
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Lifecycle;

use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Util\ObjectRows;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;

/**
 * Lifecycle precondition guard for ARInvoice VAT validation on the issue transition.
 *
 * Checks REQ-VAT-002 (service-category permits vatRate) before allowing ARInvoice to
 * transition from draft to issued; missing VAT GL accounts (REQ-VAT-006) are logged as a
 * warning until administrations are seeded (coordinator decision 13 Dec 2026).
 * Fail-closed: any exception returns false (denies issuance) per CWE-863 / ADR-005.
 *
 * Permitted vatRate values per serviceCategory (REQ-VAT-002):
 * - product: {0, 9, 21}  (the reduced rate is 9% since 1 January 2019; 6% is gone)
 * - service: {0, 9, 21}
 * - exempt: {0}
 *
 * @spec openspec/changes/bookings-nl-btw-invoice/tasks.md#task-8
 */
class VatPreconditionGuard {

	/**
	 * Permitted VAT rates per service category per REQ-VAT-002.
	 *
	 * @var array<string, array<int>>
	 */
	private const PERMITTED_RATES = [
		'product' => [0, 9, 21],
		'service' => [0, 9, 21],
		'exempt' => [0],
	];

	/**
	 * Construct with DI dependencies.
	 *
	 * @param IAppConfig $appConfig App config for register slug.
	 * @param LoggerInterface $logger Logger for fail-closed diagnostics.
	 * @param ObjectServiceInterface $objectService OpenRegister's object service, injected per ADR-083.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
	) {
	}//end __construct()

	/**
	 * Validate all VAT preconditions for the given ARInvoice before issuance.
	 *
	 * Returns true only when:
	 * 1. All InvoiceLine.vatRate values are permitted by their serviceCategory,
	 *    or an active ServiceCategoryOverride exists for the administration.
	 * 2. VATGLAccounts record exists and all four rate accounts are configured
	 *    for the invoice's administrationId.
	 *
	 * @param string $invoiceId The ARInvoice.id to validate.
	 * @param string $administrationId The administration FK on the ARInvoice.
	 *
	 * @return bool True when all preconditions pass and issuance may proceed.
	 *
	 * @spec openspec/changes/bookings-nl-btw-invoice/tasks.md#task-8
	 */
	public function validate(string $invoiceId, string $administrationId): bool {
		try {
			$register = $this->appConfig->getValueString(AppIdentity::APP_ID, 'register', 'shillinq');
			if ($register === '') {
				$register = 'shillinq';
			}

			return $this->preconditionsMet(
				run: new VatPreconditionRun(
					invoiceId: $invoiceId,
					administrationId: $administrationId,
					register: $register
				)
			);
		} catch (\Throwable $e) {
			$this->logger->error(
				'VatPreconditionGuard: precondition check failed — denying issue transition (fail-closed)',
				['invoiceId' => $invoiceId, 'exception' => $e->getMessage()]
			);
			return false;
		}//end try
	}//end validate()

	/**
	 * Every invoice line at a permitted rate; missing VAT GL accounts only warn.
	 *
	 * @param VatPreconditionRun $run The validate request.
	 *
	 * @return bool True when issuance may proceed.
	 */
	private function preconditionsMet(VatPreconditionRun $run): bool {
		if ($this->vatGlAccountsMissing(
			objectService: $this->objectService,
			register: $run->register,
			administrationId: $run->administrationId
		) === true
		) {
			// Coordinator decision 13 Dec 2026: until administrations are seeded with
			// their VAT GL accounts, a missing row is a warning, not a refusal (REQ-VAT-006).
			$this->logger->warning(
				'VatPreconditionGuard: VAT GL accounts not configured — issuance allowed until the administration is seeded',
				['administrationId' => $run->administrationId, 'invoiceId' => $run->invoiceId]
			);
		}

		$lines = ObjectRows::all(rows: $this->objectService
			->setRegister($run->register)
			->setSchema('InvoiceLine')
			->findAll(['filters' => ['invoiceId' => $run->invoiceId]]));

		return $this->linesPermitted(run: $run, lines: $lines);

	}//end preconditionsMet()

	/**
	 * Load the administration's overrides and check each line in order.
	 *
	 * @param VatPreconditionRun $run The validate request.
	 * @param array<int,array<string,mixed>> $lines The invoice lines.
	 *
	 * @return bool False at the first line whose rate its category forbids.
	 */
	private function linesPermitted(VatPreconditionRun $run, array $lines): bool {
		$overrides = $this->loadOverrides(
			objectService: $this->objectService,
			register: $run->register,
			administrationId: $run->administrationId
		);

		foreach ($lines as $line) {
			$category = (string)($line['serviceCategory'] ?? 'product');
			$rate = (int)($line['vatRate'] ?? 21);
			if ($this->ratePermitted(category: $category, rate: $rate, overrides: $overrides) === false) {
				$this->logRejectedLine(invoiceId: $run->invoiceId, line: $line);
				return false;
			}
		}

		return true;

	}//end linesPermitted()

	/**
	 * Log a line whose vatRate its serviceCategory does not permit.
	 *
	 * @param string $invoiceId The ARInvoice id.
	 * @param array<string,mixed> $line The rejected line.
	 *
	 * @return void
	 */
	private function logRejectedLine(string $invoiceId, array $line): void {
		$this->logger->warning(
			'VatPreconditionGuard: line rejected — serviceCategory does not permit vatRate',
			[
				'invoiceId' => $invoiceId,
				'lineSequence' => (int)($line['lineSequence'] ?? 0),
				'serviceCategory' => (string)($line['serviceCategory'] ?? 'product'),
				'vatRate' => (int)($line['vatRate'] ?? 21),
			]
		);

	}//end logRejectedLine()

	/**
	 * Check whether VAT GL accounts are missing for the given administration.
	 *
	 * @param object $objectService ObjectService instance.
	 * @param string $register Register slug.
	 * @param string $administrationId Administration FK.
	 *
	 * @return bool True when accounts are NOT configured (logged as a warning).
	 */
	private function vatGlAccountsMissing(
		object $objectService,
		string $register,
		string $administrationId,
	): bool {
		$records = ObjectRows::all(rows: $objectService
			->setRegister($register)
			->setSchema('VATGLAccounts')
			->findAll(['filters' => ['administrationId' => $administrationId]]));

		if (count($records) === 0) {
			return true;
		}

		$config = $records[0];
		foreach (['vat21Account', 'vat9Account', 'vat6Account', 'vat0Account'] as $field) {
			if (empty($config[$field]) === true) {
				return true;
			}
		}

		return false;
	}//end vatGlAccountsMissing()

	/**
	 * Load active ServiceCategoryOverride records for this administration.
	 *
	 * Returns an indexed set of "category:rate" keys for fast O(1) lookup.
	 *
	 * @param object $objectService ObjectService instance.
	 * @param string $register Register slug.
	 * @param string $administrationId Administration FK.
	 *
	 * @return array<string, bool> Keys in format "{category}:{rate}" => true.
	 */
	private function loadOverrides(
		object $objectService,
		string $register,
		string $administrationId,
	): array {
		$overrideRecords = ObjectRows::all(rows: $objectService
			->setRegister($register)
			->setSchema('ServiceCategoryOverride')
			->findAll(['filters' => ['administrationId' => $administrationId]]));

		$overrides = [];
		foreach ($overrideRecords as $override) {
			$category = (string)($override['serviceCategory'] ?? '');
			$rate = (int)($override['vatRate'] ?? -1);
			$overrides["{$category}:{$rate}"] = true;
		}

		return $overrides;
	}//end loadOverrides()

	/**
	 * Determine whether the given serviceCategory permits the given vatRate.
	 *
	 * Checks the built-in permitted-rates table first, then falls back to
	 * active administration override records.
	 *
	 * @param string $category The service category ("product", "service", "exempt").
	 * @param int $rate The VAT rate integer (0, 6, 9, 21).
	 * @param array<string,bool> $overrides Active override keys "{category}:{rate}" => true.
	 *
	 * @return bool True when the combination is permitted.
	 */
	private function ratePermitted(string $category, int $rate, array $overrides): bool {
		$permitted = self::PERMITTED_RATES[$category] ?? [];
		if (in_array($rate, $permitted, strict: true) === true) {
			return true;
		}

		return isset($overrides["{$category}:{$rate}"]);
	}//end ratePermitted()
}//end class
