<?php

/**
 * Unit tests for small helpers of the financial document, flux, billing and lease services.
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
 * @spec openspec/specs/bookkeeping-lease-reassessment/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\BillableInvoiceRecords;
use OCA\Shillinq\Service\FinancialDocumentRows;
use OCA\Shillinq\Service\FluxService;
use OCA\Shillinq\Service\LeaseEventRequest;
use OCA\Shillinq\Service\VATCalculationService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for FinancialDocumentRows::kindOf, FluxService::sumAttributionsCents,
 * BillableInvoiceRecords::centsOf and LeaseEventRequest::triggerOr.
 */
class DocumentKindAndSumsTest extends TestCase {

	/**
	 * Cases: [schema, document, expected kind].
	 *
	 * @return array<string, array{0: string, 1: array<string, mixed>, 2: string}>
	 */
	public static function kinds(): array {
		return [
			'quote'                        => ['Quote', [], 'quote'],
			'payment request'              => ['PaymentRequest', [], 'payment-request'],
			'inbound payable'              => ['InboundPayable', [], 'payout'],
			'credit note on an invoice'    => ['ARInvoice', ['invoiceType' => 'credit-note'], 'credit-note'],
			'plain invoice'                => ['ARInvoice', ['invoiceType' => 'standard'], 'invoice'],
			'invoice without a type'       => ['ARInvoice', [], 'invoice'],
			'the schema wins over the type' => ['Quote', ['invoiceType' => 'credit-note'], 'quote'],
		];
	}//end kinds()

	/**
	 * The kind comes from the schema, else from the invoice type.
	 *
	 * @param string               $schema   The schema.
	 * @param array<string, mixed> $document The document.
	 * @param string               $expected The kind.
	 *
	 * @return void
	 */
	#[DataProvider('kinds')]
	public function testKindOf(string $schema, array $document, string $expected): void {
		$this->assertSame(expected: $expected, actual: (new FinancialDocumentRows())->kindOf($schema, $document));
	}//end testKindOf()

	/**
	 * The attributions add up their contribution cents; a missing or textual value counts as its integer.
	 *
	 * @return void
	 */
	public function testAttributionsSumTheirContributionCents(): void {
		$flux = new FluxService(
			appConfig: $this->createMock(originalClassName: IAppConfig::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			objectService: $this->createMock(originalClassName: ObjectServiceInterface::class)
		);

		$this->assertSame(expected: 0, actual: $flux->sumAttributionsCents([]));
		$this->assertSame(
			expected: 1100,
			actual: $flux->sumAttributionsCents([['contributionCents' => 1000], ['contributionCents' => '250'], ['contributionCents' => -150], ['other' => 5]])
		);
	}//end testAttributionsSumTheirContributionCents()

	/**
	 * An invoice field in euros becomes whole cents, rounded; a missing field is zero.
	 *
	 * @return void
	 */
	public function testCentsOfTurnsEurosIntoCents(): void {
		$records = new BillableInvoiceRecords(vat: $this->createMock(originalClassName: VATCalculationService::class));

		$this->assertSame(expected: 12100, actual: $records->centsOf(['totalInclVat' => 121.0], 'totalInclVat'));
		$this->assertSame(expected: 1999, actual: $records->centsOf(['totalInclVat' => '19.99'], 'totalInclVat'));
		$this->assertSame(expected: -500, actual: $records->centsOf(['totalInclVat' => -5], 'totalInclVat'));
		$this->assertSame(expected: 0, actual: $records->centsOf([], 'totalInclVat'));
	}//end testCentsOfTurnsEurosIntoCents()

	/**
	 * The trigger description is the reason when given, else the event's default.
	 *
	 * @return void
	 */
	public function testTheTriggerDescriptionOverridesTheDefault(): void {
		$given = new LeaseEventRequest(leaseContractId: 'l-1', administrationId: 'adm', triggerDescription: 'Index change', approver: 'bob');
		$none  = new LeaseEventRequest(leaseContractId: 'l-1', administrationId: 'adm', triggerDescription: '', approver: 'bob');

		$this->assertSame(expected: 'Index change', actual: $given->triggerOr('Lease modification'));
		$this->assertSame(expected: 'Lease modification', actual: $none->triggerOr('Lease modification'));
	}//end testTheTriggerDescriptionOverridesTheDefault()
}//end class
