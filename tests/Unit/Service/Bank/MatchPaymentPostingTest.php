<?php

/**
 * Tests for MatchPaymentPosting: a confirmed invoice match posts its payment as type 3 or 4.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Bank
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Bank;

use DomainException;
use OCA\Shillinq\Service\Bank\ManualMatchService;
use OCA\Shillinq\Service\Bank\MatchPaymentPosting;
use OCA\Shillinq\Service\Lifecycle\ObjectTransitionRunner;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The bank against the control account, one row per invoice, posted once.
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */
final class MatchPaymentPostingTest extends TestCase {

	private const CONTROLS = ['ar-invoice' => '1300', 'ap-invoice' => '1600'];

	/**
	 * The shared store.
	 *
	 * @var InMemoryObjectServiceStub
	 */
	private InMemoryObjectServiceStub $store;

	/**
	 * Every save.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	private array $saved = [];

	/**
	 * The transitions run.
	 *
	 * @var list<string>
	 */
	private array $posted = [];

	/**
	 * Seed one administration with a bank account, accounts and invoices.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$line = static fn (string $id, float $amount): array => [
			'id' => $id, 'lineId' => 'L-'.$id, 'statementId' => 'stmt-1', 'valueDate' => '2026-09-15',
			'amount' => $amount, 'remittanceInfo' => 'Betaling '.$id, 'administrationId' => 'adm-gv',
		];
		$account = static fn (string $number): array => ['id' => 'acc-'.$number, 'accountNumber' => $number, 'administrationId' => 'adm-gv'];
		$this->store = new InMemoryObjectServiceStub(
			[
				'BankStatementLine' => [$line('line-in', 1600.00), $line('line-out', -2420.00)],
				'BankStatement' => [['id' => 'stmt-1', 'statementId' => 'stmt-1', 'bankAccountIban' => 'NL91BANK0417164300', 'administrationId' => 'adm-gv']],
				'BankAccount' => [['id' => 'ba-1', 'iban' => 'NL91BANK0417164300', 'ledgerAccountNumber' => '1100', 'administrationId' => 'adm-gv']],
				'Account' => [$account('1100'), $account('1300'), $account('1600')],
				'ARInvoice' => [
					['id' => 'ar-a', 'invoiceNumber' => 'VF-1', 'grossAmount' => 800.00, 'administrationId' => 'adm-gv'],
					['id' => 'ar-b', 'invoiceNumber' => 'VF-2', 'amountDue' => 800.00, 'grossAmount' => 900.00, 'administrationId' => 'adm-gv'],
				],
				'APTransaction' => [['id' => 'ap-1', 'invoiceNumber' => 'DV-1', 'totalAmount' => 2420.00, 'administrationId' => 'adm-gv']],
			],
			$this->saved
		);
	}

	/**
	 * Money in for two invoices: the bank debited, receivables credited per invoice, posted.
	 *
	 * @return void
	 */
	public function testAReceivablesMatchPostsTypeThreeWithARowPerInvoice(): void {
		$entryId = $this->posting()->post(match: $this->match('ar-invoice', 'line-in', ['ar-a', 'ar-b']), controls: self::CONTROLS);

		$entry = $this->store->setSchema('JournalEntry')->find($entryId);
		$entry = (is_array($entry) === true) ? $entry : $entry->jsonSerialize();
		$this->assertSame(
			[['1300', 'credit', 800.0, 'ar-a'], ['1300', 'credit', 800.0, 'ar-b'], ['1100', 'debit', 1600.0, null]],
			array_map(static fn (array $l): array => [$l['accountNumber'], $l['side'], $l['amount'], ($l['arInvoiceId'] ?? null)], $entry['lines'])
		);
		$this->assertStringStartsWith('PAY-', $entry['journalNumber']);
		$this->assertSame([$entryId], $this->posted);
		$this->assertSame([], RegisterSchema::errors(slug: 'JournalEntry', object: $entry));
	}

	/**
	 * Money out for one payable: payables debited, the bank credited.
	 *
	 * @return void
	 */
	public function testAPayablesMatchPostsTypeFour(): void {
		$entryId = $this->posting()->post(match: $this->match('ap-invoice', 'line-out', ['ap-1']), controls: self::CONTROLS);

		$entry = $this->store->setSchema('JournalEntry')->find($entryId);
		$entry = (is_array($entry) === true) ? $entry : $entry->jsonSerialize();
		$this->assertSame(
			[['1600', 'debit', 2420.0], ['1100', 'credit', 2420.0]],
			array_map(static fn (array $l): array => [$l['accountNumber'], $l['side'], $l['amount']], $entry['lines'])
		);
	}

	/**
	 * A ledger match, or a match that already names its payment entry, posts nothing.
	 *
	 * @return void
	 */
	public function testOnlyAnUnpostedInvoiceMatchPosts(): void {
		$this->assertNull($this->posting()->post(match: $this->match('gl-transaction', 'line-in', ['gl-1']), controls: self::CONTROLS));
		$posted = $this->match('ar-invoice', 'line-in', ['ar-a', 'ar-b']) + ['paymentJournalEntryId' => 'je-1'];
		$this->assertNull($this->posting()->post(match: $posted, controls: self::CONTROLS));
		$this->assertSame([], $this->posted);
	}

	/**
	 * A control account without a ledger refuses the posting by name and writes nothing.
	 *
	 * @return void
	 */
	public function testAControlAccountWithoutALedgerIsRefused(): void {
		try {
			$this->posting()->post(match: $this->match('ar-invoice', 'line-in', ['ar-a', 'ar-b']), controls: ['ar-invoice' => '1310']);
			$this->fail('refused');
		} catch (DomainException $e) {
			$this->assertSame('No account carries number 1310.', $e->getMessage());
		}

		$this->assertSame([], $this->posted);
	}

	/**
	 * A confirmed match of the given type.
	 *
	 * @param string       $type   The target type.
	 * @param string       $lineId The bank line id.
	 * @param list<string> $refs   The targets.
	 *
	 * @return array<string,mixed>
	 */
	private function match(string $type, string $lineId, array $refs): array {
		return ['id' => 'm-'.$lineId, 'matchId' => 'MM-'.$lineId, 'targetType' => $type, 'targetRefs' => $refs, 'bankStatementLineId' => $lineId];
	}

	/**
	 * The posting over the in-memory store, recording each postDirect.
	 *
	 * @return MatchPaymentPosting
	 */
	private function posting(): MatchPaymentPosting {
		$location = $this->createConfiguredMock(RegisterLocation::class, ['getRegisterSlug' => 'shillinq']);
		$engine   = new class($this->posted) {
			/**
			 * Hold the record.
			 *
			 * @param list<string> $posted The transitions run.
			 */
			public function __construct(private array &$posted) {
			}

			/**
			 * Record a transition.
			 *
			 * @param mixed ...$args The call.
			 *
			 * @return array<string,mixed>
			 */
			public function __call(string $name, array $args): array {
				$this->posted[] = (string) ($args['objectId'] ?? $args[0] ?? '');
				return [];
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('has')->willReturn(true);
		$container->method('get')->willReturn($engine);
		$runner = new ObjectTransitionRunner(container: $container);

		return new MatchPaymentPosting(
			objectService: $this->store,
			transitions: $runner,
			registerLocation: $location,
			matches: new ManualMatchService(objectService: $this->store, transitions: $runner, registerLocation: $location, logger: $this->createMock(LoggerInterface::class)),
		);
	}
}
