<?php

/**
 * Purchase Order Acknowledgement Service
 *
 * A supplier acknowledges an issued purchase order from the portal.
 *
 * @category Service
 * @package  OCA\Shillinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/portal-supplier-po-acknowledgement/specs/portal-supplier-po-acknowledgement/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Kernel\Contracts\PurchaseOrderAcknowledgementServiceInterface;
use OCA\Shillinq\Lifecycle\PurchaseOrderAcknowledgementGuard;
use OCA\Shillinq\Portal\PortalSubjectResolver;
use OCA\Shillinq\Util\ObjectIdentifier;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Acknowledges a purchase order for the supplier a verified portal assertion proves.
 *
 * The supplier is the `supplierId` claim of the assertion, never a request field. An order of
 * another supplier answers the same as an order that does not exist. The `acknowledge`
 * transition of the order's lifecycle stamps it and keeps it in state `sent`.
 *
 * @spec openspec/changes/portal-supplier-po-acknowledgement/specs/portal-supplier-po-acknowledgement/spec.md
 */
class PurchaseOrderAcknowledgementService implements PurchaseOrderAcknowledgementServiceInterface {

	private const OBJECT_SERVICE = 'OCA\\OpenRegister\\Service\\ObjectService';

	private const TRANSITION_ENGINE = 'OCA\\OpenRegister\\Service\\Lifecycle\\TransitionEngine';

	private const REGISTER = 'shillinq';

	private const SCHEMA = 'PurchaseOrder';

	private const TRANSITION = 'acknowledge';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface                  $container The container, for OpenRegister's services.
	 * @param LoggerInterface                     $logger    The logger.
	 * @param PortalSubjectResolver               $subjects  The subject resolver.
	 * @param PurchaseOrderAcknowledgementGuard   $guard     The acknowledge precondition.
	 *
	 * @spec openspec/changes/portal-supplier-po-acknowledgement/specs/portal-supplier-po-acknowledgement/spec.md
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		private readonly PortalSubjectResolver $subjects = new PortalSubjectResolver(),
		private readonly PurchaseOrderAcknowledgementGuard $guard = new PurchaseOrderAcknowledgementGuard(),
	) {
	}//end __construct()

	/**
	 * Acknowledge an issued purchase order for the supplier the assertion proves.
	 *
	 * @param array<string, mixed> $claims  The verified portal claims.
	 * @param string               $orderId The purchase order's id.
	 *
	 * @return string One of the interface constants.
	 *
	 * @spec openspec/changes/portal-supplier-po-acknowledgement/specs/portal-supplier-po-acknowledgement/spec.md
	 */
	public function acknowledge(array $claims, string $orderId): string {
		$orderId    = trim($orderId);
		$supplierId = self::supplierId(claims: $claims);
		if ((string)($claims['audience'] ?? '') !== 'supplier' || $supplierId === '' || $this->subjects->isOpaqueId(target: $orderId) === false) {
			return self::FORBIDDEN;
		}

		try {
			$order = $this->ownedOrder(orderId: $orderId, supplierId: $supplierId);
			if ($order === null) {
				return self::FORBIDDEN;
			}

			if ($this->guard->check(object: $order, action: self::TRANSITION, userId: '')->isAllowed() === false) {
				return self::NOT_ACKNOWLEDGEABLE;
			}

			$this->container->get(self::TRANSITION_ENGINE)->transitionAsSystem(
				$orderId,
				self::TRANSITION,
				AppIdentity::APP_ID,
				['acknowledgedBySupplierId' => $supplierId]
			);
		} catch (Throwable $e) {
			$this->logger->error('Shillinq: acknowledging a purchase order from the portal failed', ['exception' => $e->getMessage()]);
			return self::DOWNSTREAM_ERROR;
		}//end try

		return self::ACKNOWLEDGED;
	}//end acknowledge()

	/**
	 * The supplier the assertion proves: the shillinq-namespaced claim, else the flat one.
	 *
	 * @param array<string, mixed> $claims The verified claims.
	 *
	 * @return string The supplier id, empty when the assertion carries none.
	 *
	 * @spec openspec/changes/portal-supplier-po-acknowledgement/specs/portal-supplier-po-acknowledgement/spec.md
	 */
	public static function supplierId(array $claims): string {
		$namespaced = $claims['shillinq'] ?? null;
		if (is_array($namespaced) === true && is_string($namespaced['supplierId'] ?? null) === true) {
			return trim($namespaced['supplierId']);
		}

		if (is_string($claims['supplierId'] ?? null) === true) {
			return trim($claims['supplierId']);
		}

		return '';
	}//end supplierId()

	/**
	 * The order, only when it belongs to the supplier.
	 *
	 * @param string $orderId    The order id.
	 * @param string $supplierId The proven supplier.
	 *
	 * @return array<string, mixed>|null The order, or null when it is missing or another supplier's.
	 */
	private function ownedOrder(string $orderId, string $supplierId): ?array {
		$objectService = $this->container->get(self::OBJECT_SERVICE);
		try {
			$found = ObjectIdentifier::findScoped(
				scoped: $objectService->setRegister(self::REGISTER)->setSchema(self::SCHEMA),
				id: $orderId,
				named: ['_rbac' => false, '_multitenancy' => false]
			);
		} catch (Throwable $notFound) {
			return null;
		}

		$order = ObjectIdentifier::recordWithId(candidate: $found);
		if ($order === null || (string)($order['supplierId'] ?? '') !== $supplierId) {
			return null;
		}

		return $order;
	}//end ownedOrder()
}//end class
