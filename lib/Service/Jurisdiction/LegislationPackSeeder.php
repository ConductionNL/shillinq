<?php

/**
 * Shillinq LegislationPackSeeder.
 *
 * Reads a legislation pack (`lib/Settings/seeds/legislation/<cc>/pack.json`:
 * country, name, chart file, VAT rate file and the outputs it disables) and
 * seeds an administration of that jurisdiction from it: the chart's accounts
 * under the administration, and the pack's VAT rates.
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Jurisdiction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-24-ledger-foreign-legislation/specs/bookkeeping-multi-administratie/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Jurisdiction;

use OCA\Shillinq\Service\Seed\SeedImport;
use OCA\Shillinq\Service\Seed\SeedImporter;
use OCA\Shillinq\Service\Seed\SeedMessages;

/**
 * Seeds an administration from the legislation pack of its jurisdiction.
 *
 * @spec openspec/changes/archive/2026-11-24-ledger-foreign-legislation/specs/bookkeeping-multi-administratie/spec.md
 */
class LegislationPackSeeder {

	/**
	 * The packs' directory under the seed directory.
	 */
	public const PACK_DIR = 'legislation';

	/**
	 * The setup wizard's chart-template value of a pack: this prefix and the lower-case country.
	 */
	public const TEMPLATE_PREFIX = 'legislation-';

	/**
	 * Constructor.
	 *
	 * @param SeedImporter $importer Reads seed files and imports their rows.
	 *
	 * @spec openspec/changes/archive/2026-11-24-ledger-foreign-legislation/specs/bookkeeping-multi-administratie/spec.md
	 */
	public function __construct(
		private readonly SeedImporter $importer,
	) {
	}//end __construct()

	/**
	 * The country of a wizard chart-template value that names a pack, or null.
	 *
	 * @param string $template The chart-template value, e.g. `legislation-be` or `mkb`.
	 *
	 * @return string|null The upper-case country, e.g. `BE`.
	 *
	 * @spec openspec/changes/archive/2026-11-24-ledger-foreign-legislation/specs/bookkeeping-multi-administratie/spec.md
	 */
	public static function countryOfTemplate(string $template): ?string {
		if (str_starts_with($template, self::TEMPLATE_PREFIX) === false) {
			return null;
		}

		$country = strtoupper(substr($template, strlen(self::TEMPLATE_PREFIX)));
		if (preg_match('/^[A-Z]{2}$/', $country) !== 1) {
			return null;
		}

		return $country;
	}//end countryOfTemplate()

	/**
	 * The pack of a country, or an error.
	 *
	 * @param string $country ISO 3166 alpha-2, any case.
	 *
	 * @return array{pack: array<string,mixed>}|array{error: array<string,mixed>}
	 *
	 * @spec openspec/changes/archive/2026-11-24-ledger-foreign-legislation/specs/bookkeeping-multi-administratie/spec.md
	 */
	public function pack(string $country): array {
		$code = strtoupper(trim($country));
		if (preg_match('/^[A-Z]{2}$/', $code) !== 1) {
			return ['error' => ['success' => false, 'message' => 'Not a country code: ' . $country]];
		}

		$file = $this->importer->read(fileName: $this->path(country: $code, file: 'pack.json'));
		if (isset($file['error']) === true) {
			return ['error' => ['success' => false, 'message' => 'No legislation pack for ' . $code . '.']];
		}

		$pack = $file['data'];
		if ($this->isWellFormedPack(pack: $pack, code: $code) === false) {
			return ['error' => ['success' => false, 'message' => 'The legislation pack for ' . $code . ' is malformed.']];
		}

		return ['pack' => $pack];
	}//end pack()

	/**
	 * Whether a pack file's data is a pack of the given country naming its chart and VAT rate files.
	 *
	 * @param mixed  $pack The decoded pack.json data.
	 * @param string $code The upper-case country the pack must belong to.
	 *
	 * @return bool
	 *
	 * @psalm-assert-if-true array<string,mixed> $pack
	 */
	private function isWellFormedPack(mixed $pack, string $code): bool {
		return is_array($pack) === true && strtoupper((string)($pack['country'] ?? '')) === $code
			&& is_string($pack['chart'] ?? null) === true && is_string($pack['vatRates'] ?? null) === true;
	}//end isWellFormedPack()

	/**
	 * Seed an administration's chart of accounts and the VAT rates from its country's pack.
	 *
	 * Idempotent: an account already in the administration (by number) and a
	 * rate already present (by code) are skipped.
	 *
	 * @param string $country          ISO 3166 alpha-2.
	 * @param string $administrationId The administration the accounts belong to.
	 *
	 * @return array<string,mixed> `success`, `message`, and the `chart` and `vatRates` import results.
	 *
	 * @spec openspec/changes/archive/2026-11-24-ledger-foreign-legislation/specs/bookkeeping-multi-administratie/spec.md
	 */
	public function seed(string $country, string $administrationId): array {
		if ($administrationId === '') {
			return ['success' => false, 'message' => 'administrationId must not be empty.'];
		}

		$loaded = $this->loadPackRows(country: $country);
		if (isset($loaded['error']) === true) {
			return $loaded['error'];
		}

		$code = $loaded['country'];
		$chart = $this->seedChart(code: $code, accounts: $loaded['accounts'], administrationId: $administrationId);
		$vatRates = $this->seedVatRates(code: $code, rates: $loaded['rates']);

		return $this->seedOutcome(code: $code, chart: $chart, vatRates: $vatRates);
	}//end seed()

	/**
	 * Read a country's pack and the account and VAT rate rows it names.
	 *
	 * @param string $country ISO 3166 alpha-2, any case.
	 *
	 * @return array{country: string, accounts: list<array<string,mixed>>, rates: list<array<string,mixed>>}|array{error: array<string,mixed>}
	 */
	private function loadPackRows(string $country): array {
		$found = $this->pack(country: $country);
		if (isset($found['error']) === true) {
			return ['error' => $found['error']];
		}

		$pack = $found['pack'];
		$code = strtoupper((string)$pack['country']);

		$accounts = $this->rows(country: $code, file: (string)$pack['chart'], key: 'accounts');
		if (isset($accounts['error']) === true) {
			return ['error' => $accounts['error']];
		}

		$rates = $this->rows(country: $code, file: (string)$pack['vatRates'], key: 'tariffs');
		if (isset($rates['error']) === true) {
			return ['error' => $rates['error']];
		}

		return ['country' => $code, 'accounts' => $accounts['rows'], 'rates' => $rates['rows']];
	}//end loadPackRows()

	/**
	 * Import the pack's chart of accounts into the administration, skipping accounts it already has.
	 *
	 * @param string                    $code             The upper-case country.
	 * @param list<array<string,mixed>> $accounts         The account rows.
	 * @param string                    $administrationId The administration the accounts belong to.
	 *
	 * @return array<string,mixed> The import result.
	 */
	private function seedChart(string $code, array $accounts, string $administrationId): array {
		return $this->importer->import(
			import: new SeedImport(
				schema: 'Account',
				rows: $accounts,
				match: static fn ($account): array => [
					'accountNumber' => $account['accountNumber'],
					'administrationId' => $administrationId,
				],
				administrationId: $administrationId,
			),
			messages: new SeedMessages(
				seededLog: 'Shillinq: legislation pack chart seeded',
				seededMessage: 'Chart of accounts seeded from the ' . $code . ' legislation pack.',
				failedLog: 'Shillinq: legislation pack chart seeding failed',
				logContext: ['country' => $code],
			)
		);
	}//end seedChart()

	/**
	 * Import the pack's VAT rates, tagged with the country, skipping codes already present.
	 *
	 * @param string                    $code  The upper-case country.
	 * @param list<array<string,mixed>> $rates The VAT tariff rows.
	 *
	 * @return array<string,mixed> The import result.
	 */
	private function seedVatRates(string $code, array $rates): array {
		return $this->importer->importAsSystem(
			import: new SeedImport(
				schema: 'VatTariff',
				rows: array_map(static fn (array $rate): array => ($rate + ['jurisdiction' => $code]), $rates),
				match: static fn ($rate): array => ['code' => $rate['code']],
			),
			messages: new SeedMessages(
				seededLog: 'Shillinq: legislation pack VAT rates seeded',
				seededMessage: 'VAT rates seeded from the ' . $code . ' legislation pack.',
				failedLog: 'Shillinq: legislation pack VAT rate seeding failed',
				logContext: ['country' => $code],
			)
		);
	}//end seedVatRates()

	/**
	 * The combined result of seeding the chart and the VAT rates.
	 *
	 * @param string              $code     The upper-case country.
	 * @param array<string,mixed> $chart    The chart import result.
	 * @param array<string,mixed> $vatRates The VAT rate import result.
	 *
	 * @return array<string,mixed> `success`, `message`, `country`, `chart` and `vatRates`.
	 */
	private function seedOutcome(string $code, array $chart, array $vatRates): array {
		$success = (($chart['success'] ?? false) === true) && (($vatRates['success'] ?? false) === true);
		$message = 'Seeding from the ' . $code . ' legislation pack failed.';
		if ($success === true) {
			$message = 'Seeded from the ' . $code . ' legislation pack.';
		}

		return [
			'success' => $success,
			'message' => $message,
			'country' => $code,
			'chart' => $chart,
			'vatRates' => $vatRates,
		];
	}//end seedOutcome()

	/**
	 * The rows of a pack file.
	 *
	 * @param string $country The upper-case country.
	 * @param string $file    The file name inside the pack.
	 * @param string $key     The key that holds the rows.
	 *
	 * @return array{rows: list<array<string,mixed>>}|array{error: array<string,mixed>}
	 */
	private function rows(string $country, string $file, string $key): array {
		if (preg_match('/^[a-z0-9-]+\.json$/', $file) !== 1) {
			return ['error' => ['success' => false, 'message' => 'The ' . $country . ' legislation pack names an invalid file.']];
		}

		$read = $this->importer->read(fileName: $this->path(country: $country, file: $file));
		if (isset($read['error']) === true) {
			return ['error' => $read['error']];
		}

		$rows = array_values(array_filter((array)($read['data'][$key] ?? []), 'is_array'));
		if ($rows === []) {
			return ['error' => ['success' => false, 'message' => 'The ' . $country . ' legislation pack file ' . $file . ' has no ' . $key . '.']];
		}

		return ['rows' => $rows];
	}//end rows()

	/**
	 * A pack file's path under the seed directory.
	 *
	 * @param string $country The upper-case country.
	 * @param string $file    The file name.
	 *
	 * @return string
	 */
	private function path(string $country, string $file): string {
		return self::PACK_DIR . '/' . strtolower($country) . '/' . $file;
	}//end path()
}//end class
