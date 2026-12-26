<?php

/**
 * Contract customers
 *
 * Finds the shillinq customer a pipelinq contract is billed to: the one
 * CustomerMaster whose externalReference is the contract's clientRef (the
 * decision-174 link BillablePeriodInvoiceService uses). None or several
 * answers '', so a contract is never billed to a guessed customer.
 *
 * Shared by the signing listener and the yearly billing job.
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
use OCA\Shillinq\Support\RegisterSlug;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCP\IAppConfig;

/**
 * Maps a pipelinq client to its one shillinq customer.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) RegisterSlug and ObjectIdentifier are pure static helpers.
 *
 * @spec openspec/specs/recurring-invoicing/spec.md
 */
class ContractCustomers {

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object service.
	 * @param IAppConfig             $appConfig     App config for the register slug.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * The id of the one CustomerMaster whose externalReference is the client, or ''.
	 *
	 * @param string $clientRef The pipelinq client id.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/recurring-invoicing/spec.md
	 */
	public function idFor(string $clientRef): string {
		if ($clientRef === '') {
			return '';
		}

		$register = RegisterSlug::fromConfig(config: $this->appConfig);
		$found    = $this->objectService->setRegister($register)->setSchema('CustomerMaster')->findAll(
			['filters' => ['externalReference' => $clientRef], 'limit' => 2],
			_rbac: false,
			_multitenancy: false
		);
		if (count($found) !== 1) {
			return '';
		}

		return ObjectIdentifier::resolve(saved: $found[0]);
	}//end idFor()

	/**
	 * The invoice context of a contract row: its id, its one customer and the billing day.
	 *
	 * Null when the row has no id or no single customer carries its clientRef.
	 *
	 * @param mixed                 $row        The contract, as array or entity.
	 * @param array{0: int, 1: int} $billingDay The yearly billing day.
	 *
	 * @return ContractInvoiceContext|null
	 *
	 * @spec openspec/specs/recurring-invoicing/spec.md
	 */
	public function contextFor(mixed $row, array $billingDay): ?ContractInvoiceContext {
		$contractId = ObjectIdentifier::resolve(saved: $row);
		$customerId = $this->idFor(clientRef: (string) (self::dataOf(row: $row)['clientRef'] ?? ''));
		if ($contractId === '' || $customerId === '') {
			return null;
		}

		return new ContractInvoiceContext(contractId: $contractId, customerId: $customerId, billingDay: $billingDay);
	}//end contextFor()

	/**
	 * Whether a contract came from a signed quote, and so is billed by shillinq.
	 *
	 * @param array<string, mixed> $contract The contract.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/recurring-invoicing/spec.md
	 */
	public static function billable(array $contract): bool {
		return (string) ($contract['sourceQuoteRef'] ?? '') !== '';
	}//end billable()

	/**
	 * The data of a contract row, array or entity; [] when it has none.
	 *
	 * @param mixed $row The row.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/recurring-invoicing/spec.md
	 */
	public static function dataOf(mixed $row): array {
		if (is_object($row) === true && method_exists($row, 'getObject') === true) {
			$row = $row->getObject();
		}

		if (is_array($row) === false) {
			return [];
		}

		return $row;
	}//end dataOf()
}//end class
