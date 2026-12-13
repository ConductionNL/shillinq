<?php

/**
 * Shillinq Transaction Sample Service
 *
 * The steekproef of the rekenkamer audit pack: a reproducible sample of the
 * posted GL transactions of one period, for an auditor's substantive testing.
 * Every transaction is ranked by the SHA-256 of the seed and its id, and the
 * lowest ranks are drawn, so the same seed over the same postings draws the
 * same transactions in the same order, and a posting added later never
 * reorders the ones already drawn ahead of it.
 *
 * @category Service
 * @package  OCA\Shillinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-rekenkamer-audit-pack/spec.md#requirement-an-auditor-draws-a-reproducible-sample-of-posted-transactions-req-rek-002
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use OCA\Shillinq\Kernel\Contracts\TransactionSampleServiceInterface;
use OCA\Shillinq\Service\Relation\RelationRecords;

/**
 * Draws a reproducible sample of posted GL transactions.
 *
 * @category Service
 * @package  OCA\Shillinq\Service
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/shillinq
 *
 * @spec openspec/specs/bookkeeping-rekenkamer-audit-pack/spec.md#requirement-an-auditor-draws-a-reproducible-sample-of-posted-transactions-req-rek-002
 */
class TransactionSampleService implements TransactionSampleServiceInterface {

	/**
	 * Constructor.
	 *
	 * @param RelationRecords $records Administration-scoped reads of the transactions.
	 *
	 * @spec openspec/specs/bookkeeping-rekenkamer-audit-pack/spec.md#requirement-an-auditor-draws-a-reproducible-sample-of-posted-transactions-req-rek-002
	 */
	public function __construct(
		private readonly RelationRecords $records,
	) {
	}//end __construct()

	/**
	 * A reproducible sample of the posted GL transactions of one period.
	 *
	 * @param string $administrationId The administration.
	 * @param string $periodId         The fiscal period.
	 * @param int    $sampleSize       How many transactions to draw.
	 * @param string $seed             The seed: the same seed draws the same sample.
	 *
	 * @return array{administrationId: string, periodId: string, sampleSize: int, seed: string, seedHash: string, population: int, results: array<int, array<string, mixed>>}
	 *
	 * @spec openspec/specs/bookkeeping-rekenkamer-audit-pack/spec.md#requirement-an-auditor-draws-a-reproducible-sample-of-posted-transactions-req-rek-002
	 */
	public function sample(string $administrationId, string $periodId, int $sampleSize, string $seed): array {
		$posted = $this->records->rows(
			schema: 'GLTransaction',
			administrationId: $administrationId,
			filters: ['periodId' => $periodId, 'state' => 'posted']
		);

		return [
			'administrationId' => $administrationId,
			'periodId'         => $periodId,
			'sampleSize'       => $sampleSize,
			'seed'             => $seed,
			'seedHash'         => hash('sha256', implode("\n", [$periodId, $administrationId, (string) $sampleSize, $seed])),
			'population'       => count($posted),
			'results'          => self::draw(rows: $posted, sampleSize: $sampleSize, seed: $seed),
		];
	}//end sample()

	/**
	 * The drawn rows, lowest rank first, each with its 1-based position.
	 *
	 * Only the posted rows of the period reach this point; a row without an id
	 * cannot be ranked reproducibly and is left out.
	 *
	 * @param array<int, array<string, mixed>> $rows       The population.
	 * @param int                              $sampleSize How many rows to draw.
	 * @param string                           $seed       The seed.
	 *
	 * @return array<int, array<string, mixed>> The sample.
	 *
	 * @spec openspec/specs/bookkeeping-rekenkamer-audit-pack/spec.md#requirement-an-auditor-draws-a-reproducible-sample-of-posted-transactions-req-rek-002
	 */
	public static function draw(array $rows, int $sampleSize, string $seed): array {
		$ranked = [];
		foreach ($rows as $row) {
			$id = (string) ($row['id'] ?? '');
			if ($id === '') {
				continue;
			}

			$ranked[] = ['rank' => hash('sha256', $seed . "\n" . $id), 'id' => $id, 'row' => $row];
		}

		usort(
			$ranked,
			static fn (array $a, array $b): int => [$a['rank'], $a['id']] <=> [$b['rank'], $b['id']]
		);

		$sample = [];
		foreach (array_slice($ranked, 0, max(0, $sampleSize)) as $index => $entry) {
			$sample[] = [
				'position'          => ($index + 1),
				'id'                => $entry['id'],
				'transactionNumber' => $entry['row']['transactionNumber'] ?? null,
				'postingDate'       => $entry['row']['postingDate'] ?? null,
				'description'       => $entry['row']['description'] ?? null,
				'journalEntryId'    => $entry['row']['journalEntryId'] ?? null,
				'lines'             => $entry['row']['lines'] ?? [],
			];
		}

		return $sample;
	}//end draw()
}//end class
