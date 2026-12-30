<?php

/**
 * Move Budget Lines
 *
 * Moves the budget lines saved before the programme budget had its own schemas
 * (Programma, Taakveld, Voorziening, Reserve and Paragraaf objects that carry a
 * budgetId) to BudgetProgramme, BudgetTaskField, BudgetProvision, BudgetReserve
 * and BudgetParagraph, where the budget exports and the guards read them.
 * Reference records, standing provisions and reserves and annual paragraphs
 * without a budgetId stay where they are. Re-running it
 * changes nothing: a line already on the English schema is not written again.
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

		$this->copyOnce(move: $move, line: ['id' => $id, 'payload' => $payload]);
		$standing = (self::STANDING_FIELDS[$move['from']] ?? '');
		if ($standing !== '' && (string)($payload[$standing] ?? '') !== '') {
			return 1;
		}

		$this->objectService->setRegister($move['register'])->setSchema($move['from'])->deleteObject(
			new ObjectDeletion(uuid: $id, target: new ObjectFindTarget(register: $move['register'], schema: $move['from']))
		);

		return 1;

	}//end moveLine()

	/**
	 * Save one line under its new schema with its old id, unless it is already there.
	 *
	 * @param array{register: string, from: string, to: string} $move The register and the schemas.
	 * @param array{id: string, payload: array<string, mixed>}  $line The line's id, kept so references stay valid, and its values.
	 *
	 * @return void
	 */
	private function copyOnce(array $move, array $line): void {
		$scoped = $this->objectService->setRegister($move['register'])->setSchema($move['to']);
		if (ObjectIdentifier::findOne(scoped: $scoped, id: $line['id']) !== null) {
			return;
		}

		$payload = $line['payload'];
		unset($payload['@self'], $payload['id']);
		$this->objectService->saveObject(
			object: $payload,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $move['register'], schema: $move['to']), uuid: $line['id']),
			_rbac: false,
			_multitenancy: false
		);

	}//end copyOnce()
}//end class
