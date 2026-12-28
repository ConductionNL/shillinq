<?php

/**
 * Unit tests for ContributionRaiseService.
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
 * @spec openspec/changes/extracurricular-fee-to-shillinq/specs/school-contributions/spec.md (REQ-SCON-001)
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use DateTime;
use InvalidArgumentException;
use OCA\Shillinq\Service\ContributionDebtorResolver;
use OCA\Shillinq\Service\ContributionInvoiceBuilder;
use OCA\Shillinq\Service\ContributionRaiseService;
use OCA\Shillinq\Service\ObjectPaymentRequestValidator;
use OCA\Shillinq\Service\Payment\PaymentLinkCreator;
use OCA\Shillinq\Service\Payment\PaymentProviderInterface;
use OCA\Shillinq\Service\Payment\PaymentSessionRequest;
use OCA\Shillinq\Service\Payment\PaymentSessionResult;
use OCA\Shillinq\Service\PaymentActionAuthorizer;
use OCP\IURLGenerator;
use OCA\Shillinq\Service\PaymentRequestFinder;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserSession;
use OCP\L10N\IFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Covers the bulk raise end to end over one in-memory store: the invoices and
 * requests it writes, its idempotency, its failure isolation and its refusals.
 */
final class ContributionRaiseServiceTest extends TestCase {
	/**
	 * The store the raise reads and writes.
	 *
	 * @var InMemoryObjectServiceStub
	 */
	private InMemoryObjectServiceStub $store;

	/**
	 * Build the service over a store seeded with the given rows.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $data Schema => rows.
	 * @param bool $allowed Whether the caller carries payment.request.
	 * @param PaymentLinkCreator|null $linkCreator The link creator, or none.
	 * @param InMemoryObjectServiceStub|null $store The store, or a fresh one over $data.
	 * @param string $register The configured register setting.
	 *
	 * @return ContributionRaiseService The service.
	 */
	private function service(
		array $data = [],
		bool $allowed = true,
		?PaymentLinkCreator $linkCreator = null,
		?InMemoryObjectServiceStub $store = null,
		string $register = 'shillinq',
	): ContributionRaiseService {
		$this->store = ($store ?? new InMemoryObjectServiceStub(data: $data));

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($key === 'register' ? $register : $default)
		);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('coordinator');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn($allowed);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$factory = $this->createMock(IFactory::class);
		$factory->method('get')->willReturn($l10n);

		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime('2026-09-27'));

		$validator = new ObjectPaymentRequestValidator();

		return new ContributionRaiseService(
			authorizer: new PaymentActionAuthorizer(appConfig: $appConfig, userSession: $session, groupManager: $groups),
			builder: new ContributionInvoiceBuilder(l10nFactory: $factory),
			debtors: new ContributionDebtorResolver(
				objectService: $this->store,
				dispatcher: $this->createMock(IEventDispatcher::class),
				appConfig: $appConfig,
				logger: $this->createMock(LoggerInterface::class),
			),
			validator: $validator,
			finder: new PaymentRequestFinder(objectService: $this->store, validator: $validator, appConfig: $appConfig),
			objectService: $this->store,
			appConfig: $appConfig,
			timeFactory: $time,
			logger: $this->createMock(LoggerInterface::class),
			linkCreator: $linkCreator,
		);
	}//end service()

	/**
	 * Three guardians with a customer each.
	 *
	 * @return array<string, array<int, array<string, mixed>>> The seed.
	 */
	private function customers(): array {
		return [
			'CustomerMaster' => [
				['id' => 'cm-1', 'customerId' => 'G-1', 'email' => 'een@example.nl', 'administrationId' => 'adm-school-1'],
				['id' => 'cm-2', 'customerId' => 'G-2', 'email' => 'twee@example.nl', 'administrationId' => 'adm-school-1'],
				['id' => 'cm-3', 'customerId' => 'G-3', 'email' => 'drie@example.nl', 'administrationId' => 'adm-school-1'],
			],
		];
	}//end customers()

	/**
	 * A raise call for the ouderbijdrage.
	 *
	 * @param array<int, array<string, mixed>> $recipients The recipients.
	 * @param array<string, mixed> $overrides Fields to change.
	 *
	 * @return array<string, mixed> The call.
	 */
	private function call(array $recipients, array $overrides = []): array {
		return array_merge(
			[
				'chargeable' => ['app' => 'learniq', 'type' => 'fee-item', 'register' => 'learniq', 'schema' => 'FeeItem', 'id' => 'fee-1'],
				'kind' => 'parental-contribution',
				'description' => 'Ouderbijdrage 2026-2027',
				'amount' => 60,
				'voluntary' => true,
				'administrationId' => 'adm-school-1',
				'recipients' => $recipients,
			],
			$overrides
		);
	}//end call()

	/**
	 * One recipient: a customer and a child.
	 *
	 * @param string $customer The customer id.
	 * @param string $child The child id.
	 *
	 * @return array<string, mixed> The recipient.
	 */
	private function recipient(string $customer, string $child): array {
		return [
			'debtor' => ['customerMasterId' => $customer],
			'beneficiary' => ['type' => 'learner', 'register' => 'learniq', 'schema' => 'LearnerProfile', 'id' => $child],
		];
	}//end recipient()

	/**
	 * The saves the store recorded for one schema.
	 *
	 * @param string $schema The schema.
	 *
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
	 * A raised contribution's request gets its checkout link from a live
	 * provider, stored with the provider payment id (receivables-payment-links
	 * task 1.3).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-26-receivables-payment-links/tasks.md#task-1.3
	 */
	public function testARaisedContributionStoresItsCheckoutLink(): void {
		$provider = $this->createMock(PaymentProviderInterface::class);
		$provider->expects($this->once())->method('createSession')
			->with($this->callback(static fn (PaymentSessionRequest $session): bool => $session->amount === 60.0 && $session->metadata['invoiceId'] !== ''))
			->willReturn(new PaymentSessionResult(dormant: false, checkoutUrl: 'https://www.mollie.com/checkout/tr_ctb1', paymentIntentId: 'tr_ctb1'));
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRouteAbsolute')->willReturn('https://instance.example/webhook');
		$urls->method('getAbsoluteURL')->willReturn('https://instance.example/');
		$creator = new PaymentLinkCreator(provider: $provider, urlGenerator: $urls, appConfig: $this->createMock(IAppConfig::class), logger: $this->createMock(LoggerInterface::class));

		$result = $this->service($this->customers(), linkCreator: $creator)->raise($this->call([$this->recipient('cm-1', 'child-a')]));

		self::assertSame(1, $result['raised']);
		$requests = $this->savedIn('PaymentRequest');
		self::assertCount(2, $requests);
		self::assertArrayNotHasKey('paymentLink', $requests[0]);
		self::assertSame('https://www.mollie.com/checkout/tr_ctb1', $requests[1]['paymentLink']);
		self::assertSame('tr_ctb1', $requests[1]['providerPaymentId']);
		self::assertSame($requests[0]['invoiceReference'], $requests[1]['invoiceReference']);
		self::assertSame('contribution', $requests[1]['requestType']);
	}//end testARaisedContributionStoresItsCheckoutLink()

	/**
	 * Three guardians become three issued invoices and three requests that
	 * stand on the fee item and on their own invoice (REQ-SCON-001).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/extracurricular-fee-to-shillinq/specs/school-contributions/spec.md (REQ-SCON-001)
	 * @spec openspec/specs/school-contributions/spec.md#scenario-a-guardian-who-has-never-been-billed
	 */
	public function testRaisesOneInvoiceAndOneRequestPerRecipient(): void {
		$result = $this->service($this->customers())->raise(
			$this->call(
				[
					$this->recipient('cm-1', 'child-a'),
					$this->recipient('cm-2', 'child-b'),
					$this->recipient('cm-3', 'child-c'),
				]
			)
		);

		self::assertSame(3, $result['raised']);
		self::assertSame(0, $result['skipped']);
		self::assertSame(0, $result['failed']);
		self::assertMatchesRegularExpression('/^ctb-20260927-[0-9a-f]{8}$/', $result['batchId']);

		$invoices = $this->savedIn('ARInvoice');
		$requests = $this->savedIn('PaymentRequest');
		self::assertCount(3, $invoices);
		self::assertCount(3, $requests);

		foreach ($result['results'] as $i => $row) {
			self::assertSame('raised', $row['status']);
			self::assertSame($i, $row['index']);
			self::assertSame($invoices[$i]['id'], $row['invoiceId']);
			self::assertSame($requests[$i]['id'], $row['paymentRequestId']);
			self::assertSame('issued', $invoices[$i]['lifecycleState']);
			self::assertSame('fee-1', $invoices[$i]['contribution']['chargeable']['id']);
			self::assertSame($result['batchId'], $invoices[$i]['contribution']['raiseBatchId']);
			self::assertSame('object', $requests[$i]['subjectKind']);
			self::assertSame('contribution', $requests[$i]['requestType']);
			self::assertSame($invoices[$i]['id'], $requests[$i]['invoiceReference']);
			self::assertSame($row['customerMasterId'], $invoices[$i]['customerId']);
		}

		self::assertSame('child-b', $requests[1]['beneficiary']['id']);
		self::assertStringEndsWith('-0003', $invoices[2]['invoiceNumber']);
	}//end testRaisesOneInvoiceAndOneRequestPerRecipient()

	/**
	 * With a vatRate the request asks the amount including VAT and the invoice
	 * carries the VAT apart.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-contribution-vat-rate/specs/school-contributions/spec.md (REQ-SCON-015)
	 */
	public function testARatedChargeAsksTheAmountIncludingVat(): void {
		$result = $this->service(data: $this->customers())->raise(
			payload: $this->call(
				recipients: [$this->recipient(customer: 'cm-1', child: 'child-a')],
				overrides: ['amount' => 450, 'vatRate' => 21, 'voluntary' => false, 'kind' => 'other', 'description' => 'Cursus VCA Basis']
			)
		);

		self::assertSame(expected: 1, actual: $result['raised']);
		$invoice = $this->savedIn(schema: 'ARInvoice')[0];
		$request = $this->savedIn(schema: 'PaymentRequest')[0];
		self::assertSame(expected: 450.0, actual: $invoice['netAmount']);
		self::assertSame(expected: 94.5, actual: $invoice['vatAmount']);
		self::assertSame(expected: 544.5, actual: $invoice['grossAmount']);
		self::assertSame(expected: 544.5, actual: $request['amount']);
	}//end testARatedChargeAsksTheAmountIncludingVat()

	/**
	 * A recipient carrying its own amount (a reduction) gets an invoice and a
	 * request for that amount; the other guardian pays the charge.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/school-contributions/spec.md
	 * @spec openspec/specs/school-contributions/spec.md#scenario-a-reduction-for-one-guardian
	 */
	public function testAReducedRecipientIsInvoicedAndAskedTheReducedAmount(): void {
		$reduced = $this->recipient(customer: 'cm-1', child: 'child-a') + ['amount' => 30];
		$result  = $this->service(data: $this->customers())->raise(
			payload: $this->call(recipients: [$reduced, $this->recipient(customer: 'cm-2', child: 'child-b')])
		);

		self::assertSame(expected: 2, actual: $result['raised']);
		$invoices = $this->savedIn(schema: 'ARInvoice');
		$requests = $this->savedIn(schema: 'PaymentRequest');
		self::assertSame(expected: 30.0, actual: $invoices[0]['grossAmount']);
		self::assertSame(expected: 30.0, actual: $requests[0]['amount']);
		self::assertSame(expected: 60.0, actual: $invoices[1]['grossAmount']);
		self::assertSame(expected: 60.0, actual: $requests[1]['amount']);
	}//end testAReducedRecipientIsInvoicedAndAskedTheReducedAmount()

	/**
	 * A child already billed on this fee item is skipped, naming the standing
	 * request; a duplicate inside the call is skipped too; a voided request
	 * does not count (REQ-SCON-003).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/extracurricular-fee-to-shillinq/specs/school-contributions/spec.md (REQ-SCON-003)
	 */
	public function testSkipsARecipientWhoseChildIsAlreadyBilled(): void {
		$standing = static fn (string $id, string $child, string $state): array => [
			'id' => $id,
			'subjectKind' => 'object',
			'subject' => ['app' => 'learniq', 'type' => 'fee-item', 'register' => 'learniq', 'schema' => 'FeeItem', 'id' => 'fee-1'],
			'requestType' => 'contribution',
			'beneficiary' => ['type' => 'learner', 'register' => 'learniq', 'schema' => 'LearnerProfile', 'id' => $child],
			'amount' => 60.0,
			'state' => $state,
		];
		$seed = $this->customers() + [
			'PaymentRequest' => [
				$standing('pr-old-a', 'child-a', 'captured'),
				$standing('pr-old-c', 'child-c', 'voided'),
			],
		];

		$result = $this->service($seed)->raise(
			$this->call(
				[
					$this->recipient('cm-1', 'child-a'),
					$this->recipient('cm-2', 'child-b'),
					$this->recipient('cm-2', 'child-b'),
					$this->recipient('cm-3', 'child-c'),
				]
			)
		);

		self::assertSame(['skipped', 'raised', 'skipped', 'raised'], array_column($result['results'], 'status'));
		self::assertSame('already-raised', $result['results'][0]['reason']);
		self::assertSame('pr-old-a', $result['results'][0]['paymentRequestId']);
		self::assertSame($result['results'][1]['paymentRequestId'], $result['results'][2]['paymentRequestId']);
		self::assertCount(2, $this->savedIn('ARInvoice'));
	}//end testSkipsARecipientWhoseChildIsAlreadyBilled()

	/**
	 * The same call twice writes nothing the second time (REQ-SCON-003).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/extracurricular-fee-to-shillinq/specs/school-contributions/spec.md (REQ-SCON-003)
	 * @spec openspec/specs/school-contributions/spec.md#scenario-a-retried-chunk-bills-nobody-twice
	 */
	public function testARepeatedCallBillsNobodyTwice(): void {
		$service = $this->service($this->customers());
		$call = $this->call([$this->recipient('cm-1', 'child-a'), $this->recipient('cm-2', 'child-b')]);

		$first = $service->raise($call);
		$savesAfterFirst = count($this->store->saved);
		$second = $service->raise($call);

		self::assertSame(2, $first['raised']);
		self::assertSame(0, $second['raised']);
		self::assertSame(2, $second['skipped']);
		self::assertSame($savesAfterFirst, count($this->store->saved));
		self::assertSame($first['results'][0]['paymentRequestId'], $second['results'][0]['paymentRequestId']);
	}//end testARepeatedCallBillsNobodyTwice()

	/**
	 * A school billing per household passes no child: the customer becomes the
	 * beneficiary, and one household is billed once.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/extracurricular-fee-to-shillinq/specs/school-contributions/spec.md (REQ-SCON-003)
	 */
	public function testAHouseholdIsBilledOnceWithoutAChild(): void {
		$result = $this->service($this->customers())->raise(
			$this->call(
				[
					['debtor' => ['customerMasterId' => 'cm-1']],
					['debtor' => ['customerMasterId' => 'cm-1']],
					['debtor' => ['customerMasterId' => 'cm-2']],
				]
			)
		);

		self::assertSame(['raised', 'skipped', 'raised'], array_column($result['results'], 'status'));
		self::assertSame(
			['type' => 'customer', 'register' => 'shillinq', 'schema' => 'CustomerMaster', 'id' => 'cm-1'],
			$this->savedIn('PaymentRequest')[0]['beneficiary']
		);
	}//end testAHouseholdIsBilledOnceWithoutAChild()

	/**
	 * A recipient naming a customer that does not exist fails by name, and the
	 * others are still billed (REQ-SCON-001).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/extracurricular-fee-to-shillinq/specs/school-contributions/spec.md (REQ-SCON-001)
	 * @spec openspec/specs/school-contributions/spec.md#scenario-one-failing-recipient-does-not-stop-the-batch
	 */
	public function testOneFailingRecipientDoesNotStopTheOthers(): void {
		$result = $this->service($this->customers())->raise(
			$this->call(
				[
					$this->recipient('cm-1', 'child-a'),
					$this->recipient('cm-404', 'child-b'),
					$this->recipient('cm-3', 'child-c'),
				]
			)
		);

		self::assertSame(['raised', 'failed', 'raised'], array_column($result['results'], 'status'));
		self::assertStringContainsString('cm-404', $result['results'][1]['reason']);
		self::assertArrayNotHasKey('invoiceId', $result['results'][1]);
		self::assertSame(1, $result['failed']);
		self::assertCount(2, $this->savedIn('ARInvoice'));
	}//end testOneFailingRecipientDoesNotStopTheOthers()

	/**
	 * A malformed call writes nothing (REQ-SCON-001).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/extracurricular-fee-to-shillinq/specs/school-contributions/spec.md (REQ-SCON-001)
	 * @spec openspec/specs/school-contributions/spec.md#scenario-a-malformed-call-is-refused-whole
	 */
	public function testRefusesAMalformedCall(): void {
		$service = $this->service($this->customers());

		try {
			$service->raise($this->call([$this->recipient('cm-1', 'child-a')], ['amount' => 0]));
			self::fail('an amount of zero was raised');
		} catch (InvalidArgumentException $e) {
			self::assertStringContainsString('amount', $e->getMessage());
		}

		self::assertSame([], $this->store->saved);
	}//end testRefusesAMalformedCall()

	/**
	 * A caller without payment.request is refused before anything is read or
	 * written (REQ-SCON-002).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/extracurricular-fee-to-shillinq/specs/school-contributions/spec.md (REQ-SCON-002)
	 * @spec openspec/specs/school-contributions/spec.md#scenario-a-teacher-without-the-action-is-refused
	 */
	public function testRefusesACallerWithoutTheAction(): void {
		$service = $this->service($this->customers(), false);

		try {
			$service->raise($this->call([$this->recipient('cm-1', 'child-a')]));
			self::fail('a caller without payment.request raised a contribution');
		} catch (RuntimeException $e) {
			self::assertStringStartsWith('403', $e->getMessage());
		}

		self::assertSame([], $this->store->saved);
	}//end testRefusesACallerWithoutTheAction()
	/**
	 * A store that fails or answers without an id for one schema.
	 *
	 * @param array<string, mixed> $data   The fixture.
	 * @param string               $schema The schema whose save misbehaves.
	 * @param bool                 $throw  True to throw, false to answer without an id.
	 *
	 * @return InMemoryObjectServiceStub The store.
	 */
	private function faultyStore(array $data, string $schema, bool $throw): InMemoryObjectServiceStub {
		return new class($data, $schema, $throw) extends InMemoryObjectServiceStub {
			/**
			 * @param array<string, mixed> $data   The fixture.
			 * @param string               $faulty The schema whose save misbehaves.
			 * @param bool                 $throw  True to throw, false to answer without an id.
			 */
			public function __construct(array $data, private string $faulty, private bool $throw) {
				parent::__construct(data: $data);
			}

			/**
			 * Save, misbehaving for the faulty schema.
			 *
			 * @param array<string, mixed>                                                               $object        The object.
			 * @param \OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions|\OCA\OpenRegister\Contract\ObjectSaveOptions $options The options.
			 * @param bool                                                                               $_rbac         RBAC.
			 * @param bool                                                                               $_multitenancy Multitenancy.
			 *
			 * @return \OCA\OpenRegister\Contract\ObjectEntityInterface
			 */
			public function saveObject(
				array $object,
				\OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions|\OCA\OpenRegister\Contract\ObjectSaveOptions $options = new \OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions(),
				bool $_rbac = true,
				bool $_multitenancy = true
			): \OCA\OpenRegister\Contract\ObjectEntityInterface {
				if ($options->target->schema === $this->faulty) {
					if ($this->throw === true) {
						throw new RuntimeException('disk full');
					}

					return new \OCA\Shillinq\Tests\Unit\Service\Support\ObjectEntityStub(payload: ['invoiceNumber' => 'x']);
				}

				return parent::saveObject($object, $options, $_rbac, $_multitenancy);
			}
		};
	}//end faultyStore()

	/**
	 * A request that cannot be written fails the recipient, logs, and names
	 * the invoice already written so the operator can see it stands alone.
	 *
	 * @return void
	 */
	public function testAFailedRequestWriteReportsTheWrittenInvoice(): void {
		$store = $this->faultyStore($this->customers(), 'PaymentRequest', true);

		$result = $this->service(store: $store)->raise($this->call([$this->recipient('cm-1', 'child-a')]));

		self::assertSame(1, $result['failed']);
		self::assertSame('failed', $result['results'][0]['status']);
		self::assertSame('The contribution could not be written: disk full', $result['results'][0]['reason']);
		$invoices = $this->savedIn('ARInvoice');
		self::assertCount(1, $invoices);
		self::assertSame($invoices[0]['id'], $result['results'][0]['invoiceId']);
	}//end testAFailedRequestWriteReportsTheWrittenInvoice()

	/**
	 * An invoice saved without an id fails the recipient and writes no request.
	 *
	 * @return void
	 */
	public function testAnInvoiceSavedWithoutAnIdFailsTheRecipient(): void {
		$store = $this->faultyStore($this->customers(), 'ARInvoice', false);

		$result = $this->service(store: $store)->raise($this->call([$this->recipient('cm-1', 'child-a')]));

		self::assertSame('failed', $result['results'][0]['status']);
		self::assertSame(
			'The contribution could not be written: The ARInvoice was saved but OpenRegister answered without an id.',
			$result['results'][0]['reason']
		);
		self::assertArrayNotHasKey('invoiceId', $result['results'][0]);
		self::assertSame([], $this->savedIn('PaymentRequest'));
	}//end testAnInvoiceSavedWithoutAnIdFailsTheRecipient()

	/**
	 * A dormant provider gives no link fields, so the request is saved once
	 * and carries no checkout link.
	 *
	 * @return void
	 */
	public function testADormantProviderStoresNoLink(): void {
		$provider = $this->createMock(PaymentProviderInterface::class);
		$provider->expects($this->once())->method('createSession')
			->willReturn(new PaymentSessionResult(dormant: true, checkoutUrl: '', paymentIntentId: ''));
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRouteAbsolute')->willReturn('https://instance.example/webhook');
		$urls->method('getAbsoluteURL')->willReturn('https://instance.example/');
		$creator = new PaymentLinkCreator(provider: $provider, urlGenerator: $urls, appConfig: $this->createMock(IAppConfig::class), logger: $this->createMock(LoggerInterface::class));

		$result = $this->service($this->customers(), linkCreator: $creator)->raise($this->call([$this->recipient('cm-1', 'child-a')]));

		self::assertSame(1, $result['raised']);
		$requests = $this->savedIn('PaymentRequest');
		self::assertCount(1, $requests);
		self::assertArrayNotHasKey('paymentLink', $requests[0]);
	}//end testADormantProviderStoresNoLink()

	/**
	 * An empty register setting falls back to the shillinq register.
	 *
	 * @return void
	 */
	public function testAnEmptyRegisterSettingWritesToShillinq(): void {
		$store = new class($this->customers()) extends InMemoryObjectServiceStub {
			/**
			 * The register of every save.
			 *
			 * @var array<int, string|null>
			 */
			public array $registers = [];

			/**
			 * @param array<string, mixed> $data The fixture.
			 */
			public function __construct(array $data) {
				parent::__construct(data: $data);
			}

			/**
			 * Record the register, then save.
			 *
			 * @param array<string, mixed>                                                               $object        The object.
			 * @param \OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions|\OCA\OpenRegister\Contract\ObjectSaveOptions $options The options.
			 * @param bool                                                                               $_rbac         RBAC.
			 * @param bool                                                                               $_multitenancy Multitenancy.
			 *
			 * @return \OCA\OpenRegister\Contract\ObjectEntityInterface
			 */
			public function saveObject(
				array $object,
				\OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions|\OCA\OpenRegister\Contract\ObjectSaveOptions $options = new \OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions(),
				bool $_rbac = true,
				bool $_multitenancy = true
			): \OCA\OpenRegister\Contract\ObjectEntityInterface {
				$this->registers[] = $options->target->register;
				return parent::saveObject($object, $options, $_rbac, $_multitenancy);
			}
		};

		$result = $this->service(store: $store, register: '')->raise($this->call([$this->recipient('cm-1', 'child-a')]));

		self::assertSame(1, $result['raised']);
		self::assertSame(['shillinq', 'shillinq'], $store->registers);
	}//end testAnEmptyRegisterSettingWritesToShillinq()
}
