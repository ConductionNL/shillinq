<?php

/**
 * Tests for a payable another app raises: raise, approve, pay, reject, callback.
 *
 * @category Tests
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

use InvalidArgumentException;
use OCA\Shillinq\Listener\Registration\ObjectRequestSettlementRegistration;
use OCA\Shillinq\Controller\InboundPayableController;
use OCA\Shillinq\Event\PayableCancelRequestedEvent;
use OCA\Shillinq\Event\PayableRaisedEvent;
use OCA\Shillinq\Event\PayablesRequestedEvent;
use OCA\Shillinq\Listener\PayableCancelRequestedListener;
use OCA\Shillinq\Listener\PayableRaisedListener;
use OCA\Shillinq\Listener\PayablesRequestedListener;
use OCA\Shillinq\Service\InboundPayableCallbackSender;
use OCA\Shillinq\Service\InboundPayableReader;
use OCA\Shillinq\Service\InboundPayableService;
use OCA\Shillinq\Service\Lifecycle\ObjectTransitionRunner;
use OCA\Shillinq\Service\PaymentActionAuthorizer;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use OCP\App\IAppManager;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\AppFramework\Http;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A case app owes a citizen money and asks shillinq to pay it out
 * (inbound-payable-from-another-app, REQ-IPY-001 to REQ-IPY-004).
 */
final class InboundPayableServiceTest extends TestCase {

	/**
	 * A valid Dutch IBAN.
	 * @var string
	 */
	private const IBAN = 'NL91ABNA0417164300';

	/**
	 * The store the service reads and writes.
	 * @var InMemoryObjectServiceStub
	 */
	private InMemoryObjectServiceStub $store;

	/**
	 * Whether the store refuses the next save.
	 * @var bool
	 */
	private bool $storeRefusesSaves = false;

	/**
	 * The transitions the bookings ran.
	 * @var list<array{0: string, 1: string}>
	 */
	private array $runs = [];

	/**
	 * The callbacks posted, as [url, options].
	 * @var list<array{0: string, 1: array<string, mixed>}>
	 */
	private array $posts = [];

	/**
	 * Build the service over an empty store.
	 * @param array<string, string> $config      App config values by key.
	 * @param list<string>          $installed   Installed apps.
	 * @return InboundPayableService The service.
	 */
	private function service(array $config = [], array $installed = ['dossiq']): InboundPayableService {
		$refuses = fn (): bool => $this->storeRefusesSaves;
		$this->store = new class($refuses) extends InMemoryObjectServiceStub {

			/**
			 * Constructor.
			 * @param \Closure(): bool $refuses Whether the next save is refused.
			 */
			public function __construct(
				private readonly \Closure $refuses,
			) {
				parent::__construct(data: ['InboundPayable' => []]);
			}//end __construct()

			/**
			 * Save, or refuse as OpenRegister does when the write fails.
			 * @param mixed ...$arguments The arguments of saveObject.
			 * @return \OCA\OpenRegister\Contract\ObjectEntityInterface The saved object.
			 */
			public function saveObject(...$arguments): \OCA\OpenRegister\Contract\ObjectEntityInterface {
				if (($this->refuses)() === true) {
					throw new \RuntimeException('The register is locked.');
				}

				return parent::saveObject(...$arguments);
			}//end saveObject()
		};
		$config += [
			'register' => 'shillinq',
			InboundPayableService::CONFIG_PAYABLE_ACCOUNT => '1610',
			InboundPayableService::CONFIG_EXPENSE_ACCOUNTS => '{"dwangsom":"4390","dossiq":"4999"}',
			InboundPayableCallbackSender::CONFIG_CALLBACK_SIGNING => '{"dossiq":"s3cret"}',
		];
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($config[$key] ?? $default)
		);
		$apps = $this->createMock(IAppManager::class);
		$apps->method('isInstalled')->willReturnCallback(static fn (string $id): bool => in_array($id, $installed, true));
		$transitions = $this->createMock(ObjectTransitionRunner::class);
		$transitions->method('run')->willReturnCallback(
			function (string $objectId, string $action): void {
				$this->runs[] = [$objectId, $action];
			}
		);
		$client = $this->createMock(IClient::class);
		$client->method('post')->willReturnCallback(
			function (string $url, array $options) {
				$this->posts[] = [$url, $options];
				return $this->createMock(\OCP\Http\Client\IResponse::class);
			}
		);
		$clients = $this->createMock(IClientService::class);
		$clients->method('newClient')->willReturn($client);

		return new InboundPayableService(
			objectService: $this->store,
			appConfig: $appConfig,
			appManager: $apps,
			transitions: $transitions,
			callbacks: new InboundPayableCallbackSender(clientService: $clients, appConfig: $appConfig, logger: $this->createMock(LoggerInterface::class)),
			logger: $this->createMock(LoggerInterface::class),
		);
	}//end service()

	/**
	 * Dossiq's payout of an Awb 4:17 penalty to the applicant.
	 * @param array<string, mixed> $override Fields to change.
	 * @return PayableRaisedEvent The command.
	 */
	private static function raised(array $override = []): PayableRaisedEvent {
		$args = $override + [
			'sourceApp' => 'dossiq',
			'amount' => 1442.0,
			'payeeName' => 'J. Jansen',
			'payeeIban' => 'nl91 abna 0417 1643 00',
			'reference' => 'DWS-2026-0042',
			'description' => 'Dwangsom niet tijdig beslissen, zaak Z-2026-17',
			'callbackUrl' => 'https://dossiq.example/api/payable-callback',
			'category' => 'dwangsom',
			'correlationId' => 'calc-17',
			'administrationId' => 'adm-1',
		];
		return new PayableRaisedEvent(...$args);
	}//end raised()

	/**
	 * Raise through the real listener and return the answer.
	 * @param InboundPayableService $service The service.
	 * @param PayableRaisedEvent    $event   The command.
	 * @return PayableRaisedEvent The answered command.
	 */
	private static function dispatch(InboundPayableService $service, PayableRaisedEvent $event): PayableRaisedEvent {
		(new PayableRaisedListener(payables: $service))->handle(event: $event);
		return $event;
	}//end dispatch()

	/**
	 * The saves the store recorded for one schema.
	 * @param string $schema The schema.
	 * @return array<int, array<string, mixed>> The saved objects.
	 */
	private function savedIn(string $schema): array {
		return array_values(
			array_map(
				static fn (array $save): array => $save['object'],
				array_filter($this->store->saved, static fn (array $save): bool => $save['schema'] === $schema)
			)
		);
	}//end savedIn()

	/**
	 * Dossiq raises a payout: it is stored as requested with the payee, the
	 * reference and the callback, and the answer names the new payable (REQ-IPY-001).
	 * @return void
	 * @spec openspec/changes/archive/2026-11-24-inbound-payable-from-another-app/specs/inbound-payables/spec.md (REQ-IPY-001)
	 */
	public function testAnAppRaisesAPayable(): void {
		$service = $this->service();

		$event = self::dispatch(service: $service, event: self::raised());

		self::assertTrue($event->isHandled(), (string)$event->getError());
		$saved = $this->savedIn(schema: 'InboundPayable');
		self::assertCount(1, $saved);
		self::assertSame('requested', $saved[0]['state']);
		self::assertSame(1442.0, $saved[0]['amount']);
		self::assertSame(['name' => 'J. Jansen', 'iban' => self::IBAN], $saved[0]['payee']);
		self::assertSame('dossiq', $saved[0]['sourceApp']);
		self::assertSame('DWS-2026-0042', $saved[0]['reference']);
		self::assertSame('https://dossiq.example/api/payable-callback', $saved[0]['callbackUrl']);
		self::assertSame(
			['contractVersion' => 1, 'payableId' => $saved[0]['id'], 'state' => 'requested'],
			$event->getResult()
		);
		self::assertSame([], RegisterSchema::errors(slug: 'InboundPayable', object: $saved[0]));
		self::assertSame([], $this->posts, 'raising does not call back');
	}//end testAnAppRaisesAPayable()

	/**
	 * A payout names the objects it is for, and the payable keeps them (REQ-FDO-001).
	 * @return void
	 * @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-001)
	 */
	public function testAPayoutNamesTheObjectsItIsFor(): void {
		$case = ['app' => 'dossiq', 'type' => 'case', 'register' => 'dossiq', 'schema' => 'case', 'id' => 'c-1'];

		$event = self::dispatch(service: $this->service(), event: self::raised(override: ['linkedObjects' => [$case]]));

		self::assertTrue($event->isHandled(), (string)$event->getError());
		$saved = $this->savedIn(schema: 'InboundPayable');
		self::assertSame([$case], $saved[0]['linkedObjects']);
		self::assertSame([], RegisterSchema::errors(slug: 'InboundPayable', object: $saved[0]));
	}//end testAPayoutNamesTheObjectsItIsFor()

	/**
	 * The reader over the same store the service writes.
	 * @param list<string> $installed Installed apps.
	 * @return InboundPayableReader The reader.
	 */
	private function reader(array $installed = ['dossiq']): InboundPayableReader {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');
		$apps = $this->createMock(IAppManager::class);
		$apps->method('isInstalled')->willReturnCallback(static fn (string $id): bool => in_array($id, $installed, true));

		return new InboundPayableReader(objectService: $this->store, appConfig: $appConfig, appManager: $apps);
	}//end reader()

	/**
	 * A payout the app paid before finance kept it is recorded in the state it
	 * reached, with no booking and no callback, because the money moved outside
	 * shillinq (REQ-FDO-007).
	 * @return void
	 * @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-007)
	 */
	public function testAHistoricalPayoutIsRecordedWithoutBookingOrCallback(): void {
		$case = ['app' => 'dossiq', 'type' => 'case', 'register' => 'dossiq', 'schema' => 'case', 'id' => 'case-7'];
		$event = self::dispatch(
			service: $this->service(),
			event: self::raised(override: ['historicalState' => 'paid', 'paidOn' => '2026-03-03', 'bankReference' => 'ERP-9', 'linkedObjects' => [$case]])
		);

		self::assertTrue($event->isHandled(), (string)$event->getError());
		$saved = $this->savedIn(schema: 'InboundPayable');
		self::assertCount(1, $saved);
		self::assertSame('paid', $saved[0]['state']);
		self::assertTrue($saved[0]['historical']);
		self::assertSame('2026-03-03', $saved[0]['paidOn']);
		self::assertSame('ERP-9', $saved[0]['bankReference']);
		self::assertArrayNotHasKey('historicalState', $saved[0]);
		self::assertSame('paid', $event->getResult()['state']);
		self::assertSame([], $this->runs, 'a historical payout books nothing');
		self::assertSame([], $this->posts, 'a historical payout calls nobody back');
		self::assertSame([], RegisterSchema::errors(slug: 'InboundPayable', object: $saved[0]));
	}//end testAHistoricalPayoutIsRecordedWithoutBookingOrCallback()

	/**
	 * A historical state must be one a payout can end in, and a paid one needs its date (REQ-FDO-007).
	 * @return void
	 * @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-007)
	 */
	public function testAHistoricalStateMustBeOneAPayoutCanReach(): void {
		foreach ([['historicalState' => 'booked'], ['historicalState' => 'paid'], ['historicalState' => 'paid', 'paidOn' => '3-3-2026']] as $override) {
			$event = self::dispatch(service: $this->service(), event: self::raised(override: $override));
			self::assertFalse($event->isHandled(), (string)json_encode($override));
			self::assertSame([], $this->store->saved ?? [], 'nothing written');
		}
	}//end testAHistoricalStateMustBeOneAPayoutCanReach()

	/**
	 * The app that raised payouts reads them back: its own only, narrowed by
	 * calculation and by the year they were paid in (REQ-FDO-008).
	 * @return void
	 * @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-008)
	 */
	public function testTheRaisingAppReadsItsOwnPayouts(): void {
		$service = $this->service(installed: ['dossiq', 'larpinq']);
		self::dispatch(service: $service, event: self::raised(override: ['reference' => 'DWS-2026-0001', 'correlationId' => 'calc-1', 'historicalState' => 'paid', 'paidOn' => '2026-03-03']));
		self::dispatch(service: $service, event: self::raised(override: ['reference' => 'DWS-2025-0009', 'correlationId' => 'calc-2', 'historicalState' => 'paid', 'paidOn' => '2025-12-30']));
		self::dispatch(service: $service, event: self::raised(override: ['reference' => 'DWS-2026-0002', 'correlationId' => 'calc-3']));
		self::dispatch(service: $service, event: self::raised(override: ['sourceApp' => 'larpinq', 'reference' => 'LRP-2026-0001', 'correlationId' => 'calc-1', 'historicalState' => 'paid', 'paidOn' => '2026-01-01']));

		$listener = new PayablesRequestedListener(payables: $this->reader(installed: ['dossiq', 'larpinq']));
		$year = new PayablesRequestedEvent(sourceApp: 'dossiq', paidInYear: 2026);
		$listener->handle(event: $year);
		$byCalculation = new PayablesRequestedEvent(sourceApp: 'dossiq', correlationIds: ['calc-1', 'calc-3']);
		$listener->handle(event: $byCalculation);

		self::assertSame(['DWS-2026-0001'], array_column($year->getPayables(), 'reference'));
		self::assertSame(['DWS-2026-0001', 'DWS-2026-0002'], array_column($byCalculation->getPayables(), 'reference'));
		$row = $year->getPayables()[0];
		self::assertSame(['payableId', 'reference', 'correlationId', 'category', 'amount', 'payee', 'currency', 'state', 'paidOn', 'bankReference', 'historical', 'linkedObjects'], array_keys($row));
		self::assertSame(['name' => 'J. Jansen', 'iban' => self::IBAN], $row['payee'], 'the audit names who was paid');
		self::assertSame(1442.0, $row['amount']);
	}//end testTheRaisingAppReadsItsOwnPayouts()

	/**
	 * An app that is not installed reads nothing (REQ-FDO-008).
	 * @return void
	 * @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-008)
	 */
	public function testAnAppThatIsNotInstalledIsRefused(): void {
		$event = new PayablesRequestedEvent(sourceApp: 'ghostapp');
		$this->service();
		(new PayablesRequestedListener(payables: $this->reader()))->handle(event: $event);

		self::assertFalse($event->isHandled());
		self::assertNotSame('', (string)$event->getError());
	}//end testAnAppThatIsNotInstalledIsRefused()

	/**
	 * A command with a bad amount, IBAN, payee, reference or callback, or from
	 * an app that is not installed, is refused and writes nothing (REQ-IPY-001).
	 * @return void
	 * @spec openspec/changes/archive/2026-11-24-inbound-payable-from-another-app/specs/inbound-payables/spec.md (REQ-IPY-001)
	 */
	public function testABadCommandIsRefusedAndWritesNothing(): void {
		$cases = [
			'amount' => ['amount' => 0.0],
			'iban' => ['payeeIban' => 'NL91ABNA0417164301'],
			'payee' => ['payeeName' => '  '],
			'reference' => ['reference' => 'X1'],
			'callback' => ['callbackUrl' => 'ftp://dossiq.example/cb'],
			'app' => ['sourceApp' => 'ghostapp'],
			'linked object' => ['linkedObjects' => [['register' => 'dossiq', 'schema' => 'case']]],
		];
		foreach ($cases as $label => $override) {
			$service = $this->service();
			$event = self::dispatch(service: $service, event: self::raised(override: $override));
			self::assertFalse($event->isHandled(), $label . ' was accepted');
			self::assertNotSame('', (string)$event->getError(), $label);
			self::assertSame([], $this->store->saved, $label . ' wrote something');
		}
	}//end testABadCommandIsRefusedAndWritesNothing()

	/**
	 * The same reference raised twice with the same amount and payee answers the
	 * first payable (a retry); with another amount it is refused (REQ-IPY-001).
	 * @return void
	 * @spec openspec/changes/archive/2026-11-24-inbound-payable-from-another-app/specs/inbound-payables/spec.md (REQ-IPY-001)
	 */
	public function testARetryAnswersTheFirstPayableAndAClashIsRefused(): void {
		$service = $this->service();
		$first = self::dispatch(service: $service, event: self::raised());
		$retry = self::dispatch(service: $service, event: self::raised());
		self::assertSame($first->getResult(), $retry->getResult());
		self::assertCount(1, $this->savedIn(schema: 'InboundPayable'));

		$clash = self::dispatch(service: $service, event: self::raised(override: ['amount' => 99.0]));
		self::assertFalse($clash->isHandled());
		self::assertStringContainsString('DWS-2026-0042', (string)$clash->getError());
	}//end testARetryAnswersTheFirstPayableAndAClashIsRefused()

	/**
	 * Finance approves: the expense of the category is booked against the
	 * payables account, and the app hears `approved` on its signed callback (REQ-IPY-002, REQ-IPY-004).
	 * @return void
	 * @spec openspec/changes/archive/2026-11-24-inbound-payable-from-another-app/specs/inbound-payables/spec.md (REQ-IPY-002)
	 */
	public function testApproveBooksTheExpenseAndCallsBack(): void {
		$service = $this->service();
		$id = (string)self::dispatch(service: $service, event: self::raised())->getResult()['payableId'];
		$this->store->saved = [];

		$payable = $service->approve(payableId: $id);

		$journal = $this->savedIn(schema: 'JournalEntry');
		self::assertCount(1, $journal);
		$lines = array_map(static fn (array $l): array => [$l['accountNumber'], $l['side'], $l['amount']], $journal[0]['lines']);
		self::assertSame([['4390', 'debit', 1442.0], ['1610', 'credit', 1442.0]], $lines);
		self::assertSame('adm-1', $journal[0]['administrationId']);
		self::assertSame([[$journal[0]['id'], 'postDirect']], $this->runs);
		self::assertStringStartsWith('PA-', $journal[0]['journalNumber']);
		self::assertStringStartsWith('Payout approved: ', $journal[0]['description']);
		self::assertSame([$journal[0]['description'], $journal[0]['description']], array_column($journal[0]['lines'], 'description'));
		self::assertSame('approved', $payable['state']);

		self::assertCount(1, $this->posts);
		[$url, $options] = $this->posts[0];
		self::assertSame('https://dossiq.example/api/payable-callback', $url);
		$body = (string)$options['body'];
		self::assertSame(hash_hmac('sha256', $body, 's3cret'), $options['headers']['X-Shillinq-Signature']);
		$decoded = json_decode($body, true);
		self::assertSame('approved', $decoded['status']);
		self::assertSame('DWS-2026-0042', $decoded['reference']);
		self::assertSame('calc-17', $decoded['correlationId']);

		$saved = $this->savedIn(schema: 'InboundPayable');
		$last = $saved[count($saved) - 1];
		self::assertNotSame('', (string)($last['callbackDeliveredAt'] ?? ''));
		foreach (['JournalEntry' => $journal[0], 'InboundPayable' => $last] as $schema => $object) {
			self::assertSame([], RegisterSchema::errors(slug: $schema, object: $object), $schema . ' payload refused by the merged register');
		}
	}//end testApproveBooksTheExpenseAndCallsBack()

	/**
	 * Marking it paid clears the payables account against the bank, records the
	 * bank reference and the date, and calls back `paid` (REQ-IPY-003).
	 * @return void
	 * @spec openspec/changes/archive/2026-11-24-inbound-payable-from-another-app/specs/inbound-payables/spec.md (REQ-IPY-003)
	 */
	public function testMarkPaidClearsAgainstTheBankAndCallsBack(): void {
		$service = $this->service();
		$id = (string)self::dispatch(service: $service, event: self::raised())->getResult()['payableId'];
		$service->approve(payableId: $id);
		$this->store->saved = [];
		$this->posts = [];
		$this->runs = [];

		$payable = $service->markPaid(payableId: $id, bankReference: 'SEPA-777', bankAccount: '1100', paidOn: '2026-10-20');

		$journal = $this->savedIn(schema: 'JournalEntry');
		$lines = array_map(static fn (array $l): array => [$l['accountNumber'], $l['side'], $l['amount']], $journal[0]['lines']);
		self::assertSame([['1610', 'debit', 1442.0], ['1100', 'credit', 1442.0]], $lines);
		self::assertSame('paid', $payable['state']);
		self::assertSame('SEPA-777', $payable['bankReference']);
		self::assertSame('2026-10-20', $payable['paidOn']);
		$decoded = json_decode((string)$this->posts[0][1]['body'], true);
		self::assertSame(['paid', '2026-10-20', 'SEPA-777'], [$decoded['status'], $decoded['actualPaymentDate'], $decoded['bankReference']]);
		$saved = $this->savedIn(schema: 'InboundPayable');
		self::assertSame([], RegisterSchema::errors(slug: 'InboundPayable', object: $saved[count($saved) - 1]));

		$this->expectException(InvalidArgumentException::class);
		$service->markPaid(payableId: $id, bankReference: 'SEPA-778', bankAccount: '1100');
	}//end testMarkPaidClearsAgainstTheBankAndCallsBack()

	/**
	 * Finance rejects a requested payable: nothing is booked and the app hears
	 * `rejected` with the reason (REQ-IPY-003).
	 * @return void
	 * @spec openspec/changes/archive/2026-11-24-inbound-payable-from-another-app/specs/inbound-payables/spec.md (REQ-IPY-003)
	 */
	public function testRejectBooksNothingAndCallsBackWithTheReason(): void {
		$service = $this->service();
		$id = (string)self::dispatch(service: $service, event: self::raised())->getResult()['payableId'];
		$this->store->saved = [];

		$payable = $service->reject(payableId: $id, reason: 'IBAN belongs to someone else');

		self::assertSame([], $this->savedIn(schema: 'JournalEntry'));
		self::assertSame('rejected', $payable['state']);
		$decoded = json_decode((string)$this->posts[0][1]['body'], true);
		self::assertSame(['rejected', 'IBAN belongs to someone else'], [$decoded['status'], $decoded['reason']]);
	}//end testRejectBooksNothingAndCallsBackWithTheReason()

	/**
	 * Without a secret for the app the callback is not sent unsigned: the step
	 * still succeeds and the payable records why (REQ-IPY-004).
	 * @return void
	 * @spec openspec/changes/archive/2026-11-24-inbound-payable-from-another-app/specs/inbound-payables/spec.md (REQ-IPY-004)
	 */
	public function testNoSecretMeansNoUnsignedCallback(): void {
		$service = $this->service(config: [InboundPayableCallbackSender::CONFIG_CALLBACK_SIGNING => '{}']);
		$id = (string)self::dispatch(service: $service, event: self::raised())->getResult()['payableId'];

		$payable = $service->approve(payableId: $id);

		self::assertSame([], $this->posts);
		self::assertSame('approved', $payable['state']);
		self::assertStringContainsString('secret', (string)$payable['callbackError']);
	}//end testNoSecretMeansNoUnsignedCallback()

	/**
	 * The expense account falls back from the category to the app, and with
	 * neither the approval is refused before anything is booked (REQ-IPY-002).
	 * @return void
	 * @spec openspec/changes/archive/2026-11-24-inbound-payable-from-another-app/specs/inbound-payables/spec.md (REQ-IPY-002)
	 */
	public function testTheExpenseAccountFallsBackToTheAppThenRefuses(): void {
		$service = $this->service();
		$id = (string)self::dispatch(service: $service, event: self::raised(override: ['category' => 'other']))->getResult()['payableId'];
		$service->approve(payableId: $id);
		self::assertSame('4999', $this->savedIn(schema: 'JournalEntry')[0]['lines'][0]['accountNumber']);

		$service = $this->service(config: [InboundPayableService::CONFIG_EXPENSE_ACCOUNTS => '{}']);
		$id = (string)self::dispatch(service: $service, event: self::raised())->getResult()['payableId'];
		$this->store->saved = [];
		try {
			$service->approve(payableId: $id);
			self::fail('approved without an expense account');
		} catch (InvalidArgumentException $e) {
			self::assertStringContainsString(InboundPayableService::CONFIG_EXPENSE_ACCOUNTS, $e->getMessage());
		}

		self::assertSame([], $this->store->saved);
	}//end testTheExpenseAccountFallsBackToTheAppThenRefuses()

	/**
	 * The steps need payment.administer, and the listener is wired (REQ-IPY-002).
	 * @return void
	 * @spec openspec/changes/archive/2026-11-24-inbound-payable-from-another-app/specs/inbound-payables/spec.md (REQ-IPY-002)
	 */
	public function testStepsNeedTheAdministerActionAndTheListenerIsWired(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('clerk');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn(false);
		$groups->method('isInGroup')->willReturn(false);
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('{"payment.administer":["finance"]}');
		$authorizer = new PaymentActionAuthorizer(appConfig: $config, userSession: $session, groupManager: $groups);
		$controller = new InboundPayableController(
			appName: 'shillinq',
			request: $this->createMock(IRequest::class),
			authorizer: $authorizer,
			payables: $this->service(),
			logger: $this->createMock(LoggerInterface::class),
		);
		self::assertSame(Http::STATUS_FORBIDDEN, $controller->approve(id: 'x')->getStatus());
		self::assertSame(Http::STATUS_FORBIDDEN, $controller->markPaid(id: 'x')->getStatus());
		self::assertSame(Http::STATUS_FORBIDDEN, $controller->reject(id: 'x')->getStatus());

		$wired = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(
			static function (string $event, string $listener) use (&$wired): void {
				$wired[] = [$event, $listener];
			}
		);
		(new ObjectRequestSettlementRegistration())->register(context: $context);
		self::assertContains([PayableRaisedEvent::class, PayableRaisedListener::class], $wired);
		self::assertContains([PayableCancelRequestedEvent::class, PayableCancelRequestedListener::class], $wired);
	}//end testStepsNeedTheAdministerActionAndTheListenerIsWired()

	/**
	 * Withdraw through the real listener and return the answer.
	 *
	 * @param InboundPayableService $service   The service.
	 * @param string                $reference The reference.
	 * @param string                $reason    Why.
	 *
	 * @return PayableCancelRequestedEvent The answered command.
	 */
	private static function cancel(InboundPayableService $service, string $reference = 'DWS-2026-0042', string $reason = 'Bezwaar ingediend'): PayableCancelRequestedEvent {
		$event = new PayableCancelRequestedEvent(sourceApp: 'dossiq', reference: $reference, reason: $reason);
		(new PayableCancelRequestedListener(payables: $service))->handle(event: $event);
		return $event;
	}//end cancel()

	/**
	 * The raising app withdraws a requested payable: it reads `cancelled` with the
	 * reason, nothing is booked, no callback is sent, and asking again answers the
	 * same payable (REQ-IPY-005).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-inbound-payable-from-another-app/specs/inbound-payables/spec.md (REQ-IPY-005)
	 */
	public function testTheAppWithdrawsARequestedPayable(): void {
		$service = $this->service();
		$id = (string)self::dispatch(service: $service, event: self::raised())->getResult()['payableId'];
		$this->store->saved = [];

		$event = self::cancel(service: $service);

		self::assertTrue($event->isHandled(), (string)$event->getError());
		self::assertSame(['contractVersion' => 1, 'payableId' => $id, 'state' => 'cancelled'], $event->getResult());
		$saved = $this->savedIn(schema: 'InboundPayable');
		self::assertCount(1, $saved);
		self::assertSame('cancelled', $saved[0]['state']);
		self::assertSame('Bezwaar ingediend', $saved[0]['cancelledReason']);
		self::assertSame([], RegisterSchema::errors(slug: 'InboundPayable', object: $saved[0]));
		self::assertSame([], $this->savedIn(schema: 'JournalEntry'));
		self::assertSame([], $this->posts, 'the app asked, so it is not called back');

		$again = self::cancel(service: $service);
		self::assertSame($event->getResult(), $again->getResult());
		self::assertCount(1, $this->savedIn(schema: 'InboundPayable'));
	}//end testTheAppWithdrawsARequestedPayable()

	/**
	 * An approved payable, an unknown reference and a missing reason are refused
	 * and change nothing (REQ-IPY-005).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-inbound-payable-from-another-app/specs/inbound-payables/spec.md (REQ-IPY-005)
	 */
	public function testWithdrawingIsRefusedOnceFinanceActed(): void {
		$service = $this->service();
		$id = (string)self::dispatch(service: $service, event: self::raised())->getResult()['payableId'];
		$service->approve(payableId: $id);
		$this->store->saved = [];

		$approved = self::cancel(service: $service);
		self::assertFalse($approved->isHandled());
		self::assertStringContainsString('approved', (string)$approved->getError());
		self::assertStringContainsString('DWS-2026-0042', (string)$approved->getError());

		$unknown = self::cancel(service: $service, reference: 'DWS-NOPE-01');
		self::assertFalse($unknown->isHandled());
		self::assertStringContainsString('DWS-NOPE-01', (string)$unknown->getError());

		$noReason = self::cancel(service: $service, reason: '  ');
		self::assertFalse($noReason->isHandled());

		self::assertSame([], $this->store->saved);
	}//end testWithdrawingIsRefusedOnceFinanceActed()

	/**
	 * A withdrawal the register refuses to write is answered as refused, with
	 * the register's reason, and the payable stays requested (REQ-IPY-005).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-inbound-payable-from-another-app/specs/inbound-payables/spec.md (REQ-IPY-005)
	 */
	public function testAWithdrawalTheRegisterRefusesIsAnsweredAsRefused(): void {
		$service = $this->service();
		self::dispatch(service: $service, event: self::raised());
		$this->store->saved = [];
		$this->storeRefusesSaves = true;

		$event = self::cancel(service: $service);

		self::assertFalse($event->isHandled());
		self::assertNull($event->getResult());
		self::assertStringContainsString('The register is locked.', (string)$event->getError());
		self::assertSame([], $this->store->saved);

		$this->storeRefusesSaves = false;
		self::assertTrue(self::cancel(service: $service)->isHandled(), 'the payable was still requested');
	}//end testAWithdrawalTheRegisterRefusesIsAnsweredAsRefused()

	/**
	 * The withdrawal listener leaves any other event alone.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-inbound-payable-from-another-app/specs/inbound-payables/spec.md (REQ-IPY-005)
	 */
	public function testTheWithdrawalListenerLeavesOtherEventsAlone(): void {
		$service = $this->service();
		$raised = self::raised();

		(new PayableCancelRequestedListener(payables: $service))->handle(event: $raised);

		self::assertFalse($raised->isHandled());
		self::assertSame([], $this->store->saved);
	}//end testTheWithdrawalListenerLeavesOtherEventsAlone()
	/**
	 * A payable the register will not store is refused with the reason.
	 * @return void
	 */
	public function testARaiseTheRegisterRefusesIsAnsweredAsRefused(): void {
		$service = $this->service();
		$this->storeRefusesSaves = true;

		$event = self::dispatch(service: $service, event: self::raised());

		self::assertFalse($event->isHandled());
		self::assertSame('The payable could not be stored: The register is locked.', $event->getError());
	}//end testARaiseTheRegisterRefusesIsAnsweredAsRefused()

	/**
	 * A pay-by date that is not YYYY-MM-DD is refused before anything is written.
	 * @return void
	 */
	public function testAMalformedPayByDateIsRefused(): void {
		$service = $this->service();

		$event = self::dispatch(service: $service, event: self::raised(override: ['dueOn' => '1-1-2027']));

		self::assertSame('The pay-by date must read YYYY-MM-DD.', $event->getError());
		self::assertSame([], $this->store->saved);
	}//end testAMalformedPayByDateIsRefused()

	/**
	 * Finance's steps refuse incomplete input before touching the register.
	 * @return void
	 */
	public function testStepsRefuseIncompleteInput(): void {
		$service = $this->service();
		$cases = [
			'A paid payout needs the bank reference and the bank account it was paid from.' => static fn () => $service->markPaid(payableId: 'p-1', bankReference: ' ', bankAccount: '1100'),
			'The paid date must read YYYY-MM-DD.' => static fn () => $service->markPaid(payableId: 'p-1', bankReference: 'SEPA-1', bankAccount: '1100', paidOn: '20-10-2026'),
			'Rejecting a payout needs a reason the app can pass on.' => static fn () => $service->reject(payableId: 'p-1', reason: '  '),
			'No payable with that id exists.' => static fn () => $service->approve(payableId: ''),
		];
		foreach ($cases as $message => $step) {
			try {
				$step();
				self::fail('accepted: ' . $message);
			} catch (InvalidArgumentException $e) {
				self::assertSame($message, $e->getMessage());
			}
		}

		self::assertSame([], $this->store->saved);
	}//end testStepsRefuseIncompleteInput()

	/**
	 * Without a payables account, or with an unreadable expense map, approval
	 * is refused before anything is booked.
	 * @return void
	 */
	public function testApprovalNeedsItsAccounts(): void {
		$service = $this->service(config: [InboundPayableService::CONFIG_PAYABLE_ACCOUNT => ' ']);
		$id = (string)self::dispatch(service: $service, event: self::raised())->getResult()['payableId'];
		try {
			$service->approve(payableId: $id);
			self::fail('approved without a payables account');
		} catch (InvalidArgumentException $e) {
			self::assertSame('No payables account is set; add it to ' . InboundPayableService::CONFIG_PAYABLE_ACCOUNT . ' and try again.', $e->getMessage());
		}

		$service = $this->service(config: [InboundPayableService::CONFIG_EXPENSE_ACCOUNTS => 'not json']);
		$id = (string)self::dispatch(service: $service, event: self::raised())->getResult()['payableId'];
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('No expense account is mapped for category "dwangsom" or app "dossiq"');
		$service->approve(payableId: $id);
	}//end testApprovalNeedsItsAccounts()

	/**
	 * An unreadable list of earlier journal entries is replaced by the new one.
	 * @return void
	 */
	public function testAnUnreadableJournalListIsReplaced(): void {
		$service = $this->service(config: ['register' => '']);
		$id = (string)self::dispatch(service: $service, event: self::raised())->getResult()['payableId'];
		$row = $this->savedIn(schema: 'InboundPayable')[0];
		$this->store->saveObject(object: ['journalEntryIds' => 'JE-legacy'] + $row, options: new \OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions(target: new \OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget(register: 'shillinq', schema: 'InboundPayable')));

		$payable = $service->approve(payableId: $id);

		self::assertSame([$this->savedIn(schema: 'JournalEntry')[0]['id']], $payable['journalEntryIds']);
	}//end testAnUnreadableJournalListIsReplaced()

	/**
	 * A lookup that throws counts as no such payable; a save answered
	 * without an id refuses the payable.
	 * @return void
	 */
	public function testARegisterThatMisbehavesRefuses(): void {
		$objects = $this->createMock(\OCA\OpenRegister\Contract\ObjectServiceInterface::class);
		$objects->method('setRegister')->willReturnSelf();
		$objects->method('setSchema')->willReturnSelf();
		$objects->method('findAll')->willReturn([]);
		$objects->method('find')->willThrowException(new \RuntimeException('boom'));
		$objects->method('saveObject')->willReturn($this->createMock(\OCA\OpenRegister\Contract\ObjectEntityInterface::class));
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnArgument(2);
		$apps = $this->createMock(IAppManager::class);
		$apps->method('isInstalled')->willReturn(true);
		$service = new InboundPayableService(
			objectService: $objects,
			appConfig: $appConfig,
			appManager: $apps,
			transitions: $this->createMock(ObjectTransitionRunner::class),
			callbacks: $this->createMock(InboundPayableCallbackSender::class),
			logger: $this->createMock(LoggerInterface::class),
		);

		try {
			$service->reject(payableId: 'p-1', reason: 'duplicate');
			self::fail('rejected a payable the register could not find');
		} catch (InvalidArgumentException $e) {
			self::assertSame('No payable with that id exists.', $e->getMessage());
		}

		$event = self::dispatch(service: $service, event: self::raised());
		self::assertSame('The payable could not be stored: The InboundPayable was saved but OpenRegister answered without an id.', $event->getError());
	}//end testARegisterThatMisbehavesRefuses()

	/**
	 * An IBAN that is not shaped like one is invalid before any checksum.
	 * @return void
	 */
	public function testAMisshapenIbanIsInvalid(): void {
		self::assertFalse(InboundPayableService::isValidIban(iban: 'NL91 ABNA'));
		self::assertTrue(InboundPayableService::isValidIban(iban: self::IBAN));
	}//end testAMisshapenIbanIsInvalid()

	/**
	 * Any other event is not a payables request and reads nothing.
	 *
	 * @return void
	 */
	public function testThePayablesListenerIgnoresOtherEvents(): void {
		$reader = $this->createMock(InboundPayableReader::class);
		$reader->expects($this->never())->method('listFor');

		(new PayablesRequestedListener(payables: $reader))->handle(event: new \OCP\EventDispatcher\Event());
	}//end testThePayablesListenerIgnoresOtherEvents()
}
