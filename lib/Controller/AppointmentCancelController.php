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
		$appointmentId = trim($appointmentId);
		$userId        = $this->context->currentUserId();
		$refusal       = $this->refuseRequest(userId: $userId, appointmentId: $appointmentId);
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			return $this->cancelFor(appointmentId: $appointmentId, userId: (string)$userId);
		} catch (Throwable $e) {
			$this->logger->error('AppointmentCancelController: cancellation failed', ['appointmentId' => $appointmentId, 'exception' => $e->getMessage()]);
			return $this->failure(message: 'Cancellation failed', status: Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}//end cancel()

	/**
	 * The response that refuses a request before any work is done, or null to go on.
	 *
	 * @param mixed $userId The caller, or null when anonymous.
	 * @param string $appointmentId The trimmed appointment id.
	 *
	 * @return JSONResponse|null
	 */
	private function refuseRequest(mixed $userId, string $appointmentId): ?JSONResponse {
		if ($userId === null) {
			return $this->failure(message: 'Not authenticated', status: Http::STATUS_UNAUTHORIZED);
		}

		if ($appointmentId === '') {
			return $this->failure(message: 'appointmentId is required', status: Http::STATUS_BAD_REQUEST);
		}

		if ($this->settings->isOpenRegisterAvailable() === false) {
			return $this->failure(message: 'OpenRegister unavailable', status: Http::STATUS_SERVICE_UNAVAILABLE);
		}

		return null;
	}//end refuseRequest()

	/**
	 * An error response.
	 *
	 * @param string $message The error text.
	 * @param int $status The HTTP status.
	 * @param array<string, mixed> $extra More response fields.
	 *
	 * @return JSONResponse
	 */
	private function failure(string $message, int $status, array $extra = []): JSONResponse {
		return new JSONResponse(['error' => $message] + $extra, $status);
	}//end failure()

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
		$refusal       = $this->refuseAppointment(appointment: $appointment);
		if ($refusal !== null) {
			return $refusal;
		}

		$reason  = trim((string)$this->request->getParam('reason', 'customer_request'));
		$refusal = $this->refuseReason(appointment: $appointment, reason: $reason);
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			$cancelled = $this->cancellation->initiateCancellation(appointment: $appointment, reason: $reason);
		} catch (InvalidArgumentException $e) {
			return $this->failure(message: 'invalid_cancellation', status: Http::STATUS_BAD_REQUEST, extra: ['message' => $e->getMessage()]);
		}

		return $this->settle(objectService: $objectService, cancelled: $cancelled, cancelledBy: $userId, appointmentId: $appointmentId);
	}//end cancelFor()

	/**
	 * Refuse a missing appointment or one the caller may not act on.
	 *
	 * @param array<string, mixed>|null $appointment The loaded appointment.
	 *
	 * @return JSONResponse|null
	 */
	private function refuseAppointment(?array $appointment): ?JSONResponse {
		if ($appointment === null) {
			return $this->failure(message: 'Appointment not found', status: Http::STATUS_NOT_FOUND);
		}

		if ($this->context->canAccess((string)($appointment['administrationId'] ?? '')) === false) {
			return $this->failure(message: 'Forbidden', status: Http::STATUS_FORBIDDEN);
		}

		return null;
	}//end refuseAppointment()

	/**
	 * Refuse a cancellation the rules do not allow.
	 *
	 * @param array<string, mixed> $appointment The appointment.
	 * @param string $reason The cancellation reason.
	 *
	 * @return JSONResponse|null
	 */
	private function refuseReason(array $appointment, string $reason): ?JSONResponse {
		$validation = $this->cancellation->validateCancellation(appointment: $appointment, reason: $reason);
		if ($validation['allowed'] === true) {
			return null;
		}

		$status = Http::STATUS_BAD_REQUEST;
		if ($validation['code'] === 'already_cancelled') {
			$status = Http::STATUS_CONFLICT;
		}

		return $this->failure(message: $validation['code'], status: $status, extra: ['message' => $validation['message']]);
	}//end refuseReason()

	/**
	 * Pay the refund, save the cancelled appointment and build the response.
	 *
	 * @param object $objectService OpenRegister object service.
	 * @param array<string, mixed> $cancelled The cancelled appointment.
	 * @param string $cancelledBy The caller.
	 * @param string $appointmentId The appointment id.
	 *
	 * @return JSONResponse
	 */
	private function settle(object $objectService, array $cancelled, string $cancelledBy, string $appointmentId): JSONResponse {
		$cancelled['status']      = 'cancelled';
		$cancelled['cancelledBy'] = $cancelledBy;
		$cancelled = $this->refunds->pay(objects: $objectService, cancelled: $cancelled);
		$objectService->saveObject(
			object: $cancelled,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $this->settings->getRegisterSlug(), schema: 'Appointment'))
		);

		$fields = ['cancelledAt', 'cancelledReason', 'refundAmount', 'refundStatus', 'cancelledBy'];
		return new JSONResponse(['appointmentId' => $appointmentId] + array_intersect_key($cancelled, array_flip($fields)), Http::STATUS_OK);
	}//end settle()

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
			return $this->asArray(record: $record);
		}

		return null;
	}//end loadAppointment()

	/**
	 * A record as an array, or null when it cannot be read as one.
	 *
	 * @param mixed $record An array or a serialisable object.
	 *
	 * @return array<string, mixed>|null
	 */
	private function asArray(mixed $record): ?array {
		if (is_object($record) === true && method_exists($record, 'jsonSerialize') === true) {
			$record = $record->jsonSerialize();
		}

		return (is_array($record) === true) ? $record : null;
	}//end asArray()
}//end class
