<?php

/**
 * Unit tests for FinancialDocumentActions.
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
 * @spec openspec/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003, REQ-FDO-004)
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\AdministrationContextService;
use OCA\Shillinq\Kernel\Exception\FinancialDocumentActionRefusedException;
use OCA\Shillinq\Service\FinancialDocumentActions;
use OCA\Shillinq\Service\FinancialDocumentGuard;
use OCA\Shillinq\Service\ObjectRequestInvoiceService;
use OCA\Shillinq\Service\PaymentActionAppGrant;
use OCA\Shillinq\Service\PaymentActionAuthorizer;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * An in-memory store per schema; a caller read hides the ids in `$hidden`.
 */
final class ActionDocumentStore {
	public string $schema = '';

	/**
	 * Every save, with its schema.
	 *
	 * @var array<int, array{schema: string, object: array<string, mixed>, rbac: bool}>
	 */
	public array $saved = [];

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
	 * @param bool $_multitenancy Unused.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function findAll(array $config = [], bool $_rbac = true, bool $_multitenancy = true): array {
		$rows = [];
		foreach (($this->rows[$this->schema] ?? []) as $row) {
			if ($_rbac === true && in_array($row['id'], $this->hidden, true) === true) {
				continue;
			}

			foreach (($config['filters'] ?? []) as $key => $value) {
				if (($row[$key] ?? null) !== $value) {
					continue 2;
				}
			}

			$rows[] = $row;
		}

		return $rows;
	}

	/**
	 * @param array<string, mixed> $object The object.
	 * @param array|null $extend Unused.
	 * @param mixed $register Unused.
	 * @param mixed $schema The schema.
	 * @param string|null $uuid Unused.
	 * @param bool $_rbac Whether RBAC applies.
	 *
	 * @return array<string, mixed>
	 */
	public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array {
		$extend = $options->extend ?? [];
		$register = $options->target->register;
		$schema = $options->target->schema;
		$uuid = $options->uuid;
		$id = 'new-' . (count($this->saved) + 1);
		$this->saved[] = ['schema' => (string)($schema ?? $this->schema), 'object' => $object, 'rbac' => $_rbac];

		return $object + ['id' => $id];
	}
}//end class

/**
 * The acts of the financial documents panel.
 */
final class FinancialDocumentActionsTest extends TestCase {
	private const CASE_ID = '7d9a2c4e-1b3f-4a5d-8e6f-0a1b2c3d4e5f';

	private const LINKS = [['app' => 'dossiq', 'type' => 'case', 'register' => 'dossiq', 'schema' => 'case', 'id' => self::CASE_ID]];

	private ?ActionDocumentStore $store = null;

	/**
	 * The service for a caller holding the given actions.
	 *
	 * @param array<int, string> $actions The actions the caller's group carries.
	 * @param ActionDocumentStore $store The store.
	 * @param ?ObjectRequestInvoiceService $invoices The invoice issuer.
	 * @param bool $memberOfAdministration Whether the caller may work in adm-1.
	 *
	 * @return FinancialDocumentActions
	 */
	private function actions(array $actions, ActionDocumentStore $store, ?ObjectRequestInvoiceService $invoices = null, bool $memberOfAdministration = true, array $apps = []): FinancialDocumentActions {
		$this->store = $store;
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('handler');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn(false);
		$groups->method('isInGroup')->willReturn(true);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use ($actions, $apps): string {
				if ($key === PaymentActionAuthorizer::CONFIG_ACTION_GROUPS) {
					return (string)json_encode(array_fill_keys($actions, ['finance']));
				}

				if ($key === PaymentActionAppGrant::CONFIG_ACTION_APPS) {
					return (string)json_encode($apps);
				}

				return ($key === 'register') ? 'shillinq' : $default;
			}
		);
		$administrations = $this->createMock(AdministrationContextService::class);
		$administrations->method('canAccess')->willReturn($memberOfAdministration);
		$administrations->method('defaultAdministrationIdForUser')->willReturn('adm-1');

		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isEnabledForAnyone')->willReturnCallback(static fn (string $appId): bool => $appId !== 'disabledapp');

		$objects = new DuckObjectServiceAdapter(inner: $store);
		$authorizer = new PaymentActionAuthorizer(appConfig: $appConfig, userSession: $session, groupManager: $groups);

		return new FinancialDocumentActions(
			objectService: $objects,
			appConfig: $appConfig,
			invoices: ($invoices ?? $this->createMock(ObjectRequestInvoiceService::class)),
			guard: new FinancialDocumentGuard(objectService: $objects, appConfig: $appConfig, authorizer: $authorizer, administrations: $administrations, appGrant: new PaymentActionAppGrant(appConfig: $appConfig, appManager: $appManager)),
		);
	}//end actions()

	/**
	 * An issued invoice of 120 euros on the case.
	 *
	 * @param array<string, mixed> $overrides Fields to change.
	 *
	 * @return array<string, mixed>
	 */
	private static function invoice(array $overrides = []): array {
		return array_merge(
			['id' => 'i-1', 'invoiceNumber' => 'F-1', 'lifecycleState' => 'issued', 'invoiceType' => 'standard', 'grossAmount' => 120.0, 'amountDue' => 120.0, 'currency' => 'EUR', 'administrationId' => 'adm-1', 'linkedObjects' => self::LINKS],
			$overrides
		);
	}//end invoice()

	/**
	 * The status code of the refusal an act throws.
	 *
	 * @param callable $act The act.
	 *
	 * @return int The status.
	 */
	private static function refusal(callable $act): int {
		try {
			$act();
		} catch (FinancialDocumentActionRefusedException $e) {
			return $e->getStatus();
		}

		self::fail('the act was not refused');
	}//end refusal()

	public function testRequestPaymentRaisesAnInvoiceRequestCarryingTheInvoicesObjects(): void {
		$store = new ActionDocumentStore(['ARInvoice' => [self::invoice()], 'PaymentRequest' => []]);

		$created = $this->actions(['payment.request'], $store)->requestPayment(invoiceId: 'i-1');

		self::assertCount(1, $store->saved);
		$request = $store->saved[0]['object'];
		self::assertSame('PaymentRequest', $store->saved[0]['schema']);
		self::assertSame('invoice', $request['subjectKind']);
		self::assertSame('i-1', $request['invoiceReference']);
		self::assertSame(120.0, $request['amount']);
		self::assertSame('pending', $request['state']);
		// The PaymentRequest schema requires a gateway; without one OpenRegister refuses the save.
		self::assertSame('mollie', $request['paymentGateway']);
		self::assertSame('adm-1', $request['administrationId']);
		self::assertSame(self::LINKS, $request['linkedObjects']);
		self::assertSame('handler', $request['requestedBy']);
		self::assertSame('new-1', $created['id']);
	}//end testRequestPaymentRaisesAnInvoiceRequestCarryingTheInvoicesObjects()

	public function testRequestPaymentIsRefusedBeforeAnythingIsWritten(): void {
		$cases = [
			'no action' => [[], ['ARInvoice' => [self::invoice()]], [], 403],
			'unreadable invoice' => [['payment.request'], ['ARInvoice' => [self::invoice()]], ['i-1'], 404],
			'unknown invoice' => [['payment.request'], ['ARInvoice' => []], [], 404],
			'draft invoice' => [['payment.request'], ['ARInvoice' => [self::invoice(['lifecycleState' => 'draft'])]], [], 409],
			'paid invoice' => [['payment.request'], ['ARInvoice' => [self::invoice(['lifecycleState' => 'paid'])]], [], 409],
			'credit note' => [['payment.request'], ['ARInvoice' => [self::invoice(['invoiceType' => 'credit-note'])]], [], 409],
			'open request' => [['payment.request'], ['ARInvoice' => [self::invoice()], 'PaymentRequest' => [['id' => 'p-1', 'subjectKind' => 'invoice', 'invoiceReference' => 'i-1', 'state' => 'pending']]], [], 409],
		];
		foreach ($cases as $label => [$actions, $rows, $hidden, $status]) {
			$store = new ActionDocumentStore($rows, $hidden);
			$service = $this->actions($actions, $store);

			self::assertSame($status, self::refusal(static fn () => $service->requestPayment(invoiceId: 'i-1')), $label);
			self::assertSame([], $store->saved, $label . ' wrote something');
		}
	}//end testRequestPaymentIsRefusedBeforeAnythingIsWritten()

	public function testRequestPaymentIsRefusedOutsideTheInvoicesAdministration(): void {
		$store = new ActionDocumentStore(['ARInvoice' => [self::invoice()]]);
		$service = $this->actions(['payment.request'], $store, memberOfAdministration: false);

		self::assertSame(403, self::refusal(static fn () => $service->requestPayment(invoiceId: 'i-1')));
		self::assertSame([], $store->saved);
	}//end testRequestPaymentIsRefusedOutsideTheInvoicesAdministration()

	public function testIssueInvoiceIssuesOneInvoiceLinkedToTheObject(): void {
		$invoices = $this->createMock(ObjectRequestInvoiceService::class);
		$invoices->expects(self::once())->method('issue')
			->with(
				self::callback(static function (array $request): bool {
					return $request['amount'] === 250.0
						&& $request['description'] === 'Leges omgevingsvergunning'
						&& $request['debtor'] === ['name' => 'J. Jansen', 'email' => 'j.jansen@example.nl']
						&& $request['linkedObjects'] === [['type' => 'case', 'register' => 'dossiq', 'schema' => 'case', 'id' => self::CASE_ID]];
				}),
				'adm-1',
				self::matchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/')
			)
			->willReturn('inv-9');

		$issued = $this->actions(['invoice.issue'], new ActionDocumentStore([]), $invoices)->issueInvoice(
			host: ['register' => 'dossiq', 'schema' => 'case', 'objectId' => self::CASE_ID],
			payload: ['amount' => 250, 'description' => 'Leges omgevingsvergunning', 'debtor' => ['name' => 'J. Jansen', 'email' => 'j.jansen@example.nl'], 'objectType' => 'case'],
		);

		self::assertSame(['id' => 'inv-9'], $issued);
	}//end testIssueInvoiceIssuesOneInvoiceLinkedToTheObject()

	/**
	 * A signed-in caller who names an administration issues into that one (trimmed), not their default.
	 *
	 * @return void
	 */
	public function testIssueInvoiceUsesTheAdministrationTheCallerNames(): void {
		$invoices = $this->createMock(ObjectRequestInvoiceService::class);
		$invoices->expects(self::once())->method('issue')->with(self::anything(), 'adm-7', self::anything())->willReturn('inv-10');

		$issued = $this->actions(['invoice.issue'], new ActionDocumentStore([]), $invoices)->issueInvoice(
			host: ['register' => 'dossiq', 'schema' => 'case', 'objectId' => self::CASE_ID],
			payload: ['administrationId' => ' adm-7 ', 'amount' => 10, 'debtor' => ['name' => 'X', 'email' => 'x@example.nl']],
		);

		self::assertSame(['id' => 'inv-10'], $issued);
	}//end testIssueInvoiceUsesTheAdministrationTheCallerNames()

	public function testIssueInvoiceIsRefusedBeforeAnythingIsIssued(): void {
		$cases = [
			'no action' => [[], true, ['amount' => 10, 'debtor' => ['name' => 'X', 'email' => 'x@example.nl']], 403],
			'outside the administration' => [['invoice.issue'], false, ['amount' => 10, 'debtor' => ['name' => 'X', 'email' => 'x@example.nl']], 403],
			'no amount' => [['invoice.issue'], true, ['amount' => 0, 'debtor' => ['name' => 'X', 'email' => 'x@example.nl']], 400],
			'no debtor' => [['invoice.issue'], true, ['amount' => 10], 400],
		];
		foreach ($cases as $label => [$actions, $member, $payload, $status]) {
			$invoices = $this->createMock(ObjectRequestInvoiceService::class);
			$invoices->expects(self::never())->method('issue');
			$service = $this->actions($actions, new ActionDocumentStore([]), $invoices, $member);

			self::assertSame($status, self::refusal(static fn () => $service->issueInvoice(host: ['register' => 'dossiq', 'schema' => 'case', 'objectId' => self::CASE_ID], payload: $payload)), $label);
		}
	}//end testIssueInvoiceIsRefusedBeforeAnythingIsIssued()

	public function testAnAppRequestsPaymentAsItselfReadingPastTheUsersRights(): void {
		// The invoice is hidden from any user read: an app has no user, so it reads as the system.
		$store = new ActionDocumentStore(['ARInvoice' => [self::invoice()], 'PaymentRequest' => []], ['i-1']);

		$created = $this->actions([], $store, memberOfAdministration: false, apps: ['payment.request' => ['dossiq']])
			->requestPayment(invoiceId: 'i-1', appId: 'dossiq');

		self::assertCount(1, $store->saved);
		self::assertSame('app:dossiq', $store->saved[0]['object']['requestedBy']);
		self::assertSame('i-1', $store->saved[0]['object']['invoiceReference']);
		self::assertSame('new-1', $created['id']);
	}//end testAnAppRequestsPaymentAsItselfReadingPastTheUsersRights()

	public function testAnAppWithoutTheGrantIsRefusedBeforeAnythingIsWritten(): void {
		$cases = [
			'no mapping' => [[], 'dossiq'],
			'another app named' => [['payment.request' => ['larpinq']], 'dossiq'],
			'another action granted' => [['invoice.issue' => ['dossiq']], 'dossiq'],
			'app disabled' => [['payment.request' => ['disabledapp']], 'disabledapp'],
		];
		foreach ($cases as $label => [$apps, $appId]) {
			// The signed-in user carries the action and works in the administration: an app does not borrow that.
			$store = new ActionDocumentStore(['ARInvoice' => [self::invoice()], 'PaymentRequest' => []]);
			$service = $this->actions(['payment.request'], $store, apps: $apps);

			self::assertSame(403, self::refusal(static fn () => $service->requestPayment(invoiceId: 'i-1', appId: $appId)), $label);
			self::assertSame([], $store->saved, $label . ' wrote something');
		}
	}//end testAnAppWithoutTheGrantIsRefusedBeforeAnythingIsWritten()

	public function testAnAppIssuesAnInvoiceOnlyInTheAdministrationItNames(): void {
		$invoices = $this->createMock(ObjectRequestInvoiceService::class);
		$invoices->expects(self::once())->method('issue')->with(self::isType('array'), 'adm-7', self::isType('string'))->willReturn('inv-7');
		$service = $this->actions([], new ActionDocumentStore([]), $invoices, false, ['invoice.issue' => ['dossiq']]);
		$payload = ['amount' => 10, 'debtor' => ['name' => 'X', 'email' => 'x@example.nl']];

		self::assertSame(400, self::refusal(static fn () => $service->issueInvoice(host: ['register' => 'dossiq', 'schema' => 'case', 'objectId' => self::CASE_ID], payload: $payload, appId: 'dossiq')), 'no administration named');
		self::assertSame(['id' => 'inv-7'], $service->issueInvoice(host: ['register' => 'dossiq', 'schema' => 'case', 'objectId' => self::CASE_ID], payload: $payload + ['administrationId' => ' adm-7 '], appId: 'dossiq'));
	}//end testAnAppIssuesAnInvoiceOnlyInTheAdministrationItNames()
}//end class
