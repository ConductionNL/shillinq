<?php

/**
 * PortalOrderPricing: prices a portal order's lines from shillinq's own catalogue.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Portal
 * @package  OCA\Shillinq\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/portal-sales-order/specs/portal-sales-order/spec.md#requirement-a-client-administrators-portal-order-is-stored-as-a-requested-sales-order-req-pso-001
 */

declare(strict_types=1);

namespace OCA\Shillinq\Portal;

/**
 * Turns the lines a client sent into SalesOrderLine values priced from the catalogue.
 *
 * A price in the request is never read: the unit price comes from the
 * CatalogueProduct's `monthlyCents`, or `yearlyCents` for a yearly term. A line
 * naming a product the catalogue does not hold, or without a positive quantity,
 * refuses the whole order, so nothing half-priced is stored.
 *
 * @spec openspec/changes/portal-sales-order/specs/portal-sales-order/spec.md#requirement-a-client-administrators-portal-order-is-stored-as-a-requested-sales-order-req-pso-001
 */
class PortalOrderPricing {

	public const TERM_MONTHLY = 'monthly';

	public const TERM_YEARLY = 'yearly';

	/**
	 * Prices the requested lines.
	 *
	 * @param array<int, mixed>                $requestLines The lines of the forward: `product` (CatalogueProduct id) and `quantity`.
	 * @param array<int, array<string, mixed>> $catalogue    CatalogueProduct rows, each with its `id`.
	 * @param string                           $term         `monthly` or `yearly`.
	 *
	 * @return array{lines: list<array<string, mixed>>, monthlyCents: int}|null The priced lines and the monthly sum, or null when a line is refused.
	 *
	 * @spec openspec/changes/portal-sales-order/specs/portal-sales-order/spec.md#requirement-a-client-administrators-portal-order-is-stored-as-a-requested-sales-order-req-pso-001
	 */
	public function price(array $requestLines, array $catalogue, string $term=self::TERM_MONTHLY): ?array {
		if ($requestLines === [] || in_array($term, [self::TERM_MONTHLY, self::TERM_YEARLY], true) === false) {
			return null;
		}

		$products = self::byId(catalogue: $catalogue);
		$lines    = [];
		$monthly  = 0;
		foreach (array_values($requestLines) as $index => $requested) {
			$line = self::line(requested: $requested, products: $products, term: $term, lineNumber: ($index + 1));
			if ($line === null) {
				return null;
			}

			$monthly += $line['monthlyCents'];
			unset($line['monthlyCents']);
			$lines[] = $line;
		}

		return ['lines' => $lines, 'monthlyCents' => $monthly];
	}//end price()

	/**
	 * Prices one line.
	 *
	 * @param mixed                               $requested  One line of the forward.
	 * @param array<string, array<string, mixed>> $products   The catalogue by id.
	 * @param string                              $term       `monthly` or `yearly`.
	 * @param int                                 $lineNumber The line's position, from 1.
	 *
	 * @return array<string, mixed>|null The SalesOrderLine values plus `monthlyCents`, or null when refused.
	 */
	private static function line(mixed $requested, array $products, string $term, int $lineNumber): ?array {
		if (is_array($requested) === false) {
			return null;
		}

		$productId = $requested['product'] ?? null;
		$quantity  = $requested['quantity'] ?? null;
		if (is_string($productId) === false || isset($products[$productId]) === false) {
			return null;
		}

		if (is_int($quantity) === false || $quantity < 1) {
			return null;
		}

		$product      = $products[$productId];
		$monthlyCents = $product['monthlyCents'] ?? null;
		$unitCents    = $monthlyCents;
		if ($term === self::TERM_YEARLY) {
			$unitCents = $product['yearlyCents'] ?? null;
		}

		if (is_int($monthlyCents) === false || is_int($unitCents) === false) {
			return null;
		}

		return [
			'lineNumber'       => $lineNumber,
			'productReference' => $productId,
			'description'      => (string)($product['name'] ?? ''),
			'orderedQuantity'  => $quantity,
			'unitPrice'        => ($unitCents / 100),
			'monthlyCents'     => ($quantity * $monthlyCents),
		];
	}//end line()

	/**
	 * Indexes the catalogue rows by their id.
	 *
	 * @param array<int, array<string, mixed>> $catalogue CatalogueProduct rows.
	 *
	 * @return array<string, array<string, mixed>> The rows by id.
	 */
	private static function byId(array $catalogue): array {
		$products = [];
		foreach ($catalogue as $row) {
			$id = $row['id'] ?? null;
			if (is_array($row) === true && is_string($id) === true && $id !== '') {
				$products[$id] = $row;
			}
		}

		return $products;
	}//end byId()
}//end class
