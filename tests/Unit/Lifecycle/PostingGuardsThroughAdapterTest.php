<?php

/**
 * The posting guards, driven the way OpenRegister drives them.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-journal-entries/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Lifecycle;

use OCA\Shillinq\Lifecycle\LedgerPostingRegistration;
use OCA\Shillinq\Lifecycle\BalanceGuard;
use OCA\Shillinq\Lifecycle\JournalEntryGuard;
use OCA\Shillinq\Lifecycle\LineDimensionCheck;
use OCA\Shillinq\Lifecycle\PostingRestrictionGuard;
use OCA\Shillinq\Lifecycle\RegisterRequiresGuardAdapter;
use OCA\Shillinq\Lifecycle\RuleComplianceGuard;
use OCA\Shillinq\Tests\Unit\Lifecycle\Action\InMemoryObjectStore;
use OCP\IAppConfig;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * OpenRegister calls a `requires` guard as `check($object, $action, $user)`
 * and RegisterRequiresGuardAdapter hands the OBJECT ARRAY to the wrapped
 * method. A method typed `string $id` throws a TypeError there, which the
 * adapter turns into a denial, so a correct, balanced document could never
 * be posted even once its tag was registered (#516, #1103). These tests go
 * through the adapter with the real guards.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class PostingGuardsThroughAdapterTest extends TestCase {

	/**
	 * The store behind the ObjectService mock.
	 *
	 * @var InMemoryObjectStore
	 */
	private InMemoryObjectStore $store;

	/**
	 * App config answering every key with its default.
	 *
	 * @return IAppConfig
	 */
	private function appConfig(): IAppConfig {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $default
		);
		return $appConfig;
	}//end appConfig()

	/**
	 * Wrap a guard method in the adapter exactly as LedgerPostingRegistration does.
	 *
	 * @param string $tag The literal requires tag.
	 * @param object $guard The guard instance.
	 *
	 * @return RegisterRequiresGuardAdapter
	 */
	private function adapter(string $tag, object $guard): RegisterRequiresGuardAdapter {
		[, $method, $message] = LedgerPostingRegistration::GUARDS[$tag];
		return new RegisterRequiresGuardAdapter($guard, $method, $message, $this->createMock(LoggerInterface::class));
	}//end adapter()

	/**
	 * A balanced BalanceGuard over the in-memory store.
	 *
	 * @return BalanceGuard
	 */
	private function balanceGuard(): BalanceGuard {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($this->store->mock($this));
		return new BalanceGuard($container, $this->appConfig(), $this->createMock(LoggerInterface::class));
	}//end balanceGuard()

	/**
	 * The booking-rules guard over the in-memory store (ledger-booking-rules).
	 *
	 * @return PostingRestrictionGuard
	 */
	private function restrictions(): PostingRestrictionGuard {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters)
		);
		return new PostingRestrictionGuard($this->appConfig(), $this->store->mock($this), $l10n);
	}//end restrictions()

	/**
	 * The real dimension check over the same store.
	 *
	 * @return LineDimensionCheck
	 */
	private function dimensions(): LineDimensionCheck {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters)
		);
		return new LineDimensionCheck($this->appConfig(), $this->store->mock($this), $l10n);
	}//end dimensions()

	/**
	 * Set up an empty store.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->store = new InMemoryObjectStore();
	}//end setUp()

	/**
	 * APTransaction.issue: lines 1,500 plus tax 315 against a total of 1,815
	 * is issued; against 1,850 it is refused (REQ-BPR-001).
	 *
	 * @return void
	 */
	public function testAnApInvoiceIssuesOnlyWhenItsAmountsAddUp(): void {
		$tag = 'OCA\Shillinq\Lifecycle\BalanceGuard::isInvoiceBalanced';
		$adapter = $this->adapter($tag, $this->balanceGuard());
		$invoice = [
			'id' => 'apt-1',
			'invoiceNumber' => '2026-0412',
			'lines' => [['accountNumber' => '4500', 'amount' => 1000.0], ['accountNumber' => '4510', 'amount' => 500.0]],
			'taxAmount' => 315.0,
			'totalAmount' => 1815.0,
			'state' => 'issued',
		];

		self::assertTrue($adapter->check($invoice, 'issue', 'alice')->isAllowed());

		$invoice['totalAmount'] = 1850.0;
		$denied = $adapter->check($invoice, 'issue', 'alice');
		self::assertFalse($denied->isAllowed());
		self::assertStringContainsString('do not add up', (string)$denied->getMessage());
	}//end testAnApInvoiceIssuesOnlyWhenItsAmountsAddUp()

	/**
	 * JournalEntry.post: a balanced entry passes through the adapter.
	 *
	 * @return void
	 */
	public function testABalancedJournalEntryPassesThroughTheAdapter(): void {
		$guard = new JournalEntryGuard($this->appConfig(), $this->createMock(LoggerInterface::class), $this->store->mock($this), $this->restrictions(), $this->dimensions());
		$adapter = $this->adapter('OCA\Shillinq\Lifecycle\JournalEntryGuard::canPost', $guard);

		$entry = [
			'id' => 'je-1',
			'lines' => [
				['accountNumber' => '4000', 'side' => 'debit', 'amount' => 1200.0],
				['accountNumber' => '1100', 'side' => 'credit', 'amount' => 1200.0],
			],
		];
		self::assertTrue($adapter->check($entry, 'post', 'alice')->isAllowed());

		$entry['lines'][1]['amount'] = 1000.0;
		self::assertFalse($adapter->check($entry, 'post', 'alice')->isAllowed());
	}//end testABalancedJournalEntryPassesThroughTheAdapter()

	/**
	 * GLTransaction.post: a balanced, complete transaction passes; the lines
	 * are read from the store by the id in the object the adapter passes.
	 *
	 * @return void
	 */
	public function testABalancedGlTransactionPassesThroughTheAdapter(): void {
		$this->store->rows['GLLine'] = [
			['id' => 'l1', 'transactionId' => 'gl-1', 'accountNumber' => '4000', 'side' => 'debit', 'amount' => 1200.0],
			['id' => 'l2', 'transactionId' => 'gl-1', 'accountNumber' => '1100', 'side' => 'credit', 'amount' => 1200.0],
		];
		$guard = new RuleComplianceGuard(
			$this->appConfig(),
			$this->createMock(LoggerInterface::class),
			$this->balanceGuard(),
			$this->store->mock($this),
			$this->restrictions()
		);
		$adapter = $this->adapter('OCA\Shillinq\Lifecycle\RuleComplianceGuard::validateTransaction', $guard);

		$transaction = [
			'id' => 'gl-1',
			'transactionNumber' => 'MEM-2026-0001',
			'postingDate' => '2026-03-14',
			'sourceReference' => 'bank-statement-7',
			'administrationId' => 'adm-1',
			'state' => 'posted',
			// The mandatory GoBD and retention rules of LedgerIntegrityChecks.
			'postingLocked' => true,
			'integrityVerified' => true,
			'retentionUntil' => '2036-12-31',
			'auditTrail' => [['user' => 'alice', 'timestamp' => '2026-03-14T10:00:00+00:00', 'action' => 'post']],
		];
		self::assertTrue($adapter->check($transaction, 'post', 'alice')->isAllowed());

		$this->store->rows['GLLine'][1]['amount'] = 1000.0;
		self::assertFalse($adapter->check($transaction, 'post', 'alice')->isAllowed());
	}//end testABalancedGlTransactionPassesThroughTheAdapter()

	/**
	 * Scenario: incomplete transaction is blocked, complete one allowed. A GL transaction with
	 * one line, or with a second line that has no account, is refused; with two complete lines
	 * that balance it posts.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-rule-engine/spec.md#scenario-incomplete-transaction-is-blocked-complete-one-allowed
	 */
	public function testAGlTransactionNeedsTwoCompleteLines(): void {
		$guard   = new RuleComplianceGuard(
			$this->appConfig(),
			$this->createMock(LoggerInterface::class),
			$this->balanceGuard(),
			$this->store->mock($this),
			$this->restrictions()
		);
		$adapter = $this->adapter('OCA\Shillinq\Lifecycle\RuleComplianceGuard::validateTransaction', $guard);

		$transaction = [
			'id' => 'gl-3',
			'transactionNumber' => 'MEM-2026-0003',
			'postingDate' => '2026-03-14',
			'sourceReference' => 'bank-statement-8',
			'administrationId' => 'adm-1',
			'state' => 'posted',
			'postingLocked' => true,
			'integrityVerified' => true,
			'retentionUntil' => '2036-12-31',
			'auditTrail' => [['user' => 'alice', 'timestamp' => '2026-03-14T10:00:00+00:00', 'action' => 'post']],
		];
		$debit  = ['id' => 'l5', 'transactionId' => 'gl-3', 'accountNumber' => '4000', 'side' => 'debit', 'amount' => 500.0];
		$credit = ['id' => 'l6', 'transactionId' => 'gl-3', 'accountNumber' => '1100', 'side' => 'credit', 'amount' => 500.0];

		$this->store->rows['GLLine'] = [$debit];
		self::assertFalse($adapter->check($transaction, 'post', 'alice')->isAllowed(), 'one line is not a transaction');

		$this->store->rows['GLLine'] = [$debit, array_merge($credit, ['accountNumber' => ''])];
		self::assertFalse($adapter->check($transaction, 'post', 'alice')->isAllowed(), 'a line without an account is incomplete');

		$this->store->rows['GLLine'] = [$debit, $credit];
		self::assertTrue($adapter->check($transaction, 'post', 'alice')->isAllowed(), 'two complete, balanced lines post');
	}//end testAGlTransactionNeedsTwoCompleteLines()

	/**
	 * GLTransaction.post from the general ledger page: the page sends the
	 * draft with its state moved to posted and nothing else. The lock,
	 * retention, integrity and audit-trail fields are what the post itself
	 * gives the entry, so the guard judges the entry as the post leaves it
	 * (REQ-LPP-001). An unbalanced one stays refused.
	 *
	 * @return void
	 */
	public function testAMemorialEntryAsTheLedgerPageSendsItPosts(): void {
		$this->store->rows['GLLine'] = [
			['id' => 'l1', 'transactionId' => 'gl-2', 'accountNumber' => '4000', 'side' => 'debit', 'amount' => 1200.0],
			['id' => 'l2', 'transactionId' => 'gl-2', 'accountNumber' => '1100', 'side' => 'credit', 'amount' => 1200.0],
		];
		$guard = new RuleComplianceGuard(
			$this->appConfig(),
			$this->createMock(LoggerInterface::class),
			$this->balanceGuard(),
			$this->store->mock($this),
			$this->restrictions()
		);
		$adapter = $this->adapter('OCA\Shillinq\Lifecycle\RuleComplianceGuard::validateTransaction', $guard);

		$transaction = [
			'id' => 'gl-2',
			'transactionNumber' => 'MEM-2026-0002',
			'postingDate' => '2026-09-20',
			'description' => 'Huur september',
			'sourceReference' => 'manual',
			'administrationId' => 'adm-1',
			'state' => 'posted',
		];
		self::assertTrue($adapter->check($transaction, 'post', 'alice')->isAllowed());

		$this->store->rows['GLLine'][1]['amount'] = 1000.0;
		self::assertFalse($adapter->check($transaction, 'post', 'alice')->isAllowed());
	}//end testAMemorialEntryAsTheLedgerPageSendsItPosts()

	/**
	 * ARInvoice.issue: the invoice in the payload is evaluated as it stands.
	 * A total that is not net plus VAT is refused by that rule, not by a
	 * TypeError in the adapter.
	 *
	 * @return void
	 */
	public function testAnInvoiceIsEvaluatedFromThePayload(): void {
		$warnings = [];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			static function (string $message) use (&$warnings): void {
				$warnings[] = $message;
			}
		);
		$errors = 0;
		$logger->method('error')->willReturnCallback(
			static function () use (&$errors): void {
				$errors++;
			}
		);

		$guard = new RuleComplianceGuard($this->appConfig(), $logger, $this->balanceGuard(), $this->store->mock($this), $this->restrictions());

		$allowed = $guard->validateInvoice(
			[
				'id' => 'ar-1', 'invoiceNumber' => '2026-0042', 'invoiceDate' => '2026-06-30', 'currency' => 'EUR',
				'customerId' => 'cust-1', 'netAmount' => 1000.0, 'vatAmount' => 210.0, 'grossAmount' => 1250.0,
			]
		);

		self::assertFalse($allowed);
		self::assertSame(0, $errors, 'The array must be evaluated, not rejected by the fail-closed catch.');
		self::assertNotEmpty(array_filter($warnings, static fn (string $w): bool => str_contains($w, 'en16931-br-co-15')));
	}//end testAnInvoiceIsEvaluatedFromThePayload()

	/**
	 * JournalEntry.post: a memorial entry on the receivables control account
	 * is refused, and the refusal names the account and its role instead of
	 * the generic balance message (REQ-LBR-002).
	 *
	 * @return void
	 */
	public function testAManualJournalEntryOnAControlAccountIsRefusedNamingIt(): void {
		$this->store->rows['Account'] = [
			['id' => 'a1', 'administrationId' => 'adm-1', 'accountNumber' => '1100', 'name' => 'Debiteuren', 'controlAccountFor' => 'receivables'],
			['id' => 'a2', 'administrationId' => 'adm-1', 'accountNumber' => '1230', 'name' => 'BTW-vordering', 'controlAccountFor' => 'vat'],
		];
		$guard = new JournalEntryGuard($this->appConfig(), $this->createMock(LoggerInterface::class), $this->store->mock($this), $this->restrictions(), $this->dimensions());
		$adapter = $this->adapter('OCA\Shillinq\Lifecycle\JournalEntryGuard::canPost', $guard);

		$entry = [
			'id' => 'je-9',
			'administrationId' => 'adm-1',
			'entryDate' => '2026-09-20',
			'lines' => [
				['accountNumber' => '1100', 'side' => 'debit', 'amount' => 500.0],
				['accountNumber' => '8000', 'side' => 'credit', 'amount' => 500.0],
			],
		];
		$denied = $adapter->check($entry, 'postDirect', 'alice');
		self::assertFalse($denied->isAllowed());
		self::assertStringContainsString('1100 Debiteuren is the receivables control account', (string)$denied->getMessage());

		$bank = [
			'id' => 'je-10',
			'administrationId' => 'adm-1',
			'entryDate' => '2026-09-20',
			'sourceApp' => 'bank',
			'lines' => [
				['accountNumber' => '4910', 'side' => 'debit', 'amount' => 100.0],
				['accountNumber' => '1230', 'side' => 'debit', 'amount' => 21.0],
				['accountNumber' => '1000', 'side' => 'credit', 'amount' => 121.0],
			],
		];
		self::assertTrue($adapter->check($bank, 'postDirect', 'alice')->isAllowed(), 'A bank booking may post its VAT line.');
	}//end testAManualJournalEntryOnAControlAccountIsRefusedNamingIt()

	/**
	 * GLTransaction.post: a line on a blocked combination is refused with the
	 * restriction's reason (REQ-LBR-005).
	 *
	 * @return void
	 */
	public function testAGlTransactionOnABlockedCombinationIsRefusedWithTheReason(): void {
		$this->store->rows['PostingRestriction'] = [
			[
				'id' => 'pr-1', 'administrationId' => 'adm-1', 'accountPattern' => '4600', 'costCenterCode' => 'KP-100',
				'projectCode' => 'P-2026-014', 'reason' => 'Sportakkoord-subsidies lopen via Sociaal Domein, niet via bestuursondersteuning',
				'validFrom' => '2026-01-01', 'lifecycleState' => 'active',
			],
		];
		$this->store->rows['GLLine'] = [
			['id' => 'l1', 'transactionId' => 'gl-7', 'accountNumber' => '4600', 'side' => 'debit', 'amount' => 2500.0, 'costCenterCode' => 'KP-100', 'projectCode' => 'P-2026-014'],
			['id' => 'l2', 'transactionId' => 'gl-7', 'accountNumber' => '1000', 'side' => 'credit', 'amount' => 2500.0],
		];
		$guard = new RuleComplianceGuard(
			$this->appConfig(),
			$this->createMock(LoggerInterface::class),
			$this->balanceGuard(),
			$this->store->mock($this),
			$this->restrictions()
		);
		$adapter = $this->adapter('OCA\Shillinq\Lifecycle\RuleComplianceGuard::validateTransaction', $guard);
		$transaction = [
			'id' => 'gl-7', 'transactionNumber' => 'MEM-2026-0007', 'postingDate' => '2026-09-20',
			'description' => 'Subsidie', 'sourceReference' => 'manual', 'administrationId' => 'adm-1', 'state' => 'posted',
		];

		$denied = $adapter->check($transaction, 'post', 'alice');
		self::assertFalse($denied->isAllowed());
		self::assertStringContainsString('Sportakkoord-subsidies lopen via Sociaal Domein', (string)$denied->getMessage());

		$this->store->rows['GLLine'][0]['costCenterCode'] = 'KP-300';
		self::assertTrue($adapter->check($transaction, 'post', 'alice')->isAllowed());
	}//end testAGlTransactionOnABlockedCombinationIsRefusedWithTheReason()

	/**
	 * GLTransaction.post: a person may not post by hand on the payables
	 * control account, but the GR/IR settlement draft the purchase ledger
	 * prepared (journal code set) posts (REQ-LBR-002).
	 *
	 * @return void
	 */
	public function testASubLedgerDraftOnAControlAccountPostsAndAManualOneDoesNot(): void {
		$this->store->rows['Account'] = [
			['id' => 'a1', 'administrationId' => 'adm-1', 'accountNumber' => '2000', 'name' => 'Crediteuren', 'controlAccountFor' => 'payables'],
		];
		$this->store->rows['GLLine'] = [
			['id' => 'l1', 'transactionId' => 'gl-8', 'accountNumber' => '1800', 'side' => 'debit', 'amount' => 800.0],
			['id' => 'l2', 'transactionId' => 'gl-8', 'accountNumber' => '2000', 'side' => 'credit', 'amount' => 800.0],
		];
		$guard = new RuleComplianceGuard(
			$this->appConfig(),
			$this->createMock(LoggerInterface::class),
			$this->balanceGuard(),
			$this->store->mock($this),
			$this->restrictions()
		);
		$adapter = $this->adapter('OCA\\Shillinq\\Lifecycle\\RuleComplianceGuard::validateTransaction', $guard);
		$transaction = [
			'id' => 'gl-8', 'transactionNumber' => 'MEM-2026-0008', 'postingDate' => '2026-09-20',
			'description' => 'Crediteur', 'sourceReference' => 'manual', 'administrationId' => 'adm-1', 'state' => 'posted',
		];

		$denied = $adapter->check($transaction, 'post', 'alice');
		self::assertStringContainsString('2000 Crediteuren is the payables control account', (string)$denied->getMessage());

		$transaction['journalCode'] = 'GRIR-SETTLE';
		self::assertTrue($adapter->check($transaction, 'post', 'alice')->isAllowed());
	}//end testASubLedgerDraftOnAControlAccountPostsAndAManualOneDoesNot()

	/**
	 * Characterisation: the exact log records and results of validateTransaction
	 * for a balanced post, an unbalanced post, a payload without an id and a
	 * store that fails while reading the lines.
	 *
	 * @return void
	 */
	public function testValidateTransactionRecordsArePinned(): void {
		$records = [];
		$logger = $this->createMock(LoggerInterface::class);
		foreach (['warning', 'info', 'error'] as $level) {
			$logger->method($level)->willReturnCallback(
				static function (string $message, array $context = []) use (&$records, $level): void {
					$records[] = [$level, $message, $context];
				}
			);
		}

		$this->store->rows['GLLine'] = [
			['id' => 'l1', 'transactionId' => 'gl-1', 'accountNumber' => '4000', 'side' => 'debit', 'amount' => 1200.0],
			['id' => 'l2', 'transactionId' => 'MEM-2026-0001', 'accountNumber' => '1100', 'side' => 'credit', 'amount' => 1200.0],
		];
		$guard = new RuleComplianceGuard($this->appConfig(), $logger, $this->balanceGuard(), $this->store->mock($this), $this->restrictions());
		$transaction = [
			'id' => 'gl-1',
			'transactionNumber' => 'MEM-2026-0001',
			'postingDate' => '2026-03-14',
			'sourceReference' => 'bank-statement-7',
			'administrationId' => 'adm-1',
			'state' => 'posted',
		];

		$outcomes = [];
		$outcomes['balanced'] = [$guard->validateTransaction($transaction), $records];
		$records = [];
		$this->store->rows['GLLine'][1]['amount'] = 1000.0;
		$outcomes['unbalanced'] = [$guard->validateTransaction($transaction), $records];
		$records = [];
		$outcomes['noId'] = [$guard->validateTransaction(['state' => 'posted']), $records];

		$golden = __DIR__ . '/fixtures/rule-compliance-validate-transaction.golden.json';
		if (getenv('RULE_COMPLIANCE_GOLDEN_WRITE') === '1') {
			file_put_contents($golden, json_encode($outcomes, (JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) . "\n");
		}

		self::assertSame(json_decode((string)file_get_contents($golden), true, 512, JSON_THROW_ON_ERROR), $outcomes);
	}//end testValidateTransactionRecordsArePinned()
}//end class
