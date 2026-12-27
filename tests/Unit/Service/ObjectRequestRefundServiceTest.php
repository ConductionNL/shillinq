<?php

/**
 * Tests for finance approving and paying a refund an app asked for.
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
use OCA\Shillinq\Controller\ObjectRequestRefundController;
use OCA\Shillinq\Event\PaymentRefundRequestedEvent;
use OCA\Shillinq\Listener\PaymentRefundRequestedListener;
use OCA\Shillinq\Service\AdministrationContextService;
use OCA\Shillinq\Service\DebtorCreditService;
use OCA\Shillinq\Service\Lifecycle\ObjectTransitionRunner;
use OCA\Shillinq\Service\ObjectRequestCommandService;
use OCA\Shillinq\Service\ObjectRequestRefundService;
use OCA\Shillinq\Kernel\Exception\RefundStepForbiddenException;
use OCA\Shillinq\Service\PaymentActionAuthorizer;
use OCA\Shillinq\Service\PaymentRevenueAccountResolver;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectSaveOptions as PublishedObjectSaveOptions;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCA\Shillinq\Tests\Unit\Service\Support\ObjectEntityStub;
use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use OCP\AppFramework\Http;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Approve and mark-paid of a refund (REQ-ORC-002), from a request that the
 * real refund command put in refund_requested.
 */
final class ObjectRequestRefundServiceTest extends TestCase {

	/**
	 * A request uuid as OpenRegister answers one.
	 *
	 * @var string
	 */
	private const REQUEST_ID = '0f6c2a9e-4b1d-4e8a-9c3f-7d5e2b1a0c94';

	/**
	 * The store both services read and write.
	 *
	 * @var InMemoryObjectServiceStub
	 */
	private InMemoryObjectServiceStub $store;

	/**
	 * The transitions the bookings ran.
	 *
	 * @var list<array{0: string, 1: string}>
	 */
	private array $runs = [];

	/**
	 * App config with the refund account as given.
	 *
	 * @var IAppConfig
	 */
	private IAppConfig $appConfig;

	/**
	 * The signed-in user the service sees.
	 *
	 * @var string
	 */
	private string $actor = 'approver';

	/**
	 * The administrations the signed-in user is a member of.
	 *
	 * @var list<string>
	 */
	private array $memberOf = ['adm-larp-1'];

	/**
	 * Store Mila's settled request and let larpinq ask for its refund through
	 * the real listener, so the tests start from what the command leaves.
	 *
	 * @param string $refundAccount The paymentRefundAccount setting.
	 *
	 * @return ObjectRequestRefundService The refund service over the same store.
	 */
	private function refundRequested(string $refundAccount = '1860', bool $journalSaveLosesId = false): ObjectRequestRefundService {
		$this->store = $this->newStore(journalSaveLosesId: $journalSaveLosesId, data: [
				'PaymentRequest' => [
					[
						'id' => self::REQUEST_ID,
						'subjectKind' => 'object',
						'subject' => ['type' => 'registration', 'register' => 'larpinq', 'schema' => 'Registration', 'id' => 'reg-42'],
						'requestType' => 'event-fee',
						'amount' => 85.0,
						'currency' => 'EUR',
						'paymentGateway' => 'mollie',
						'state' => 'captured',
						'settledAt' => '2026-10-01T10:00:00Z',
						'settledVia' => 'provider',
						'requestedBy' => 'app:larpinq',
						'revenueAccount' => '8050',
						'paymentReference' => 'WC26-0042',
						'administrationId' => 'adm-larp-1',
						'debtor' => ['name' => 'Mila de Wit', 'email' => 'mila@example.nl'],
					],
				],
			]);
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use ($refundAccount): string {
				return match ($key) {
					'register' => 'shillinq',
					ObjectRequestRefundService::CONFIG_KEY => $refundAccount,
					PaymentRevenueAccountResolver::CONFIG_KEY => '{"event-fee":"8050"}',
					default => $default,
				};
			}
		);
		$transitions = $this->createMock(ObjectTransitionRunner::class);
		$transitions->method('run')->willReturnCallback(
			function (string $objectId, string $action): void {
				$this->runs[] = [$objectId, $action];
			}
		);
		$revenue = new PaymentRevenueAccountResolver(appConfig: $this->appConfig);
		$commands = new ObjectRequestCommandService(
			objectService: $this->store,
			appConfig: $this->appConfig,
			credits: new DebtorCreditService(objectService: $this->store, appConfig: $this->appConfig, transitions: $transitions, revenueAccounts: $revenue),
			logger: $this->createMock(LoggerInterface::class),
		);
		$event = new PaymentRefundRequestedEvent(sourceApp: 'larpinq', paymentRequestId: self::REQUEST_ID, reason: 'Cancelled by the player', correlationId: 'reg-42');
		(new PaymentRefundRequestedListener(commands: $commands))->handle(event: $event);
		self::assertTrue($event->isHandled(), (string)$event->getError());
		$this->store->saved = [];

		$context = $this->createMock(AdministrationContextService::class);
		$context->method('currentUserId')->willReturnCallback(fn (): string => $this->actor);
		$context->method('canAccess')->willReturnCallback(fn (string $id): bool => in_array($id, $this->memberOf, true));

		return new ObjectRequestRefundService(
			objectService: $this->store,
			appConfig: $this->appConfig,
			transitions: $transitions,
			revenueAccounts: $revenue,
			context: $context,
		);
	}//end refundRequested()

	/**
	 * The in-memory store; optionally one whose JournalEntry saves come back
	 * without an id, as a broken OpenRegister answer would.
	 *
	 * @param bool                                         $journalSaveLosesId Drop the id of a saved JournalEntry.
	 * @param array<string,array<int,array<string,mixed>>> $data               Seed rows.
	 *
	 * @return InMemoryObjectServiceStub The store.
	 */
	private function newStore(bool $journalSaveLosesId, array $data): InMemoryObjectServiceStub {
		if ($journalSaveLosesId === false) {
			return new InMemoryObjectServiceStub(data: $data);
		}

		return new class($data) extends InMemoryObjectServiceStub {
			/**
			 * Save, answering a JournalEntry without its id.
			 *
			 * @param array<string,mixed> $object        The payload.
			 * @param ObjectSaveOptions   $options       The options.
			 * @param bool                $_rbac         RBAC.
			 * @param bool                $_multitenancy Multitenancy.
			 *
			 * @return ObjectEntityInterface The saved entity.
			 */
			public function saveObject(
				array $object,
				ObjectSaveOptions|PublishedObjectSaveOptions $options = new ObjectSaveOptions(),
				bool $_rbac = true,
				bool $_multitenancy = true
			): ObjectEntityInterface {
				$saved = parent::saveObject(object: $object, options: $options, _rbac: $_rbac, _multitenancy: $_multitenancy);
				if ($options->target->schema === 'JournalEntry') {
					$payload = $saved->jsonSerialize();
					unset($payload['id']);
					return new ObjectEntityStub(payload: $payload);
				}

				return $saved;
			}//end saveObject()
		};
	}//end newStore()

	/**
	 * Rewrite the stored request, as if it had been saved that way.
	 *
	 * @param callable(array<string,mixed>):array<string,mixed> $change The change.
	 *
	 * @return void
	 */
	private function rewriteRequest(callable $change): void {
		$scoped = $this->store->setRegister('shillinq')->setSchema('PaymentRequest');
		$request = $scoped->findAllRows()[0];
		$scoped->saveObject(object: $change($request));
		$this->store->saved = [];
	}//end rewriteRequest()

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
	 * The lines of a journal entry as [account, side, amount].
	 *
	 * @param array<string, mixed> $journal The journal entry.
	 *
	 * @return array<int, array{0: mixed, 1: mixed, 2: mixed}> The lines.
	 */
	private static function lines(array $journal): array {
		return array_map(static fn (array $l): array => [$l['accountNumber'], $l['side'], $l['amount']], $journal['lines']);
	}//end lines()

	/**
	 * A treasurer approves Mila's refund: the income is reversed to refunds
	 * payable, posted, and the refund reads approved (REQ-ORC-002).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-receivables-object-request-refund-and-credit/specs/object-payment-requests/spec.md (REQ-ORC-002)
	 */
	public function testApproveBooksTheReversal(): void {
		$refunds = $this->refundRequested();

		$request = $refunds->approve(paymentRequestId: self::REQUEST_ID);

		$journal = $this->savedIn(schema: 'JournalEntry');
		self::assertCount(1, $journal);
		self::assertSame([['8050', 'debit', 85.0], ['1860', 'credit', 85.0]], self::lines(journal: $journal[0]));
		self::assertSame('adm-larp-1', $journal[0]['administrationId']);
		self::assertSame([[$journal[0]['id'], 'postDirect']], $this->runs);

		self::assertSame('refund_requested', $request['state']);
		self::assertSame('approved', $request['refunds'][0]['state']);
		$saved = $this->savedIn(schema: 'PaymentRequest');
		self::assertCount(1, $saved);
		self::assertSame('approved', $saved[0]['refunds'][0]['state']);
		self::assertSame('approver', $saved[0]['refunds'][0]['approvedBy']);
		self::assertNotSame('', (string)$saved[0]['refunds'][0]['approvedAt']);
		foreach (['JournalEntry' => $journal[0], 'PaymentRequest' => $saved[0]] as $schema => $object) {
			self::assertSame([], RegisterSchema::errors(slug: $schema, object: $object), $schema . ' payload refused by the merged register');
		}
	}//end testApproveBooksTheReversal()

	/**
	 * The treasurer paid 85.00 by bank and marks it paid with RF-2026-0007:
	 * refunds payable is cleared against the bank and the request reads
	 * refunded, the state larpinq reads from the object event (REQ-ORC-002).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-receivables-object-request-refund-and-credit/specs/object-payment-requests/spec.md (REQ-ORC-002)
	 * @spec openspec/specs/object-payment-refunds-and-credit/spec.md#scenario-a-treasurer-pays-milas-refund
	 */
	public function testMarkPaidMovesToRefunded(): void {
		$refunds = $this->refundRequested();
		$refunds->approve(paymentRequestId: self::REQUEST_ID);
		$this->store->saved = [];
		$this->runs = [];
		$this->actor = 'payer';

		$request = $refunds->markPaid(paymentRequestId: self::REQUEST_ID, bankReference: 'RF-2026-0007', bankAccount: '1100');

		$journal = $this->savedIn(schema: 'JournalEntry');
		self::assertCount(1, $journal);
		self::assertSame([['1860', 'debit', 85.0], ['1100', 'credit', 85.0]], self::lines(journal: $journal[0]));
		self::assertSame([[$journal[0]['id'], 'postDirect']], $this->runs);

		self::assertSame('refunded', $request['state']);
		$saved = $this->savedIn(schema: 'PaymentRequest');
		self::assertCount(1, $saved);
		self::assertSame('refunded', $saved[0]['state']);
		self::assertSame('paid', $saved[0]['refunds'][0]['state']);
		self::assertSame('RF-2026-0007', $saved[0]['refunds'][0]['bankReference']);
		self::assertSame('approver', $saved[0]['refunds'][0]['approvedBy']);
		self::assertSame('payer', $saved[0]['refunds'][0]['paidBy']);
		self::assertNotSame('', (string)$saved[0]['refunds'][0]['paidAt']);
		foreach (['JournalEntry' => $journal[0], 'PaymentRequest' => $saved[0]] as $schema => $object) {
			self::assertSame([], RegisterSchema::errors(slug: $schema, object: $object), $schema . ' payload refused by the merged register');
		}
	}//end testMarkPaidMovesToRefunded()

	/**
	 * A refund is paid only after it was approved, so the reversal is
	 * always booked before the bank payment; nothing is written.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-receivables-object-request-refund-and-credit/specs/object-payment-requests/spec.md (REQ-ORC-002)
	 */
	public function testMarkPaidBeforeApprovalIsRefused(): void {
		$refunds = $this->refundRequested();

		try {
			$refunds->markPaid(paymentRequestId: self::REQUEST_ID, bankReference: 'RF-2026-0007', bankAccount: '1100');
			self::fail('A refund that was not approved was marked paid.');
		} catch (InvalidArgumentException $e) {
			self::assertStringContainsString('approved', $e->getMessage());
		}

		self::assertSame([], $this->store->saved);
		self::assertSame([], $this->runs);
	}//end testMarkPaidBeforeApprovalIsRefused()

	/**
	 * Without a refunds payable account nothing is booked and finance is told
	 * which setting to fill.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-receivables-object-request-refund-and-credit/specs/object-payment-requests/spec.md (REQ-ORC-002)
	 */
	public function testApproveWithoutARefundAccountIsRefused(): void {
		$refunds = $this->refundRequested(refundAccount: '');

		try {
			$refunds->approve(paymentRequestId: self::REQUEST_ID);
			self::fail('A refund was approved without a refunds payable account.');
		} catch (InvalidArgumentException $e) {
			self::assertStringContainsString(ObjectRequestRefundService::CONFIG_KEY, $e->getMessage());
		}

		self::assertSame([], $this->store->saved);
	}//end testApproveWithoutARefundAccountIsRefused()

	/**
	 * A request that is not waiting for a refund cannot be approved twice.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-receivables-object-request-refund-and-credit/specs/object-payment-requests/spec.md (REQ-ORC-002)
	 */
	public function testApprovingTwiceIsRefused(): void {
		$refunds = $this->refundRequested();
		$refunds->approve(paymentRequestId: self::REQUEST_ID);
		$this->store->saved = [];

		$this->expectException(InvalidArgumentException::class);
		$refunds->approve(paymentRequestId: self::REQUEST_ID);
	}//end testApprovingTwiceIsRefused()

	/**
	 * A finance user outside the request's administration can neither
	 * approve nor pay its refund; nothing is booked.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-receivables-object-request-refund-and-credit/specs/object-payment-requests/spec.md (REQ-ORC-002)
	 */
	public function testAUserOutsideTheAdministrationIsRefused(): void {
		$refunds = $this->refundRequested();
		$this->memberOf = ['adm-other'];

		try {
			$refunds->approve(paymentRequestId: self::REQUEST_ID);
			self::fail('A refund was approved from outside its administration.');
		} catch (RefundStepForbiddenException $e) {
			self::assertStringContainsString('administration', $e->getMessage());
		}

		self::assertSame([], $this->store->saved);
		self::assertSame([], $this->runs);

		$this->memberOf = ['adm-larp-1'];
		$refunds->approve(paymentRequestId: self::REQUEST_ID);
		$this->store->saved = [];
		$this->runs = [];
		$this->memberOf = ['adm-other'];
		$this->actor = 'payer';

		$this->expectException(RefundStepForbiddenException::class);
		$refunds->markPaid(paymentRequestId: self::REQUEST_ID, bankReference: 'RF-2026-0007', bankAccount: '1100');
	}//end testAUserOutsideTheAdministrationIsRefused()

	/**
	 * Four eyes: the user who approved a refund cannot also mark it paid,
	 * and nothing is booked when they try.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-receivables-object-request-refund-and-credit/specs/object-payment-requests/spec.md (REQ-ORC-002)
	 */
	public function testTheApproverCannotAlsoPay(): void {
		$refunds = $this->refundRequested();
		$refunds->approve(paymentRequestId: self::REQUEST_ID);
		$this->store->saved = [];
		$this->runs = [];

		try {
			$refunds->markPaid(paymentRequestId: self::REQUEST_ID, bankReference: 'RF-2026-0007', bankAccount: '1100');
			self::fail('The approver also marked the refund paid.');
		} catch (RefundStepForbiddenException $e) {
			self::assertStringContainsString('approved', $e->getMessage());
		}

		self::assertSame([], $this->store->saved);
		self::assertSame([], $this->runs);
	}//end testTheApproverCannotAlsoPay()

	/**
	 * The controller answers a refused step as 403.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-receivables-object-request-refund-and-credit/specs/object-payment-requests/spec.md (REQ-ORC-002)
	 */
	public function testTheControllerAnswersFourEyesAs403(): void {
		$refunds = $this->refundRequested();
		$finance = $this->controller(refunds: $refunds, group: 'finance');
		self::assertSame(Http::STATUS_OK, $finance->approve(id: self::REQUEST_ID)->getStatus());
		$paid = $finance->markPaid(id: self::REQUEST_ID, bankReference: 'RF-2026-0007', bankAccount: '1100');
		self::assertSame(Http::STATUS_FORBIDDEN, $paid->getStatus());
	}//end testTheControllerAnswersFourEyesAs403()

	/**
	 * The page's two actions reach the service through the controller, and
	 * only for a user who carries payment.administer: a clerk without it is
	 * refused before anything is booked (REQ-ORC-002).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-receivables-object-request-refund-and-credit/specs/object-payment-requests/spec.md (REQ-ORC-002)
	 */
	public function testOnlyFinancePaysARefundThroughTheController(): void {
		$refunds = $this->refundRequested();

		$clerk = $this->controller(refunds: $refunds, group: 'desk');
		self::assertSame(Http::STATUS_FORBIDDEN, $clerk->approve(id: self::REQUEST_ID)->getStatus());
		self::assertSame([], $this->store->saved);

		$finance = $this->controller(refunds: $refunds, group: 'finance');
		self::assertSame(Http::STATUS_OK, $finance->approve(id: self::REQUEST_ID)->getStatus());
		$this->actor = 'payer';
		$paid = $finance->markPaid(id: self::REQUEST_ID, bankReference: 'RF-2026-0007', bankAccount: '1100');
		self::assertSame(Http::STATUS_OK, $paid->getStatus());
		self::assertSame('refunded', $paid->getData()['state']);
		self::assertSame(Http::STATUS_BAD_REQUEST, $finance->approve(id: self::REQUEST_ID)->getStatus());
	}//end testOnlyFinancePaysARefundThroughTheController()

	/**
	 * A request that carries no revenue account of its own reverses into the
	 * account mapped for its request type.
	 *
	 * @return void
	 */
	public function testApproveFallsBackToTheRequestTypeRevenueAccount(): void {
		$refunds = $this->refundRequested();
		$this->rewriteRequest(
			change: static function (array $request): array {
				unset($request['revenueAccount']);
				return $request;
			}
		);

		$refunds->approve(paymentRequestId: self::REQUEST_ID);

		$journal = $this->savedIn(schema: 'JournalEntry');
		self::assertCount(1, $journal);
		self::assertSame([['8050', 'debit', 85.0], ['1860', 'credit', 85.0]], self::lines(journal: $journal[0]));
	}//end testApproveFallsBackToTheRequestTypeRevenueAccount()

	/**
	 * Without a revenue account on the request nor one mapped for its type,
	 * nothing is booked and the type is named.
	 *
	 * @return void
	 */
	public function testApproveWithoutAnyRevenueAccountIsRefused(): void {
		$refunds = $this->refundRequested();
		$this->rewriteRequest(
			change: static function (array $request): array {
				$request['revenueAccount'] = '  ';
				$request['requestType'] = 'membership';
				return $request;
			}
		);

		try {
			$refunds->approve(paymentRequestId: self::REQUEST_ID);
			self::fail('A refund was approved without a revenue account.');
		} catch (InvalidArgumentException $e) {
			self::assertSame(
				'No revenue account is mapped for request type "membership", so the income cannot be reversed.',
				$e->getMessage()
			);
		}

		self::assertSame([], $this->store->saved);
		self::assertSame([], $this->runs);
	}//end testApproveWithoutAnyRevenueAccountIsRefused()

	/**
	 * Marking paid needs both the bank reference and the bank account.
	 *
	 * @return void
	 */
	public function testMarkPaidWithoutABankReferenceIsRefused(): void {
		$refunds = $this->refundRequested();

		try {
			$refunds->markPaid(paymentRequestId: self::REQUEST_ID, bankReference: '  ', bankAccount: '1100');
			self::fail('A refund was marked paid without a bank reference.');
		} catch (InvalidArgumentException $e) {
			self::assertSame('A paid refund needs the bank reference and the bank account it was paid from.', $e->getMessage());
		}

		self::assertSame([], $this->store->saved);
	}//end testMarkPaidWithoutABankReferenceIsRefused()

	/**
	 * A refund of zero carries nothing to book.
	 *
	 * @return void
	 */
	public function testARefundWithoutAnAmountIsRefused(): void {
		$refunds = $this->refundRequested();
		$this->rewriteRequest(
			change: static function (array $request): array {
				$last = (count($request['refunds']) - 1);
				$request['refunds'][$last]['amount'] = 0;
				return $request;
			}
		);

		try {
			$refunds->approve(paymentRequestId: self::REQUEST_ID);
			self::fail('A refund of zero was approved.');
		} catch (InvalidArgumentException $e) {
			self::assertSame('The refund carries no amount above zero, so there is nothing to book.', $e->getMessage());
		}

		self::assertSame([], $this->store->saved);
	}//end testARefundWithoutAnAmountIsRefused()

	/**
	 * A request without a payment reference is named by its id in the
	 * posting text.
	 *
	 * @return void
	 */
	public function testThePostingTextFallsBackToTheRequestId(): void {
		$refunds = $this->refundRequested();
		$this->rewriteRequest(
			change: static function (array $request): array {
				$request['paymentReference'] = ' ';
				return $request;
			}
		);

		$refunds->approve(paymentRequestId: self::REQUEST_ID);

		$journal = $this->savedIn(schema: 'JournalEntry');
		self::assertSame('Refund approved for payment request ' . self::REQUEST_ID, $journal[0]['description']);
	}//end testThePostingTextFallsBackToTheRequestId()

	/**
	 * A lookup that fails inside OpenRegister reads as an unknown request,
	 * and an empty register setting falls back to shillinq's own register.
	 *
	 * @return void
	 */
	public function testAFailingLookupReadsAsAnUnknownRequest(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => match ($key) {
				'register' => '',
				default => $default,
			}
		);
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects(self::once())->method('setRegister')->with('shillinq')->willThrowException(new \RuntimeException('database gone'));
		$refunds = new ObjectRequestRefundService(
			objectService: $objects,
			appConfig: $appConfig,
			transitions: $this->createMock(ObjectTransitionRunner::class),
			revenueAccounts: new PaymentRevenueAccountResolver(appConfig: $appConfig),
			context: $this->createMock(AdministrationContextService::class),
		);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('No payment request with that id exists.');
		$refunds->approve(paymentRequestId: self::REQUEST_ID);
	}//end testAFailingLookupReadsAsAnUnknownRequest()

	/**
	 * A save OpenRegister answers without an id is an error, not a silent
	 * posting of nothing.
	 *
	 * @return void
	 */
	public function testASaveAnsweredWithoutAnIdIsAnError(): void {
		$refunds = $this->refundRequested(journalSaveLosesId: true);

		try {
			$refunds->approve(paymentRequestId: self::REQUEST_ID);
			self::fail('A journal entry without an id was posted.');
		} catch (\RuntimeException $e) {
			self::assertSame('The JournalEntry was saved but OpenRegister answered without an id.', $e->getMessage());
		}

		self::assertSame([], $this->runs);
	}//end testASaveAnsweredWithoutAnIdIsAnError()

	/**
	 * The refund controller for a user in one group, with payment.administer
	 * granted to the finance group.
	 *
	 * @param ObjectRequestRefundService $refunds The service.
	 * @param string                     $group   The user's group.
	 *
	 * @return ObjectRequestRefundController The controller.
	 */
	private function controller(ObjectRequestRefundService $refunds, string $group): ObjectRequestRefundController {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => match ($key) {
				PaymentActionAuthorizer::CONFIG_ACTION_GROUPS => '{"payment.administer":["finance"]}',
				default => $default,
			}
		);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('treasurer');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn(false);
		$groups->method('isInGroup')->willReturnCallback(static fn (string $uid, string $name): bool => $name === $group);

		return new ObjectRequestRefundController(
			appName: 'shillinq',
			request: $this->createMock(IRequest::class),
			authorizer: new PaymentActionAuthorizer(appConfig: $appConfig, userSession: $session, groupManager: $groups),
			refunds: $refunds,
			logger: $this->createMock(LoggerInterface::class),
		);
	}//end controller()
}//end class
