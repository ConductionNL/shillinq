<?php

/**
 * Unit tests for ObjectRequestCommandService.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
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

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Contract\ObjectFindOptions as PublishedObjectFindOptions;
use OCA\OpenRegister\Contract\ObjectSaveOptions as PublishedObjectSaveOptions;
use OCA\Shillinq\Event\PaymentRefundRequestedEvent;
use OCA\Shillinq\Service\DebtorCreditService;
use OCA\Shillinq\Service\ObjectRequestCommandService;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Refusals and failure handling of the refund / credit commands.
 */
#[CoversClass(\OCA\Shillinq\Service\ObjectRequestCommandService::class)]
#[UsesClass(\OCA\Shillinq\Event\PaymentSettlementCommandEvent::class)]
#[UsesClass(\OCA\Shillinq\Event\PaymentRefundRequestedEvent::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectIdentifier::class)]
final class ObjectRequestCommandServiceTest extends TestCase {

	/**
	 * A settled request on a larpinq object.
	 *
	 * @param array<string,mixed> $overrides Field overrides.
	 *
	 * @return array<string,mixed>
	 */
	private function request(array $overrides = []): array {
		return array_merge(
			[
				'id' => 'pr-1',
				'subjectKind' => 'object',
				'subject' => ['register' => 'larpinq', 'id' => 'reg-1'],
				'amount' => 85.0,
				'state' => 'captured',
				'settledAt' => '2026-10-01T10:00:00Z',
			],
			$overrides
		);
	}//end request()

	/**
	 * Build the service over a store; the register setting is configurable.
	 *
	 * @param InMemoryObjectServiceStub $store    The store.
	 * @param string                    $register The register setting.
	 * @param LoggerInterface|null      $logger   The logger.
	 *
	 * @return ObjectRequestCommandService
	 */
	private function service(InMemoryObjectServiceStub $store, string $register = 'shillinq', ?LoggerInterface $logger = null): ObjectRequestCommandService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn($register);

		return new ObjectRequestCommandService(
			objectService: $store,
			appConfig: $appConfig,
			credits: $this->createMock(DebtorCreditService::class),
			logger: ($logger ?? $this->createMock(LoggerInterface::class)),
		);
	}//end service()

	/**
	 * Refund a request and return the event.
	 *
	 * @param ObjectRequestCommandService $service The service.
	 * @param string                      $id      The request id.
	 * @param string                      $app     The asking app.
	 *
	 * @return PaymentRefundRequestedEvent
	 */
	private function refund(ObjectRequestCommandService $service, string $id = 'pr-1', string $app = 'larpinq'): PaymentRefundRequestedEvent {
		$event = new PaymentRefundRequestedEvent(sourceApp: $app, paymentRequestId: $id, reason: 'Cancelled');
		$service->refund(event: $event);
		return $event;
	}//end refund()

	/**
	 * A refund replaces a non-list refunds field and lands in the configured
	 * register; an empty register setting falls back to 'shillinq'.
	 *
	 * @return void
	 */
	public function testRefundStartsAFreshRefundListInTheDefaultRegister(): void {
		$store = new class(data: ['PaymentRequest' => [$this->request(['refunds' => 'garbage'])]]) extends InMemoryObjectServiceStub {
			/**
			 * Every register selected.
			 *
			 * @var list<string|int>
			 */
			public array $registers = [];

			/**
			 * Record the register.
			 *
			 * @param string|int $register Register slug.
			 *
			 * @return static
			 */
			public function setRegister(string|int $register): static {
				$this->registers[] = $register;
				return parent::setRegister($register);
			}
		};

		$event = $this->refund(service: $this->service(store: $store, register: ''));

		self::assertTrue($event->isHandled(), (string)$event->getError());
		self::assertNull($event->getError());
		self::assertCount(1, $store->saved);
		self::assertSame(['shillinq'], array_values(array_unique($store->registers)));
		$saved = $store->saved[0]['object'];
		self::assertSame('refund_requested', $saved['state']);
		self::assertCount(1, $saved['refunds']);
		self::assertSame(85.0, $saved['refunds'][0]['amount']);
		self::assertSame('Cancelled', $saved['refunds'][0]['reason']);
		self::assertSame('larpinq', $saved['refunds'][0]['requestedBy']);
	}//end testRefundStartsAFreshRefundListInTheDefaultRegister()

	/**
	 * An empty id and an unknown id both answer "no payment request".
	 *
	 * @return void
	 */
	public function testMissingRequestIsRefused(): void {
		$service = $this->service(store: new InMemoryObjectServiceStub(data: ['PaymentRequest' => [$this->request()]]));

		foreach (['', 'pr-404'] as $id) {
			$event = $this->refund(service: $service, id: $id);
			self::assertSame('No payment request with that id exists.', $event->getError(), $id);
		}
	}//end testMissingRequestIsRefused()

	/**
	 * A lookup that throws reads as no payment request.
	 *
	 * @return void
	 */
	public function testFailingLookupReadsAsMissing(): void {
		$store = new class extends InMemoryObjectServiceStub {
			/**
			 * Every lookup fails.
			 *
			 * @param int|string                                        $id            The id.
			 * @param ObjectFindOptions|PublishedObjectFindOptions|null $options       Find options.
			 * @param bool                                              $_rbac         RBAC flag.
			 * @param bool                                              $_multitenancy Tenancy flag.
			 *
			 * @return ObjectEntityInterface|null
			 *
			 * @throws \RuntimeException Always.
			 */
			public function find(
				int|string $id,
				ObjectFindOptions|PublishedObjectFindOptions|null $options = null,
				bool $_rbac = true,
				bool $_multitenancy = true
			): ?ObjectEntityInterface {
				throw new \RuntimeException('database gone');
			}
		};

		$event = $this->refund(service: $this->service(store: $store));

		self::assertSame('No payment request with that id exists.', $event->getError());
	}//end testFailingLookupReadsAsMissing()

	/**
	 * A save that fails refuses the command with the reason and logs it.
	 *
	 * @return void
	 */
	public function testFailingSaveRefusesAndLogs(): void {
		$store = new class(data: ['PaymentRequest' => [$this->request()]]) extends InMemoryObjectServiceStub {
			/**
			 * Every write fails.
			 *
			 * @param array<string,mixed>                          $object        The object.
			 * @param ObjectSaveOptions|PublishedObjectSaveOptions $options       Save options.
			 * @param bool                                         $_rbac         RBAC flag.
			 * @param bool                                         $_multitenancy Tenancy flag.
			 *
			 * @return ObjectEntityInterface
			 *
			 * @throws \RuntimeException Always.
			 */
			public function saveObject(
				array $object,
				ObjectSaveOptions|PublishedObjectSaveOptions $options = new ObjectSaveOptions(),
				bool $_rbac = true,
				bool $_multitenancy = true
			): ObjectEntityInterface {
				throw new \RuntimeException('disk full');
			}
		};
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('error')
			->with('Shillinq: a refund or credit command could not be carried out', ['exception' => 'disk full']);

		$event = $this->refund(service: $this->service(store: $store, logger: $logger));

		self::assertSame('The command could not be carried out: disk full', $event->getError());
	}//end testFailingSaveRefusesAndLogs()

	/**
	 * The refusals in order: not an object request, an unnamed app, an app
	 * that does not own it (also when its subject is malformed), already
	 * done, and not settled.
	 *
	 * @return void
	 */
	public function testRefusals(): void {
		self::assertSame(
			'Only a payment request on an object can be refunded or credited this way.',
			ObjectRequestCommandService::refusal(request: $this->request(['subjectKind' => 'invoice']), sourceApp: 'larpinq')
		);
		self::assertSame(
			'The payment request does not stand on an object of an unnamed app.',
			ObjectRequestCommandService::refusal(request: $this->request(), sourceApp: '')
		);
		self::assertSame(
			'The payment request does not stand on an object of larpinq.',
			ObjectRequestCommandService::refusal(request: $this->request(['subject' => 'reg-1']), sourceApp: 'larpinq')
		);
		self::assertNull(
			ObjectRequestCommandService::refusal(request: $this->request(['subject' => 'reg-1', 'requestedBy' => 'app:larpinq']), sourceApp: 'larpinq')
		);
		self::assertSame(
			'The payment request is already refund requested.',
			ObjectRequestCommandService::refusal(request: $this->request(['state' => 'refund_requested']), sourceApp: 'larpinq')
		);
		self::assertSame(
			'The payment request is not settled, so there is no money to refund or keep.',
			ObjectRequestCommandService::refusal(request: $this->request(['settledAt' => '']), sourceApp: 'larpinq')
		);
	}//end testRefusals()
}//end class
