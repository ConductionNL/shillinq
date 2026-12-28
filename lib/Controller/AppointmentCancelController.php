<?php

/**
 * Appointment Cancel Controller
 *
 * Reachable cancel route for an appointment: DELETE /api/v1/appointments/{appointmentId}.
 * The refund and the cancellation fields come from {@see CancellationService}; the
 * controller loads the appointment, guards the caller's administration, refuses a
 * second cancellation with 409 and attributes the cancellation to the caller.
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
 * @spec openspec/specs/bookings-cancellation-rules/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Controller;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Kernel\Contracts\AdministrationContextServiceInterface;
use OCA\Shillinq\Kernel\Contracts\RegisterLocationInterface;
use OCA\Shillinq\Service\Booking\AppointmentRefundPayer;
use OCA\Shillinq\Service\CancellationService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Cancels an appointment through the REST API.
 *
 * @spec openspec/specs/bookings-cancellation-rules/spec.md
 */
class AppointmentCancelController extends Controller {
	/**
	 * Construct the controller.
	 *
	 * @param IRequest $request The request.
	 * @param ContainerInterface $container DI container for lazy ObjectService resolution.
	 * @param RegisterLocationInterface $settings Where the register lives.
	 * @param AdministrationContextServiceInterface $context Auth and per-administration guard.
	 * @param CancellationService $cancellation Refund maths and the cancellation mutation.
	 * @param AppointmentRefundPayer $refunds Pays the refund and moves its status.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		IRequest $request,
		private readonly ContainerInterface $container,
		private readonly RegisterLocationInterface $settings,
		private readonly AdministrationContextServiceInterface $context,
		private readonly CancellationService $cancellation,
		private readonly AppointmentRefundPayer $refunds,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * DELETE /api/v1/appointments/{appointmentId}
	 *
	 * Body or query: `reason` (one of CancellationService::REASONS, default `customer_request`).
	 *
	 * @param string $appointmentId Appointment id (path parameter).
	 *
	 * @return JSONResponse 200 with `{appointmentId, cancelledAt, cancelledReason, refundAmount,
	 *                      refundStatus, cancelledBy}`; 400 bad reason; 401 anonymous; 403 not
	 *                      authorised; 404 missing; 409 already cancelled; 503 without OpenRegister.
	 *
	 * @spec openspec/specs/bookings-cancellation-rules/spec.md
	 * @e2e exclude API-only endpoint, no UI surface; covered by AppointmentCancelControllerTest
	 */
	#[NoAdminRequired]
	public function cancel(string $appointmentId = ''): JSONResponse {
		$userId = $this->context->currentUserId();
		if ($userId === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$appointmentId = trim($appointmentId);
		if ($appointmentId === '') {
			return new JSONResponse(['error' => 'appointmentId is required'], Http::STATUS_BAD_REQUEST);
		}

		if ($this->settings->isOpenRegisterAvailable() === false) {
			return new JSONResponse(['error' => 'OpenRegister unavailable'], Http::STATUS_SERVICE_UNAVAILABLE);
		}

		try {
			return $this->cancelFor(appointmentId: $appointmentId, userId: (string)$userId);
		} catch (Throwable $e) {
			$this->logger->error('AppointmentCancelController: cancellation failed', ['appointmentId' => $appointmentId, 'exception' => $e->getMessage()]);
			return new JSONResponse(['error' => 'Cancellation failed'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}//end cancel()

	/**
	 * Cancel the appointment the caller may act on.
	 *
	 * @param string $appointmentId The appointment id.
	 * @param string $userId The caller.
	 *
	 * @return JSONResponse
	 */
	private function cancelFor(string $appointmentId, string $userId): JSONResponse {
		$objectService = $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');
		$appointment   = $this->loadAppointment(objectService: $objectService, appointmentId: $appointmentId);
		if ($appointment === null) {
			return new JSONResponse(['error' => 'Appointment not found'], Http::STATUS_NOT_FOUND);
		}

		if ($this->context->canAccess((string)($appointment['administrationId'] ?? '')) === false) {
			return new JSONResponse(['error' => 'Forbidden'], Http::STATUS_FORBIDDEN);
		}

		$reason     = trim((string)$this->request->getParam('reason', 'customer_request'));
		$validation = $this->cancellation->validateCancellation(appointment: $appointment, reason: $reason);
		if ($validation['allowed'] === false) {
			$status = Http::STATUS_BAD_REQUEST;
			if ($validation['code'] === 'already_cancelled') {
				$status = Http::STATUS_CONFLICT;
			}

			return new JSONResponse(['error' => $validation['code'], 'message' => $validation['message']], $status);
		}

		try {
			$cancelled = $this->cancellation->initiateCancellation(appointment: $appointment, reason: $reason);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['error' => 'invalid_cancellation', 'message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		$cancelled['status']      = 'cancelled';
		$cancelled['cancelledBy'] = $userId;
		$cancelled = $this->refunds->pay(objects: $objectService, cancelled: $cancelled);
		$objectService->saveObject(
			object: $cancelled,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $this->settings->getRegisterSlug(), schema: 'Appointment'))
		);

		return new JSONResponse(
			[
				'appointmentId' => $appointmentId,
				'cancelledAt' => $cancelled['cancelledAt'],
				'cancelledReason' => $cancelled['cancelledReason'],
				'refundAmount' => $cancelled['refundAmount'],
				'refundStatus' => $cancelled['refundStatus'],
				'cancelledBy' => $userId,
			],
			Http::STATUS_OK,
		);
	}//end cancelFor()

	/**
	 * Load one appointment by its logical id.
	 *
	 * @param object $objectService OpenRegister object service.
	 * @param string $appointmentId The appointment id.
	 *
	 * @return array<string, mixed>|null
	 */
	private function loadAppointment(object $objectService, string $appointmentId): ?array {
		$records = $objectService
			->setRegister($this->settings->getRegisterSlug())
			->setSchema('Appointment')
			->findAll(['filters' => ['appointmentId' => $appointmentId], 'limit' => 1]);

		foreach ($records as $record) {
			if (is_array($record) === true) {
				return $record;
			}

			if (is_object($record) === true && method_exists($record, 'jsonSerialize') === true) {
				$serialised = $record->jsonSerialize();
				if (is_array($serialised) === true) {
					return $serialised;
				}

				return null;
			}
		}

		return null;
	}//end loadAppointment()
}//end class
