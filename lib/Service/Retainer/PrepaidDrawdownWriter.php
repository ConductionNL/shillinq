<?php

/**
 * Prepaid Drawdown Writer
 *
 * Draws an approved humaniq time entry down from the prepaid pool it matches
 * (REQ-RETN-015): one materialized RetainerDrawdown per entry, in hours, and
 * the pool saved again so its materialised balance moves with it (design D6).
 * An entry that stops counting (un-approved, deleted, no hours) reverses its
 * drawdown. The match order is configuration ({@see PrepaidDrawdownRules});
 * no match or more than one candidate writes nothing and is logged.
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Retainer
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/prepaid-hour-bundles/specs/retainer-billing-management/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Retainer;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Support\RegisterSlug;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCA\Shillinq\Util\ObjectRows;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * Writes and reverses the drawdown of one entry.
 *
 * @spec openspec/changes/prepaid-hour-bundles/specs/retainer-billing-management/spec.md
 */
class PrepaidDrawdownWriter {
	/**
	 * Construct the writer.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object service.
	 * @param IAppConfig             $appConfig     For shillinq's register slug.
	 * @param LoggerInterface        $logger        Why an entry drew nothing.
	 * @param PrepaidPoolMatcher     $matcher       Picks the pool.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
		private readonly PrepaidPoolMatcher $matcher,
	) {
	}//end __construct()

	/**
	 * Bring the entry's drawdown in line with the entry.
	 *
	 * @param PrepaidDrawdownRules      $rules   The source's rules.
	 * @param string                    $entryId The entry's id.
	 * @param array<string, mixed>|null $entry   The entry now; null when deleted.
	 *
	 * @return string What happened: drawn, kept, reversed, unmatched or none.
	 *
	 * @spec openspec/changes/prepaid-hour-bundles/specs/retainer-billing-management/spec.md
	 */
	public function sync(PrepaidDrawdownRules $rules, string $entryId, ?array $entry): string {
		if ($entryId === '') {
			return 'none';
		}

		$current = $this->materialized(entryId: $entryId);
		if ($entry !== null && $rules->counts(entry: $entry) === true) {
			if ($current !== null) {
				return 'kept';
			}

			return $this->draw(rules: $rules, entryId: $entryId, entry: $entry);
		}

		if ($current === null) {
			return 'none';
		}

		$reason = 'time entry no longer approved';
		if ($entry === null) {
			$reason = 'time entry deleted';
		}

		$this->reverse(drawdown: $current, reason: $reason);
		return 'reversed';
	}//end sync()

	/**
	 * Write the drawdown of a counting entry on its matched pool.
	 *
	 * @param PrepaidDrawdownRules $rules   The source's rules.
	 * @param string               $entryId The entry's id.
	 * @param array<string, mixed> $entry   The entry.
	 *
	 * @return string drawn or unmatched.
	 */
	private function draw(PrepaidDrawdownRules $rules, string $entryId, array $entry): string {
		$outcome = $this->matcher->match(rules: $rules, entry: $entry, pools: $this->candidatePools(rules: $rules, entry: $entry));
		$pool    = $outcome['pool'];
		if ($pool === null) {
			$this->logger->info('Prepaid drawdown: entry draws nothing', ['entry' => $entryId, 'reason' => $outcome['reason']]);
			return 'unmatched';
		}

		$poolId = ObjectIdentifier::resolve(saved: $pool);
		$this->save(
			schema: 'RetainerDrawdown',
			object: [
				'drawdownId'       => 'DRW-'.$entryId,
				'poolId'           => $poolId,
				'timeEntryId'      => $entryId,
				'drawdownDate'     => (string) ($entry[$rules->dateField] ?? ''),
				'hoursOrAmount'    => (float) $entry[$rules->hoursField],
				'administrationId' => (string) ($pool['administrationId'] ?? ''),
				'status'           => 'materialized',
				'description'      => (string) ($entry['description'] ?? ''),
			],
			uuid: null
		);
		$this->refreshPool(poolId: $poolId, pool: $pool);

		return 'drawn';
	}//end draw()

	/**
	 * Mark a drawdown reversed and refresh its pool's balance.
	 *
	 * @param array<string, mixed> $drawdown The materialized drawdown.
	 * @param string               $reason   Why.
	 *
	 * @return void
	 */
	private function reverse(array $drawdown, string $reason): void {
		$drawdown['status']         = 'reversed';
		$drawdown['reversalReason'] = $reason;
		$this->save(schema: 'RetainerDrawdown', object: $drawdown, uuid: ObjectIdentifier::resolve(saved: $drawdown));
		$this->refreshPool(poolId: (string) ($drawdown['poolId'] ?? ''));
	}//end reverse()

	/**
	 * The entry's materialized drawdown, if any.
	 *
	 * @param string $entryId The entry's id.
	 *
	 * @return array<string, mixed>|null The drawdown.
	 */
	private function materialized(string $entryId): ?array {
		$rows = $this->find(schema: 'RetainerDrawdown', filters: ['timeEntryId' => $entryId, 'status' => 'materialized']);
		return ($rows[0] ?? null);
	}//end materialized()

	/**
	 * The active prepaid pools any rule could match, read once per rule key.
	 *
	 * @param PrepaidDrawdownRules $rules The source's rules.
	 * @param array<string, mixed> $entry The entry.
	 *
	 * @return array<int, array<string, mixed>> The pools.
	 */
	private function candidatePools(PrepaidDrawdownRules $rules, array $entry): array {
		$pools = [];
		foreach ($rules->match as $rule) {
			$key = trim((string) ($entry[(string) ($rule['entryField'] ?? '')] ?? ''));
			if ($key === '') {
				continue;
			}

			$filters = [(string) ($rule['poolField'] ?? '') => $key, 'poolKind' => 'prepaid', 'status' => 'active'];
			foreach ($this->find(schema: 'RetainerPool', filters: $filters) as $pool) {
				$pools[ObjectIdentifier::resolve(saved: $pool)] = $pool;
			}
		}

		return array_values($pools);
	}//end candidatePools()

	/**
	 * Save the pool unchanged so its aggregate-reference balance is recomputed.
	 *
	 * @param string                    $poolId The pool's id.
	 * @param array<string, mixed>|null $pool   The pool when already read.
	 *
	 * @return void
	 */
	private function refreshPool(string $poolId, ?array $pool=null): void {
		if ($pool === null && $poolId !== '') {
			$pool = ObjectIdentifier::findOne(scoped: $this->scoped(schema: 'RetainerPool'), id: $poolId);
		}

		if ($pool !== null) {
			$this->save(schema: 'RetainerPool', object: $pool, uuid: $poolId);
		}
	}//end refreshPool()

	/**
	 * Rows of a shillinq schema.
	 *
	 * @param string                $schema  The schema.
	 * @param array<string, string> $filters The filters.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 */
	private function find(string $schema, array $filters): array {
		$rows = [];
		foreach (ObjectRows::all(rows: $this->scoped(schema: $schema)->findAll(['filters' => $filters])) as $row) {
			if (is_array($row) === true) {
				$rows[] = $row;
			}
		}

		return $rows;
	}//end find()

	/**
	 * Save a shillinq object.
	 *
	 * @param string               $schema The schema.
	 * @param array<string, mixed> $object The object.
	 * @param string|null          $uuid   The id to update; null creates.
	 *
	 * @return void
	 */
	private function save(string $schema, array $object, ?string $uuid): void {
		$this->objectService->saveObject(
			object: $object,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $this->register(), schema: $schema), uuid: $uuid)
		);
	}//end save()

	/**
	 * The object service scoped to a shillinq schema.
	 *
	 * @param string $schema The schema.
	 *
	 * @return ObjectServiceInterface The scoped service.
	 */
	private function scoped(string $schema): ObjectServiceInterface {
		return $this->objectService->setRegister($this->register())->setSchema($schema);
	}//end scoped()

	/**
	 * Shillinq's register slug.
	 *
	 * @return string The slug.
	 */
	private function register(): string {
		return RegisterSlug::fromConfig(config: $this->appConfig);
	}//end register()
}//end class
