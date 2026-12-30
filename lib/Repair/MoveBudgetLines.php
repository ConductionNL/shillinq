<?php

/**
 * Move Budget Lines
 *
 * Moves the budget lines saved before the programme budget had its own schemas
 * (Programma, Taakveld, Voorziening, Reserve and Paragraaf objects that carry a
 * budgetId) to BudgetProgramme, BudgetTaskField, BudgetProvision, BudgetReserve
 * and BudgetParagraph, where the budget exports and the guards read them.
 * Reference records, standing provisions and reserves and annual paragraphs
 * without a budgetId stay where they are. Re-running it changes nothing: a line
 * already on the English schema is not written again.
 *
 * @category Repair
 * @package  OCA\Shillinq\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-programmabegroting/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Repair;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Kernel\Contracts\RegisterLocationInterface;
use OCA\Shillinq\Kernel\Support\ReadsSourceRowsInBatches;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Copies each stored budget line to its English schema, then removes the original.
 *
 * @spec openspec/specs/bookkeeping-programmabegroting/spec.md
 */
class MoveBudgetLines implements IRepairStep {
	use ReadsSourceRowsInBatches;

	/**
	 * Schema a budget line was stored under, and the schema it moves to.
	 *
	 * @var array<string, string>
	 */
	private const MOVES = [
		'Programma' => 'BudgetProgramme',
		'Taakveld' => 'BudgetTaskField',
		'Voorziening' => 'BudgetProvision',
		'Reserve' => 'BudgetReserve',
		'Paragraaf' => 'BudgetParagraph',
	];

	/**
	 * A field that only the standing record of a schema carries. While the two
	 * definitions were merged, every object needed both sets of fields, so an
	 * object that has this field as well as a budgetId is both: it is copied to
	 * the budget schema and also kept where it is.
	 *
	 * @var array<string, string>
	 */
	private const STANDING_FIELDS = [
		'Voorziening' => 'bbvArticle44Category',
		'Reserve' => 'kind',
		'Paragraaf' => 'financialYear',
	];

	/**
	 * Constructor.
	 *
	 * @param RegisterLocationInterface $location      Names the shillinq register.
	 * @param ObjectServiceInterface    $objectService Reads, saves and deletes the objects.
	 * @param LoggerInterface           $logger        Logger.
	 */
	public function __construct(
		private readonly RegisterLocationInterface $location,
		private readonly ObjectServiceInterface $objectService,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * The step's name.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/specs/bookkeeping-programmabegroting/spec.md
	 */
	public function getName(): string {
		return 'Shillinq: move stored budget lines to BudgetProgramme and BudgetTaskField';

	}//end getName()

	/**
	 * Move every budget line.
	 *
	 * @param IOutput $output The upgrade output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-programmabegroting/spec.md
	 */
	public function run(IOutput $output): void {
		try {
			$register = $this->location->getRegisterSlug();
			$moved = 0;
			foreach (self::MOVES as $from => $to) {
				$moved += $this->moveSchema(move: ['register' => $register, 'from' => $from, 'to' => $to]);
			}

			$output->info(sprintf('Shillinq: %d budget line(s) moved to the English budget schemas.', $moved));
		} catch (Throwable $e) {
			// A failed move never blocks the upgrade; the next run completes it.
			$output->warning('Shillinq: moving the budget lines failed: ' . $e->getMessage());
			$this->logger->warning('Shillinq: moving the budget lines failed', ['exception' => $e->getMessage()]);
		}

	}//end run()

	/**
	 * Move the budget lines of one schema.
	 *
	 * @param array{register: string, from: string, to: string} $move The register and the schemas the lines move between.
	 *
	 * @return int How many lines were moved.
	 */
	private function moveSchema(array $move): int {
		$rows = $this->readAllRows(objectService: $this->objectService, registerSlug: $move['register'], schema: $move['from']);
		$moved = 0;
		foreach ($rows as $row) {
			$moved += $this->moveLine(move: $move, row: $row);
		}

		return $moved;

	}//end moveSchema()

	/**
	 * Move one row when it is a budget line; a reference record stays.
	 *
	 * @param array{register: string, from: string, to: string} $move The register and the schemas.
	 * @param mixed                                             $row  The stored row.
	 *
	 * @return int 1 when the row was moved, otherwise 0.
	 */
	private function moveLine(array $move, mixed $row): int {
		$payload = $this->rowPayload(row: $row);
		$id = ObjectIdentifier::resolve(saved: $row);
		if ($id === '' || (string)($payload['budgetId'] ?? '') === '') {
			return 0;
		}

		if ($this->isAlsoStanding(schema: $move['from'], payload: $payload) === true) {
			return $this->copyAndKeep(move: $move, line: ['id' => $id, 'payload' => $payload]);
		}

		$this->copyOnce(move: $move, line: ['id' => $id, 'payload' => $payload]);
		$this->objectService->setRegister($move['register'])->setSchema($move['from'])->deleteObject(
			new ObjectDeletion(uuid: $id, target: new ObjectFindTarget(register: $move['register'], schema: $move['from']))
		);

		return 1;

	}//end moveLine()

	/**
	 * Copy an object that is also a standing record to the budget schema, and keep it.
	 *
	 * The copy gets an id of its own. A copy that an earlier version of this
	 * step saved under the original id counts as done, so it is not copied twice.
	 *
	 * @param array{register: string, from: string, to: string} $move The register and the schemas.
	 * @param array{id: string, payload: array<string, mixed>}  $line The original id and the object's values.
	 *
	 * @return int 1 when a copy was written, 0 when it was already there.
	 */
	private function copyAndKeep(array $move, array $line): int {
		$scoped = $this->objectService->setRegister($move['register'])->setSchema($move['to']);
		if (ObjectIdentifier::findOne(scoped: $scoped, id: $line['id']) !== null) {
			return 0;
		}

		$copy = ['id' => self::copyIdOf(id: $line['id'], schema: $move['to']), 'payload' => $line['payload']];

		return (int)$this->copyOnce(move: $move, line: $copy);

	}//end copyAndKeep()

	/**
	 * Whether an object also carries the field only a standing record of its schema has.
	 *
	 * @param string               $schema  The schema the object is stored under.
	 * @param array<string, mixed> $payload The object's values.
	 *
	 * @return bool True when the object is also a standing record and must be kept.
	 */
	private function isAlsoStanding(string $schema, array $payload): bool {
		$field = (self::STANDING_FIELDS[$schema] ?? '');

		return $field !== '' && (string)($payload[$field] ?? '') !== '';

	}//end isAlsoStanding()

	/**
	 * The id of the budget copy of an object that is also kept as a standing record.
	 *
	 * Derived from the original id and the target schema (a name-based UUID,
	 * version 5 layout), so each id names one object and a second run finds
	 * the copy it made before.
	 *
	 * @param string $id     The original object's id.
	 * @param string $schema The schema the copy is saved under.
	 *
	 * @return string The copy's UUID.
	 */
	private static function copyIdOf(string $id, string $schema): string {
		$hash = sha1(string: $schema . ':' . $id);
		$hash[12] = '5';
		$hash[16] = dechex(num: ((int)hexdec(hex_string: $hash[16]) & 0x3) | 0x8);

		return substr($hash, 0, 8) . '-' . substr($hash, 8, 4) . '-' . substr($hash, 12, 4) . '-' . substr($hash, 16, 4) . '-' . substr($hash, 20, 12);

	}//end copyIdOf()

	/**
	 * Save one line under its new schema with the given id, unless it is already there.
	 *
	 * @param array{register: string, from: string, to: string} $move The register and the schemas.
	 * @param array{id: string, payload: array<string, mixed>}  $line The line's id, kept so references stay valid, and its values.
	 *
	 * @return bool True when the line was written, false when it was already there.
	 */
	private function copyOnce(array $move, array $line): bool {
		$scoped = $this->objectService->setRegister($move['register'])->setSchema($move['to']);
		if (ObjectIdentifier::findOne(scoped: $scoped, id: $line['id']) !== null) {
			return false;
		}

		$payload = $line['payload'];
		unset($payload['@self'], $payload['id']);
		$this->objectService->saveObject(
			object: $payload,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $move['register'], schema: $move['to']), uuid: $line['id']),
			_rbac: false,
			_multitenancy: false
		);

		return true;

	}//end copyOnce()
}//end class
