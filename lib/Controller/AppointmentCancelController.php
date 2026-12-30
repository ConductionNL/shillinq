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
	 * The cancellation fields the route answers with.
	 *
	 * @var array<int, string>
	 */
	private const ANSWER_FIELDS = ['appointmentId', 'cancelledAt', 'cancelledReason', 'refundAmount', 'refundStatus', 'cancelledBy'];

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
		$userId        = $this->context->currentUserId();
		$appointmentId = trim($appointmentId);
		$refusal       = $this->preflightRefusal(userId: $userId, appointmentId: $appointmentId);
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			return $this->cancelFor(appointmentId: $appointmentId, userId: (string)$userId);
		} catch (Throwable $e) {
			$this->logger->error('AppointmentCancelController: cancellation failed', ['appointmentId' => $appointmentId, 'exception' => $e->getMessage()]);
			return new JSONResponse(['error' => 'Cancellation failed'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}//end cancel()

	/**
	 * The refusal for a caller or request that cannot cancel at all, or null.
	 *
	 * @param mixed  $userId        The caller, null when anonymous.
	 * @param string $appointmentId The trimmed appointment id.
	 *
	 * @return JSONResponse|null 401, 400 or 503, or null when the request may go on.
	 */
	private function preflightRefusal(mixed $userId, string $appointmentId): ?JSONResponse {
		if ($userId === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		if ($appointmentId === '') {
			return new JSONResponse(['error' => 'appointmentId is required'], Http::STATUS_BAD_REQUEST);
		}

		if ($this->settings->isOpenRegisterAvailable() === false) {
			return new JSONResponse(['error' => 'OpenRegister unavailable'], Http::STATUS_SERVICE_UNAVAILABLE);
		}

		return null;
	}//end preflightRefusal()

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
		$reason        = trim((string)$this->request->getParam('reason', 'customer_request'));
		$refusal       = $this->refusalFor(appointment: $appointment, reason: $reason);
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			$cancelled = $this->cancellation->initiateCancellation(appointment: $appointment, reason: $reason);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['error' => 'invalid_cancellation', 'message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		return $this->settle(objectService: $objectService, cancelled: array_merge($cancelled, $this->cancelFields(userId: $userId, appointmentId: $appointmentId)));
	}//end cancelFor()

	/**
	 * The fields a cancelled appointment is saved with.
	 *
	 * @param string $userId        The caller.
	 * @param string $appointmentId The appointment id.
	 *
	 * @return array<string, string> The status, the canceller and the id.
	 */
	private function cancelFields(string $userId, string $appointmentId): array {
		return ['status' => 'cancelled', 'cancelledBy' => $userId, 'appointmentId' => $appointmentId];
	}//end cancelFields()

	/**
	 * Why this appointment cannot be cancelled by this caller, or null.
	 *
	 * @param array<string, mixed>|null $appointment The loaded appointment, null when missing.
	 * @param string                    $reason      The cancellation reason.
	 *
	 * @return JSONResponse|null 404, 403, 409 or 400, or null when it can be cancelled.
	 */
	private function refusalFor(?array $appointment, string $reason): ?JSONResponse {
		if ($appointment === null) {
			return new JSONResponse(['error' => 'Appointment not found'], Http::STATUS_NOT_FOUND);
		}

		if ($this->mayAct(appointment: $appointment) === false) {
			return new JSONResponse(['error' => 'Forbidden'], Http::STATUS_FORBIDDEN);
		}

		return $this->validationRefusal(appointment: $appointment, reason: $reason);
	}//end refusalFor()

	/**
	 * The refusal when the cancellation rules do not allow this cancellation, or null.
	 *
	 * @param array<string, mixed> $appointment The appointment.
	 * @param string               $reason      The cancellation reason.
	 *
	 * @return JSONResponse|null 409 or 400, or null when the rules allow it.
	 */
	private function validationRefusal(array $appointment, string $reason): ?JSONResponse {
		$validation = $this->cancellation->validateCancellation(appointment: $appointment, reason: $reason);
		if ($validation['allowed'] === true) {
			return null;
		}

		$status = $this->refusalStatus(code: (string)$validation['code']);
		return new JSONResponse(['error' => $validation['code'], 'message' => $validation['message']], $status);
	}//end validationRefusal()

	/**
	 * Whether the caller may act on the appointment's administration.
	 *
	 * @param array<string, mixed> $appointment The appointment.
	 *
	 * @return bool
	 */
	private function mayAct(array $appointment): bool {
		return $this->context->canAccess((string)($appointment['administrationId'] ?? ''));
	}//end mayAct()

	/**
	 * The HTTP status for a refused cancellation: 409 when it is already cancelled, else 400.
	 *
	 * @param string $code The validation code.
	 *
	 * @return int
	 */
	private function refusalStatus(string $code): int {
		if ($code === 'already_cancelled') {
			return Http::STATUS_CONFLICT;
		}

		return Http::STATUS_BAD_REQUEST;
	}//end refusalStatus()

	/**
	 * Pay the refund, save the cancelled appointment and answer with its cancellation.
	 *
	 * @param object               $objectService OpenRegister object service.
	 * @param array<string, mixed> $cancelled     The cancelled appointment.
	 *
	 * @return JSONResponse
	 */
	private function settle(object $objectService, array $cancelled): JSONResponse {
		$cancelled = $this->refunds->pay(objects: $objectService, cancelled: $cancelled);
		$objectService->saveObject(
			object: $cancelled,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $this->settings->getRegisterSlug(), schema: 'Appointment'))
		);

		$answer = array_map(static fn (string $field): mixed => ($cancelled[$field] ?? null), self::ANSWER_FIELDS);

		return new JSONResponse(array_combine(self::ANSWER_FIELDS, $answer), Http::STATUS_OK);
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
			return $this->asRecord(record: $record);
		}

		return null;
	}//end loadAppointment()

	/**
	 * A found record as a plain array, or null when it has no array form.
	 *
	 * @param mixed $record An array or a serialisable object.
	 *
	 * @return array<string, mixed>|null
	 */
	private function asRecord(mixed $record): ?array {
		if (is_object($record) === true && method_exists($record, 'jsonSerialize') === true) {
			$record = $record->jsonSerialize();
		}

		if (is_array($record) === true) {
			return $record;
		}

		return null;
	}//end asRecord()
}//end class
