<?php

/**
 * Product Sale Variants
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Maps a pipelinq master product's `variants[]` onto the variants an invoice
 * line can sell. Kept apart from ProductCatalogService so the catalogue read
 * stays one concern.
 *
 * @category Service
 * @package  OCA\Shillinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-30-invoice-line-product-variant/specs/shillinq-invoice-quick-draft/spec.md#requirement-req-iqd-010-a-quick-draft-line-can-be-picked-from-the-product-master-with-its-variant
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

/**
 * The saleable variants of one master product.
 *
 * @spec openspec/changes/archive/2026-11-30-invoice-line-product-variant/specs/shillinq-invoice-quick-draft/spec.md#requirement-req-iqd-010-a-quick-draft-line-can-be-picked-from-the-product-master-with-its-variant
 */
final class ProductSaleVariants {

	/**
	 * The variants a line can sell: each active variant that has a code, with
	 * its name, its attributes and its price. A variant without a price of its
	 * own takes the product's (pipelinq's variant price fallback).
	 *
	 * @param mixed      $variants     The master's `variants[]` value.
	 * @param float|null $productPrice The product's own price.
	 *
	 * @return list<array{sku:string,name:string,unitPrice:float|null,attributes:array<mixed>}>
	 *
	 * @spec openspec/changes/archive/2026-11-30-invoice-line-product-variant/specs/shillinq-invoice-quick-draft/spec.md#requirement-req-iqd-010-a-quick-draft-line-can-be-picked-from-the-product-master-with-its-variant
	 */
	public function forSale(mixed $variants, ?float $productPrice): array {
		if (is_array($variants) === false) {
			return [];
		}

		$sale = [];
		foreach ($variants as $variant) {
			$line = $this->saleLine(variant: $variant, productPrice: $productPrice);
			if ($line !== null) {
				$sale[] = $line;
			}
		}

		return $sale;

	}//end forSale()

	/**
	 * One variant as a sale line, or null when it has no code or is inactive.
	 *
	 * @param mixed      $variant      One entry of the master's `variants[]`.
	 * @param float|null $productPrice The product's own price.
	 *
	 * @return array{sku:string,name:string,unitPrice:float|null,attributes:array<mixed>}|null
	 *
	 * @spec openspec/changes/archive/2026-11-30-invoice-line-product-variant/specs/shillinq-invoice-quick-draft/spec.md#requirement-req-iqd-010-a-quick-draft-line-can-be-picked-from-the-product-master-with-its-variant
	 */
	private function saleLine(mixed $variant, ?float $productPrice): ?array {
		if (is_array($variant) === false) {
			return null;
		}

		$sku = $this->text(value: ($variant['sku'] ?? null));
		if ($sku === null || ($variant['status'] ?? 'active') === 'inactive') {
			return null;
		}

		$attributes = $this->attributesOf(variant: $variant);
		$unitPrice = $this->priceOf(variant: $variant, fallback: $productPrice);

		return [
			'sku'        => $sku,
			'name'       => ($this->text(value: ($variant['name'] ?? null)) ?? $sku),
			'unitPrice'  => $unitPrice,
			'attributes' => $attributes,
		];

	}//end saleLine()

	/**
	 * The variant's attribute map, or an empty one.
	 *
	 * @param array<string,mixed> $variant The variant.
	 *
	 * @return array<mixed> The attributes.
	 */
	private function attributesOf(array $variant): array {
		if (is_array($variant['attributes'] ?? null) === true) {
			return $variant['attributes'];
		}

		return [];
	}//end attributesOf()

	/**
	 * The variant's own unit price, or the product's.
	 *
	 * @param array<string,mixed> $variant The variant.
	 * @param float|null $fallback The product price.
	 *
	 * @return float|null The unit price.
	 */
	private function priceOf(array $variant, ?float $fallback): ?float {
		if (is_numeric($variant['unitPrice'] ?? null) === true) {
			return (float) $variant['unitPrice'];
		}

		return $fallback;
	}//end priceOf()

	/**
	 * A trimmed, non-empty string, or null.
	 *
	 * @param mixed $value The raw value.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/archive/2026-11-30-invoice-line-product-variant/specs/shillinq-invoice-quick-draft/spec.md#requirement-req-iqd-010-a-quick-draft-line-can-be-picked-from-the-product-master-with-its-variant
	 */
	private function text(mixed $value): ?string {
		if (is_scalar($value) === false || is_bool($value) === true) {
			return null;
		}

		$trimmed = trim(strval($value));
		if ($trimmed !== '') {
			return $trimmed;
		}

		return null;

	}//end text()
}//end class
