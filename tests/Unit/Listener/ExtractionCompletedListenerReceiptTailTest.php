<?php

/**
 * Unit tests for ExtractionCompletedListener's receipt refresh and odd lookups.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\DocuDesk\Event;

// Same in-test stand-in for docudesk's event as ExtractionCompletedListenerTest;
// whichever file loads first defines it.
if (class_exists(\OCA\DocuDesk\Event\FinancialExtractionCompletedEvent::class, false) === false) {
	class FinancialExtractionCompletedEvent extends \OCP\EventDispatcher\Event {
		public function __construct(
			private readonly string $documentUri,
			private readonly string $requestedBy,
			private readonly string $sourceApp,
			private readonly string $docType,
			private readonly array $fields,
			private readonly array $fieldConfidence,
			private readonly float $overallConfidence,
		) {
			parent::__construct();
		}//end __construct()

		public function getDocumentUri(): string {
			return $this->documentUri;
		}//end getDocumentUri()

		public function getRequestedBy(): string {
			return $this->requestedBy;
		}//end getRequestedBy()

		public function getSourceApp(): string {
			return $this->sourceApp;
		}//end getSourceApp()

		public function getDocType(): string {
			return $this->docType;
		}//end getDocType()

		public function getFields(): array {
			return $this->fields;
		}//end getFields()

		public function getFieldConfidence(): array {
			return $this->fieldConfidence;
		}//end getFieldConfidence()

		public function getOverallConfidence(): float {
			return $this->overallConfidence;
		}//end getOverallConfidence()
	}//end class
}//end if

namespace OCA\Shillinq\Tests\Unit\Listener;

use OCA\DocuDesk\Event\FinancialExtractionCompletedEvent;
use OCA\Shillinq\Kernel\Contracts\AdministrationContextServiceInterface;
use OCA\Shillinq\Listener\ExtractionCompletedListener;
use OCA\Shillinq\Service\Extraction\ExtractionPrefillService;
use OCP\IAppConfig;
use OCP\Notification\IManager as INotificationManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * A receipt re-extraction by a member of the receipt's administration
 * refreshes it in place whatever its status (only supplier invoices are
 * status-gated), and a lookup answer that is not a list is treated as "no
 * existing record": a new draft is saved and its requester notified.
 */
#[CoversClass(\OCA\Shillinq\Listener\ExtractionCompletedListener::class)]
#[UsesClass(\OCA\Shillinq\Service\Extraction\ExtractionPrefillService::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectIdentifier::class)]
#[UsesClass(\OCA\Shillinq\Support\FleetAppId::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
final class ExtractionCompletedListenerReceiptTailTest extends TestCase {

	/**
	 * A store answering findAll() with the given value and recording saves.
	 *
	 * @param mixed $answer The findAll() answer.
	 *
	 * @return object
	 */
	private static function store(mixed $answer): object {
		return new class ($answer) {

			/**
			 * Recorded saves.
			 *
			 * @var list<array{schema: string, object: array<string, mixed>}>
			 */
			public array $saved = [];

			/**
			 * Selected schema.
			 *
			 * @var string
			 */
			private string $schema = '';

			/**
			 * @param mixed $answer The findAll() answer.
			 */
			public function __construct(private readonly mixed $answer) {
			}

			/**
			 * @param string $register Register.
			 *
			 * @return static
			 */
			public function setRegister(string $register): static {
				return $this;
			}

			/**
			 * @param string $schema Schema.
			 *
			 * @return static
			 */
			public function setSchema(string $schema): static {
				$this->schema = $schema;
				return $this;
			}

			/**
			 * @param array<string, mixed> $params Query.
			 *
			 * @return mixed
			 */
			public function findAll(array $params = []): mixed {
				return $this->answer;
			}

			/**
			 * @param array<string, mixed> $object Payload.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object): array {
				$object['id'] = ($object['id'] ?? 'new-id');
				$this->saved[] = ['schema' => $this->schema, 'object' => $object];
				return $object;
			}
		};
	}//end store()

	/**
	 * The listener over a store, an access answer and a notification manager.
	 *
	 * @param object                $store         The store.
	 * @param bool                  $mayAccess     The access answer.
	 * @param INotificationManager  $notifications The notification manager.
	 *
	 * @return ExtractionCompletedListener
	 */
	private function listener(object $store, bool $mayAccess, INotificationManager $notifications): ExtractionCompletedListener {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($store);
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('shillinq');
		$context = $this->createMock(AdministrationContextServiceInterface::class);
		$context->method('canUserAccess')->willReturn($mayAccess);
		$context->method('defaultAdministrationIdForUser')->willReturn('adm-1');

		return new ExtractionCompletedListener(
			container: $container,
			appConfig: $config,
			prefillService: new ExtractionPrefillService(),
			notificationManager: $notifications,
			logger: new NullLogger(),
			administrationContext: $context,
		);
	}//end listener()

	/**
	 * The event for a receipt.
	 *
	 * @return FinancialExtractionCompletedEvent
	 */
	private static function receiptEvent(): FinancialExtractionCompletedEvent {
		return new FinancialExtractionCompletedEvent(
			documentUri: 'docudesk://attachments/x/receipt.pdf',
			requestedBy: 'alice',
			sourceApp: 'shillinq',
			docType: 'receipt',
			fields: ['totalIncl' => 12.5],
			fieldConfidence: [],
			overallConfidence: 0.9,
		);
	}//end receiptEvent()

	/**
	 * A booked receipt is still refreshed in place for a member, without a notification.
	 *
	 * @return void
	 */
	public function testAReceiptIsRefreshedWhateverItsStatus(): void {
		$store = self::store([['id' => 'rcpt-1', 'administrationId' => 'adm-1', 'statusCode' => 'booked', 'sourceDocumentUri' => 'docudesk://attachments/x/receipt.pdf']]);
		$manager = $this->createMock(INotificationManager::class);
		$manager->expects($this->never())->method('notify');

		$this->listener($store, true, $manager)->handle(self::receiptEvent());

		$this->assertCount(1, $store->saved);
		$this->assertSame('Receipt', $store->saved[0]['schema']);
		$this->assertSame('rcpt-1', $store->saved[0]['object']['id']);
	}//end testAReceiptIsRefreshedWhateverItsStatus()

	/**
	 * A non-list lookup answer means no existing record: a new draft, and its requester is told.
	 *
	 * @return void
	 */
	public function testALookupThatIsNotAListCreatesANewDraft(): void {
		$store = self::store('not a list');
		$notification = $this->createMock(INotification::class);
		foreach (['setApp', 'setUser', 'setDateTime', 'setObject', 'setSubject'] as $setter) {
			$notification->method($setter)->willReturnSelf();
		}

		$manager = $this->createMock(INotificationManager::class);
		$manager->method('createNotification')->willReturn($notification);
		$manager->expects($this->once())->method('notify')->with($notification);

		$this->listener($store, true, $manager)->handle(self::receiptEvent());

		$this->assertCount(1, $store->saved);
		$this->assertSame('Receipt', $store->saved[0]['schema']);
		$this->assertSame('new-id', $store->saved[0]['object']['id']);
	}//end testALookupThatIsNotAListCreatesANewDraft()
}//end class
