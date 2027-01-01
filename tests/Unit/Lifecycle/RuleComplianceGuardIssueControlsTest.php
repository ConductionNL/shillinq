<?php

/**
 * RuleComplianceGuard on ARInvoice.issue under sales-invoice-issue-controls.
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
 * @spec openspec/changes/archive/2026-11-24-sales-invoice-issue-controls/tasks.md#task-2.2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Lifecycle;

use OCA\Shillinq\Lifecycle\BalanceGuard;
use OCA\Shillinq\Lifecycle\LedgerPostingRegistration;
use OCA\Shillinq\Lifecycle\PostingRestrictionGuard;
use OCA\Shillinq\Lifecycle\RegisterRequiresGuardAdapter;
use OCA\Shillinq\Lifecycle\RuleComplianceGuard;
use OCA\Shillinq\Lifecycle\SalesInvoiceApprovalGuard;
use OCA\Shillinq\Lifecycle\VatPreconditionGuard;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Service\Tax\ReverseChargeNotice;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\Shillinq\Support\RegisterSlug;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * REQ-SIIC-001 and REQ-SIIC-003 at the one `requires` of ARInvoice.issue.
 */
#[CoversClass(\OCA\Shillinq\Lifecycle\RuleComplianceGuard::class)]
#[UsesClass(\OCA\Shillinq\Lifecycle\SalesInvoiceApprovalGuard::class)]
#[UsesClass(\OCA\Shillinq\Lifecycle\VatPreconditionGuard::class)]
#[UsesClass(\OCA\Shillinq\Lifecycle\VatPreconditionRun::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectRows::class)]
#[UsesClass(\OCA\Shillinq\Lifecycle\Action\AssignInvoiceNumberAction::class)]
#[UsesClass(\OCA\Shillinq\Lifecycle\RegisterRequiresGuardAdapter::class)]
#[UsesClass(\OCA\Shillinq\Lifecycle\LedgerPostingRegistration::class)]
#[UsesClass(\OCA\Shillinq\Lifecycle\BalanceGuard::class)]
#[UsesClass(\OCA\Shillinq\Lifecycle\PostingRestrictionGuard::class)]
#[UsesClass(\OCA\Shillinq\Standards\RuleEngine::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectIdentifier::class)]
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
#[UsesClass(\OCA\Shillinq\Standards\Support\VatIdShape::class)]
#[UsesClass(RegisterSlug::class)]
class RuleComplianceGuardIssueControlsTest extends TestCase {
	/**
	 * The warnings the guard logged.
	 *
	 * @var array<int, string>
	 */
	private array $warnings = [];

	/**
	 * The guard over Adviesbureau Van Dijk (threshold EUR 10,000) and the given stored invoices.
	 *
	 * @param array<int, array<string, mixed>> $invoices The stored ARInvoice rows.
	 * @param array<int, array<string, mixed>> $lines    The stored InvoiceLine rows.
	 *
	 * @return RuleComplianceGuard The guard.
	 */
	private function guard(array $invoices, array $lines = []): RuleComplianceGuard {
		$store = new InMemoryObjectServiceStub(
			data: [
				'Administration' => [['id' => 'adm-vd', 'salesInvoiceApprovalThreshold' => 10000]],
				'ARInvoice' => $invoices,
				'InvoiceLine' => $lines,
			]
		);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(static fn (string $app, string $key, string $default = ''): string => $default);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(function (string $message): void {
			$this->warnings[] = $message;
		});
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($store);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));
		$location = $this->createMock(RegisterLocation::class);
		$location->method('getRegisterSlug')->willReturn('shillinq');

		return new RuleComplianceGuard(
			appConfig: $appConfig,
			logger: $logger,
			balanceGuard: new BalanceGuard($container, $appConfig, $this->createMock(LoggerInterface::class)),
			objectService: $store,
			restrictions: new PostingRestrictionGuard($appConfig, $store, $l10n),
			approvals: new SalesInvoiceApprovalGuard(objectService: $store, registerLocation: $location, userSession: $this->createMock(IUserSession::class)),
			vat: new VatPreconditionGuard(appConfig: $appConfig, logger: $logger, objectService: $store)
		);
	}//end guard()

	/**
	 * An invoice of the given total, as the issue passes it.
	 *
	 * @param float                $net   The amount excluding VAT.
	 * @param array<string, mixed> $extra Fields to add.
	 *
	 * @return array<string, mixed>
	 */
	private function invoice(float $net, array $extra = []): array {
		return array_merge(
			[
				'id' => 'ar-1', 'administrationId' => 'adm-vd', 'invoiceDate' => '2026-06-30', 'currency' => 'EUR', 'customerId' => 'cust-1',
				'netAmount' => $net, 'vatAmount' => round($net * 0.21, 2), 'grossAmount' => round($net * 1.21, 2), 'lifecycleState' => 'issued',
			],
			$extra
		);
	}//end invoice()

	/**
	 * Pressing Issue on the EUR 24,200 draft is refused with the request to ask for approval.
	 *
	 * @return void
	 */
	public function testIssuingALargeDraftIsRefusedWithTheApprovalMessage(): void {
		$invoice = $this->invoice(net: 20000.0);
		$guard = $this->guard(invoices: [array_merge($invoice, ['lifecycleState' => 'draft'])]);
		[, $method, $message] = LedgerPostingRegistration::GUARDS['OCA\Shillinq\Lifecycle\RuleComplianceGuard::validateInvoice'];
		$adapter = new RegisterRequiresGuardAdapter($guard, $method, $message, $this->createMock(LoggerInterface::class));

		$result = $adapter->check($invoice, 'issue', 'j.devries');

		$this->assertFalse($result->isAllowed());
		$this->assertSame(SalesInvoiceApprovalGuard::MESSAGE_NEEDS_APPROVAL, $result->getMessage());
	}//end testIssuingALargeDraftIsRefusedWithTheApprovalMessage()

	/**
	 * Once approved the same invoice reaches the rule check like any other.
	 *
	 * @return void
	 */
	/**
	 * A reverse-charged invoice without the buyer's VAT number is refused with that reason,
	 * not with the general mandatory-rule message (REQ-ICR-001).
	 *
	 * @return void
	 */
	public function testAReverseChargeWithoutTheBuyersVatNumberIsRefusedByName(): void {
		$line = ['lineId' => '1', 'quantity' => 1, 'netPrice' => 1000, 'netAmount' => 1000, 'vatCategory' => 'K', 'vatRate' => 0];
		$invoice = $this->invoice(net: 1000.0, extra: ['vatAmount' => 0, 'grossAmount' => 1000.0, 'invoiceLines' => [$line]]);
		$guard = $this->guard(invoices: [array_merge($invoice, ['lifecycleState' => 'draft'])]);
		[, $method, $message] = LedgerPostingRegistration::GUARDS['OCA\Shillinq\Lifecycle\RuleComplianceGuard::validateInvoice'];
		$adapter = new RegisterRequiresGuardAdapter(
			guard: $guard,
			method: $method,
			denyMessage: $message,
			logger: $this->createMock(type: LoggerInterface::class)
		);

		$refused = $adapter->check($invoice, 'issue', 'j.devries');
		$this->assertFalse(condition: $refused->isAllowed());
		$this->assertSame(expected: ReverseChargeNotice::MISSING_VAT_NUMBER, actual: $refused->getMessage());

		$withNumber = $adapter->check(array_merge($invoice, ['buyerVatId' => 'BE0123456749']), 'issue', 'j.devries');
		$this->assertNotSame(expected: ReverseChargeNotice::MISSING_VAT_NUMBER, actual: $withNumber->getMessage());
	}//end testAReverseChargeWithoutTheBuyersVatNumberIsRefusedByName()

	/**
	 * Scenario: issuing a non-compliant invoice is blocked. An invoice whose total with VAT is not
	 * its net amount plus its VAT is refused, and BR-CO-15 is the rule that names it; the same
	 * invoice with a total that adds up does not break that rule.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-rule-engine/spec.md#scenario-issuing-a-non-compliant-invoice-is-blocked
	 */
	public function testAnInvoiceWhoseTotalDoesNotAddUpIsNotIssued(): void {
		$invoice = $this->invoice(net: 100.0, extra: ['invoiceNumber' => '2026-0042']);
		$this->guard(invoices: [$invoice])->validateInvoice($invoice);
		$brCo15 = static fn (string $w): bool => str_contains($w, 'en16931-br-co-15');
		$this->assertSame(expected: [], actual: array_values(array_filter($this->warnings, $brCo15)));

		$this->warnings = [];
		$wrongTotal     = array_merge($invoice, ['grossAmount' => 130.0]);

		$this->assertFalse(condition: $this->guard(invoices: [$wrongTotal])->validateInvoice($wrongTotal));
		$this->assertCount(expectedCount: 1, haystack: array_filter($this->warnings, $brCo15));
	}//end testAnInvoiceWhoseTotalDoesNotAddUpIsNotIssued()

	public function testAnApprovedLargeInvoiceReachesTheRuleCheck(): void {
		$invoice = $this->invoice(net: 20000.0, extra: ['invoiceNumber' => '2026-0042']);

		$allowed = $this->guard(invoices: [array_merge($invoice, ['lifecycleState' => 'approved'])])->validateInvoice($invoice);

		// No approval refusal was thrown; the verdict is the rule engine's, which logged its findings.
		$this->assertFalse($allowed);
		$this->assertNotEmpty(array_filter($this->warnings, static fn (string $w): bool => str_contains($w, 'en16931-br-07')));
	}//end testAnApprovedLargeInvoiceReachesTheRuleCheck()

	/**
	 * A line at a rate its service category forbids stops the issue before the rule check (REQ-VAT-002).
	 *
	 * @return void
	 */
	public function testALineAtAForbiddenVatRateRefusesTheIssue(): void {
		$invoice = $this->invoice(net: 100.0, extra: ['invoiceNumber' => '2026-0043']);
		$lines = [['id' => 'l-1', 'invoiceId' => 'ar-1', 'serviceCategory' => 'exempt', 'vatRate' => 21]];

		$allowed = $this->guard(invoices: [$invoice], lines: $lines)->validateInvoice($invoice);

		$this->assertFalse($allowed);
		$this->assertEmpty(array_filter($this->warnings, static fn (string $w): bool => str_contains($w, 'en16931-br-07')));
		$this->assertNotEmpty(array_filter($this->warnings, static fn (string $w): bool => str_contains($w, 'does not permit vatRate')));
	}//end testALineAtAForbiddenVatRateRefusesTheIssue()

	/**
	 * An ordinary 9% goods line and a missing VATGLAccounts row do not block the issue: the verdict is the rule engine's.
	 *
	 * @return void
	 */
	public function testANinePercentGoodsLineWithoutVatGlAccountsReachesTheRuleCheck(): void {
		$invoice = $this->invoice(net: 100.0, extra: ['invoiceNumber' => '2026-0044']);
		$lines = [['id' => 'l-1', 'invoiceId' => 'ar-1', 'vatRate' => 9]];

		$this->guard(invoices: [$invoice], lines: $lines)->validateInvoice($invoice);

		$this->assertEmpty(array_filter($this->warnings, static fn (string $w): bool => str_contains($w, 'does not permit vatRate')));
		$this->assertNotEmpty(array_filter($this->warnings, static fn (string $w): bool => str_contains($w, 'VAT GL accounts not configured')));
	}//end testANinePercentGoodsLineWithoutVatGlAccountsReachesTheRuleCheck()

	/**
	 * A draft without a number is judged as numbered: the issue's first action numbers it.
	 *
	 * @return void
	 */
	public function testADraftWithoutANumberIsJudgedAsNumbered(): void {
		$stored = [array_merge($this->invoice(net: 1000.0), ['lifecycleState' => 'draft'])];
		$withNumber = $this->guard(invoices: $stored)->validateInvoice($this->invoice(net: 1000.0, extra: ['invoiceNumber' => '2026-0042']));
		$numberedWarnings = $this->warnings;
		$this->warnings = [];

		$withoutNumber = $this->guard(invoices: $stored)->validateInvoice($this->invoice(net: 1000.0));

		$this->assertSame($withNumber, $withoutNumber);
		$this->assertNotEmpty($numberedWarnings);
		$this->assertSame($numberedWarnings, $this->warnings);
		$this->assertSame([], array_filter($this->warnings, static fn (string $w): bool => str_contains($w, 'br-02') || str_contains($w, 'art226-2')));
	}//end testADraftWithoutANumberIsJudgedAsNumbered()

	/**
	 * A self-billed invoice without the customer's number still fails the number rules.
	 *
	 * @return void
	 */
	public function testASelfBilledInvoiceWithoutANumberIsRefused(): void {
		$stored = [array_merge($this->invoice(net: 1000.0), ['lifecycleState' => 'draft'])];

		$allowed = $this->guard(invoices: $stored)->validateInvoice($this->invoice(net: 1000.0, extra: ['selfBilled' => true, 'selfBillingMention' => 'Factuur uitgereikt door afnemer']));

		$this->assertFalse($allowed);
		$this->assertNotEmpty(array_filter($this->warnings, static fn (string $w): bool => str_contains($w, 'en16931-br-02')));
	}//end testASelfBilledInvoiceWithoutANumberIsRefused()
}//end class
