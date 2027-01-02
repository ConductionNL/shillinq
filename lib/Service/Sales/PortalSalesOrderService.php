<?php

/**
 * PortalSalesOrderService: stores a client's portal order as a requested sales order.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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
 * @spec openspec/changes/portal-sales-order/specs/portal-sales-order/spec.md#requirement-a-client-administrators-portal-order-is-stored-as-a-requested-sales-order-req-pso-001
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Sales;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Portal\CatalogueProducts;
use OCA\Shillinq\Portal\PortalOrderPricing;
use OCA\Shillinq\Service\Billing\ContractCustomers;
use OCA\Shillinq\Support\RegisterSlug;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Saves the order a client administrator placed in the portal.
 *
 * The caller has verified the portal assertion. The client is found by the
 * assertion's `clientId` claim as a CustomerMaster `externalReference`, the lines are
 * priced from shillinq's own catalogue, and one SalesOrder is saved in state
 * `requested` for a person to confirm or decline.
 *
 * @spec openspec/changes/portal-sales-order/specs/portal-sales-order/spec.md#requirement-a-client-administrators-portal-order-is-stored-as-a-requested-sales-order-req-pso-001
 */
class PortalSalesOrderService {

	public const PLACED = 'placed';

	public const FORBIDDEN = 'forbidden';

	public const UNPROCESSABLE = 'unprocessable';

	public const DOWNSTREAM_ERROR = 'downstream_error';

	private const MAX_PURCHASE_NUMBER = 100;

	/**
	 * The claim that carries the client's pipelinq id: portaliq puts the value of the
	 * action's `scopeClaim` (`pipelinq.clientId`) in the assertion under its bare name.
	 */
	private const CLIENT_ID_CLAIM = 'clientId';

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object service.
	 * @param IAppConfig             $appConfig     Names the register.
	 * @param ContractCustomers      $customers     Finds the CustomerMaster of a client id.
	 * @param CatalogueProducts      $catalogue     Reads the catalogue the lines are priced from.
	 * @param LoggerInterface        $logger        The logger.
	 * @param PortalOrderPricing     $pricing       Prices the lines.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly IAppConfig $appConfig,
		private readonly ContractCustomers $customers,
		private readonly CatalogueProducts $catalogue,
		private readonly LoggerInterface $logger,
		private readonly PortalOrderPricing $pricing=new PortalOrderPricing(),
	) {
	}//end __construct()

	/**
	 * Stores the order.
	 *
	 * @param array<string, mixed> $claims         The verified assertion's claims.
	 * @param array<int, mixed>    $lines          The forwarded lines: `product` and `quantity`.
	 * @param string               $purchaseNumber The client's own purchase number.
	 * @param string               $term           `monthly` or `yearly`.
	 *
	 * @return array{status: string, order?: array{id: string, orderNumber: string, monthlyCents: int}} The outcome.
	 *
	 * @spec openspec/changes/portal-sales-order/specs/portal-sales-order/spec.md#requirement-a-client-administrators-portal-order-is-stored-as-a-requested-sales-order-req-pso-001
	 */
	public function place(array $claims, array $lines, string $purchaseNumber, string $term=PortalOrderPricing::TERM_MONTHLY): array {
		$clientId = trim((string)($claims[self::CLIENT_ID_CLAIM] ?? ''));
		if ((string)($claims['audience'] ?? '') !== 'client' || $clientId === '') {
			return ['status' => self::FORBIDDEN];
		}

		try {
			$customerId = $this->customers->idFor(clientRef: $clientId);
			if ($customerId === '') {
				return ['status' => self::FORBIDDEN];
			}

			$priced = $this->pricing->price(requestLines: $lines, catalogue: $this->catalogueRows(), term: $term);
			if ($priced === null) {
				return ['status' => self::UNPROCESSABLE];
			}

			$orderNumber = self::orderNumber();
			$orderId     = $this->save(
				schema: 'SalesOrder',
				object: [
					'orderNumber'       => $orderNumber,
					'customerReference' => $customerId,
					'orderDate'         => gmdate('Y-m-d'),
					'currency'          => 'EUR',
					'status'            => 'requested',
					'origin'            => 'portal',
					'purchaseNumber'    => self::purchaseNumber(value: $purchaseNumber),
				]
			);
			foreach ($priced['lines'] as $line) {
				$this->save(schema: 'SalesOrderLine', object: (['salesOrder' => $orderId] + $line));
			}
		} catch (Throwable $e) {
			$this->logger->error('Shillinq: storing a portal order failed', ['exception' => $e->getMessage()]);
			return ['status' => self::DOWNSTREAM_ERROR];
		}//end try

		return [
			'status' => self::PLACED,
			'order'  => ['id' => $orderId, 'orderNumber' => $orderNumber, 'monthlyCents' => $priced['monthlyCents']],
		];
	}//end place()

	/**
	 * A new order number: `SO-P-<date>-<six hex characters>`.
	 *
	 * @return string The number.
	 *
	 * @spec openspec/changes/portal-sales-order/specs/portal-sales-order/spec.md#requirement-a-client-administrators-portal-order-is-stored-as-a-requested-sales-order-req-pso-001
	 */
	public static function orderNumber(): string {
		return 'SO-P-'.gmdate('Ymd').'-'.strtoupper(bin2hex(random_bytes(3)));
	}//end orderNumber()

	/**
	 * The purchase number as stored: trimmed, at most 100 characters, or null when empty.
	 *
	 * @param string $value The forwarded purchase number.
	 *
	 * @return string|null The stored value.
	 *
	 * @spec openspec/changes/portal-sales-order/specs/portal-sales-order/spec.md#requirement-a-client-administrators-portal-order-is-stored-as-a-requested-sales-order-req-pso-001
	 */
	public static function purchaseNumber(string $value): ?string {
		$value = mb_substr(trim($value), 0, self::MAX_PURCHASE_NUMBER);
		if ($value === '') {
			return null;
		}

		return $value;
	}//end purchaseNumber()

	/**
	 * The public catalogue rows, each with its `id`.
	 *
	 * @return list<array<string, mixed>> The rows.
	 */
	private function catalogueRows(): array {
		$rows = [];
		foreach ($this->catalogue->publicRows() as $row) {
			$rows[] = (['id' => ObjectIdentifier::resolve(saved: $row)] + $row);
		}

		return $rows;
	}//end catalogueRows()

	/**
	 * Saves one object and answers its id.
	 *
	 * @param string               $schema The schema.
	 * @param array<string, mixed> $object The values.
	 *
	 * @return string The saved object's id.
	 */
	private function save(string $schema, array $object): string {
		$saved = $this->objectService->saveObject(
			object: $object,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: RegisterSlug::fromConfig(config: $this->appConfig), schema: $schema))
		);

		return ObjectIdentifier::resolve(saved: $saved);
	}//end save()
}//end class
