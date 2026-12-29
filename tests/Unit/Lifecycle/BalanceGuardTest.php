<?php

/**
 * Unit tests for BalanceGuard.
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
 * @spec openspec/changes/archive/2026-06-14-bookkeeping-general-ledger/tasks.md#task-7
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\Shillinq\Lifecycle\BalanceGuard;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests for BalanceGuard.
 *
 * Covers REQ-GL-005:
 * - Balanced 2-line transaction returns true
 * - Unbalanced transaction (debit != credit) returns false
 * - Float rounding handled by integer-cent arithmetic
 * - Exception causes fail-closed (returns false)
 * - Empty lines returns true (zero = zero)
 */
class BalanceGuardTest extends TestCase {

	/**
	 * Mock ContainerInterface.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface&MockObject $container;

	/**
	 * Mock IAppConfig.
	 *
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig&MockObject $appConfig;

	/**
	 * Mock LoggerInterface.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The guard under test.
	 *
	 * @var BalanceGuard
	 */
	private BalanceGuard $guard;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		// phpcs:disable CustomSniffs.Functions.NamedParameters
		$this->container = $this->createMock(ContainerInterface::class);
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		// phpcs:enable CustomSniffs.Functions.NamedParameters

		$this->appConfig->method('getValueString')->willReturn('shillinq');

		$this->guard = new BalanceGuard(
			container: $this->container,
			appConfig: $this->appConfig,
			logger: $this->logger,
		);

	}//end setUp()

	/**
	 * A balanced 2-line transaction returns true per REQ-GL-005.
	 *
	 * @spec openspec/specs/bookkeeping-general-ledger/spec.md#scenario-a-balanced-2-line-transaction-posts
	 *
	 * @return void
	 */
	public function testBalancedTwoLineTransactionReturnsTrue(): void {
		$lines = [
			['transactionId' => 'txn-1', 'side' => 'debit',  'amount' => 100.00],
			['transactionId' => 'txn-1', 'side' => 'credit', 'amount' => 100.00],
		];

		$this->container->method('get')->willReturn($this->buildObjectServiceStub(lines: $lines));

		// phpcs:ignore CustomSniffs.Functions.NamedParameters
		self::assertTrue($this->guard->isBalanced(transactionId: 'txn-1'));

	}//end testBalancedTwoLineTransactionReturnsTrue()

	/**
	 * findAll() hands back ObjectEntity rows: a balanced pair of entity lines is
	 * balanced. Reading an entity as an array threw and the fail-closed catch
	 * refused every GLTransaction post as unbalanced.
	 *
	 * @spec openspec/specs/bookkeeping-general-ledger/spec.md
	 *
	 * @return void
	 */
	public function testBalancedObjectEntityLinesReturnTrue(): void {
		$lines = [];
		foreach ([['debit', 4000.0], ['credit', 4000.0]] as $index => [$side, $amount]) {
			$line = new ObjectEntity();
			$line->setUuid('line-'.$index);
			$line->setObject(['transactionId' => 'txn-e', 'side' => $side, 'amount' => $amount]);
			$lines[] = $line;
		}

		$this->container->method('get')->willReturn($this->buildObjectServiceStub(lines: $lines));

		// phpcs:ignore CustomSniffs.Functions.NamedParameters
		self::assertTrue($this->guard->isBalanced(transactionId: 'txn-e'));

	}//end testBalancedObjectEntityLinesReturnTrue()

	/**
	 * An unbalanced transaction (debit 100, credit 99.99) returns false per REQ-GL-005.
	 *
	 * @spec openspec/specs/bookkeeping-general-ledger/spec.md#scenario-an-unbalanced-2-line-transaction-is-rejected
	 *
	 * @return void
	 */
	public function testUnbalancedTransactionReturnsFalse(): void {
		$lines = [
			['transactionId' => 'txn-2', 'side' => 'debit',  'amount' => 100.00],
			['transactionId' => 'txn-2', 'side' => 'credit', 'amount' => 99.99],
		];

		$this->container->method('get')->willReturn($this->buildObjectServiceStub(lines: $lines));

		// phpcs:ignore CustomSniffs.Functions.NamedParameters
		self::assertFalse($this->guard->isBalanced(transactionId: 'txn-2'));

	}//end testUnbalancedTransactionReturnsFalse()

	/**
	 * Float rounding: 0.1+0.2 debit vs 0.3 credit is balanced via integer-cent arithmetic.
	 *
	 * IEEE-754: (float)(0.1+0.2) !== 0.3, but (int)round(0.1*100)+(int)round(0.2*100)
	 * === (int)round(0.3*100), so the guard correctly returns true.
	 *
	 * @spec openspec/specs/bookkeeping-general-ledger/spec.md#scenario-a-balanced-n-line-transaction-posts
	 *
	 * @return void
	 */
	public function testFloatRoundingHandledByIntegerCents(): void {
		$lines = [
			['transactionId' => 'txn-3', 'side' => 'debit',  'amount' => 0.1],
			['transactionId' => 'txn-3', 'side' => 'debit',  'amount' => 0.2],
			['transactionId' => 'txn-3', 'side' => 'credit', 'amount' => 0.3],
		];

		$this->container->method('get')->willReturn($this->buildObjectServiceStub(lines: $lines));

		// phpcs:ignore CustomSniffs.Functions.NamedParameters
		self::assertTrue($this->guard->isBalanced(transactionId: 'txn-3'));

	}//end testFloatRoundingHandledByIntegerCents()

	/**
	 * Exception in ObjectService causes fail-closed response (returns false, no re-throw).
	 *
	 * @return void
	 */
	public function testExceptionCausesFailClosed(): void {
		$this->container->method('get')
			->willThrowException(new \RuntimeException('ObjectService unavailable'));

		$this->logger->expects($this->once())->method('error');

		// phpcs:ignore CustomSniffs.Functions.NamedParameters
		self::assertFalse($this->guard->isBalanced(transactionId: 'txn-fail'));

	}//end testExceptionCausesFailClosed()

	/**
	 * A transaction with no lines is trivially balanced (0 debit = 0 credit).
	 *
	 * @return void
	 */
	public function testEmptyLinesIsBalanced(): void {
		$this->container->method('get')->willReturn($this->buildObjectServiceStub(lines: []));

		// phpcs:ignore CustomSniffs.Functions.NamedParameters
		self::assertTrue($this->guard->isBalanced(transactionId: 'txn-empty'));

	}//end testEmptyLinesIsBalanced()

	/**
	 * An empty register setting reads as shillinq, and a row of no usable
	 * shape counts as nothing.
	 *
	 * @return void
	 */
	public function testAnEmptyRegisterReadsAsShillinqAndOddRowsCountNothing(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('');
		$stub = $this->buildObjectServiceStub(
			lines: [
				['transactionId' => 'txn-1', 'side' => 'debit', 'amount' => 10.00],
				'garbage',
				['transactionId' => 'txn-1', 'side' => 'credit', 'amount' => 10.00],
			]
		);
		$registers = [];
		$recording = new class($stub, $registers) {
			/**
			 * @param object             $inner     The stub.
			 * @param array<int, string> $registers The registers scoped to.
			 */
			public function __construct(private readonly object $inner, private array &$registers) {
			}

			/**
			 * @param string $register The register.
			 *
			 * @return object
			 */
			public function setRegister(string $register): object {
				$this->registers[] = $register;
				return $this->inner->setRegister($register);
			}
		};
		$this->container->method('get')->willReturn($recording);
		$guard = new BalanceGuard(container: $this->container, appConfig: $appConfig, logger: $this->logger);

		// phpcs:ignore CustomSniffs.Functions.NamedParameters
		self::assertTrue($guard->isBalanced(transactionId: 'txn-1'));
		self::assertSame(['shillinq'], $registers);

	}//end testAnEmptyRegisterReadsAsShillinqAndOddRowsCountNothing()

	/**
	 * An AP invoice adds up only with lines that all carry a numeric amount.
	 *
	 * @return void
	 */
	public function testAnInvoiceNeedsLinesWithNumericAmounts(): void {
		// phpcs:disable CustomSniffs.Functions.NamedParameters
		self::assertFalse($this->guard->isInvoiceBalanced(['totalAmount' => 0]));
		self::assertFalse($this->guard->isInvoiceBalanced(['lines' => [], 'totalAmount' => 0]));
		self::assertFalse($this->guard->isInvoiceBalanced(['lines' => [['amount' => 'ten']], 'totalAmount' => 10]));
		self::assertTrue($this->guard->isInvoiceBalanced(['lines' => [['amount' => 100], ['amount' => '21.50']], 'taxAmount' => 25.52, 'totalAmount' => 147.02]));
		// phpcs:enable CustomSniffs.Functions.NamedParameters

	}//end testAnInvoiceNeedsLinesWithNumericAmounts()

	/**
	 * Invoice 2026-0412 (lines 1,500.00 + tax 315.00) may be issued at a total of 1,815.00 and not at 1,850.00.
	 *
	 * @return void
	 */
	public function testAnInvoiceIsIssuedOnlyWhenLinesAndTaxEqualTheTotal(): void {
		$invoice = ['invoiceNumber' => '2026-0412', 'lines' => [['amount' => 1500.00]], 'taxAmount' => 315.00];

		// phpcs:disable CustomSniffs.Functions.NamedParameters
		self::assertTrue($this->guard->isInvoiceBalanced($invoice + ['totalAmount' => 1815.00]), 'lines and tax add up to the total');
		self::assertFalse($this->guard->isInvoiceBalanced($invoice + ['totalAmount' => 1850.00]), 'a total of 1,850.00 is refused');
		// phpcs:enable CustomSniffs.Functions.NamedParameters

	}//end testAnInvoiceIsIssuedOnlyWhenLinesAndTaxEqualTheTotal()

	/**
	 * Build an anonymous ObjectService stub that returns the given lines from findAll().
	 *
	 * @param array<mixed> $lines GL line records to return.
	 *
	 * @return object
	 */
	private function buildObjectServiceStub(array $lines): object {
		return new class($lines) {
			/**
			 * GL line records to return from findAll().
			 *
			 * @var array<mixed>
			 */
			private array $lines;

			/**
			 * Constructor.
			 *
			 * @param array<mixed> $lines Lines to return.
			 */
			public function __construct(array $lines) {
				$this->lines = $lines;
			}//end __construct()

			/**
			 * Fluent register setter.
			 *
			 * @param string $register Register slug.
			 *
			 * @return static
			 */
			public function setRegister(string $register): static {
				return $this;
			}//end setRegister()

			/**
			 * Fluent schema setter.
			 *
			 * @param string $schema Schema slug.
			 *
			 * @return static
			 */
			public function setSchema(string $schema): static {
				return $this;
			}//end setSchema()

			/**
			 * Return all stubbed lines.
			 *
			 * @param array<string,mixed> $params Query parameters (unused in stub).
			 *
			 * @return array<mixed>
			 */
			public function findAll(array $params = []): array {
				return $this->lines;
			}//end findAll()
		};
	}//end buildObjectServiceStub()

	/**
	 * A transaction of three lines balances when the debits equal the credits in total.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-general-ledger/spec.md
	 */
	public function testABalancedTransactionOfSeveralLinesReturnsTrue(): void {
		$lines = [
			['transactionId' => 'txn-3', 'side' => 'debit',  'amount' => 100.00],
			['transactionId' => 'txn-3', 'side' => 'credit', 'amount' => 60.00],
			['transactionId' => 'txn-3', 'side' => 'credit', 'amount' => 40.00],
		];
		$this->container->method('get')->willReturn($this->buildObjectServiceStub(lines: $lines));
		// phpcs:ignore CustomSniffs.Functions.NamedParameters
		self::assertTrue($this->guard->isBalanced(transactionId: 'txn-3'));
	}//end testABalancedTransactionOfSeveralLinesReturnsTrue()

	/**
	 * A transaction of three lines that is one cent short on the credit side does not balance.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-general-ledger/spec.md
	 */
	public function testAThreeLineTransactionOneCentShortDoesNotBalance(): void {
		$lines = [
			['transactionId' => 'txn-4', 'side' => 'debit',  'amount' => 100.00],
			['transactionId' => 'txn-4', 'side' => 'credit', 'amount' => 60.00],
			['transactionId' => 'txn-4', 'side' => 'credit', 'amount' => 39.99],
		];
		$this->container->method('get')->willReturn($this->buildObjectServiceStub(lines: $lines));
		// phpcs:ignore CustomSniffs.Functions.NamedParameters
		self::assertFalse($this->guard->isBalanced(transactionId: 'txn-4'));
	}//end testAThreeLineTransactionOneCentShortDoesNotBalance()
}//end class
