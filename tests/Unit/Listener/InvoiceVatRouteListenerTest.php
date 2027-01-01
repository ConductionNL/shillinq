<?php

/**
 * InvoiceVatRouteListenerTest — every sales invoice gets its VAT route on save.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/invoice-save-vat-route/tasks.md#task-4
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Shillinq\Listener\InvoiceVatRouteListener;
use OCA\Shillinq\Listener\PreSaveWrite;
use OCA\Shillinq\Service\ListenerSchemaResolver;
use OCA\Shillinq\Service\OssInvoiceRouter;
use OCA\Shillinq\Service\OssRateResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The four scenarios of the story, driven through the pre-save events.
 *
 * @spec openspec/changes/invoice-save-vat-route/specs/bookkeeping-btw-oss-eu/spec.md
 */
#[CoversClass(InvoiceVatRouteListener::class)]
#[UsesClass(PreSaveWrite::class)]
#[UsesClass(OssInvoiceRouter::class)]
final class InvoiceVatRouteListenerTest extends TestCase {

	/**
	 * Standard rates in force, per member state.
	 *
	 * @var array<string,float>
	 */
	private const STANDARD_RATES = ['FR' => 20.0, 'BE' => 21.0, 'ES' => 21.0];

	/**
	 * The listener, with the real router and a rate table instead of the EuVatRate register.
	 *
	 * @param string $schema The schema the saved object belongs to.
	 *
	 * @return InvoiceVatRouteListener
	 */
	private function listener(string $schema = 'ARInvoice'): InvoiceVatRouteListener {
		$resolver = $this->createMock(ListenerSchemaResolver::class);
		$resolver->method('matchesSchema')->willReturnCallback(
			static fn (object $entity, string $expectedSlug): bool => $expectedSlug === $schema
		);

		$rates = $this->createMock(OssRateResolver::class);
		$rates->method('isOssDestination')->willReturnCallback(
			static fn (string $countryCode): bool => isset(self::STANDARD_RATES[strtoupper($countryCode)])
		);
		$rates->method('isNonEuDestination')->willReturnCallback(
			static fn (string $countryCode): bool => in_array(strtoupper(trim($countryCode)), ['', 'NL', ...array_keys(self::STANDARD_RATES)], true) === false
		);
		$rates->method('resolve')->willReturnCallback(
			static fn (string $countryCode, string $rateCategory, string $invoiceDate): ?array => isset(self::STANDARD_RATES[$countryCode]) === false ? null : [
				'appliedVatRate' => self::STANDARD_RATES[$countryCode],
				'appliedRateCategory' => $rateCategory,
				'tedbRateVersion' => 'rate-'.$countryCode,
			]
		);

		return new InvoiceVatRouteListener(schemaResolver: $resolver, router: new OssInvoiceRouter(rateResolver: $rates), rates: $rates);
	}//end listener()

	/**
	 * An invoice object as OpenRegister hands it to a pre-save listener.
	 *
	 * @param array<string,mixed> $data The invoice.
	 *
	 * @return ObjectEntity
	 */
	private static function entity(array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setObject($data);
		$entity->setSchema('ARInvoice');
		$entity->setRegister('shillinq');
		return $entity;
	}//end entity()

	/**
	 * Save an invoice through the create event and return what would be stored.
	 *
	 * @param array<string,mixed> $data   The invoice.
	 * @param string              $schema The schema it belongs to.
	 *
	 * @return array<string,mixed>
	 */
	private function saved(array $data, string $schema = 'ARInvoice'): array {
		$entity = self::entity(data: $data);
		$this->listener(schema: $schema)->handle(new ObjectCreatingEvent($entity));
		return $entity->getObject();
	}//end saved()

	/**
	 * Scenario: ossContext is populated at save time (REQ-OSS-014).
	 *
	 * @return void
	 */
	public function testAConsumerInvoiceToFranceGetsItsOssContextOnSave(): void {
		$invoice = $this->saved(['customerType' => 'private', 'buyerCountryCode' => 'fr', 'invoiceDate' => '2026-06-15']);

		self::assertSame('oss', $invoice['vatRoute']);
		self::assertSame('FR', $invoice['ossContext']['destinationCountry']);
		self::assertSame(20.0, $invoice['ossContext']['appliedVatRate']);
		self::assertSame('standard', $invoice['ossContext']['appliedRateCategory']);
		self::assertSame('rate-FR', $invoice['ossContext']['tedbRateVersion']);
		self::assertTrue($invoice['ossContext']['ossEligible']);
		self::assertSame('2026-Q2', $invoice['ossContext']['ossReportingPeriod']);
		self::assertNull($invoice['vatRouteWarning']);
	}//end testAConsumerInvoiceToFranceGetsItsOssContextOnSave()

	/**
	 * Scenario: a validated B2B sale routes to ICP, not OSS (REQ-OSS-006).
	 *
	 * Without an ossContext the sale is not ossEligible, so the threshold counter does not move.
	 *
	 * @return void
	 */
	public function testAValidatedBelgianBusinessGoesToIcpWithoutOssContext(): void {
		$invoice = $this->saved(['customerType' => 'business', 'buyerCountryCode' => 'BE', 'buyerVatId' => 'BE0123456789', 'viesValidated' => true, 'invoiceDate' => '2026-06-15']);

		self::assertSame('icp', $invoice['vatRoute']);
		self::assertNull($invoice['ossContext']);
		self::assertNull($invoice['vatRouteWarning']);
	}//end testAValidatedBelgianBusinessGoesToIcpWithoutOssContext()

	/**
	 * Scenario: a missing VAT id is treated as B2C, with a warning (REQ-OSS-006).
	 *
	 * @return void
	 */
	public function testABelgianBusinessWithoutValidatedVatIdGoesToOssWithAWarning(): void {
		foreach ([['buyerVatId' => ''], ['buyerVatId' => 'BE0123456789', 'viesValidated' => false], ['buyerVatId' => ' ', 'viesValidated' => true]] as $vat) {
			$invoice = $this->saved(['customerType' => 'business', 'buyerCountryCode' => 'BE', 'invoiceDate' => '2026-03-31'] + $vat);

			self::assertSame('oss', $invoice['vatRoute']);
			self::assertSame('BE', $invoice['ossContext']['destinationCountry']);
			self::assertSame(21.0, $invoice['ossContext']['appliedVatRate']);
			self::assertSame('2026-Q1', $invoice['ossContext']['ossReportingPeriod']);
			self::assertSame(InvoiceVatRouteListener::RECLASSIFIED_WARNING, $invoice['vatRouteWarning']);
		}
	}//end testABelgianBusinessWithoutValidatedVatIdGoesToOssWithAWarning()

	/**
	 * Scenario: a domestic invoice is unchanged; it carries no ossContext.
	 *
	 * @return void
	 */
	public function testADutchInvoiceCarriesNoOssContext(): void {
		$invoice = $this->saved(['customerType' => 'private', 'buyerCountryCode' => 'NL', 'invoiceDate' => '2026-06-15', 'grossAmount' => 121.0]);

		self::assertSame('domestic', $invoice['vatRoute']);
		self::assertNull($invoice['ossContext']);
		self::assertSame(121.0, $invoice['grossAmount']);
	}//end testADutchInvoiceCarriesNoOssContext()

	/**
	 * Scenario: a sale to a customer outside the EU is an export and carries no ossContext.
	 *
	 * @return void
	 */
	public function testASaleOutsideTheEuIsAnExportWithoutOssContext(): void {
		$invoice = $this->saved(['customerType' => 'private', 'buyerCountryCode' => 'US', 'invoiceDate' => '2026-06-15', 'grossAmount' => 100.0]);

		self::assertSame('export', $invoice['vatRoute']);
		self::assertNull($invoice['ossContext']);
		self::assertNull($invoice['vatRouteWarning']);
		self::assertSame(100.0, $invoice['grossAmount']);
	}//end testASaleOutsideTheEuIsAnExportWithoutOssContext()

	/**
	 * An update that moves the buyer home drops the ossContext the earlier save wrote.
	 *
	 * @return void
	 */
	public function testAnUpdateRoutesTheNewVersion(): void {
		$old = self::entity(['customerType' => 'private', 'buyerCountryCode' => 'FR', 'ossContext' => ['destinationCountry' => 'FR']]);
		$new = self::entity(['customerType' => 'private', 'buyerCountryCode' => 'NL', 'ossContext' => ['destinationCountry' => 'FR'], 'invoiceDate' => '2026-06-15']);
		$this->listener()->handle(new ObjectUpdatingEvent($new, $old));

		self::assertSame('domestic', $new->getObject()['vatRoute']);
		self::assertNull($new->getObject()['ossContext']);
		self::assertSame('FR', $old->getObject()['ossContext']['destinationCountry']);
	}//end testAnUpdateRoutesTheNewVersion()

	/**
	 * The older Invoice schema, with b2c and a place-of-supply country, is routed the same way.
	 *
	 * @return void
	 */
	public function testTheInvoiceSchemaIsRoutedToo(): void {
		$invoice = $this->saved(['customerType' => 'b2c', 'placeOfSupplyCountry' => 'ES', 'invoiceDate' => '2026-11-02'], 'Invoice');

		self::assertSame('oss', $invoice['vatRoute']);
		self::assertSame('ES', $invoice['ossContext']['destinationCountry']);
		self::assertSame('2026-Q4', $invoice['ossContext']['ossReportingPeriod']);
	}//end testTheInvoiceSchemaIsRoutedToo()

	/**
	 * A webshop invoice keeps the route its invoicer decided, and an invoice without a country is left alone.
	 *
	 * @return void
	 */
	public function testWebshopInvoicesAndInvoicesWithoutCountryAreLeftAsTheyAre(): void {
		$webshop = ['buyerCountryCode' => 'FR', 'webshop' => ['vatRoute' => 'oss'], 'ossContext' => ['appliedVatRate' => 5.5]];
		self::assertSame($webshop, $this->saved($webshop));

		$noCountry = ['customerType' => 'private', 'invoiceDate' => '2026-06-15'];
		self::assertSame($noCountry, $this->saved($noCountry));
	}//end testWebshopInvoicesAndInvoicesWithoutCountryAreLeftAsTheyAre()

	/**
	 * Objects of other schemas are not touched.
	 *
	 * @return void
	 */
	public function testOtherSchemasAreUntouched(): void {
		$data = ['customerType' => 'private', 'buyerCountryCode' => 'FR', 'invoiceDate' => '2026-06-15'];
		self::assertSame($data, $this->saved($data, 'Quote'));
	}//end testOtherSchemasAreUntouched()

	/**
	 * A sale whose rate is not in the table still names destination and period, without a rate.
	 *
	 * @return void
	 */
	public function testAMissingRateLeavesTheRateEmptyButKeepsTheSaleOnTheReturn(): void {
		$rates    = $this->createMock(OssRateResolver::class);
		$rates->method('isOssDestination')->willReturn(true);
		$rates->method('resolve')->willReturn(null);
		$resolver = $this->createMock(ListenerSchemaResolver::class);
		$resolver->method('matchesSchema')->willReturn(true);
		$listener = new InvoiceVatRouteListener(schemaResolver: $resolver, router: new OssInvoiceRouter(rateResolver: $rates), rates: $rates);

		$routed = $listener->routed(['customerType' => 'private', 'buyerCountryCode' => 'DE', 'invoiceDate' => '2026-08-01']);

		self::assertNull($routed['ossContext']['appliedVatRate']);
		self::assertSame('DE', $routed['ossContext']['destinationCountry']);
		self::assertSame('2026-Q3', $routed['ossContext']['ossReportingPeriod']);
	}//end testAMissingRateLeavesTheRateEmptyButKeepsTheSaleOnTheReturn()

	/**
	 * Reporting periods follow the calendar quarter; a malformed date has none.
	 *
	 * @return void
	 */
	public function testReportingPeriod(): void {
		self::assertSame('2026-Q1', InvoiceVatRouteListener::reportingPeriod(invoiceDate: '2026-01-01'));
		self::assertSame('2026-Q3', InvoiceVatRouteListener::reportingPeriod(invoiceDate: '2026-09-30'));
		self::assertSame('2027-Q4', InvoiceVatRouteListener::reportingPeriod(invoiceDate: '2027-12-31'));
		self::assertNull(InvoiceVatRouteListener::reportingPeriod(invoiceDate: ''));
		self::assertNull(InvoiceVatRouteListener::reportingPeriod(invoiceDate: '2026-13-01'));
	}//end testReportingPeriod()
}//end class
