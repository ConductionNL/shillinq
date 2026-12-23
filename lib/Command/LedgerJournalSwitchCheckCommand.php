<?php

/**
 * Shillinq LedgerJournalSwitchCheckCommand
 *
 * The occ command shillinq:ledger:journal-switch-check: open journal entry lines the journal path would refuse (task 8.6b1).
 *
 * @category Command
 * @package  OCA\Shillinq\Command
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Command;

use OCA\Shillinq\Service\Ledger\JournalSwitchCheck;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Prints one row per open journal entry line whose account number names no single ledger. It writes nothing.
 *
 * Exit 0 when there are none, 1 when there are: the chart is fixed before the switch.
 *
 * @spec openspec/changes/ledger-booking-types/specs/bookkeeping-journal-entries/spec.md
 */
class LedgerJournalSwitchCheckCommand extends Command {

	/**
	 * Constructor.
	 *
	 * @param JournalSwitchCheck $check The check.
	 */
	public function __construct(
		private readonly JournalSwitchCheck $check,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Name, description and argument.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	protected function configure(): void {
		$this->setName(name: 'shillinq:ledger:journal-switch-check')
			->setDescription(description: 'List open journal entry lines whose account number names no single account; the journal would refuse them.')
			->addArgument(name: 'administrationId', mode: InputArgument::REQUIRED, description: 'The administration');
	}//end configure()

	/**
	 * Print the lines and whether the switch is safe.
	 *
	 * @param InputInterface  $input  The input.
	 * @param OutputInterface $output The output.
	 *
	 * @return integer 0 none found, 1 found.
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$rows = $this->check->run(administrationId: (string) $input->getArgument('administrationId'));
		if ($rows === []) {
			$output->writeln('<info>Every open journal entry line names one ledger.</info>');
			return self::SUCCESS;
		}

		$table = new Table(output: $output);
		$table->setHeaders(['Entry', 'Number', 'Account number', 'Reason']);
		foreach ($rows as $row) {
			$table->addRow([$row['id'], $row['journalNumber'], $row['accountNumber'], $row['reason']]);
		}

		$table->render();
		$output->writeln(sprintf('<comment>Lines the journal would refuse once switched on: %d.</comment>', count($rows)));
		return self::FAILURE;
	}//end execute()
}//end class
