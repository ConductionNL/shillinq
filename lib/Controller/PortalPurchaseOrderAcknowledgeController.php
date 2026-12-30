<?php

/**
 * Portal Purchase Order Acknowledge Controller
 *
 * Receives portaliq's forward of the supplier's acknowledge action.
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
 * @spec openspec/changes/portal-supplier-po-acknowledgement/specs/portal-supplier-po-acknowledgement/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Controller;

use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Kernel\Contracts\PortalAssertionVerifierInterface;
use OCA\Shillinq\Kernel\Contracts\PurchaseOrderAcknowledgerInterface;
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
 * The server-to-server receiver of the supplier's acknowledge row action.
 *
 * The X-Portal-Subject assertion is the authentication: no assertion or a bad one answers 401, a
 * subject that is not a supplier or not the order's supplier answers 403, an order that cannot
 * be acknowledged answers 409 with a message.
 *
 * @spec openspec/changes/portal-supplier-po-acknowledgement/specs/portal-supplier-po-acknowledgement/spec.md
 */
class PortalPurchaseOrderAcknowledgeController extends Controller {

	private const REFUSED_MESSAGE = 'Only an issued purchase order that has not been acknowledged yet can be acknowledged.';

	/**
	 * Constructor.
	 *
	 * @param IRequest                                  $request         The request.
	 * @param PortalAssertionVerifierInterface          $verifier        Verifies the portal assertion.
	 * @param PurchaseOrderAcknowledgerInterface $acknowledgement Acknowledges the order.
	 * @param LoggerInterface                           $logger          The logger.
	 *
	 * @spec openspec/changes/portal-supplier-po-acknowledgement/specs/portal-supplier-po-acknowledgement/spec.md
	 */
	public function __construct(
		IRequest $request,
		private readonly PortalAssertionVerifierInterface $verifier,
		private readonly PurchaseOrderAcknowledgerInterface $acknowledgement,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Acknowledge the purchase order the portal forwards.
	 *
	 * @return JSONResponse The outcome.
	 *
	 * @spec openspec/changes/portal-supplier-po-acknowledgement/specs/portal-supplier-po-acknowledgement/spec.md
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 20, period: 60)]
	public function acknowledge(): JSONResponse {
		$claims = $this->verifier->verify((string)$this->request->getHeader(PortalAssertionVerifierInterface::HEADER));
		if ($claims === null) {
			return new JSONResponse(['error' => 'unauthorized'], Http::STATUS_UNAUTHORIZED);
		}

		$orderId = $this->request->getParam('orderId');
		if (is_string($orderId) === false) {
			$orderId = '';
		}

		return $this->answer(claims: $claims, orderId: $orderId);
	}//end acknowledge()

	/**
	 * Acknowledge and map the outcome to its response.
	 *
	 * @param array<string, mixed> $claims  The verified claims.
	 * @param string               $orderId The order id from the request.
	 *
	 * @return JSONResponse The outcome.
	 *
	 * @spec openspec/changes/portal-supplier-po-acknowledgement/specs/portal-supplier-po-acknowledgement/spec.md
	 */
	private function answer(array $claims, string $orderId): JSONResponse {
		try {
			$result = $this->acknowledgement->acknowledge(claims: $claims, orderId: $orderId);
		} catch (Throwable $e) {
			$this->logger->error('Shillinq: portal purchase order acknowledgement failed unexpectedly', ['exception' => $e->getMessage()]);
			return new JSONResponse(['error' => 'downstream_error'], Http::STATUS_BAD_GATEWAY);
		}

		return $this->outcome(result: $result);
	}//end answer()

	/**
	 * The response for an outcome of the service.
	 *
	 * @param string $result One of the service's constants.
	 *
	 * @return JSONResponse The response.
	 *
	 * @spec openspec/changes/portal-supplier-po-acknowledgement/specs/portal-supplier-po-acknowledgement/spec.md
	 */
	private function outcome(string $result): JSONResponse {
		return match ($result) {
			PurchaseOrderAcknowledgerInterface::ACKNOWLEDGED => new JSONResponse(['status' => 'acknowledged']),
			PurchaseOrderAcknowledgerInterface::NOT_ACKNOWLEDGEABLE => new JSONResponse(
				['error' => 'not_acknowledgeable', 'message' => self::REFUSED_MESSAGE],
				Http::STATUS_CONFLICT
			),
			PurchaseOrderAcknowledgerInterface::DOWNSTREAM_ERROR => new JSONResponse(['error' => 'downstream_error'], Http::STATUS_BAD_GATEWAY),
			default => new JSONResponse(['error' => 'forbidden'], Http::STATUS_FORBIDDEN),
		};
	}//end outcome()
}//end class
