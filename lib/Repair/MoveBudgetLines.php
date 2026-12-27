<?php

/**
 * Move Budget Lines
 *
 * Moves the budget lines saved before the programme budget had its own schemas
 * (Programma and Taakveld objects that carry a budgetId) to BudgetProgramme and
 * BudgetTaskField, where the budget exports and the overrun guard read them.
 * Reference records without a budgetId stay where they are. Re-running it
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
				$moved += $this->moveSchema(register: $register, from: $from, to: $to);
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
	 * @param string $register The register slug.
	 * @param string $from     The schema the lines were stored under.
	 * @param string $to       The schema they move to.
	 *
	 * @return int How many lines were moved.
	 */
	private function moveSchema(string $register, string $from, string $to): int {
		$moved = 0;
		foreach ($this->readAllRows(objectService: $this->objectService, registerSlug: $register, schema: $from) as $row) {
			$payload = $this->rowPayload(row: $row);
			$id = ObjectIdentifier::resolve(saved: $row);
			if ($id === '' || (string)($payload['budgetId'] ?? '') === '') {
				// A reference record, not a budget line.
				continue;
			}

			$this->copyOnce(register: $register, to: $to, id: $id, payload: $payload);
			$this->objectService->setRegister($register)->setSchema($from)->deleteObject(
				new ObjectDeletion(uuid: $id, target: new ObjectFindTarget(register: $register, schema: $from))
			);
			$moved++;
		}

		return $moved;

	}//end moveSchema()

	/**
	 * Save one line under its new schema with its old id, unless it is already there.
	 *
	 * @param string               $register The register slug.
	 * @param string               $to       The schema to save under.
	 * @param string               $id       The line's id, kept so references stay valid.
	 * @param array<string, mixed> $payload  The line's values.
	 *
	 * @return void
	 */
	private function copyOnce(string $register, string $to, string $id, array $payload): void {
		$scoped = $this->objectService->setRegister($register)->setSchema($to);
		if (ObjectIdentifier::findOne(scoped: $scoped, id: $id) !== null) {
			return;
		}

		unset($payload['@self'], $payload['id']);
		$this->objectService->saveObject(
			object: $payload,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $to), uuid: $id),
			_rbac: false,
			_multitenancy: false
		);

	}//end copyOnce()
}//end class
