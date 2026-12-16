<?php

/**
 * Peppol Delivery Status Listener
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Consumes the cross-app `nl.conduction.peppol.delivery.status` cloud event
 * (REQ-EINV-005) emitted by integriq's Peppol access point and advances
 * the `ARInvoice.deliveryStatus` sub-lifecycle declared in
 * add-shillinq-einvoicing-ubl-peppol.json (REQ-AR-011). The event's `status`
 * field (`queued|sent|delivered|rejected|failed`) maps 1:1 onto
 * `deliveryStatus` — the listener only applies transitions that are legal per
 * the declared state graph (never hand-rolls new state) and persists the
 * event `detail` as `deliveryDetail`. A `rejected` outcome additionally
 * notifies every `ar-controller` in the invoice's administration
 * (ADR-031 — imperative notification dispatch is a justified external-event
 * consumption surface).
 *
 * integriq does not dispatch a Nextcloud event named after the CloudEvent.
 * `EventService::emitCloudEvent()` saves the CloudEvent as an OpenRegister
 * object in integriq's `integriq` register, `event` schema, with `type` and
 * `data` on it (integriq `PeppolTransmissionService::emitDeliveryStatus()`).
 * So this listener is registered on OpenRegister's `ObjectCreatedEvent` and
 * reads the envelope off that object. It used to be registered on the event
 * NAME, which nothing dispatches, and had never run (issue #1111,
 * sales-einvoice-exchange design D3).
 *
 * Fail-soft: any exception is logged but never bubbles up — a missed/garbled
 * delivery-status event can be re-driven by integriq's own retry policy;
 * this listener never blocks the NC event bus.
 *
 * @category Listener
 * @package  OCA\Shillinq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-einvoicing-ubl-peppol/spec.md
 * @spec openspec/specs/bookkeeping-accounts-receivable-core/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Listener;

use DateTime;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Shillinq\Kernel\Contracts\PeppolDeliveryStatusListenerInterface;
use OCA\Shillinq\Kernel\Contracts\PurchaseOrderServiceInterface;
use OCA\Shillinq\Support\RegisterSlug;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use OCP\Notification\IManager as INotificationManager;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Advances ARInvoice.deliveryStatus from `nl.conduction.peppol.delivery.status` events.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/bookkeeping-einvoicing-ubl-peppol/spec.md
 */
class PeppolDeliveryStatusListener implements IEventListener, PeppolDeliveryStatusListenerInterface {
	/**
	 * CloudEvent `type` this listener consumes (integriq
	 * `PeppolTransmissionService::EVENT_TYPE_DELIVERY_STATUS`).
	 *
	 * @var string
	 */
	public const CLOUDEVENT_TYPE = 'nl.conduction.peppol.delivery.status';

	/**
	 * The objectUri segment of a purchase order (`openregister://shillinq/PurchaseOrder/<id>`).
	 *
	 * @var string
	 */
	public const PURCHASE_ORDER_SEGMENT = '/PurchaseOrder/';

	/**
	 * Notification object type for the finance-operator "rejected" alert.
	 *
	 * @var string
	 */
	private const NOTIFICATION_OBJECT_TYPE = 'ar_invoice';

	/**
	 * The AdministrationMembership roles told about a rejected e-invoice (#1754).
	 *
	 * The membership schema has no `ar-controller` role, so looking that up
	 * found nobody. These are the roles of that enum that own the receivables:
	 * `debiteurenadmin` runs them, `boekhouder` keeps the books they post to,
	 * `controller` and `eigenaar` answer for the administration. The last two
	 * also mean a small administration, which often has only an owner, still
	 * hears about the rejection. Read-only (`inkijker`, `accountant_extern`)
	 * and other-ledger roles (`crediteurenadmin`, `salarisadministrateur`)
	 * are not told.
	 *
	 * @var array<int,string>
	 */
	public const RECEIVABLES_ROLES = ['debiteurenadmin', 'boekhouder', 'controller', 'eigenaar'];

	/**
	 * Declared delivery sub-lifecycle transitions (REQ-AR-011), keyed
	 * `"<from>|<to>"`. Only these pairs are applied; anything else is logged
	 * and skipped (fail-soft, never corrupts state).
	 *
	 * @var array<string,bool>
	 */
	private const ALLOWED_TRANSITIONS = [
		'queued|sent' => true,
		'sent|delivered' => true,
		'queued|rejected' => true,
		'sent|rejected' => true,
		'queued|failed' => true,
		// Idempotent re-delivery of the same status is harmless.
		'sent|sent' => true,
		'delivered|delivered' => true,
		'rejected|rejected' => true,
		'failed|failed' => true,
	];

	/**
	 * Construct the listener.
	 *
	 * @param ContainerInterface $container DI container — OR's ObjectService is fetched
	 *                                      lazily.
	 * @param IAppConfig $appConfig App config for the register slug.
	 * @param INotificationManager $notificationManager NC notification dispatcher (rejected alert).
	 * @param LoggerInterface $logger Logger for fail-soft diagnostics.
	 * @param ListenerSchemaResolverInterface $schemaResolver Resolves the entity's register and schema ids to slugs.
	 * @param PurchaseOrderServiceInterface|null $purchaseOrders Applies a status naming a purchase order (REQ-PODR-001).
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IAppConfig $appConfig,
		private readonly INotificationManager $notificationManager,
		private readonly LoggerInterface $logger,
		private readonly ListenerSchemaResolverInterface $schemaResolver,
		private readonly ?PurchaseOrderServiceInterface $purchaseOrders = null,
	) {

	}//end __construct()

	/**
	 * Handle the creation of integriq's `nl.conduction.peppol.delivery.status` CloudEvent object.
	 *
	 * @param Event $event The dispatched event; only an `ObjectCreatedEvent` for a
	 *                     delivery-status object in integriq's `event` schema is taken.
	 *                     Its `data` is {objectUri, transmissionId, status, timestamp, detail}.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-einvoicing-ubl-peppol/spec.md
	 * @spec openspec/changes/archive/2026-11-24-sales-einvoice-exchange/tasks.md#task-2.1
	 *
	 * @listener-placement inline cheap-bounded — every object that is not an
	 *   integriq delivery-status CloudEvent returns on an in-memory type check
	 *   before any read. For the rare one that is, the work is one invoice read
	 *   (by id, or by its invoice number), one read of that
	 *   administration's ar-controller memberships, and one invoice save, and
	 *   the write it runs inside is integriq's own event record, not a user's.
	 */
	public function handle(Event $event): void {
		if ($event instanceof ObjectCreatedEvent === false) {
			return;
		}

		try {
			$entity = $event->getObject();
			$cloudEvent = self::deliveryStatusEvent(entity: $entity);
			if ($cloudEvent === null) {
				return;
			}

			if ($this->schemaResolver->matchesRegisterAndSchema(
				entity: $entity,
				registerSlug: IntegriqCloudEventListener::REGISTER_SLUG,
				schemaSlug: IntegriqCloudEventListener::SCHEMA_SLUG
			) === false
			) {
				return;
			}

			$this->apply(payload: (array)($cloudEvent['data'] ?? []));
		} catch (Throwable $e) {
			$this->logger->warning(
				'PeppolDeliveryStatusListener: failed to apply delivery-status event — fail-soft',
				['exception' => $e->getMessage()]
			);
		}

	}//end handle()

	/**
	 * The entity's CloudEvent when it is an integriq delivery-status event.
	 *
	 * @param mixed $entity The created object entity, or null.
	 *
	 * @return array<string,mixed>|null The CloudEvent, or null for any other object.
	 */
	private static function deliveryStatusEvent(mixed $entity): array|null {
		$cloudEvent = $entity?->getObject();
		if (is_array($cloudEvent) === false || ($cloudEvent['type'] ?? null) !== self::CLOUDEVENT_TYPE) {
			return null;
		}

		return $cloudEvent;
	}//end deliveryStatusEvent()

	/**
	 * Apply one delivery-status payload to the matching purchase order or ARInvoice.
	 *
	 * @param array<string,mixed> $payload {objectUri, transmissionId, status, timestamp, detail}.
	 *
	 * @return void
	 */
	private function apply(array $payload): void {
		$update = new DeliveryStatusUpdate(
			objectUri: trim((string)($payload['objectUri'] ?? '')),
			status: trim((string)($payload['status'] ?? '')),
			detail: (string)($payload['detail'] ?? ''),
			transmissionId: trim((string)($payload['transmissionId'] ?? ''))
		);
		if ($update->objectUri === '' || $update->status === '') {
			return;
		}

		if (str_contains($update->objectUri, self::PURCHASE_ORDER_SEGMENT) === true) {
			$this->purchaseOrders?->applyPeppolDeliveryStatus(
				purchaseOrderId: $this->extractId(objectUri: $update->objectUri),
				status: $update->status,
				detail: $update->detail
			);
			return;
		}

		$this->applyToInvoice(update: $update);
	}//end apply()

	/**
	 * Record a delivery status on the ARInvoice the update points at, and alert
	 * the finance operators on a rejection.
	 *
	 * @param DeliveryStatusUpdate $update The delivery-status update.
	 *
	 * @return void
	 */
	private function applyToInvoice(DeliveryStatusUpdate $update): void {
		$invoice = $this->matchingInvoice(update: $update);
		if ($invoice === null || $this->transitionAllowed(invoice: $invoice, update: $update) === false) {
			return;
		}

		$invoice['deliveryStatus'] = $update->status;
		$invoice['deliveryDetail'] = $update->detail;
		if ($update->transmissionId !== '') {
			$invoice['transmissionId'] = $update->transmissionId;
		}

		$this->saveObject(schema: 'ARInvoice', object: $invoice);

		if ($update->status === 'rejected') {
			$this->notifyFinanceOperators(invoice: $invoice, detail: $update->detail);
		}
	}//end applyToInvoice()

	/**
	 * The ARInvoice the update's objectUri points at; a miss is logged.
	 *
	 * @param DeliveryStatusUpdate $update The delivery-status update.
	 *
	 * @return array<string,mixed>|null The invoice, or null when there is none.
	 */
	private function matchingInvoice(DeliveryStatusUpdate $update): array|null {
		$id = $this->extractId(objectUri: $update->objectUri);
		if ($id === '') {
			return null;
		}

		$invoice = $this->findByIdOrInvoiceNumber(id: $id);
		if ($invoice === null) {
			$this->logger->info(
				'PeppolDeliveryStatusListener: no matching ARInvoice for objectUri — skipping',
				['objectUri' => $update->objectUri]
			);
		}

		return $invoice;

	}//end matchingInvoice()

	/**
	 * Whether the invoice may move to the update's status; an illegal pair is logged.
	 *
	 * @param array<string,mixed> $invoice The ARInvoice.
	 * @param DeliveryStatusUpdate $update The delivery-status update.
	 *
	 * @return bool True for a declared (or idempotent) transition.
	 */
	private function transitionAllowed(array $invoice, DeliveryStatusUpdate $update): bool {
		$currentStatus = (string)($invoice['deliveryStatus'] ?? 'not-sent');
		if (isset(self::ALLOWED_TRANSITIONS[$currentStatus . '|' . $update->status]) === true) {
			return true;
		}

		$this->logger->info(
			'PeppolDeliveryStatusListener: illegal delivery-status transition — skipping',
			['from' => $currentStatus, 'to' => $update->status, 'objectUri' => $update->objectUri]
		);
		return false;

	}//end transitionAllowed()

	/**
	 * Extract the trailing id segment from an `openregister://{register}/ARInvoice/{id}` URI.
	 *
	 * @param string $objectUri The event's objectUri.
	 *
	 * @return string
	 */
	private function extractId(string $objectUri): string {
		$parts = explode('/', rtrim($objectUri, '/'));

		return trim((string)end($parts));
	}//end extractId()

	/**
	 * Find an ARInvoice by OR object id, falling back to invoiceNumber (the
	 * objectUri id segment may be either, depending on whether the record had
	 * an OR-assigned id at emission time).
	 *
	 * The id arm uses find(): a `filters['id']` query matches no row in real
	 * OpenRegister, because `id` is an entity column and not a JSON property
	 * (see {@see ObjectIdentifier::findOne()}). The record keeps its uuid as
	 * `id`, so the save below updates this invoice instead of creating one.
	 *
	 * @param string $id Candidate id or invoiceNumber.
	 *
	 * @return array<string,mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-11-24-sales-einvoice-exchange/tasks.md#task-2.1
	 */
	private function findByIdOrInvoiceNumber(string $id): ?array {
		try {
			$scoped = $this->container->get('OCA\OpenRegister\Service\ObjectService')
				->setRegister($this->register())
				->setSchema('ARInvoice');
		} catch (Throwable $e) {
			$this->logger->info(
				'PeppolDeliveryStatusListener: OR query unavailable — skipping',
				['schema' => 'ARInvoice', 'exception' => $e->getMessage()]
			);
			return null;
		}

		try {
			$invoice = ObjectIdentifier::recordWithId(candidate: ObjectIdentifier::findScoped(scoped: $scoped, id: $id));
			if ($invoice !== null) {
				return $invoice;
			}
		} catch (Throwable $notAUuid) {
			// A miss makes find() throw; fall through to the invoice number.
		}

		$byNumber = $this->findAll(schema: 'ARInvoice', filters: ['invoiceNumber' => $id]);

		return ($byNumber[0] ?? null);
	}//end findByIdOrInvoiceNumber()

	/**
	 * Notify the members of the invoice's administration who own its
	 * receivables that the e-invoice was rejected (REQ-EINV-005, surfaced,
	 * never silent). See {@see self::RECEIVABLES_ROLES} for who that is.
	 *
	 * @param array<string,mixed> $invoice Updated ARInvoice record.
	 * @param string $detail Rejection detail from the event.
	 *
	 * @return void
	 */
	private function notifyFinanceOperators(array $invoice, string $detail): void {
		$administrationId = (string)($invoice['administrationId'] ?? '');
		$rejection = [
			'invoiceNumber' => (string)($invoice['invoiceNumber'] ?? ''),
			'detail' => $detail,
			'invoiceId' => (string)($invoice['id'] ?? ''),
		];
		if ($administrationId === '') {
			return;
		}

		$memberships = $this->findAll(
			schema: 'AdministrationMembership',
			filters: ['administrationId' => $administrationId]
		);

		foreach ($this->receivablesRecipients(memberships: $memberships) as $userId) {
			$this->notifyRejected(rejection: $rejection, userId: $userId);
		}

	}//end notifyFinanceOperators()

	/**
	 * The distinct users holding a receivables role, in membership order.
	 *
	 * @param array<int,array<string,mixed>> $memberships The administration's memberships.
	 *
	 * @return array<int,string> The user ids to notify.
	 */
	private function receivablesRecipients(array $memberships): array {
		$notified = [];
		foreach ($memberships as $membership) {
			$userId = trim((string)($membership['userId'] ?? ''));
			if ($userId !== '' && in_array((string)($membership['role'] ?? ''), self::RECEIVABLES_ROLES, true) === true) {
				// Keyed by user, so a user holding several roles is told once.
				$notified[$userId] = true;
			}
		}

		return array_map('strval', array_keys($notified));

	}//end receivablesRecipients()

	/**
	 * Send one user the rejected-e-invoice notification; a failure is logged.
	 *
	 * @param array{invoiceNumber:string,detail:string,invoiceId:string} $rejection The notification parameters.
	 * @param string $userId The user to notify.
	 *
	 * @return void
	 */
	private function notifyRejected(array $rejection, string $userId): void {
		try {
			$notification = $this->notificationManager->createNotification();
			$notification
				->setApp(AppIdentity::APP_ID)
				->setUser($userId)
				->setDateTime(new DateTime())
				->setObject(self::NOTIFICATION_OBJECT_TYPE, $rejection['invoiceNumber'])
				->setSubject(self::NOTIFICATION_SUBJECT_REJECTED, $rejection);
			$this->notificationManager->notify($notification);
		} catch (Throwable $e) {
			$this->logger->warning(
				'PeppolDeliveryStatusListener: failed to dispatch rejected-e-invoice notification',
				['invoiceNumber' => $rejection['invoiceNumber'], 'userId' => $userId, 'exception' => $e->getMessage()]
			);
		}//end try

	}//end notifyRejected()

	/**
	 * Persist an object via the real ObjectService API.
	 *
	 * @param string $schema OR schema slug.
	 * @param array<string,mixed> $object Object payload.
	 *
	 * @return void
	 */
	private function saveObject(string $schema, array $object): void {
		try {
			$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
			$objectService
				->setRegister($this->register())
				->setSchema($schema)
				->saveObject($object);
		} catch (Throwable $e) {
			$this->logger->error(
				'PeppolDeliveryStatusListener: failed to persist ARInvoice delivery-status update',
				['schema' => $schema, 'exception' => $e->getMessage()]
			);
		}

	}//end saveObject()

	/**
	 * Fetch all matching records via the real ObjectService API.
	 *
	 * @param string $schema OR schema slug.
	 * @param array<string,mixed> $filters Equality filters.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function findAll(string $schema, array $filters): array {
		try {
			$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
			$rows = $objectService
				->setRegister($this->register())
				->setSchema($schema)
				->findAll(['filters' => $filters]);
		} catch (Throwable $e) {
			$this->logger->info(
				'PeppolDeliveryStatusListener: OR query unavailable — skipping',
				['schema' => $schema, 'exception' => $e->getMessage()]
			);
			return [];
		}

		// OpenRegister's findAll() answers ObjectEntity instances, not arrays
		// (RenderObject::renderEntities()). Keeping only arrays dropped every
		// row a live instance returned (#1754).
		$result = [];
		foreach ($rows as $row) {
			$record = ObjectIdentifier::recordWithId(candidate: $row);
			if ($record !== null) {
				$result[] = $record;
			}
		}

		return $result;
	}//end findAll()

	/**
	 * Resolve the OpenRegister register slug from app config (defaults to "shillinq").
	 *
	 * @return string
	 */
	private function register(): string {
		return RegisterSlug::fromConfig(config: $this->appConfig);
	}//end register()
}//end class
