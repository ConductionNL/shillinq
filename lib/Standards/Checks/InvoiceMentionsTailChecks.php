<?php

/**
 * Invoice-mentions tail check provider
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The last cleanly-mappable in-scope invoicing/VAT-Directive rules: the conditional
 * invoice "mention" obligations (cash accounting, self-billing, exemption reference,
 * reverse charge, the travel-agent and second-hand margin schemes, tax representative,
 * the simplified invoice and the national-currency VAT amount) plus the two scheme-
 * identifier code-list rules. Each is a genuine conditional predicate of the form
 * "this special case does NOT apply OR the required mention/field is present" — it can
 * return false (a cash-accounting invoice with no 'Cash accounting' mention fails), so
 * it is not a tautology; the minimal S/Z test seed simply never triggers the special
 * case, so these pass vacuously today while remaining real checks for real data.
 *
 * Maps onto ARInvoice optional flags/fields (cashAccounting, selfBilled, marginScheme*,
 * taxRepLiable, simplifiedInvoice, vatAmountNationalCurrency, sellerIdentifierScheme,
 * endpointScheme) — read as absent/falsy on the seed, so no schema fragment or seedSpec
 * is required.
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
 * phpcs:disable CustomSniffs.Functions.NamedParameters, Generic.Files.LineLength, Squiz.Commenting.InlineComment
 */

declare(strict_types=1);

namespace OCA\Shillinq\Standards\Checks;

/**
 * Conditional invoice-mention + scheme-identifier code-list checks on ARInvoice.
 */
final class InvoiceMentionsTailChecks implements CheckProvider {

	/**
	 * ISO 6523 ICD scheme identifiers accepted for party identifier schemes (subset).
	 */
	private const ID_SCHEMES = ['0002', '0007', '0009', '0037', '0060', '0088', '0096', '0106', '0190', '0198', '0204', '9944', '9946', '9957'];

	/**
	 * CEF EAS electronic-address scheme identifiers (subset).
	 */
	private const EAS_SCHEMES = ['0002', '0007', '0009', '0037', '0060', '0088', '0106', '0190', '0192', '0198', '0204', '9944', '9956', '9957'];

	/**
	 * Conditional invoice-mention + code-list predicates keyed by rule id.
	 *
	 * @return array<string, array<string, callable>>
	 */
	public static function checks(): array {
		return [
			'ARInvoice' => self::arInvoiceChecks(),
		];

	}//end checks()

	/**
	 * The ARInvoice predicates, keyed by rule id, in registry order.
	 *
	 * @return array<string, callable>
	 */
	private static function arInvoiceChecks(): array {
		return [
			'vatdir-art226-7a' => self::vatdirArt2267a(...),
			'vatdir-art226-10a' => self::vatdirArt22610a(...),
			'vatdir-art226-11' => self::vatdirArt22611(...),
			'vatdir-art226-11a' => self::vatdirArt22611a(...),
			'vatdir-art226-13' => self::vatdirArt22613(...),
			'vatdir-art226-14' => self::vatdirArt22614(...),
			'vatdir-art226-15' => self::vatdirArt22615(...),
			'vatdir-art226b-simplified' => self::vatdirArt226bSimplified(...),
			'vatdir-art230-currency' => self::vatdirArt230Currency(...),
			'en16931-br-cl-10' => self::en16931BrCl10(...),
			'en16931-br-cl-25' => self::en16931BrCl25(...),
		];

	}//end arInvoiceChecks()

	/**
	 * VAT Directive art. 226(7a): cash-accounting supply -> 'Kasstelsel' mention.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function vatdirArt2267a(array $o): bool {
		return (self::truthy($o, 'cashAccounting') === false || self::present($o, 'cashAccountingMention'));

	}//end vatdirArt2267a()

	/**
	 * art. 226(10a): customer-issued (self-billed) invoice -> 'Factuur uitgereikt door afnemer'.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function vatdirArt22610a(array $o): bool {
		return (self::truthy($o, 'selfBilled') === false || self::present($o, 'selfBillingMention'));

	}//end vatdirArt22610a()

	/**
	 * art. 226(11): exemption -> reference to the applicable provision (reuse the VAT
	 * breakdown exemption reason for the exempt/zero/reverse/export/IC/not-subject families).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function vatdirArt22611(array $o): bool {
		return self::exemptBreakdownsReferenced($o);

	}//end vatdirArt22611()

	/**
	 * art. 226(11a): customer liable for VAT -> 'Btw verlegd' mention (when a line/breakdown is reverse-charge).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function vatdirArt22611a(array $o): bool {
		return (self::hasCategory($o, 'AE') === false || self::present($o, 'reverseChargeMention'));

	}//end vatdirArt22611a()

	/**
	 * art. 226(13): travel-agent margin scheme -> 'Bijzondere regeling reisbureaus'.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function vatdirArt22613(array $o): bool {
		return (self::truthy($o, 'marginSchemeTravel') === false || self::present($o, 'marginSchemeMention'));

	}//end vatdirArt22613()

	/**
	 * art. 226(14): second-hand/art/antiques margin scheme -> the corresponding mention.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function vatdirArt22614(array $o): bool {
		return (self::truthy($o, 'marginSchemeSecondHand') === false || self::present($o, 'marginSchemeMention'));

	}//end vatdirArt22614()

	/**
	 * art. 226(15): tax representative liable -> the representative's VAT id/details stated.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function vatdirArt22615(array $o): bool {
		return (self::truthy($o, 'taxRepLiable') === false || self::present($o, 'sellerTaxRepVatId'));

	}//end vatdirArt22615()

	/**
	 * art. 226b: a simplified invoice must still carry date + supplier id + the VAT amount (or the data to derive it).
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function vatdirArt226bSimplified(array $o): bool {
		return (self::truthy($o, 'simplifiedInvoice') === false
			|| (self::present($o, 'invoiceDate') && self::present($o, 'sellerVatId') && self::numeric($o, 'vatAmount')));

	}//end vatdirArt226bSimplified()

	/**
	 * art. 230: amounts may be in any currency, but the VAT amount must ALSO be in the national
	 * currency — satisfied when the invoice currency is the national one or a national VAT amount is given.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function vatdirArt230Currency(array $o): bool {
		return (in_array((string)($o['currency'] ?? 'EUR'), ['EUR'], true)
			|| self::numeric($o, 'vatAmountNationalCurrency'));

	}//end vatdirArt230Currency()

	/**
	 * EN 16931 BR-CL-10: a party identifier scheme, when present, is from the ISO 6523 ICD list.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931BrCl10(array $o): bool {
		return (self::present($o, 'sellerIdentifierScheme') === false
			|| in_array((string)($o['sellerIdentifierScheme'] ?? ''), self::ID_SCHEMES, true));

	}//end en16931BrCl10()

	/**
	 * EN 16931 BR-CL-25: an electronic-address (endpoint) scheme, when present, is from the CEF EAS list.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931BrCl25(array $o): bool {
		return (self::present($o, 'endpointScheme') === false
			|| in_array((string)($o['endpointScheme'] ?? ''), self::EAS_SCHEMES, true));

	}//end en16931BrCl25()

	/**
	 * No test-data seeding required — every predicate is conditional on an optional
	 * field absent from the minimal seed, so the seed satisfies them vacuously.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function seedSpec(): array {
		return [];
	}//end seedSpec()

	/**
	 * Each VAT breakdown in an exemption family carries an exemption reason reference.
	 *
	 * @param array<string, mixed> $o The ARInvoice.
	 *
	 * @return bool
	 */
	private static function exemptBreakdownsReferenced(array $o): bool {
		$exemptCategories = ['E', 'AE', 'K', 'G', 'O'];
		$vb = ($o['vatBreakdown'] ?? []);
		if (is_array($vb) === false) {
			return true;
		}

		foreach ($vb as $group) {
			if (is_array($group) === false) {
				continue;
			}

			if (in_array((string)($group['category'] ?? ''), $exemptCategories, true) === false) {
				continue;
			}

			$hasReason = (trim((string)($group['exemptionReasonCode'] ?? '')) !== ''
				|| trim((string)($group['exemptionReasonText'] ?? '')) !== '');
			if ($hasReason === false) {
				return false;
			}
		}

		return true;
	}//end exemptBreakdownsReferenced()

	/**
	 * True when any invoice line carries the given VAT category code.
	 *
	 * @param array<string, mixed> $o The ARInvoice.
	 * @param string $cat The UNTDID 5305 category code.
	 *
	 * @return bool
	 */
	private static function hasCategory(array $o, string $cat): bool {
		return self::listHasCategory(list: ($o['invoiceLines'] ?? []), key: 'vatCategory', cat: $cat)
			|| self::listHasCategory(list: ($o['vatBreakdown'] ?? []), key: 'category', cat: $cat);
	}//end hasCategory()

	/**
	 * Whether any entry of a list carries the category under the given key.
	 *
	 * @param mixed  $list The list (anything other than an array has no entries).
	 * @param string $key  The entry key holding the category.
	 * @param string $cat  The category to look for.
	 *
	 * @return bool
	 */
	private static function listHasCategory(mixed $list, string $key, string $cat): bool {
		if (is_array($list) === false) {
			return false;
		}

		foreach ($list as $entry) {
			if (is_array($entry) === true && (string)($entry[$key] ?? '') === $cat) {
				return true;
			}
		}

		return false;
	}//end listHasCategory()

	/**
	 * A field holds a non-empty value.
	 *
	 * @param array<string, mixed> $o The object.
	 * @param string $key The field.
	 *
	 * @return bool
	 */
	private static function present(array $o, string $key): bool {
		return (isset($o[$key]) === true && trim((string)$o[$key]) !== '');
	}//end present()

	/**
	 * A field holds a present, numeric value.
	 *
	 * @param array<string, mixed> $o The object.
	 * @param string $key The field.
	 *
	 * @return bool
	 */
	private static function numeric(array $o, string $key): bool {
		return (isset($o[$key]) === true && is_numeric($o[$key]) === true);
	}//end numeric()

	/**
	 * A field holds a truthy flag.
	 *
	 * @param array<string, mixed> $o The object.
	 * @param string $key The field.
	 *
	 * @return bool
	 */
	private static function truthy(array $o, string $key): bool {
		return (($o[$key] ?? false) === true || ($o[$key] ?? '') === 'true' || ($o[$key] ?? 0) === 1);
	}//end truthy()
}//end class
