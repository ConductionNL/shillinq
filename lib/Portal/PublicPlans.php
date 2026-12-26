<?php

/**
 * PublicPlans: catalogue products as the portal's public index kind `plans`.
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
 * @spec openspec/changes/package-catalogue-plans/specs/package-catalogue/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Portal;

/**
 * Turns CatalogueProduct rows into the items and the kind portaliq reads
 * through getPublicIndex and getPublicIndexKinds. Plain data in, plain data
 * out: reading the rows is the caller's work.
 *
 * @spec openspec/changes/package-catalogue-plans/specs/package-catalogue/spec.md
 */
class PublicPlans {
	/**
	 * The public index type the items carry.
	 *
	 * @var string
	 */
	public const TYPE = 'plans';

	/**
	 * The product kinds the portal knows.
	 *
	 * @var array<int, string>
	 */
	private const KINDS = ['plan', 'option'];

	/**
	 * The units a price can be counted in.
	 *
	 * @var array<int, string>
	 */
	private const UNITS = ['per-user', 'flat'];

	/**
	 * The `plans` items for the products that are public and valid on a day,
	 * in their sort order.
	 *
	 * @param array<int, mixed> $rows  CatalogueProduct objects as arrays.
	 * @param string            $today The day to check validity against, `Y-m-d`.
	 *
	 * @return array<int, array<string, mixed>> `{id, type, kind, title, label, unit, cents, yearlyCents, currency, features}` per product.
	 *
	 * @spec openspec/changes/package-catalogue-plans/specs/package-catalogue/spec.md#requirement-a-public-catalogue-product-is-served-to-the-portal-as-a-plan-or-an-option-req-pcp-001
	 */
	public function items(array $rows, string $today): array {
		$out = [];
		foreach ($rows as $row) {
			if (is_array($row) === false || $this->isShown(row: $row, today: $today) === false) {
				continue;
			}

			$item = $this->item(row: $row);
			if ($item !== null) {
				$out[] = ['order' => (int) ($row['sortOrder'] ?? 0), 'item' => $item];
			}
		}

		usort($out, static fn (array $left, array $right): int => self::compare(left: $left, right: $right));

		return array_map(static fn (array $entry): array => $entry['item'], $out);
	}//end items()

	/**
	 * The declaration of the `plans` kind.
	 *
	 * @return array<string, mixed> `{type, label, columns}`, columns as a list of `{key, label}`.
	 *
	 * @spec openspec/changes/package-catalogue-plans/specs/package-catalogue/spec.md#requirement-the-plans-kind-is-declared-req-pcp-002
	 */
	public function kind(): array {
		return [
			'type'    => self::TYPE,
			'label'   => 'Packages',
			'columns' => [
				['key' => 'label', 'label' => 'Name'],
				['key' => 'cents', 'label' => 'Price per month'],
				['key' => 'yearlyCents', 'label' => 'Price per year'],
			],
		];
	}//end kind()

	/**
	 * Whether a product is public and orderable on the day.
	 *
	 * @param array<string, mixed> $row   The product.
	 * @param string               $today The day, `Y-m-d`.
	 *
	 * @return bool
	 */
	private function isShown(array $row, string $today): bool {
		if (($row['publicCatalogue'] ?? false) !== true) {
			return false;
		}

		$from = $this->day(value: ($row['validFrom'] ?? null));
		$to   = $this->day(value: ($row['validTo'] ?? null));

		return ($from === null || $from <= $today) && ($to === null || $to >= $today);
	}//end isShown()

	/**
	 * One product as a `plans` item, or null when it lacks an id, a name, a
	 * known kind or a price.
	 *
	 * @param array<string, mixed> $row The product.
	 *
	 * @return array<string, mixed>|null
	 */
	private function item(array $row): ?array {
		$head = $this->head(row: $row);
		if ($head === null) {
			return null;
		}

		return array_merge($head, $this->prices(row: $row));
	}//end item()

	/**
	 * The unit, prices, currency and features of a product.
	 *
	 * @param array<string, mixed> $row The product.
	 *
	 * @return array<string, mixed>
	 */
	private function prices(array $row): array {
		return [
			'unit'        => $this->unit(value: ($row['unit'] ?? null)),
			'cents'       => $row['monthlyCents'],
			'yearlyCents' => $this->yearly(value: ($row['yearlyCents'] ?? null)),
			'currency'    => (string) ($row['currency'] ?? 'EUR'),
			'features'    => $this->features(value: ($row['features'] ?? null)),
		];
	}//end prices()

	/**
	 * The id, type, kind and names of a product, or null when it lacks an
	 * id, a name, a known kind or a whole price per month.
	 *
	 * @param array<string, mixed> $row The product.
	 *
	 * @return array<string, mixed>|null
	 */
	private function head(array $row): ?array {
		$id   = $this->identifier(row: $row);
		$name = trim((string) ($row['name'] ?? ''));
		$kind = ($row['kind'] ?? null);
		if ($id === null || $name === '' || $this->isSellable(kind: $kind, cents: ($row['monthlyCents'] ?? null)) === false) {
			return null;
		}

		return ['id' => $id, 'type' => self::TYPE, 'kind' => $kind, 'title' => $name, 'label' => $name];
	}//end head()

	/**
	 * Whether a product has a kind the portal knows and a whole price.
	 *
	 * @param mixed $kind  The product's kind.
	 * @param mixed $cents The product's price per month.
	 *
	 * @return bool
	 */
	private function isSellable(mixed $kind, mixed $cents): bool {
		return in_array($kind, self::KINDS, true) === true && $this->isCents(value: $cents) === true;
	}//end isSellable()

	/**
	 * Whether a value is a whole, non-negative number of cents.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 */
	private function isCents(mixed $value): bool {
		return is_int($value) === true && $value >= 0;
	}//end isCents()

	/**
	 * The unit, `flat` when the product names none the portal knows.
	 *
	 * @param mixed $value The product's unit.
	 *
	 * @return string
	 */
	private function unit(mixed $value): string {
		if (in_array($value, self::UNITS, true) === true) {
			return $value;
		}

		return 'flat';
	}//end unit()

	/**
	 * The yearly price, or null when there is none.
	 *
	 * @param mixed $value The product's yearly cents.
	 *
	 * @return int|null
	 */
	private function yearly(mixed $value): ?int {
		if ($this->isCents(value: $value) === true) {
			return $value;
		}

		return null;
	}//end yearly()

	/**
	 * The included-feature lines that hold text.
	 *
	 * @param mixed $value The product's features.
	 *
	 * @return array<int, string>
	 */
	private function features(mixed $value): array {
		$out = [];
		if (is_array($value) === false) {
			return $out;
		}

		foreach ($value as $line) {
			if (is_string($line) === true && trim($line) !== '') {
				$out[] = trim($line);
			}
		}

		return $out;
	}//end features()

	/**
	 * Lowest order first, then by name.
	 *
	 * @param array<string, mixed> $left  One entry.
	 * @param array<string, mixed> $right The other.
	 *
	 * @return int
	 */
	private static function compare(array $left, array $right): int {
		$byOrder = ($left['order'] <=> $right['order']);
		if ($byOrder !== 0) {
			return $byOrder;
		}

		return strcmp($left['item']['title'], $right['item']['title']);
	}//end compare()

	/**
	 * The product's id: its `@self.id`, else its `id` or `uuid`.
	 *
	 * @param array<string, mixed> $row The product.
	 *
	 * @return string|null
	 */
	private function identifier(array $row): ?string {
		$id = ($row['@self']['id'] ?? $row['id'] ?? $row['uuid'] ?? null);
		if (is_string($id) === false || trim($id) === '') {
			return null;
		}

		return trim($id);
	}//end identifier()

	/**
	 * A `Y-m-d` day from a date or date-time string, or null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null
	 */
	private function day(mixed $value): ?string {
		if (is_string($value) === false || preg_match('/^\d{4}-\d{2}-\d{2}/', $value) !== 1) {
			return null;
		}

		return substr($value, 0, 10);
	}//end day()
}//end class
