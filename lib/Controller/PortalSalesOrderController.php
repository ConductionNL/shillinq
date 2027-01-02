<?php

/**
 * Portal Sales Order Controller
 *
 * Receives portaliq's server-to-server forward of the `create-order` action of
 * the client manifest: a client administrator orders more storage, licences or
 * options, and shillinq stores it as a requested sales order (portal-sales-order
 * REQ-PSO-001).
 *
 * `#[PublicPage]` because the caller is portaliq's backend, not a browser: the
 * `X-Portal-Subject` assertion verified by PortalAssertionVerifier is the only
 * credential, and the audience is gated before any OpenRegister read.
 *
 * @category Controller
 * @package  OCA\Shillinq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/portal-sales-order/specs/portal-sales-order/spec.md#requirement-a-client-administrators-portal-order-is-stored-as-a-requested-sales-order-req-pso-001
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Controller;

use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Kernel\Contracts\PortalAssertionVerifierInterface;
use OCA\Shillinq\Portal\PortalOrderPricing;
use OCA\Shillinq\Service\Sales\PortalSalesOrderService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * POST /api/portal/orders.
 *
 * @spec openspec/changes/portal-sales-order/specs/portal-sales-order/spec.md#requirement-a-client-administrators-portal-order-is-stored-as-a-requested-sales-order-req-pso-001
 */
class PortalSalesOrderController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest                         $request  The request.
	 * @param PortalAssertionVerifierInterface $verifier Verifies portaliq's subject assertion.
	 * @param PortalSalesOrderService          $orders   Stores the requested order.
	 * @param LoggerInterface                  $logger   The logger.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly PortalAssertionVerifierInterface $verifier,
		private readonly PortalSalesOrderService $orders,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Store the client's order: `lines` (each `product` and `quantity`), `purchaseNumber` and `term`.
	 *
	 * 401 without a valid assertion, 403 for another audience or a client
	 * shillinq has no customer for, 422 for a line it cannot price, 502 when
	 * OpenRegister fails, 201 with the order id, number and monthly sum otherwise.
	 *
	 * @return JSONResponse The outcome.
	 *
	 * @spec openspec/changes/portal-sales-order/specs/portal-sales-order/spec.md#requirement-a-client-administrators-portal-order-is-stored-as-a-requested-sales-order-req-pso-001
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 20, period: 60)]
	public function create(): JSONResponse {
		$claims = $this->verifier->verify((string)$this->request->getHeader(PortalAssertionVerifierInterface::HEADER));
		if ($claims === null) {
			return new JSONResponse(['error' => 'unauthorized'], Http::STATUS_UNAUTHORIZED);
		}

		if ((string)($claims['audience'] ?? '') !== 'client') {
			return new JSONResponse(['error' => 'forbidden'], Http::STATUS_FORBIDDEN);
		}

		$lines = $this->request->getParam('lines');
		if (is_array($lines) === false) {
			return new JSONResponse(['error' => 'unprocessable'], Http::STATUS_UNPROCESSABLE_ENTITY);
		}

		$term = $this->stringParam(key: 'term');
		if ($term === '') {
			$term = PortalOrderPricing::TERM_MONTHLY;
		}

		try {
			$result = $this->orders->place(claims: $claims, lines: $lines, purchaseNumber: $this->stringParam(key: 'purchaseNumber'), term: $term);
		} catch (Throwable $e) {
			$this->logger->error('Shillinq: portal order failed unexpectedly', ['exception' => $e->getMessage()]);
			return new JSONResponse(['error' => 'downstream_error'], Http::STATUS_BAD_GATEWAY);
		}

		return match ($result['status']) {
			PortalSalesOrderService::PLACED => new JSONResponse(($result['order'] ?? []), Http::STATUS_CREATED),
			PortalSalesOrderService::UNPROCESSABLE => new JSONResponse(['error' => 'unprocessable'], Http::STATUS_UNPROCESSABLE_ENTITY),
			PortalSalesOrderService::DOWNSTREAM_ERROR => new JSONResponse(['error' => 'downstream_error'], Http::STATUS_BAD_GATEWAY),
			default => new JSONResponse(['error' => 'forbidden'], Http::STATUS_FORBIDDEN),
		};
	}//end create()

	/**
	 * A request parameter as a string, '' when absent or not a string.
	 *
	 * @param string $key The parameter.
	 *
	 * @return string The value.
	 */
	private function stringParam(string $key): string {
		$value = $this->request->getParam($key);
		if (is_string($value) === false) {
			return '';
		}

		return $value;
	}//end stringParam()
}//end class
