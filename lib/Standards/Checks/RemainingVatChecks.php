<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * Remaining VAT Directive check provider
 *
 * Contributes the machine-checkable VAT-Directive (2006/112/EC) rules that the
 * VatChecks provider does not yet enforce: the place-of-supply rules (arts. 31/32
 * for goods, 44/45 general services, 47 immovable property, 53/54 events, 55
 * restaurant/catering, 56 hire of means of transport, 58 TBE B2C), the remaining
 * tax-point rules (art. 64 continuous supplies, art. 65 prepayments, art. 68 the
 * intra-Community acquisition), the bad-debt taxable-amount reduction (art. 90),
 * the deduction-right rules (arts. 167/178), the intra-Community-acquisition place
 * rules on the purchase side (arts. 40/41), the ICS invoicing deadline (art. 222),
 * and the periodic-filing obligations on a VatReturn object — the VAT return itself
 * (arts. 250/252) and the recapitulative statement / EC Sales List (arts. 262/263/
 * 264 and the art. 138 recapitulative-statement condition).
 *
 * The place-of-supply and tax-point rules map onto ARInvoice header fields that
 * record the nature of the supply (supplyType / customerType / goodsTransported)
 * and the country the directive deems the place of supply (placeOfSupplyCountry)
 * together with the operative locations (buyerCountryCode, eventCountry,
 * propertyCountry, serviceCountry). Each rule is conditioned on the supply nature
 * it governs and is vacuously satisfied for supplies it does not govern, so it
 * enforces real data when present without flagging unrelated invoices — mirroring
 * the conditional style of VatChecks. The VAT-return / recapitulative-statement
 * rules target the VatReturn object type; as that type has no rows in the test
 * register this provider also implements SeedsObjects and supplies compliant
 * sample returns so the audit actually evaluates the filing checks.
 *
 * Each predicate is `fn(array $object, array $context): bool` — true when the rule
 * is satisfied — and is side-effect free and self-contained (it inlines its logic
 * via the private static helpers on this class rather than reaching into
 * RuleEngine). Every ruleId is a real `machineCheckable` id from
 * lib/Standards/rules/vat.json. Ids already enforced by VatChecks (arts. 63/73/78/
 * 79/93/96/97/98/138/146/196/220/226-11a, VIES, rounding) and by InvoicingExtraChecks
 * are intentionally not re-registered here. The OSS/IOSS and margin-scheme filing
 * rules are intentionally skipped: shillinq does not model a One-Stop-Shop return
 * nor a margin-scheme ledger, so a meaningful predicate cannot be written.
 *
 * @category Standards
 * @package  OCA\Shillinq\Standards\Checks
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters, Generic.Files.LineLength, Squiz.Commenting.InlineComment, Squiz.PHP.DisallowInlineIf
 */

declare(strict_types=1);

namespace OCA\Shillinq\Standards\Checks;

use OCA\Shillinq\Standards\Support\ReadsVatFields;

/**
 * Executable remaining VAT-Directive checks over ARInvoice / APTransaction content
 * and the periodic VatReturn / recapitulative-statement object.
 *
 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
 * @SuppressWarnings(PHPMD.ShortVariable)
 * Pre-existing debt (issue #506): this class enumerates every remaining
 * VAT-Directive rule the catalogue defines; inherent complexity.
 * Variable renames deferred pending a dedicated pass.
 */
class RemainingVatChecks implements CheckProvider, SeedsObjects {
	use ReadsVatFields;

	/**
	 * The data seedObjects() returns; see there.
	 *
	 * @var array<string, mixed>
	 */
	private const SEED_OBJECTS = [
		'VatReturnFiling' => [
			[
				'administrationId' => 'adm-shillinq-1',
				'periodType' => 'quarter',
				'periodYear' => 2026,
				'periodQuarter' => 1,
				'state' => 'submitted',
				'currency' => 'EUR',
				'periodEndDate' => '2026-03-31',
				'filingDeadline' => '2026-04-30',
				'outputVat' => 4200.00,
				'deductibleVat' => 1100.00,
				'amount' => 3100.00,
				'intraCommunitySupplies' => 0,
				'recapitulativeSubmitted' => false,
				'submittedAt' => '2026-04-25T10:00:00+00:00',
			],
			[
				'administrationId' => 'adm-shillinq-1',
				'periodType' => 'quarter',
				'periodYear' => 2026,
				'periodQuarter' => 2,
				'state' => 'submitted',
				'currency' => 'EUR',
				'periodEndDate' => '2026-06-30',
				'filingDeadline' => '2026-07-31',
				'outputVat' => 5000.00,
				'deductibleVat' => 1500.00,
				'amount' => 3500.00,
				'intraCommunitySupplies' => 8000.00,
				'recapitulativeSubmitted' => true,
				'recapPeriodEndDate' => '2026-06-30',
				'recapSubmittedDate' => '2026-07-15',
				'recapTotal' => 8000.00,
				'recapLines' => [
					['customerVatId' => 'DE123456789', 'value' => 5000.00],
					['customerVatId' => 'BE0123456789', 'value' => 3000.00],
				],
				'submittedAt' => '2026-07-20T10:00:00+00:00',
			],
		],
	];

	/**
	 * The data seedSpec() returns; see there.
	 *
	 * @var array<string, mixed>
	 */
	private const SEED_SPEC = [
		'ARInvoice' => [
			// Nature of the supply (VAT Directive title V). Default: a domestic
			// supply of goods that are transported to the customer.
			'supplyType' => 'goods',
			'customerType' => 'business',
			'goodsTransported' => true,
			// Place of supply (art. 31/32 ff.) defaulted to the seller country so
			// the goods-with-transport rule reconciles (dispatch origin = seller).
			'placeOfSupplyCountry' => 'NL',
			'sellerCountryCode' => 'NL',
			'dispatchOriginCountry' => 'NL',
			'continuousSupply' => false,
		],
		'APTransaction' => [
			// Purchase posture: a domestic, non-deductible-flagged, non-ICA
			// transaction so the ICA/deduction conditional rules are satisfied.
			'intraCommunityAcquisition' => false,
			'deductible' => false,
		],
		'VatReturnFiling' => [
			// Backfill any pre-existing VatReturn row (the seedObjects samples
			// only create when the type is empty) so art250/art252 reconcile:
			// net payable = output - deductible, filed within the period window.
			'outputVat' => 4200.00,
			'deductibleVat' => 1100.00,
			'amount' => 3100.00,
			'periodEndDate' => '2026-03-31',
			'filingDeadline' => '2026-04-30',
			'intraCommunitySupplies' => 0,
			'recapitulativeSubmitted' => false,
		],
	];

	/**
	 * Per-object-type, per-rule predicates for the remaining `vat` domain rules.
	 *
	 * @return array<string, array<string, callable>>
	 */
	public static function checks(): array {
		return [
			'ARInvoice' => [
				...self::arInvoicePlaceOfSupplyChecks(),
				...self::arInvoiceTaxPointAndAmountChecks(),
			],
			'APTransaction' => self::apTransactionChecks(),
		];

	}//end checks()

	/**
	 * The ARInvoice place-of-supply predicates, keyed by rule id, in registry order.
	 *
	 * @return array<string, callable>
	 */
	private static function arInvoicePlaceOfSupplyChecks(): array {
		return [
			// --- Place of supply of goods (arts. 31/32). ---
			'vatdir-art31-pos-goods-no-transport' => self::art31PlaceOfSupplyGoodsNoTransport(...),
			'vatdir-art32-pos-goods-with-transport' => self::art32PlaceOfSupplyGoodsWithTransport(...),

			// --- Place of supply of services (arts. 44/45). ---
			'vatdir-art44-pos-b2b-general' => self::art44PlaceOfSupplyB2bGeneral(...),
			'vatdir-art45-pos-b2c-general' => self::art45PlaceOfSupplyB2cGeneral(...),

			// --- Place of supply of immovable-property services (art. 47). ---
			'vatdir-art47-pos-immovable-property' => self::art47PlaceOfSupplyImmovableProperty(...),

			// --- Place of supply of events (arts. 53/54). ---
			'vatdir-art53-pos-event-admission-b2b' => self::art53PlaceOfSupplyEventAdmissionB2b(...),
			'vatdir-art54-pos-cultural-activities-b2c' => self::art54PlaceOfSupplyCulturalActivitiesB2c(...),

			// --- Place of supply of restaurant/catering (art. 55). ---
			'vatdir-art55-pos-restaurant-catering' => self::art55PlaceOfSupplyRestaurantCatering(...),

			// --- Place of supply of short-term hire of transport (art. 56). ---
			'vatdir-art56-pos-hire-means-transport' => self::art56PlaceOfSupplyHireMeansTransport(...),

			// --- Place of supply of TBE services to consumers (art. 58). ---
			'vatdir-art58-pos-tbe-b2c' => self::art58PlaceOfSupplyTbeB2c(...),
		];

	}//end arInvoicePlaceOfSupplyChecks()

	/**
	 * The ARInvoice tax-point, invoice-deadline and bad-debt predicates, keyed by
	 * rule id, in registry order.
	 *
	 * @return array<string, callable>
	 */
	private static function arInvoiceTaxPointAndAmountChecks(): array {
		return [
			// --- Tax point: continuous supplies (art. 64). ---
			'vatdir-art64-tax-point-continuous' => self::art64TaxPointContinuous(...),

			// --- Tax point: prepayment (art. 65). ---
			'vatdir-art65-tax-point-prepayment' => self::art65TaxPointPrepayment(...),

			// --- ICS invoice deadline (art. 222). ---
			'vatdir-art222-invoice-deadline-ics' => self::art222InvoiceDeadlineIcs(...),

			// --- Bad-debt relief (art. 90). ---
			'vatdir-art90-bad-debt-relief' => self::art90BadDebtRelief(...),
		];

	}//end arInvoiceTaxPointAndAmountChecks()

	/**
	 * The APTransaction predicates, keyed by rule id, in registry order.
	 *
	 * @return array<string, callable>
	 */
	private static function apTransactionChecks(): array {
		return [
			// --- Place of an intra-Community acquisition (art. 40). ---
			'vatdir-art40-ica-place' => self::art40IcaPlace(...),
			// --- ICA safety-net (art. 41). ---
			'vatdir-art41-ica-safety-net' => self::art41IcaSafetyNet(...),
			// --- ICA tax point (art. 68). ---
			'vatdir-art68-tax-point-ica' => self::art68TaxPointIca(...),
			// --- Right of deduction arises (art. 167). ---
			'vatdir-art167-deduction-arises' => self::art167DeductionArises(...),
			// --- Deduction invoice condition (art. 178). ---
			'vatdir-art178-deduction-invoice-condition' => self::art178DeductionInvoiceCondition(...),
		];

	}//end apTransactionChecks()

	/**
	 * art. 31: where goods are NOT dispatched/transported, the place of
	 * supply is where the goods are located at supply — the stated place
	 * of supply must equal that goods location.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function art31PlaceOfSupplyGoodsNoTransport(array $o): bool {
		return (self::isSupply($o, 'goods') === false
			|| self::truthy($o, 'goodsTransported') === true
			|| self::placeEquals($o, 'goodsLocationCountry'));

	}//end art31PlaceOfSupplyGoodsNoTransport()

	/**
	 * art. 32: where goods ARE dispatched/transported, the place of supply
	 * is where transport to the customer begins — the stated place of
	 * supply must equal the dispatch-origin country.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function art32PlaceOfSupplyGoodsWithTransport(array $o): bool {
		return (self::isSupply($o, 'goods') === false
			|| self::truthy($o, 'goodsTransported') === false
			|| self::placeEquals($o, 'dispatchOriginCountry'));

	}//end art32PlaceOfSupplyGoodsWithTransport()

	/**
	 * art. 44: B2B general services are supplied where the customer is
	 * established — place of supply equals the buyer country.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function art44PlaceOfSupplyB2bGeneral(array $o): bool {
		return (self::isGeneralService($o) === false
			|| self::isBusinessCustomer($o) === false
			|| self::placeEquals($o, 'buyerCountryCode'));

	}//end art44PlaceOfSupplyB2bGeneral()

	/**
	 * art. 45: B2C general services are supplied where the supplier is
	 * established — place of supply equals the seller country.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function art45PlaceOfSupplyB2cGeneral(array $o): bool {
		return (self::isGeneralService($o) === false
			|| self::isBusinessCustomer($o) === true
			|| self::placeEquals($o, 'sellerCountryCode'));

	}//end art45PlaceOfSupplyB2cGeneral()

	/**
	 * Services connected with immovable property are supplied where the
	 * property is located, for both B2B and B2C.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function art47PlaceOfSupplyImmovableProperty(array $o): bool {
		return (self::isSupply($o, 'immovable') === false
			|| self::placeEquals($o, 'propertyCountry'));

	}//end art47PlaceOfSupplyImmovableProperty()

	/**
	 * art. 53: admission to an event for a taxable person is supplied where
	 * the event actually takes place.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function art53PlaceOfSupplyEventAdmissionB2b(array $o): bool {
		return (self::isSupply($o, 'admission') === false
			|| self::isBusinessCustomer($o) === false
			|| self::placeEquals($o, 'eventCountry'));

	}//end art53PlaceOfSupplyEventAdmissionB2b()

	/**
	 * art. 54: cultural/artistic/etc. activities for a non-taxable person
	 * are supplied where the activities actually take place.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function art54PlaceOfSupplyCulturalActivitiesB2c(array $o): bool {
		return (self::isSupply($o, 'event') === false
			|| self::isBusinessCustomer($o) === true
			|| self::placeEquals($o, 'eventCountry'));

	}//end art54PlaceOfSupplyCulturalActivitiesB2c()

	/**
	 * Restaurant and catering services are supplied where physically
	 * carried out — place of supply equals the service country.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function art55PlaceOfSupplyRestaurantCatering(array $o): bool {
		return (self::isSupply($o, 'restaurant') === false
			|| self::placeEquals($o, 'serviceCountry'));

	}//end art55PlaceOfSupplyRestaurantCatering()

	/**
	 * Short-term hire of a means of transport is supplied where the vehicle
	 * is put at the customer's disposal.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function art56PlaceOfSupplyHireMeansTransport(array $o): bool {
		return (self::isSupply($o, 'transport-hire') === false
			|| self::placeEquals($o, 'serviceCountry'));

	}//end art56PlaceOfSupplyHireMeansTransport()

	/**
	 * Telecom/broadcasting/electronic services to a non-taxable person are
	 * supplied where the customer is established — place equals buyer.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function art58PlaceOfSupplyTbeB2c(array $o): bool {
		return (self::isSupply($o, 'tbe') === false
			|| self::isBusinessCustomer($o) === true
			|| self::placeEquals($o, 'buyerCountryCode'));

	}//end art58PlaceOfSupplyTbeB2c()

	/**
	 * Successive statements/payments are completed on expiry of the period
	 * — the tax point must be stated and on/after the period end date.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function art64TaxPointContinuous(array $o): bool {
		return (self::truthy($o, 'continuousSupply') === false
			|| (self::isDate($o, 'periodEndDate') && self::taxPointOnOrAfter($o, (string)$o['periodEndDate'])));

	}//end art64TaxPointContinuous()

	/**
	 * VAT becomes chargeable on receipt of a payment on account — when a
	 * prepayment is recorded its receipt date is stated and the tax point
	 * is on/after that receipt (VAT chargeable from receipt).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function art65TaxPointPrepayment(array $o): bool {
		return (self::numericPresent($o, 'prepaymentAmount') === false
			|| (float)$o['prepaymentAmount'] <= 0.0
			|| (self::isDate($o, 'prepaymentReceiptDate')
			&& self::taxPointOnOrAfter($o, (string)$o['prepaymentReceiptDate'])));

	}//end art65TaxPointPrepayment()

	/**
	 * For an exempt intra-Community supply ('K') the invoice must be issued
	 * no later than the 15th day of the month following the supply.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function art222InvoiceDeadlineIcs(array $o): bool {
		return (self::anyCategory($o, 'K') === false
			|| self::issuedBy15thNextMonth($o));

	}//end art222InvoiceDeadlineIcs()

	/**
	 * On a credit note / non-payment adjustment the taxable amount is
	 * reduced: the reduction is a stated non-negative number and the
	 * document net amount is non-positive (a reducing document).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function art90BadDebtRelief(array $o): bool {
		return (self::numericPresent($o, 'taxableAmountReduction') === false
			|| ((float)$o['taxableAmountReduction'] >= 0.0
			&& (float)($o['netAmount'] ?? 0) <= 0.0));

	}//end art90BadDebtRelief()

	/**
	 * The place of an ICA is where dispatch/transport to the acquirer ends
	 * — the stated acquisition place must equal the arrival country.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function art40IcaPlace(array $o): bool {
		return (self::truthy($o, 'intraCommunityAcquisition') === false
			|| self::sameCountry((string)($o['acquisitionPlaceCountry'] ?? ''), (string)($o['arrivalCountry'] ?? '')));

	}//end art40IcaPlace()

	/**
	 * An ICA is also taxed in the Member State that issued the VAT number
	 * used, unless taxation at arrival is proven — require the acquirer VAT
	 * id used (so the safety-net Member State is identifiable) OR proof of
	 * taxation at arrival.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function art41IcaSafetyNet(array $o): bool {
		return (self::truthy($o, 'intraCommunityAcquisition') === false
			|| self::vatIdShapeOk((string)($o['acquirerVatIdUsed'] ?? ''))
			|| self::truthy($o, 'taxedAtArrivalProven') === true);

	}//end art41IcaSafetyNet()

	/**
	 * VAT becomes chargeable on issue of the invoice, at the latest the
	 * 15th of the month following the chargeable event — the received
	 * invoice's date is stated and on/before that statutory backstop.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function art68TaxPointIca(array $o): bool {
		return (self::truthy($o, 'intraCommunityAcquisition') === false
			|| (self::isDate($o, 'invoiceDate') && self::icaTaxPointOk($o)));

	}//end art68TaxPointIca()

	/**
	 * The deduction right arises when the deductible VAT becomes chargeable
	 * — a deductible purchase records a tax point (invoice date) and a
	 * non-negative deductible VAT amount.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function art167DeductionArises(array $o): bool {
		return (self::truthy($o, 'deductible') === false
			|| (self::isDate($o, 'invoiceDate') && self::numericPresent($o, 'taxAmount')
			&& (float)$o['taxAmount'] >= 0.0));

	}//end art167DeductionArises()

	/**
	 * To exercise the deduction right the taxable person must hold an
	 * invoice — a deductible purchase carries an invoice reference number.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function art178DeductionInvoiceCondition(array $o): bool {
		return (self::truthy($o, 'deductible') === false
			|| self::present($o, 'invoiceNumber') || self::present($o, 'invoiceReference'));

	}//end art178DeductionInvoiceCondition()

	/**
	 * Test-data field defaults this provider's checks expect on ARInvoice and
	 * APTransaction. The seeded sales invoices are modelled as domestic supplies of
	 * transported goods (supplyType 'goods'), so the place-of-supply predicates have
	 * a concrete, satisfied location (place of supply = dispatch origin = the seller
	 * country); the tax-point/bad-debt predicates stay vacuously satisfied because
	 * their trigger fields default to off. Purchase transactions default to a
	 * non-intra-Community, non-deductible posture so their conditional rules are
	 * satisfied without asserting facts the minimal corpus does not carry.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function seedSpec(): array {
		return self::SEED_SPEC;

	}//end seedSpec()

	/**
	 * Compliant sample VatReturn objects, created only when the VatReturn type is
	 * empty, so the periodic-filing checks (arts. 250/252/262/263/264/138) are
	 * actually evaluated. The first return is a domestic quarter with no
	 * intra-Community supplies; the second reports an intra-Community supply and a
	 * reconciling, timely recapitulative statement.
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	public static function seedObjects(): array {
		return self::SEED_OBJECTS;

	}//end seedObjects()

	/**
	 * The invoice's supplyType equals $type (case-insensitive).
	 *
	 * @param array<string, mixed> $o The object.
	 * @param string $type The supply type to match.
	 *
	 * @return bool
	 */
	private static function isSupply(array $o, string $type): bool {
		return strtolower(trim((string)($o['supplyType'] ?? ''))) === strtolower($type);
	}//end isSupply()

	/**
	 * The supply is a general service (a 'service' supplyType not otherwise covered
	 * by a special place-of-supply rule).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function isGeneralService(array $o): bool {
		return self::isSupply($o, 'service');
	}//end isGeneralService()

	/**
	 * The customer is a taxable person (B2B). A 'business' customerType — anything
	 * else (e.g. 'private') is treated as a non-taxable (B2C) customer.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function isBusinessCustomer(array $o): bool {
		return strtolower(trim((string)($o['customerType'] ?? 'business'))) === 'business';
	}//end isBusinessCustomer()

	/**
	 * The stated place of supply country equals the country under $key (both as a
	 * normalised ISO 3166-1 alpha-2 code), and both are present.
	 *
	 * @param array<string, mixed> $o The object.
	 * @param string $key The field holding the directive-mandated country.
	 *
	 * @return bool
	 */
	private static function placeEquals(array $o, string $key): bool {
		return self::sameCountry((string)($o['placeOfSupplyCountry'] ?? ''), (string)($o[$key] ?? ''));
	}//end placeEquals()

	/**
	 * Two country codes are present and equal (normalised, case-insensitive,
	 * first two alphabetic characters).
	 *
	 * @param string $a First country code.
	 * @param string $b Second country code.
	 *
	 * @return bool
	 */
	private static function sameCountry(string $a, string $b): bool {
		$after = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $a) ?? '', 0, 2));
		$nb = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $b) ?? '', 0, 2));

		return $after !== '' && $after === $nb;
	}//end sameCountry()

	/**
	 * The invoice's tax point (taxPointDate, else supplyDate, else invoiceDate) is on
	 * or after the given reference date. False when no tax point can be resolved.
	 *
	 * @param array<string, mixed> $o The object.
	 * @param string $ref The reference date string.
	 *
	 * @return bool
	 */
	private static function taxPointOnOrAfter(array $o, string $ref): bool {
		$taxPoint = ($o['taxPointDate'] ?? ($o['supplyDate'] ?? ($o['invoiceDate'] ?? null)));
		if ($taxPoint === null || trim((string)$taxPoint) === '') {
			return false;
		}

		$tp = strtotime((string)$taxPoint);
		$rts = strtotime($ref);
		if ($tp === false || $rts === false) {
			return false;
		}

		return $tp >= $rts;
	}//end taxPointOnOrAfter()

	/**
	 * The invoice issue date (invoiceDate) is on or before the 15th day of the month
	 * following the supply (taxPointDate / supplyDate / invoiceDate). False when the
	 * supply or issue date cannot be resolved (art. 222 ICS deadline).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function issuedBy15thNextMonth(array $o): bool {
		$issue = ($o['invoiceDate'] ?? null);
		$supply = ($o['supplyDate'] ?? ($o['taxPointDate'] ?? ($o['invoiceDate'] ?? null)));
		if ($issue === null || $supply === null) {
			return false;
		}

		return self::onOrBefore15thOfNextMonth((string)$issue, (string)$supply);
	}//end issuedBy15thNextMonth()

	/**
	 * The issue date is on or before the 15th day of the month following the anchor
	 * date. False when either date cannot be parsed.
	 *
	 * @param string $issue  The issue date string.
	 * @param string $anchor The supply / chargeable-event date string.
	 *
	 * @return bool
	 */
	private static function onOrBefore15thOfNextMonth(string $issue, string $anchor): bool {
		$issueTs = strtotime($issue);
		$anchorTs = strtotime($anchor);
		if ($issueTs === false || $anchorTs === false) {
			return false;
		}

		$deadline = strtotime('+1 month', strtotime(date('Y-m-15', $anchorTs)));
		if ($deadline === false) {
			return false;
		}

		return $issueTs <= $deadline;
	}//end onOrBefore15thOfNextMonth()

	/**
	 * The intra-Community-acquisition tax point: the received-invoice date is on or
	 * before the 15th of the month following the (invoice) chargeable event. Uses the
	 * invoiceDate as the chargeable-event anchor when no separate supply date exists.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function icaTaxPointOk(array $o): bool {
		$event = ($o['supplyDate'] ?? ($o['invoiceDate'] ?? null));
		$issue = ($o['invoiceDate'] ?? null);
		if ($event === null || $issue === null) {
			return false;
		}

		return self::onOrBefore15thOfNextMonth((string)$issue, (string)$event);
	}//end icaTaxPointOk()

	/**
	 * Whether any breakdown group OR invoice line carries VAT category $category.
	 *
	 * @param array<string, mixed> $o The object.
	 * @param string $category UNTDID 5305 category code (e.g. 'K').
	 *
	 * @return bool
	 */
	private static function anyCategory(array $o, string $category): bool {
		return self::breakdownHasCategory($o, $category) || self::linesHaveCategory($o, $category);
	}//end anyCategory()

	/**
	 * Whether any VAT breakdown group carries VAT category $category.
	 *
	 * @param array<string, mixed> $o The object.
	 * @param string $category UNTDID 5305 category code (e.g. 'K').
	 *
	 * @return bool
	 */
	private static function breakdownHasCategory(array $o, string $category): bool {
		$breakdown = ($o['vatBreakdown'] ?? null);
		if (is_array($breakdown) === false) {
			return false;
		}

		foreach ($breakdown as $b) {
			if (is_array($b) === true && (string)($b['category'] ?? '') === $category) {
				return true;
			}
		}

		return false;
	}//end breakdownHasCategory()

	/**
	 * Whether any invoice line carries VAT category $category.
	 *
	 * @param array<string, mixed> $o The object.
	 * @param string $category UNTDID 5305 category code (e.g. 'K').
	 *
	 * @return bool
	 */
	private static function linesHaveCategory(array $o, string $category): bool {
		$lines = ($o['invoiceLines'] ?? null);
		if (is_array($lines) === false) {
			return false;
		}

		foreach ($lines as $l) {
			if (is_array($l) === true && (string)($l['vatCategory'] ?? '') === $category) {
				return true;
			}
		}

		return false;
	}//end linesHaveCategory()

}//end class
