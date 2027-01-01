<?php

/**
 * Fail-closed and edge-case tests for RuleComplianceGuard.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Lifecycle;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Lifecycle\BalanceGuard;
use OCA\Shillinq\Lifecycle\PostingRestrictionGuard;
use OCA\Shillinq\Lifecycle\RuleComplianceGuard;
use OCA\Shillinq\Lifecycle\SalesInvoiceApprovalGuard;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Pins the fail-closed catches, the not-found paths, the jurisdiction
 * fallback and the GLLine row normalisation of RuleComplianceGuard.
 */
#[CoversClass(\OCA\Shillinq\Lifecycle\RuleComplianceGuard::class)]
#[UsesClass(\OCA\Shillinq\Lifecycle\PostingStamps::class)]
#[UsesClass(\OCA\Shillinq\Standards\RuleEngine::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectIdentifier::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
#[UsesClass(\OCA\Shillinq\Lifecycle\Action\AssignInvoiceNumberAction::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\CheckFields::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\GlTransactionLines::class)]
#[UsesClass(\OCA\Shillinq\Service\Jurisdiction\AdministrationJurisdiction::class)]
#[UsesClass(\OCA\Shillinq\Service\Tax\ReverseChargeNotice::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\AmlBankingChecks::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\CbcrChecks::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\ChartOfAccountsChecks::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\ComplianceTailChecks::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\FinalTailChecks::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\FinancialStatementsChecks::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\GirChecks::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\IfrsUsGaapChecks::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\InvoiceMentionsTailChecks::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\InvoiceParts::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\InvoicingExtraChecks::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\InvoicingTailChecks::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\LedgerIntegrityChecks::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\NationalExtraTailChecks::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\NationalReportingTailChecks::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\OssIossChecks::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\PublicSectorIpsasGasbChecks::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\RemainingVatChecks::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\SustainabilityChecks::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\VatBbvLedgerTailChecks::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\VatChecks::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\VatChargeAndRateChecks::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\VatReturnChecks::class)]
#[UsesClass(\OCA\Shillinq\Standards\RuleCatalogue::class)]
#[UsesClass(\OCA\Shillinq\Standards\Violation::class)]
#[UsesClass(\OCA\Shillinq\Support\Cents::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\RemainingVatReturnFilingChecks::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\TailCheckValues::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\VatBreakdown::class)]
// phpcs:disable CustomSniffs.Functions.NamedParameters
final class RuleComplianceGuardFailClosedTest extends TestCase {

	/**
	 * The object service mock.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objects;

	/**
	 * The logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The booking-restrictions mock.
	 *
	 * @var PostingRestrictionGuard&MockObject
	 */
	private PostingRestrictionGuard&MockObject $restrictions;

	/**
	 * Build the guard over a mocked object service.
	 *
	 * @param SalesInvoiceApprovalGuard|null $approvals    Approval guard.
	 * @param bool                           $brokenConfig Whether app config reads throw.
	 *
	 * @return RuleComplianceGuard
	 */
	private function guard(?SalesInvoiceApprovalGuard $approvals = null, bool $brokenConfig = false): RuleComplianceGuard {
		$this->objects = $this->createMock(ObjectServiceInterface::class);
		$this->objects->method('setRegister')->willReturnSelf();
		$this->objects->method('setSchema')->willReturnSelf();
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use ($brokenConfig): string {
				if ($brokenConfig === true) {
					throw new RuntimeException('config unreadable');
				}

				return $default;
			}
		);
		$this->restrictions = $this->createMock(PostingRestrictionGuard::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$balance = $this->createMock(BalanceGuard::class);
		$balance->method('isBalanced')->willReturn(true);

		return new RuleComplianceGuard(
			appConfig: $appConfig,
			logger: $this->logger,
			balanceGuard: $balance,
			objectService: $this->objects,
			restrictions: $this->restrictions,
			approvals: $approvals,
		);

	}//end guard()

	/**
	 * A store failure while loading an invoice denies the issue and logs it.
	 *
	 * @return void
	 */
	public function testInvoiceLoadFailureDeniesIssue(): void {
		$guard = $this->guard();
		$this->objects->method('find')->willThrowException(new RuntimeException('store down'));
		$this->logger->expects(self::once())->method('error')->with(
			'RuleComplianceGuard: invoice validation failed — denying issue (fail-closed)',
			['id' => 'ar-1', 'exception' => 'store down']
		);

		self::assertFalse($guard->validateInvoice('ar-1'));

	}//end testInvoiceLoadFailureDeniesIssue()

	/**
	 * An invoice that cannot be found is not issued.
	 *
	 * @return void
	 */
	public function testMissingInvoiceDeniesIssue(): void {
		$guard = $this->guard();
		$this->objects->method('find')->willReturn(null);
		$this->logger->expects(self::never())->method('error');

		self::assertFalse($guard->validateInvoice('ar-404'));

	}//end testMissingInvoiceDeniesIssue()

	/**
	 * An approval guard that answers false stops the issue before the rules.
	 *
	 * @return void
	 */
	public function testUnapprovedInvoiceIsNotIssued(): void {
		$approvals = $this->createMock(SalesInvoiceApprovalGuard::class);
		$approvals->expects(self::once())->method('canIssue')->with(['id' => 'ar-1'])->willReturn(false);
		$guard = $this->guard($approvals);
		$this->objects->expects(self::never())->method('find');

		self::assertFalse($guard->validateInvoice(['id' => 'ar-1']));

	}//end testUnapprovedInvoiceIsNotIssued()

	/**
	 * A store failure while loading a transaction denies the post and logs it.
	 *
	 * @return void
	 */
	public function testTransactionLoadFailureDeniesPost(): void {
		$guard = $this->guard();
		$this->objects->method('find')->willThrowException(new RuntimeException('store down'));
		$this->logger->expects(self::once())->method('error')->with(
			'RuleComplianceGuard: transaction validation failed — denying post (fail-closed)',
			['id' => 'gl-1', 'exception' => 'store down']
		);

		self::assertFalse($guard->validateTransaction('gl-1'));

	}//end testTransactionLoadFailureDeniesPost()

	/**
	 * A transaction without an id is never posted, nor are its lines read.
	 *
	 * @return void
	 */
	public function testTransactionWithoutIdIsNotPosted(): void {
		$guard = $this->guard();
		$this->objects->expects(self::never())->method('findAll');

		self::assertFalse($guard->validateTransaction(['state' => 'posted']));

	}//end testTransactionWithoutIdIsNotPosted()

	/**
	 * The rule names the guard logged for one transaction whose GLLine rows
	 * are the given findAll() answer.
	 *
	 * @param array<int,mixed> $rows The GLLine rows.
	 *
	 * @return string All logged warnings, joined.
	 */
	private function warningsForLines(array $rows): string {
		$guard = $this->guard();
		$this->objects->expects(self::once())->method('findAll')
			->with(['filters' => ['transactionId' => 'gl-1']])
			->willReturn($rows);
		$warnings = '';
		$this->logger->method('warning')->willReturnCallback(
			static function (string $message) use (&$warnings): void {
				$warnings .= $message . "\n";
			}
		);

		self::assertFalse($guard->validateTransaction(['id' => 'gl-1', 'postingDate' => '2026-01-31']));
		return $warnings;

	}//end warningsForLines()

	/**
	 * GLLine rows arrive as entities or junk: entities are serialised (an
	 * unbalanced entity line is judged unbalanced, a balanced pair is not)
	 * and junk rows are dropped.
	 *
	 * @return void
	 */
	public function testLineRowsAreSerialisedAndJunkDropped(): void {
		$debit = $this->createMock(ObjectEntityInterface::class);
		$debit->method('jsonSerialize')->willReturn(['id' => 'l-1', 'accountNumber' => '1000', 'side' => 'debit', 'amount' => 10.0]);
		$credit = $this->createMock(ObjectEntityInterface::class);
		$credit->method('jsonSerialize')->willReturn(['id' => 'l-2', 'accountNumber' => '8000', 'side' => 'credit', 'amount' => 10.0]);

		self::assertStringContainsString('violates ledger-double-entry-balance', $this->warningsForLines([$debit, 42]));
		self::assertStringNotContainsString('violates ledger-double-entry-balance', $this->warningsForLines([$debit, 'junk', $credit]));

	}//end testLineRowsAreSerialisedAndJunkDropped()

	/**
	 * A stored invoice is read through its entity; one that does not
	 * serialise to an array is treated as missing.
	 *
	 * @return void
	 */
	public function testStoredInvoiceIsSerialised(): void {
		$guard = $this->guard();
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('jsonSerialize')->willReturn('not-an-array');
		$this->objects->method('find')->willReturn($entity);
		$this->logger->expects(self::never())->method('error');

		self::assertFalse($guard->validateInvoice('ar-1'));

	}//end testStoredInvoiceIsSerialised()

	/**
	 * An unreadable jurisdiction falls back to NL rules with a warning.
	 *
	 * @return void
	 */
	public function testJurisdictionFallback(): void {
		$guard = $this->guard(null, true);
		$warnings = [];
		$this->logger->method('warning')->willReturnCallback(
			static function (string $message, array $context = []) use (&$warnings): void {
				$warnings[] = [$message, $context];
			}
		);

		$guard->validateInvoice(['id' => 'ar-1', 'administrationId' => 'adm-1']);

		self::assertContains(
			[
				'RuleComplianceGuard: the administration\'s jurisdiction could not be read; checking under NL rules',
				['administrationId' => 'adm-1', 'exception' => 'config unreadable'],
			],
			$warnings
		);

	}//end testJurisdictionFallback()
}//end class
