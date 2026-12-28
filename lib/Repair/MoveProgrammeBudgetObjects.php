<?php

/**
 * Shillinq MoveProgrammeBudgetObjects Repair Step
 *
 * The programme budget had two definitions of four schemas: one in
 * `shillinq_register.json` and one in the programmabegroting fragment, under
 * the same Dutch slugs. They are now one English schema each (BudgetAmendment,
 * BudgetParagraph, BudgetReserve, BudgetProvision). Objects stored before that
 * change still sit under the Dutch slugs with the legacy field names; this
 * step copies each one into its new schema with the new field names.
 *
 * SAFETY. Idempotent and non-destructive: a source object is copied only when
 * no target object with the same natural key exists, the source is never
 * deleted, and a \Throwable never blocks the upgrade. Standing reserves and
 * provisions (no `budgetId`) belong to the public-sector register and stay.
 *
 * @category Repair
 * @package  OCA\Shillinq\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Repair;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Kernel\Contracts\RegisterLocationInterface;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Copies stored programme budget objects from the Dutch schemas to the English ones.
 *
 * @spec openspec/specs/bookkeeping-programmabegroting/spec.md
 */
class MoveProgrammeBudgetObjects implements IRepairStep {

	/**
	 * Legacy and fragment paragraph type values => the English list in BbvParagraphType.
	 *
	 * @var array<string, string>
	 */
	public const PARAGRAPH_TYPES = [
		'lokaleHeffingen' => 'local-levies',
		'local_levies' => 'local-levies',
		'weerstandsvermogenRisicobeheersing' => 'resilience',
		'Resilience' => 'resilience',
		'onderhoudKapitaalgoederen' => 'maintenance-of-capital-goods',
		'maintenance_capital_goods' => 'maintenance-of-capital-goods',
		'financiering' => 'financing',
		'Financing' => 'financing',
		'bedrijfsvoering' => 'operations',
		'Operations' => 'operations',
		'verbondenPartijen' => 'affiliated-parties',
		'affiliated_parties' => 'affiliated-parties',
		'grondbeleid' => 'land-policy',
		'LandPolicy' => 'land-policy',
	];

	/**
	 * Source slug => [target slug, fields of the natural key].
	 *
	 * @var array<string, array{0: string, 1: array<int, string>}>
	 */
	private const MOVES = [
		'Begrotingswijziging' => ['BudgetAmendment', ['administrationId', 'budgetId', 'changeNumber']],
		'Paragraaf' => ['BudgetParagraph', ['administrationId', 'budgetId', 'financialYear', 'type']],
		'Reserve' => ['BudgetReserve', ['administrationId', 'budgetId', 'name']],
		'Voorziening' => ['BudgetProvision', ['administrationId', 'budgetId', 'name']],
	];

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface    $objectService OpenRegister's object service.
	 * @param RegisterLocationInterface $settings      Where the register lives.
	 * @param LoggerInterface           $logger        Logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly RegisterLocationInterface $settings,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The step's name.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/bookkeeping-programmabegroting/spec.md
	 */
	public function getName(): string {
		return 'Shillinq: move stored programme budget objects to their English schemas';
	}//end getName()

	/**
	 * Copy every source object that has no counterpart in its target schema yet.
	 *
	 * @param IOutput $output The repair output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-programmabegroting/spec.md
	 */
	public function run(IOutput $output): void {
		$register = $this->settings->getRegisterSlug();
		foreach (self::MOVES as $source => [$target, $keyFields]) {
			try {
				$moved = $this->moveSchema(register: $register, source: $source, target: $target, keyFields: $keyFields);
				$output->info(sprintf('Shillinq: %d %s object(s) moved to %s.', $moved, $source, $target));
			} catch (Throwable $e) {
				$output->warning('Shillinq: moving ' . $source . ' to ' . $target . ' failed: ' . $e->getMessage());
				$this->logger->warning('Shillinq: moving programme budget objects failed', ['schema' => $source, 'exception' => $e->getMessage()]);
			}
		}
	}//end run()

	/**
	 * Map one source object to its target schema's fields.
	 *
	 * @param string              $source The source slug.
	 * @param array<string,mixed> $row    The source object.
	 *
	 * @return array<string,mixed>|null The target object, or null when the row is not one to move.
	 *
	 * @spec openspec/specs/bookkeeping-programmabegroting/spec.md
	 */
	public static function map(string $source, array $row): ?array {
		unset($row['@self'], $row['id'], $row['uuid']);
		switch ($source) {
			case 'Begrotingswijziging':
				return self::mapAmendment(row: $row);
			case 'Paragraaf':
				return self::mapParagraph(row: $row);
			case 'Reserve':
			case 'Voorziening':
				// A standing reserve or provision has no budget and stays where it is.
				if (trim((string)($row['budgetId'] ?? '')) === '') {
					return null;
				}
				return self::prune(row: $row);
			default:
				return null;
		}
	}//end map()

	/**
	 * Map a Begrotingswijziging in either legacy shape to a BudgetAmendment.
	 *
	 * @param array<string,mixed> $row The source object.
	 *
	 * @return array<string,mixed> The BudgetAmendment.
	 */
	private static function mapAmendment(array $row): array {
		$renames = [
			'number' => 'changeNumber',
			'reason' => 'description',
			'councilResolutionNumber' => 'councilResolution',
			'councilResolutionDate' => 'determinationDate',
			'effectievedatum' => 'effectiveFrom',
		];
		$out = $row;
		foreach ($renames as $old => $new) {
			if (array_key_exists($old, $row) === true) {
				$out[$new] = $out[$new] ?? $row[$old];
				unset($out[$old]);
			}
		}

		// The legacy shape held one programme line; it becomes one movement.
		$lineFields = ['programme', 'taskField', 'economicCategory', 'originalAmountCents', 'amountChangeCents', 'newAmountCents'];
		$line       = array_intersect_key($row, array_flip($lineFields));
		$out        = array_diff_key($out, array_flip($lineFields));
		if (($out['movements'] ?? []) === [] && $line !== []) {
			$out['movements'] = [$line];
		}

		if (($out['status'] ?? null) === 'verwerkt') {
			$out['status'] = 'determined';
		}

		return self::prune(row: $out);
	}//end mapAmendment()

	/**
	 * Map a Paragraaf in either legacy shape to a BudgetParagraph.
	 *
	 * @param array<string,mixed> $row The source object.
	 *
	 * @return array<string,mixed> The BudgetParagraph.
	 */
	private static function mapParagraph(array $row): array {
		$out = $row;
		if (array_key_exists('content', $row) === true) {
			$out['narrative'] = $out['narrative'] ?? $row['content'];
			unset($out['content']);
		}

		if (array_key_exists('weerstandsratio', $row) === true) {
			$out['resilienceRatio'] = $out['resilienceRatio'] ?? $row['weerstandsratio'];
			unset($out['weerstandsratio']);
		}

		$type = (string)($row['type'] ?? '');
		$out['type'] = self::PARAGRAPH_TYPES[$type] ?? $type;

		return self::prune(row: $out);
	}//end mapParagraph()

	/**
	 * Drop null values: OpenRegister rejects a present null on a typed property.
	 *
	 * @param array<string,mixed> $row The object.
	 *
	 * @return array<string,mixed> The object without nulls.
	 */
	private static function prune(array $row): array {
		return array_filter($row, static fn ($value): bool => $value !== null);
	}//end prune()

	/**
	 * The natural key of an object, joined from the given fields.
	 *
	 * @param array<string,mixed> $row       The object.
	 * @param array<int,string>   $keyFields The key's fields.
	 *
	 * @return string The key.
	 *
	 * @spec openspec/specs/bookkeeping-programmabegroting/spec.md
	 */
	public static function naturalKey(array $row, array $keyFields): string {
		$parts = [];
		foreach ($keyFields as $field) {
			$parts[] = trim((string)($row[$field] ?? ''));
		}

		return implode('|', $parts);
	}//end naturalKey()

	/**
	 * Copy the objects of one source schema into its target schema.
	 *
	 * @param string            $register  The register slug.
	 * @param string            $source    The source slug.
	 * @param string            $target    The target slug.
	 * @param array<int,string> $keyFields The natural key's fields.
	 *
	 * @return int How many objects were copied.
	 */
	private function moveSchema(string $register, string $source, string $target, array $keyFields): int {
		$present = [];
		foreach ($this->rows(register: $register, schema: $target) as $row) {
			$present[self::naturalKey(row: $row, keyFields: $keyFields)] = true;
		}

		$moved = 0;
		foreach ($this->rows(register: $register, schema: $source) as $row) {
			$mapped = self::map(source: $source, row: $row);
			if ($mapped === null) {
				continue;
			}

			$key = self::naturalKey(row: $mapped, keyFields: $keyFields);
			if (isset($present[$key]) === true) {
				continue;
			}

			$this->objectService->saveObject(
				object: $mapped,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $target)),
				_rbac: false,
				_multitenancy: false
			);
			$present[$key] = true;
			$moved++;
		}

		return $moved;
	}//end moveSchema()

	/**
	 * Read every object of one schema as an array.
	 *
	 * @param string $register The register slug.
	 * @param string $schema   The schema slug.
	 *
	 * @return array<int,array<string,mixed>> The objects.
	 */
	private function rows(string $register, string $schema): array {
		$rows = $this->objectService->setRegister($register)->setSchema($schema)->findAll(['limit' => 100000], _rbac: false, _multitenancy: false);
		$out = [];
		foreach ($rows as $row) {
			if (is_array($row) === false) {
				$row = $row->jsonSerialize();
			}

			$out[] = $row;
		}

		return $out;
	}//end rows()
}//end class
