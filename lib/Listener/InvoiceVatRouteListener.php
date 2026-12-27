<?php

/**
 * InvoiceVatRouteListener — give every sales invoice its EU VAT route when it
 * is saved, not only the ones a webshop order produced.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * An invoice for a customer in another EU member state belongs on the OSS
 * return (a consumer, or a business without a validated VAT id) or on the ICP
 * statement (a business with a validated VAT id). OssInvoiceRouter makes that
 * decision; until now only the webshop invoicer asked it, so an invoice typed
 * in by a bookkeeper never got an `ossContext` and never reached the OSS
 * return or the threshold counter (REQ-OSS-006, REQ-OSS-014).
 *
 * This listener runs on OpenRegister's pre-save events for the ARInvoice and
 * Invoice schemas and writes the route into the object before it is stored:
 * `vatRoute`, the `ossContext` of an OSS sale (null otherwise) and
 * `vatRouteWarning` when a missing VAT id forced a business sale into OSS. It
 * reads only what the invoice carries: the VIES check is stored on the invoice
 * (`viesValidated`) and is not repeated inside the user's write.
 *
 * @category Listener
 * @package  OCA\Shillinq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/invoice-save-vat-route/tasks.md#task-2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Listener;

use OCA\Shillinq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Shillinq\Kernel\Contracts\OssRateResolverInterface;
use OCA\Shillinq\Service\OssInvoiceRouter;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

/**
 * Write the VAT route (domestic, ICP or OSS) into a sales invoice on save.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/bookkeeping-btw-oss-eu/spec.md
 */
class InvoiceVatRouteListener implements IEventListener {

	/**
	 * The schemas whose objects are sales invoices.
	 *
	 * @var list<string>
	 */
	private const INVOICE_SCHEMAS = ['ARInvoice', 'Invoice'];

	/**
	 * The text a bookkeeper sees when a business sale was treated as a consumer sale.
	 *
	 * @var string
	 */
	public const RECLASSIFIED_WARNING = 'The customer has no validated VAT id, so this sale is treated as a consumer sale and goes on the OSS return.';

	/**
	 * Constructor.
	 *
	 * @param ListenerSchemaResolverInterface $schemaResolver Tells whether a saved object is a sales invoice.
	 * @param OssInvoiceRouter                $router         Decides domestic, ICP or OSS.
	 * @param OssRateResolverInterface        $rates          The destination country's rate in force.
	 */
	public function __construct(
		private readonly ListenerSchemaResolverInterface $schemaResolver,
		private readonly OssInvoiceRouter $router,
		private readonly OssRateResolverInterface $rates,
	) {
	}//end __construct()

	/**
	 * Route an incoming sales invoice and write the result into it.
	 *
	 * @param Event $event An ObjectCreatingEvent or ObjectUpdatingEvent.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-btw-oss-eu/spec.md
	 */
	public function handle(Event $event): void {
		$write  = new PreSaveWrite();
		$entity = $write->incomingEntity(event: $event);
		if ($entity === null || $this->isInvoice(entity: $entity) === false || method_exists($entity, 'setObject') === false) {
			return;
		}

		$routed = $this->routed(invoice: $write->payload(entity: $entity));
		if ($routed !== null) {
			$entity->setObject($routed);
		}
	}//end handle()

	/**
	 * The invoice with its VAT route written in, or null when it is left as it is.
	 *
	 * A webshop invoice already carries the route its invoicer decided per
	 * order line, and an invoice without a buyer country cannot be routed.
	 *
	 * @param array<string,mixed> $invoice The invoice as it is being saved.
	 *
	 * @return array<string,mixed>|null
	 *
	 * @spec openspec/specs/bookkeeping-btw-oss-eu/spec.md
	 */
	public function routed(array $invoice): ?array {
		$country = self::destinationCountry(invoice: $invoice);
		if ($country === '' || isset($invoice['webshop']['vatRoute']) === true) {
			return null;
		}

		$decision = $this->router->route(
			customerType: self::customerType(invoice: $invoice),
			destinationCountry: $country,
			vatValidationStatus: self::vatValidationStatus(invoice: $invoice)
		);

		return $this->withRoute(invoice: $invoice, decision: $decision, country: $country);
	}//end routed()

	/**
	 * Write a routing decision into the invoice: the route, an OSS sale's context and its warning.
	 *
	 * @param array<string,mixed> $invoice  The invoice as it is being saved.
	 * @param array<string,mixed> $decision OssInvoiceRouter::route()'s answer.
	 * @param string              $country  The destination member state.
	 *
	 * @return array<string,mixed>
	 */
	private function withRoute(array $invoice, array $decision, string $country): array {
		$invoice['vatRoute']        = (string)($decision['route'] ?? 'domestic');
		$invoice['ossContext']      = null;
		$invoice['vatRouteWarning'] = null;
		if ($invoice['vatRoute'] !== 'oss') {
			return $invoice;
		}

		$invoice['ossContext'] = $this->ossContext(country: $country, invoiceDate: (string)($invoice['invoiceDate'] ?? ''));
		if (($decision['warning'] ?? null) !== null) {
			$invoice['vatRouteWarning'] = self::RECLASSIFIED_WARNING;
		}

		return $invoice;
	}//end withRoute()

	/**
	 * Whether the saved object is one of the sales-invoice schemas.
	 *
	 * @param object $entity The object being saved.
	 *
	 * @return bool
	 */
	private function isInvoice(object $entity): bool {
		foreach (self::INVOICE_SCHEMAS as $slug) {
			if ($this->schemaResolver->matchesSchema(entity: $entity, expectedSlug: $slug) === true) {
				return true;
			}
		}

		return false;
	}//end isInvoice()

	/**
	 * The OSS context of a sale to another member state, at its standard rate.
	 *
	 * Without a rate in force on the invoice date the context still names the
	 * destination and period, with no rate, so the gap shows on the OSS return
	 * instead of the sale disappearing from it.
	 *
	 * @param string $country     ISO 3166-1 alpha-2 destination member state.
	 * @param string $invoiceDate The invoice date, YYYY-MM-DD.
	 *
	 * @return array<string,mixed>
	 */
	private function ossContext(string $country, string $invoiceDate): array {
		$rate    = $this->rates->resolve(countryCode: $country, rateCategory: 'standard', invoiceDate: $invoiceDate);
		$applied = null;
		if ($rate !== null) {
			$applied = (float)$rate['appliedVatRate'];
		}

		return [
			'destinationCountry' => $country,
			'appliedVatRate' => $applied,
			'appliedRateCategory' => (string)($rate['appliedRateCategory'] ?? 'standard'),
			'tedbRateVersion' => (string)($rate['tedbRateVersion'] ?? ''),
			'ossEligible' => true,
			'ossReportingPeriod' => self::reportingPeriod(invoiceDate: $invoiceDate),
		];
	}//end ossContext()

	/**
	 * The calendar quarter an invoice date falls in, as YYYY-Qn.
	 *
	 * @param string $invoiceDate The invoice date, YYYY-MM-DD.
	 *
	 * @return string|null Null when the date is not a YYYY-MM-DD date.
	 *
	 * @spec openspec/specs/bookkeeping-btw-oss-eu/spec.md
	 */
	public static function reportingPeriod(string $invoiceDate): ?string {
		if (preg_match('/^(\d{4})-(\d{2})/', $invoiceDate, $match) !== 1 || (int)$match[2] < 1 || (int)$match[2] > 12) {
			return null;
		}

		return sprintf('%s-Q%d', $match[1], (int)ceil((int)$match[2] / 3));
	}//end reportingPeriod()

	/**
	 * The buyer's country, upper case.
	 *
	 * @param array<string,mixed> $invoice The invoice.
	 *
	 * @return string Empty when the invoice names none.
	 */
	private static function destinationCountry(array $invoice): string {
		foreach (['buyerCountryCode', 'placeOfSupplyCountry'] as $field) {
			$country = strtoupper(trim((string)($invoice[$field] ?? '')));
			if ($country !== '') {
				return $country;
			}
		}

		return '';
	}//end destinationCountry()

	/**
	 * The router's customer type: b2b for a business, b2c for anyone else.
	 *
	 * ARInvoice says business or private; older Invoice objects say b2b or b2c.
	 *
	 * @param array<string,mixed> $invoice The invoice.
	 *
	 * @return string
	 */
	private static function customerType(array $invoice): string {
		$type = strtolower(trim((string)($invoice['customerType'] ?? '')));
		if ($type === 'business' || $type === 'b2b') {
			return 'b2b';
		}

		return 'b2c';
	}//end customerType()

	/**
	 * The stored VIES verdict of the buyer's VAT id: valid, or empty.
	 *
	 * @param array<string,mixed> $invoice The invoice.
	 *
	 * @return string
	 */
	private static function vatValidationStatus(array $invoice): string {
		if (($invoice['viesValidated'] ?? false) === true && trim((string)($invoice['buyerVatId'] ?? 'set')) !== '') {
			return 'valid';
		}

		return '';
	}//end vatValidationStatus()
}//end class
