<?php

/**
 * InvoicingExtraRules3 (rule predicates).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Standards
 * @package  OCA\Shillinq\Standards\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters, Generic.Files.LineLength
 */

declare(strict_types=1);

namespace OCA\Shillinq\Standards\Support;

use OCA\Shillinq\Standards\Checks\InvoiceParts;

/**
 * EN 16931 business rules (VAT category rules and VAT directive article 226) of InvoicingExtraChecks. The predicates here call the host class's private static field helpers through self::.
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 */
trait InvoicingExtraRules3 {
	/**
	 * Rule en16931-br-56 holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931Br56(array $o): bool {
		return (self::hasTaxRepresentative($o) === false
			|| self::present($o, 'sellerTaxRepVatId'));

	}//end en16931Br56()

	/**
	 * Rule en16931-br-17 holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931Br17(array $o): bool {
		return (self::hasPayee($o) === false
			|| self::present($o, 'payeeName'));

	}//end en16931Br17()

	/**
	 * Rule en16931-br-57 holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931Br57(array $o): bool {
		return (self::present($o, 'deliverToAddress') === false
			|| self::present($o, 'deliverToCountryCode'));

	}//end en16931Br57()

	/**
	 * requires a matching VAT breakdown group of that category (BR-{S,Z,E,AE,IC,G,O}-01). ---
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931BrS01(array $o): bool {
		return self::breakdownCoversCategory($o, 'S');

	}//end en16931BrS01()

	/**
	 * Rule en16931-br-z-01 holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931BrZ01(array $o): bool {
		return self::breakdownCoversCategory($o, 'Z');

	}//end en16931BrZ01()

	/**
	 * Rule en16931-br-e-01 holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931BrE01(array $o): bool {
		return self::breakdownCoversCategory($o, 'E');

	}//end en16931BrE01()

	/**
	 * Rule en16931-br-ae-01 holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931BrAe01(array $o): bool {
		return self::breakdownCoversCategory($o, 'AE');

	}//end en16931BrAe01()

	/**
	 * Rule en16931-br-ic-01 holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931BrIc01(array $o): bool {
		return self::breakdownCoversCategory($o, 'K');

	}//end en16931BrIc01()

	/**
	 * Rule en16931-br-g-01 holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931BrG01(array $o): bool {
		return self::breakdownCoversCategory($o, 'G');

	}//end en16931BrG01()

	/**
	 * Rule en16931-br-o-01 holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931BrO01(array $o): bool {
		return self::breakdownCoversCategory($o, 'O');

	}//end en16931BrO01()

	/**
	 * A not-subject breakdown forbids any other breakdown group and forbids any
	 * line / allowance / charge of a different VAT category.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931BrO11(array $o): bool {
		return (InvoiceParts::breakdownHasCategory($o, 'O') === false
			|| self::breakdownOnlyCategory($o, 'O'));

	}//end en16931BrO11()

	/**
	 * Rule en16931-br-o-12 holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931BrO12(array $o): bool {
		return (InvoiceParts::breakdownHasCategory($o, 'O') === false
			|| self::allLinesAreCategory($o, 'O'));

	}//end en16931BrO12()

	/**
	 * Rule en16931-br-o-13 holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931BrO13(array $o): bool {
		return (InvoiceParts::breakdownHasCategory($o, 'O') === false
			|| self::allCollectionItemsCategory($o, 'allowances', 'O'));

	}//end en16931BrO13()

	/**
	 * Rule en16931-br-o-14 holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931BrO14(array $o): bool {
		return (InvoiceParts::breakdownHasCategory($o, 'O') === false
			|| self::allCollectionItemsCategory($o, 'charges', 'O'));

	}//end en16931BrO14()

	/**
	 * Rule en16931-br-ic-11 holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931BrIc11(array $o): bool {
		return (InvoiceParts::breakdownHasCategory($o, 'K') === false
			|| self::present($o, 'actualDeliveryDate') || self::present($o, 'invoicingPeriodStart')
			|| self::present($o, 'invoicingPeriodEnd'));

	}//end en16931BrIc11()

	/**
	 * Rule en16931-br-ic-12 holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function en16931BrIc12(array $o): bool {
		return (InvoiceParts::breakdownHasCategory($o, 'K') === false
			|| self::present($o, 'deliverToCountryCode'));

	}//end en16931BrIc12()

	/**
	 * Rule vatdir-art226-4 holds.
	 *
	 * @param array<string, mixed> $o The object.
	 *
	 * @return bool
	 */
	private static function vatdirArt2264(array $o): bool {
		return (self::present($o, 'buyerVatId') === false
			|| preg_match('/^[A-Z]{2}/', trim((string)$o['buyerVatId'])) === 1);

	}//end vatdirArt2264()
}
