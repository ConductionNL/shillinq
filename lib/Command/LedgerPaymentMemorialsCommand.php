<?php

/**
 * Shillinq LedgerPaymentMemorialsCommand
 *
 * The occ command shillinq:ledger:payment-memorials: hand-booked payment memorials in open periods (task 8.5c3).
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

use OCA\Shillinq\Service\Bank\PaymentMemorialCheck;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Prints one row per memorial a switched-on payment posting would count twice. It writes nothing.
 *
 * Exit 0 when there are none, 1 when there are: a bookkeeper reverses or keeps them before the switch.
 *
 * @spec openspec/changes/ledger-booking-types/specs/bookkeeping-journal-entries/spec.md
 */
class LedgerPaymentMemorialsCommand extends Command {

	/**
	 * Constructor.
	 *
	 * @param PaymentMemorialCheck $check The check.
	 */
	public function __construct(
		private readonly PaymentMemorialCheck $check,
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
		$this->setName(name: 'shillinq:ledger:payment-memorials')
			->setDescription(description: 'List payments booked by hand as memorials in open periods, which a match\'s payment posting would count twice.')
			->addArgument(name: 'administrationId', mode: InputArgument::REQUIRED, description: 'The administration');
	}//end configure()

	/**
	 * Print the memorials and whether the switch is safe.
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
			$output->writeln('<info>No payment memorials booked by hand in open periods.</info>');
			return self::SUCCESS;
		}

		self::table(output: $output, rows: $rows);
		$total = count($rows);
		$output->writeln(sprintf('<comment>Memorials the payment posting would count twice once switched on: %d.</comment>', $total));
		return self::FAILURE;
	}//end execute()

	/**
	 * The table of memorials, amounts in euros.
	 *
	 * @param OutputInterface                 $output The output.
	 * @param list<array<string,string|float>> $rows   The memorials.
	 *
	 * @return void
	 */
	private static function table(OutputInterface $output, array $rows): void {
		$table = new Table(output: $output);
		$table->setHeaders(['Entry', 'Number', 'Date', 'Bank account', 'Control account', 'Amount']);
		foreach ($rows as $row) {
			$amount = number_format(num: (float) $row['amount'], decimals: 2, decimal_separator: '.', thousands_separator: '');
			$table->addRow([$row['id'], $row['journalNumber'], $row['entryDate'], $row['bankAccount'], $row['controlAccount'], $amount]);
		}

		$table->render();
	}//end table()
}//end class
