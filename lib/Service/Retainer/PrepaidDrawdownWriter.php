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
	 * @param EntryChange $change The entry now and its rules.
	 *
	 * @return string What happened: drawn, kept, reversed, unmatched or none.
	 *
	 * @spec openspec/changes/prepaid-hour-bundles/specs/retainer-billing-management/spec.md
	 */
	public function sync(EntryChange $change): string {
		if ($change->entryId === '') {
			return 'none';
		}

		$current = $this->materialized(entryId: $change->entryId);
		if ($change->counts() === true) {
			return $this->keep(change: $change, current: $current);
		}

		if ($current === null) {
			return 'none';
		}

		$this->reverse(drawdown: $current, reason: $change->reversalReason());
		return 'reversed';
	}//end sync()

	/**
	 * Keep the drawdown of a counting entry, writing it when there is none.
	 *
	 * @param EntryChange               $change  The counting entry.
	 * @param array<string, mixed>|null $current Its materialized drawdown.
	 *
	 * @return string kept, drawn or unmatched.
	 */
	private function keep(EntryChange $change, ?array $current): string {
		if ($current !== null) {
			return 'kept';
		}

		$outcome = $this->matcher->match(change: $change, pools: $this->candidatePools(change: $change));
		if ($outcome['pool'] === null) {
			$this->logger->info('Prepaid drawdown: entry draws nothing', ['entry' => $change->entryId, 'reason' => $outcome['reason']]);
			return 'unmatched';
		}

		$this->save(schema: 'RetainerDrawdown', object: $this->drawdown(change: $change, pool: $outcome['pool']));
		$this->refreshPool(poolId: ObjectIdentifier::resolve(saved: $outcome['pool']), pool: $outcome['pool']);

		return 'drawn';
	}//end keep()

	/**
	 * The drawdown row of a counting entry on its pool.
	 *
	 * @param EntryChange          $change The counting entry.
	 * @param array<string, mixed> $pool   The matched pool.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function drawdown(EntryChange $change, array $pool): array {
		return [
			'drawdownId'       => 'DRW-'.$change->entryId,
			'poolId'           => ObjectIdentifier::resolve(saved: $pool),
			'timeEntryId'      => $change->entryId,
			'drawdownDate'     => $change->field(field: $change->rules->dateField),
			'hoursOrAmount'    => $change->hours(),
			'administrationId' => (string) ($pool['administrationId'] ?? ''),
			'status'           => 'materialized',
			'description'      => $change->field(field: 'description'),
		];
	}//end drawdown()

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
		$this->save(schema: 'RetainerDrawdown', object: $drawdown);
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
	 * @param EntryChange $change The counting entry.
	 *
	 * @return array<int, array<string, mixed>> The pools.
	 */
	private function candidatePools(EntryChange $change): array {
		$pools = [];
		foreach ($this->matcher->keys(change: $change) as [$poolField, $key]) {
			$filters = [$poolField => $key, 'poolKind' => 'prepaid', 'status' => 'active'];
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
			$this->save(schema: 'RetainerPool', object: $pool);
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
	 * An object that carries an id is updated, one without is created.
	 *
	 * @param string               $schema The schema.
	 * @param array<string, mixed> $object The object.
	 *
	 * @return void
	 */
	private function save(string $schema, array $object): void {
		$this->objectService->saveObject(object: $object, options: $this->saveOptions(schema: $schema, uuid: ObjectIdentifier::resolve(saved: $object)));
	}//end save()

	/**
	 * Save options in shillinq's register: an update when the id is known, else a create.
	 *
	 * @param string $schema The schema.
	 * @param string $uuid   The object's id, '' for a new one.
	 *
	 * @return ObjectSaveOptions The options.
	 */
	private function saveOptions(string $schema, string $uuid): ObjectSaveOptions {
		$target = new ObjectFindTarget(register: $this->register(), schema: $schema);
		if ($uuid === '') {
			return new ObjectSaveOptions(target: $target);
		}

		return new ObjectSaveOptions(target: $target, uuid: $uuid);
	}//end saveOptions()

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
