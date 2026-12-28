<?php

/**
 * Shillinq BBV Seed Service
 *
 * Imports BBV (Besluit Begroting en Verantwoording) stam-data — taakvelden,
 * economische categorieen, beleidsindicatoren, and RGS-decentraal mappings —
 * into OpenRegister for BBV-tenants (gemeente, provincie, waterschap). Idempotent
 * per (schema, deduplication-key): re-running skips records that already exist,
 * preserving operator edits per REQ-BBV-001/002/007.
 *
 * @category Service
 * @package  OCA\Shillinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-bbv-compliance/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Kernel\Contracts\BbvSeedServiceInterface;
use OCA\Shillinq\Support\RegisterSlug;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Imports BBV stam-data catalogues into OpenRegister idempotently.
 *
 * @spec openspec/specs/bookkeeping-bbv-compliance/spec.md
 */
class BbvSeedService implements BbvSeedServiceInterface {

	/**
	 * Catalogue descriptors mapping each seed file to its root array key, target
	 * schema, and deduplication field.
	 *
	 * @var array<int, array<string, string>>
	 */
	private const CATALOGUES = [
		[
			'file' => 'bbv-taakvelden-gemeente-2025.json',
			'key' => 'taskFields',
			'schema' => 'Taakveld',
			'dedup' => 'code',
			'secondaryDedup' => 'overheidslaag',
		],
		[
			'file' => 'bbv-taakvelden-provincia-2025.json',
			'key' => 'taskFields',
			'schema' => 'Taakveld',
			'dedup' => 'code',
			'secondaryDedup' => 'overheidslaag',
		],
		[
			'file' => 'bbv-taakvelden-waterschap-2025.json',
			'key' => 'taskFields',
			'schema' => 'Taakveld',
			'dedup' => 'code',
			'secondaryDedup' => 'overheidslaag',
		],
		['file' => 'economische-categorieen-2025.json', 'key' => 'economischeCategorieen', 'schema' => 'EconomischeCategorie', 'dedup' => 'code'],
		['file' => 'beleidsindicatoren-bbv-2025.json', 'key' => 'beleidsindicatoren', 'schema' => 'BeleidsIndicator', 'dedup' => 'code'],
		[
			'file' => 'rgs-decentraal-2025.json',
			'key' => 'mappings',
			'schema' => 'BbvAccountMapping',
			'dedup' => 'accountNumber',
			'secondaryDedup' => 'administrationId',
		],
	];

	/**
	 * Construct the BBV seed service.
	 *
	 * @param ContainerInterface $container DI container — OR's ObjectService is fetched lazily.
	 * @param IAppConfig $appConfig App config for register-slug resolution.
	 * @param LoggerInterface $logger Nextcloud logger.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Seed all BBV stam-data catalogues idempotently.
	 *
	 * @return array<string,mixed> Result with success flag and per-schema counts.
	 *
	 * @spec openspec/specs/bookkeeping-bbv-compliance/spec.md
	 */
	public function seedAll(): array {
		try {
			$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
		} catch (\Throwable $e) {
			return ['success' => false, 'message' => $e->getMessage()];
		}

		$run = $this->seedCatalogues(objectService: $objectService);
		if ($run['failed'] !== []) {
			return ['success' => false, 'message' => implode('; ', $run['failed']), 'counts' => $run['counts']];
		}

		return ['success' => true, 'counts' => $run['counts']];
	}//end seedAll()

	/**
	 * Seed every catalogue; one the schema refuses is reported and does not stop the ones after it.
	 *
	 * @param object $objectService OpenRegister ObjectService.
	 *
	 * @return array{counts: array<string, array{seeded:int,skipped:int}>, failed: list<string>}
	 */
	private function seedCatalogues(object $objectService): array {
		$counts = [];
		$failed = [];
		foreach (self::CATALOGUES as $catalogue) {
			try {
				$result = $this->seedCatalogue(objectService: $objectService, catalogue: $catalogue);
			} catch (\Throwable $e) {
				$failed[] = $catalogue['file'] . ': ' . $e->getMessage();
				continue;
			}

			$counts = $this->addCounts(counts: $counts, tally: ['schema' => $catalogue['schema']] + $result);
		}

		return ['counts' => $counts, 'failed' => $failed];
	}//end seedCatalogues()

	/**
	 * Add one catalogue's counts to its schema's bucket.
	 *
	 * Several files feed one schema (the three Taakveld files for gemeente, provincie
	 * and waterschap), so the counts accumulate per schema instead of overwriting.
	 *
	 * @param array<string, array{seeded:int,skipped:int}>   $counts The counts so far.
	 * @param array{schema:string,seeded:int,skipped:int} $tally  One catalogue's schema and counts.
	 *
	 * @return array<string, array{seeded:int,skipped:int}>
	 */
	private function addCounts(array $counts, array $tally): array {
		$bucket = ($counts[$tally['schema']] ?? ['seeded' => 0, 'skipped' => 0]);
		$bucket['seeded']  += (int)$tally['seeded'];
		$bucket['skipped'] += (int)$tally['skipped'];
		$counts[$tally['schema']] = $bucket;

		return $counts;
	}//end addCounts()

	/**
	 * Import one BBV stam-data catalogue idempotently.
	 *
	 * @param object $objectService OpenRegister ObjectService.
	 * @param array<string,string> $catalogue Catalogue descriptor (file/key/schema/dedup).
	 *
	 * @return array{seeded:int,skipped:int}
	 */
	private function seedCatalogue(object $objectService, array $catalogue): array {
		$rows = $this->loadRows(file: $catalogue['file'], key: $catalogue['key']);

		return $this->importRows(
			objectService: $objectService,
			rows: $rows,
			target: [
				'schema' => $catalogue['schema'],
				'field' => $catalogue['dedup'],
				'secondary' => ($catalogue['secondaryDedup'] ?? null),
			]
		);

	}//end seedCatalogue()

	/**
	 * Load and parse the rows for a catalogue seed file.
	 *
	 * @param string $file Seed filename under lib/Settings/seeds/.
	 * @param string $key Root array key holding the rows.
	 *
	 * @return array<int, array<string, mixed>> The catalogue rows (empty on error).
	 */
	private function loadRows(string $file, string $key): array {
		$seedPath = __DIR__ . '/../Settings/seeds/' . $file;
		if (file_exists($seedPath) === false) {
			$this->logger->warning('Shillinq: BBV seed file not found: ' . $file);
			return [];
		}

		$content = file_get_contents($seedPath);
		if ($content === false) {
			return [];
		}

		$data = json_decode($content, true);
		if (json_last_error() !== JSON_ERROR_NONE) {
			$this->logger->error('Shillinq: BBV seed parse error in ' . $file . ': ' . json_last_error_msg());
			return [];
		}

		return ($data[$key] ?? []);
	}//end loadRows()

	/**
	 * Import catalogue rows into a schema, skipping existing dedup keys.
	 *
	 * @param object $objectService OpenRegister ObjectService.
	 * @param array<int, array<string, mixed>> $rows Catalogue rows.
	 * @param array{schema: string, field: string, secondary: string|null} $target Schema slug, dedup key field, optional secondary.
	 *
	 * @return array{seeded:int,skipped:int}
	 */
	private function importRows(
		object $objectService,
		array $rows,
		array $target,
	): array {
		$schema              = $target['schema'];
		$dedupField          = $target['field'];
		$secondaryDedupField = $target['secondary'];
		$seeded = 0;
		$skipped = 0;
		$registerSlug = RegisterSlug::fromConfig(config: $this->appConfig);

		foreach ($rows as $row) {
			$filters = $this->dedupFilters(row: $row, dedupField: $dedupField, secondaryDedupField: $secondaryDedupField);
			if ($filters === null) {
				continue;
			}

			$existing = $objectService
				->setRegister($registerSlug)
				->setSchema($schema)
				->findAll(['filters' => $filters, 'limit' => 1]);

			if (empty($existing) === false) {
				$skipped++;
				continue;
			}

			$objectService->saveObject(
				object: $row,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $registerSlug, schema: $schema))
			);
			$seeded++;
		}//end foreach

		return ['seeded' => $seeded, 'skipped' => $skipped];
	}//end importRows()

	/**
	 * The dedup filters of a catalogue row, or null when it has no dedup value.
	 *
	 * @param array<string, mixed> $row                 Catalogue row.
	 * @param string               $dedupField          Field used as the dedup key.
	 * @param string|null          $secondaryDedupField Optional secondary field for the dedup key.
	 *
	 * @return array<string, mixed>|null
	 */
	private function dedupFilters(array $row, string $dedupField, string|null $secondaryDedupField): array|null {
		$dedupValue = ($row[$dedupField] ?? null);
		if ($dedupValue === null) {
			return null;
		}

		$filters = [$dedupField => $dedupValue];

		if ($secondaryDedupField !== null) {
			$secondaryValue = ($row[$secondaryDedupField] ?? null);
			if ($secondaryValue !== null) {
				$filters[$secondaryDedupField] = $secondaryValue;
			}
		}

		return $filters;
	}//end dedupFilters()
}//end class
