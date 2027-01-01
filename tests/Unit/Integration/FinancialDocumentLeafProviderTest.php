<?php

/**
 * Unit tests for FinancialDocumentLeafProvider.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Integration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-002)
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Integration;

use OCA\OpenRegister\Event\RegisterLeafProvidersEvent;
use OCA\Shillinq\Integration\ContractLeafProvider;
use OCA\Shillinq\Integration\FinancialDocumentLeafProvider;
use OCA\Shillinq\Integration\PaymentRequestLeafProvider;
use OCA\Shillinq\Listener\PaymentRequestLeafRegistrationListener;
use OCA\Shillinq\Kernel\Exception\FinancialDocumentActionRefusedException;
use OCA\Shillinq\Service\FinancialDocumentActions;
use OCA\Shillinq\Service\FinancialDocumentAuthoring;
use OCA\Shillinq\Service\FinancialDocumentFinder;
use OCA\Shillinq\Service\FinancialDocumentRows;
use OCA\Shillinq\Service\PaymentActionAuthorizer;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RuntimeException;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;

/**
 * An in-memory store per schema that answers a system read in full and a
 * caller read with only what the caller may see, as OpenRegister does.
 */
final class FinancialDocumentStore {
	/**
	 * The schema the next read is for.
	 *
	 * @var string
	 */
	public string $schema = '';

	/**
	 * Every findAll call, with the schema and whether RBAC applied.
	 *
	 * @var array<int, array{schema: string, config: array<string, mixed>, rbac: bool}>
	 */
	public array $reads = [];

	/**
	 * @param array<string, array<int, array<string, mixed>>> $rows Rows per schema.
	 * @param array<int, string> $hidden Ids the caller may not read.
	 */
	public function __construct(public array $rows, public array $hidden = []) {
	}

	public function setRegister(string|int $register): static {
		return $this;
	}

	public function setSchema(string|int $schema): static {
		$this->schema = (string)$schema;
		return $this;
	}

	/**
	 * @param array<string, mixed> $config The query.
	 * @param bool $_rbac Whether the caller's rights apply.
	 * @param bool $_multitenancy Whether the caller's organisation applies.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function findAll(array $config = [], bool $_rbac = true, bool $_multitenancy = true): array {
		$this->reads[] = ['schema' => $this->schema, 'config' => $config, 'rbac' => $_rbac];
		$rows = ($this->rows[$this->schema] ?? []);
		if ($_rbac === true) {
			$rows = array_values(array_filter($rows, fn (array $row): bool => in_array($row['id'], $this->hidden, true) === false));
		}

		return array_slice($rows, (int)($config['offset'] ?? 0), (int)($config['limit'] ?? count($rows)));
	}
}//end class

/**
 * One leaf lists every financial document on an object.
 */
final class FinancialDocumentLeafProviderTest extends TestCase {
	private const CASE_ID = '7d9a2c4e-1b3f-4a5d-8e6f-0a1b2c3d4e5f';

	private const OTHER_ID = '11111111-2222-4333-8444-555555555555';

	/**
	 * A link to a case.
	 *
	 * @param string $id The case id.
	 *
	 * @return array<int, array<string, string>>
	 */
	private static function on(string $id = self::CASE_ID): array {
		return [['app' => 'dossiq', 'type' => 'case', 'register' => 'dossiq', 'schema' => 'case', 'id' => $id]];
	}//end on()

	/**
	 * One document of each kind on the case, and one invoice on another case.
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	private static function rows(): array {
		return [
			'Quote' => [['id' => 'q-1', 'quoteNumber' => 'OFF-2026-001', 'status' => 'sent', 'validUntil' => '2026-11-30', 'currency' => 'EUR', 'linkedObjects' => self::on()]],
			'ARInvoice' => [
				['id' => 'i-1', 'invoiceNumber' => 'F-2026-0042', 'invoiceType' => 'standard', 'lifecycleState' => 'issued', 'grossAmount' => 120.0, 'amountDue' => 120.0, 'currency' => 'EUR', 'invoiceDate' => '2026-10-01', 'dueDate' => '2026-10-31', 'linkedObjects' => self::on()],
				['id' => 'i-2', 'invoiceNumber' => 'C-2026-0003', 'invoiceType' => 'credit-note', 'lifecycleState' => 'issued', 'grossAmount' => -20.0, 'currency' => 'EUR', 'invoiceDate' => '2026-10-05', 'linkedObjects' => self::on()],
				['id' => 'i-9', 'invoiceNumber' => 'F-2026-0099', 'invoiceType' => 'standard', 'lifecycleState' => 'issued', 'grossAmount' => 50.0, 'currency' => 'EUR', 'linkedObjects' => self::on(self::OTHER_ID)],
			],
			'PaymentRequest' => [['id' => 'p-1', 'subjectKind' => 'object', 'state' => 'captured', 'amount' => 85.0, 'currency' => 'EUR', 'description' => 'Leges', 'dueAt' => '2026-10-15', 'linkedObjects' => self::on()]],
			'InboundPayable' => [['id' => 'o-1', 'reference' => 'DWS-2026-0042', 'state' => 'approved', 'amount' => 357.0, 'currency' => 'EUR', 'dueOn' => '2026-11-01', 'requestedAt' => '2026-10-02T09:00:00Z', 'linkedObjects' => self::on()]],
		];
	}//end rows()

	/**
	 * The provider over a store.
	 *
	 * @param FinancialDocumentStore $store The store.
	 *
	 * @return FinancialDocumentLeafProvider
	 */
	private function provider(FinancialDocumentStore $store, array $actions = [], ?FinancialDocumentActions $acts = null, ?FinancialDocumentAuthoring $authoring = null): FinancialDocumentLeafProvider {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use ($actions): string {
				if ($key === PaymentActionAuthorizer::CONFIG_ACTION_GROUPS) {
					return (string)json_encode(array_fill_keys($actions, ['finance']));
				}

				return 'shillinq';
			}
		);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('handler');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isInGroup')->willReturn(true);

		return new FinancialDocumentLeafProvider(
			finder: new FinancialDocumentFinder(objectService: new DuckObjectServiceAdapter(inner: $store), appConfig: $appConfig),
			rows: new FinancialDocumentRows(),
			authorizer: new PaymentActionAuthorizer(appConfig: $appConfig, userSession: $session, groupManager: $groups),
			actions: ($acts ?? $this->createMock(FinancialDocumentActions::class)),
			authoring: ($authoring ?? $this->createMock(FinancialDocumentAuthoring::class)),
		);
	}//end provider()

	/**
	 * The list for the case, keyed by document id.
	 *
	 * @param FinancialDocumentStore $store The store.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function listed(FinancialDocumentStore $store): array {
		$items = $this->provider($store)->list(new ObjectRef(register: 'dossiq', schema: 'case', id: self::CASE_ID))['items'];

		return array_column($items, null, 'id');
	}//end listed()

	public function testTheLeafNamesItself(): void {
		$provider = $this->provider(new FinancialDocumentStore([]));

		self::assertSame('shillinq-financial-documents', $provider->getId());
		self::assertSame(FinancialDocumentLeafProvider::LEAF_ID, $provider->getId());
		self::assertSame('Finance', $provider->getGroup());
		self::assertSame('shillinq', $provider->getRequiredApp());
		self::assertSame('app-local', $provider->getStorageStrategy());
	}//end testTheLeafNamesItself()

	public function testEveryKindOnTheObjectIsListedAndNothingElse(): void {
		$listed = $this->listed(new FinancialDocumentStore(self::rows()));

		self::assertSame(['quote', 'invoice', 'credit-note', 'payment-request', 'payout'], array_values(array_map(static fn (array $row): string => $row['kind'], [$listed['q-1'], $listed['i-1'], $listed['i-2'], $listed['p-1'], $listed['o-1']])));
		self::assertArrayNotHasKey('i-9', $listed, 'an invoice on another case is not listed');
	}//end testEveryKindOnTheObjectIsListedAndNothingElse()

	/**
	 * A case with one issued invoice and one payout lists exactly those two rows with their amounts.
	 *
	 * @spec openspec/specs/financial-documents-on-any-object/spec.md (REQ-FDO-002)
	 *
	 * @return void
	 */
	public function testACaseWithAnInvoiceAndAPayoutListsBothWithTheirAmounts(): void {
		$all  = self::rows();
		$rows = [
			'ARInvoice' => [$all['ARInvoice'][0]],
			'InboundPayable' => $all['InboundPayable'],
		];

		$items = $this->provider(new FinancialDocumentStore($rows))->list(new ObjectRef(register: 'dossiq', schema: 'case', id: self::CASE_ID))['items'];

		self::assertCount(2, $items);
		$byKind = array_column($items, null, 'kind');
		self::assertSame(120.0, $byKind['invoice']['amount']);
		self::assertSame(357.0, $byKind['payout']['amount']);
	}//end testACaseWithAnInvoiceAndAPayoutListsBothWithTheirAmounts()

	public function testARowCarriesTheFieldsThePanelReads(): void {
		$listed = $this->listed(new FinancialDocumentStore(self::rows()));

		self::assertSame(
			['id' => 'i-1', 'kind' => 'invoice', 'number' => 'F-2026-0042', 'status' => 'issued', 'amount' => 120.0, 'currency' => 'EUR', 'issuedOn' => '2026-10-01', 'dueOn' => '2026-10-31', 'openAmount' => 120.0, 'paymentState' => 'outstanding', 'path' => '/apps/shillinq/bookkeeping/accounts-receivable/i-1', 'restricted' => false],
			$listed['i-1']
		);
		self::assertSame('paid', $listed['p-1']['paymentState']);
		self::assertSame('outstanding', $listed['o-1']['paymentState']);
		self::assertSame('DWS-2026-0042', $listed['o-1']['number']);
		self::assertNull($listed['q-1']['amount'], 'a quote has no amount of its own; its lines do');
		self::assertSame('none', $listed['q-1']['paymentState']);
		self::assertSame('none', $listed['i-2']['paymentState']);
		self::assertSame('', $listed['p-1']['path'], 'a payment request has no page of its own');
	}//end testARowCarriesTheFieldsThePanelReads()

	public function testTheReadIsNarrowedByTheObjectsUuid(): void {
		$store = new FinancialDocumentStore(self::rows());
		$this->listed($store);

		foreach ($store->reads as $read) {
			self::assertSame(self::CASE_ID, ($read['config']['filters']['_relations_contains'] ?? null), $read['schema']);
		}
	}//end testTheReadIsNarrowedByTheObjectsUuid()

	public function testADocumentTheCallerMayNotReadIsCountedWithoutItsAmountOrNumber(): void {
		$listed = $this->listed(new FinancialDocumentStore(self::rows(), hidden: ['i-1']));

		self::assertCount(5, $listed, 'the count includes what the caller may not read');
		self::assertSame(
			['id' => 'i-1', 'kind' => 'invoice', 'number' => '', 'status' => 'issued', 'amount' => null, 'currency' => '', 'issuedOn' => '', 'dueOn' => '', 'openAmount' => null, 'paymentState' => 'outstanding', 'path' => '', 'restricted' => true],
			$listed['i-1']
		);
	}//end testADocumentTheCallerMayNotReadIsCountedWithoutItsAmountOrNumber()

	public function testTheListSaysWhichActsTheCallerHolds(): void {
		$none = $this->provider(new FinancialDocumentStore([]))->list(new ObjectRef(register: 'dossiq', schema: 'case', id: self::CASE_ID))['acts'];
		$some = $this->provider(new FinancialDocumentStore([]), ['invoice.issue', 'payment.administer', 'invoice.credit'])->list(new ObjectRef(register: 'dossiq', schema: 'case', id: self::CASE_ID))['acts'];

		self::assertSame(
			expected: [
				'issueInvoice' => false,
				'requestPayment' => false,
				'administerPayments' => false,
				'createQuote' => false,
				'creditInvoice' => false,
				'raisePayout' => false,
				'raiseLeges' => false,
			],
			actual: $none
		);
		self::assertSame(
			expected: [
				'issueInvoice' => true,
				'requestPayment' => false,
				'administerPayments' => true,
				'createQuote' => false,
				'creditInvoice' => true,
				'raisePayout' => false,
				'raiseLeges' => false,
			],
			actual: $some
		);
	}//end testTheListSaysWhichActsTheCallerHolds()

	/**
	 * Raising leges is the payment.request grant, the same one the leges route's create checks.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-payment-requests/spec.md (REQ-SOPR-008)
	 */
	public function testRaisingLegesIsOfferedOnThePaymentRequestGrant(): void {
		$provider = $this->provider(store: new FinancialDocumentStore(rows: []), actions: ['payment.request']);
		$acts     = $provider->list(ref: new ObjectRef(register: 'dossiq', schema: 'case', id: self::CASE_ID))['acts'];

		self::assertTrue(condition: $acts['raiseLeges']);
		self::assertTrue(condition: $acts['requestPayment']);
	}//end testRaisingLegesIsOfferedOnThePaymentRequestGrant()

	/**
	 * The route passes acts and fee through, and the leaf reports no fee without a fee lookup.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-payment-requests/spec.md (REQ-SOPR-008)
	 */
	public function testTheActsAndTheFeeAreDeclaredForTheRoute(): void {
		$provider = $this->provider(store: new FinancialDocumentStore(rows: []));

		self::assertSame(expected: ['acts', 'fee'], actual: $provider->listExtraKeys());
		self::assertNull(actual: $provider->list(ref: new ObjectRef(register: 'dossiq', schema: 'case', id: self::CASE_ID))['fee']);
	}//end testTheActsAndTheFeeAreDeclaredForTheRoute()

	/**
	 * A payment request row says what it asks for; an invoice row has no such field.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-payment-requests/spec.md (REQ-SOPR-008)
	 */
	public function testAPaymentRequestRowSaysWhatItAsksFor(): void {
		$listed = $this->listed(store: new FinancialDocumentStore(rows: self::rows()));

		self::assertArrayHasKey(key: 'requestType', array: $listed['p-1']);
		self::assertArrayNotHasKey(key: 'requestType', array: $listed['i-1']);
		// And in words, which for leges names the article the fee rests on.
		self::assertSame(expected: 'Leges', actual: $listed['p-1']['description']);
		self::assertArrayNotHasKey(key: 'description', array: $listed['i-1']);
	}//end testAPaymentRequestRowSaysWhatItAsksFor()

	/**
	 * A payment request the caller may not read is counted without what it is for.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-002)
	 */
	public function testARestrictedPaymentRequestKeepsNoDescription(): void {
		$rows = new \OCA\Shillinq\Service\FinancialDocumentRows();
		$row = $rows->restricted(
			row: ['id' => 'p-1', 'kind' => 'payment-request', 'description' => 'Leges (Legesverordening 2026, article 1.1)', 'restricted' => false]
		);

		self::assertSame(expected: '', actual: $row['description']);
		self::assertTrue(condition: $row['restricted']);
		self::assertArrayNotHasKey(key: 'description', array: $rows->restricted(row: ['id' => 'i-1', 'kind' => 'invoice']));
	}//end testARestrictedPaymentRequestKeepsNoDescription()

	public function testGetAnswersAReadableRowAndRefusesTheRest(): void {
		$provider = $this->provider(new FinancialDocumentStore(self::rows(), hidden: ['i-1']));

		self::assertSame('payout', $provider->get(new ObjectRef(register: 'dossiq', schema: 'case', id: self::CASE_ID), 'o-1')['kind']);
		foreach (['i-1', 'i-9', 'nope'] as $id) {
			try {
				$provider->get(new ObjectRef(register: 'dossiq', schema: 'case', id: self::CASE_ID), $id);
				self::fail($id . ' was answered');
			} catch (RuntimeException $e) {
				self::assertStringStartsWith('404', $e->getMessage(), $id);
			}
		}
	}//end testGetAnswersAReadableRowAndRefusesTheRest()

	public function testTheLeafChangesAndDeletesNothingAndRefusesANamelessAct(): void {
		$provider = $this->provider(new FinancialDocumentStore(self::rows()));

		foreach ([
			'400' => static fn () => $provider->create(new ObjectRef(register: 'dossiq', schema: 'case', id: self::CASE_ID), []),
			'400 ' => static fn () => $provider->create(new ObjectRef(register: 'dossiq', schema: 'case', id: self::CASE_ID), ['act' => 'deleteEverything']),
			'' => static fn () => $provider->update(new ObjectRef(register: 'dossiq', schema: 'case', id: self::CASE_ID), 'i-1', []),
			' ' => static fn () => $provider->delete(new ObjectRef(register: 'dossiq', schema: 'case', id: self::CASE_ID), 'i-1'),
		] as $status => $write) {
			try {
				$write();
				self::fail('a write went through');
			} catch (RuntimeException $e) {
				self::assertNotSame('', $e->getMessage());
				if (trim((string)$status) !== '') {
					self::assertStringStartsWith(trim((string)$status).' ', $e->getMessage());
				}
			}
		}
	}//end testTheLeafChangesAndDeletesNothingAndRefusesANamelessAct()

	public function testEachActIsHandedToItsServiceForTheCaller(): void {
		$acts = $this->createMock(FinancialDocumentActions::class);
		$authoring = $this->createMock(FinancialDocumentAuthoring::class);
		$fields = ['amount' => 10, 'debtor' => ['name' => 'X', 'email' => 'x@example.nl']];
		$acts->expects(self::once())->method('issueInvoice')->with(['register' => 'dossiq', 'schema' => 'case', 'objectId' => self::CASE_ID], $fields, '')->willReturn(['id' => 'inv-1']);
		$acts->expects(self::once())->method('requestPayment')->with('i-1', '')->willReturn(['id' => 'pr-1']);
		$authoring->expects(self::once())->method('createQuote')->with(['register' => 'dossiq', 'schema' => 'case', 'objectId' => self::CASE_ID], $fields, '')->willReturn(['id' => 'q-9']);
		$authoring->expects(self::once())->method('creditInvoice')->with('i-1', '')->willReturn(['id' => 'cn-1']);
		$authoring->expects(self::once())->method('raisePayout')->with(['register' => 'dossiq', 'schema' => 'case', 'objectId' => self::CASE_ID], $fields, '')->willReturn(['payableId' => 'po-1', 'state' => 'requested']);
		$provider = $this->provider(new FinancialDocumentStore(self::rows()), acts: $acts, authoring: $authoring);

		self::assertSame(['id' => 'inv-1'], $provider->create(new ObjectRef(register: 'dossiq', schema: 'case', id: self::CASE_ID), ['act' => 'issueInvoice'] + $fields));
		self::assertSame(['id' => 'pr-1'], $provider->create(new ObjectRef(register: 'dossiq', schema: 'case', id: self::CASE_ID), ['act' => 'requestPayment', 'invoiceId' => 'i-1']));
		self::assertSame(['id' => 'q-9'], $provider->create(new ObjectRef(register: 'dossiq', schema: 'case', id: self::CASE_ID), ['act' => 'createQuote'] + $fields));
		self::assertSame(['id' => 'cn-1'], $provider->create(new ObjectRef(register: 'dossiq', schema: 'case', id: self::CASE_ID), ['act' => 'creditInvoice', 'invoiceId' => 'i-1']));
		self::assertSame(['payableId' => 'po-1', 'state' => 'requested'], $provider->create(new ObjectRef(register: 'dossiq', schema: 'case', id: self::CASE_ID), ['act' => 'raisePayout'] + $fields));
	}//end testEachActIsHandedToItsServiceForTheCaller()

	public function testAnInvoiceActOnlyReachesAnInvoiceOnThisObject(): void {
		$acts = $this->createMock(FinancialDocumentActions::class);
		$acts->expects(self::never())->method('requestPayment');
		$authoring = $this->createMock(FinancialDocumentAuthoring::class);
		$authoring->expects(self::never())->method('creditInvoice');
		$provider = $this->provider(new FinancialDocumentStore(self::rows(), ['i-1']), acts: $acts, authoring: $authoring);

		foreach ([
			'an invoice on another case' => 'i-9',
			'a credit note' => 'i-2',
			'a payment request' => 'p-1',
			'an invoice the caller may not read' => 'i-1',
			'no invoice named' => '',
		] as $label => $invoiceId) {
			foreach (['requestPayment', 'creditInvoice'] as $act) {
				try {
					$provider->create(new ObjectRef(register: 'dossiq', schema: 'case', id: self::CASE_ID), ['act' => $act, 'invoiceId' => $invoiceId]);
					self::fail($label.' was reached through '.$act);
				} catch (RuntimeException $e) {
					self::assertStringStartsWith('404 ', $e->getMessage(), $label);
				}
			}
		}
	}//end testAnInvoiceActOnlyReachesAnInvoiceOnThisObject()

	public function testARefusedActAnswersWithItsStatus(): void {
		$acts = $this->createMock(FinancialDocumentActions::class);
		$acts->method('issueInvoice')->willThrowException(new FinancialDocumentActionRefusedException(message: 'This needs the invoice.issue action.', status: 403));
		$provider = $this->provider(new FinancialDocumentStore(self::rows()), acts: $acts);

		try {
			$provider->create(new ObjectRef(register: 'dossiq', schema: 'case', id: self::CASE_ID), ['act' => 'issueInvoice', 'amount' => 10]);
			self::fail('the refusal was swallowed');
		} catch (RuntimeException $e) {
			self::assertSame('403 This needs the invoice.issue action.', $e->getMessage());
			self::assertInstanceOf(FinancialDocumentActionRefusedException::class, $e->getPrevious());
		}
	}//end testARefusedActAnswersWithItsStatus()

	public function testAnAppActsUnderItsOwnIdAndReachesAnInvoiceNoUserCouldRead(): void {
		$acts = $this->createMock(FinancialDocumentActions::class);
		$acts->expects(self::once())->method('requestPayment')->with('i-1', 'dossiq')->willReturn(['id' => 'pr-2']);
		$authoring = $this->createMock(FinancialDocumentAuthoring::class);
		$authoring->expects(self::once())->method('raisePayout')
			->with(['register' => 'dossiq', 'schema' => 'case', 'objectId' => self::CASE_ID], ['amount' => 357, 'administrationId' => 'adm-1'], 'dossiq')
			->willReturn(['payableId' => 'po-2', 'state' => 'requested']);
		$provider = $this->provider(new FinancialDocumentStore(self::rows(), ['i-1']), acts: $acts, authoring: $authoring);

		self::assertSame(['id' => 'pr-2'], $provider->createAsApp('dossiq', 'dossiq', 'case', self::CASE_ID, ['act' => 'requestPayment', 'invoiceId' => 'i-1']));
		self::assertSame(
			['payableId' => 'po-2', 'state' => 'requested'],
			$provider->createAsApp('dossiq', 'dossiq', 'case', self::CASE_ID, ['act' => 'raisePayout', 'amount' => 357, 'administrationId' => 'adm-1'])
		);

		try {
			$provider->createAsApp('dossiq', 'dossiq', 'case', self::CASE_ID, ['act' => 'creditInvoice', 'invoiceId' => 'i-9']);
			self::fail('an app reached an invoice on another case');
		} catch (RuntimeException $e) {
			self::assertStringStartsWith('404 ', $e->getMessage());
		}
	}//end testAnAppActsUnderItsOwnIdAndReachesAnInvoiceNoUserCouldRead()

	public function testAnAppWithoutAnIdIsRefusedBeforeAnyAct(): void {
		$acts = $this->createMock(FinancialDocumentActions::class);
		$acts->expects(self::never())->method('issueInvoice');
		$provider = $this->provider(new FinancialDocumentStore(self::rows()), acts: $acts);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessageMatches('/^403 /');
		$provider->createAsApp('', 'dossiq', 'case', self::CASE_ID, ['act' => 'issueInvoice', 'amount' => 10]);
	}//end testAnAppWithoutAnIdIsRefusedBeforeAnyAct()

	public function testTheLeafIsRegisteredBesideThePaymentRequests(): void {
		$event = new RegisterLeafProvidersEvent();
		$listener = new PaymentRequestLeafRegistrationListener(
			provider: (new ReflectionClass(PaymentRequestLeafProvider::class))->newInstanceWithoutConstructor(),
			contracts: (new ReflectionClass(ContractLeafProvider::class))->newInstanceWithoutConstructor(),
			documents: $this->provider(new FinancialDocumentStore([])),
		);
		$listener->handle($event);

		$registered = array_map(static fn (array $leaf): string => $leaf['descriptor']->getId(), $event->getLeaves());
		self::assertContains(FinancialDocumentLeafProvider::LEAF_ID, $registered);
		self::assertContains('shillinq-financial-documents-panel', $registered, 'the panel half (REQ-FDO-003)');
		self::assertContains(PaymentRequestLeafProvider::LEAF_ID, $registered, 'the payment request leaf stays (REQ-FDO-006)');
	}//end testTheLeafIsRegisteredBesideThePaymentRequests()
}//end class
