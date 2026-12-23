<?php

/**
 * Shillinq LedgerReconcileSourceCommand
 *
 * The occ command shillinq:ledger:reconcile-source: an import's posted bookings against the source's balances (task 7.2b).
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
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-7
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Command;

use DomainException;
use OCA\Shillinq\Service\Import\SourceLedgerReconciliation;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Prints one row per ledger and year: derived, source, difference and the findings that explain it.
 *
 * It writes nothing. Exit 0 when every difference is zero or explained, 1 when one is not, 2 when the batch is unknown.
 *
 * @spec openspec/changes/ledger-booking-types/specs/bookkeeping-journal-entries/spec.md
 */
class LedgerReconcileSourceCommand extends Command {

	/**
	 * The connection read when the command names none.
	 *
	 * @var string
	 */
	public const DEFAULT_CONNECTION = 'eboekhouden';

	/**
	 * Constructor.
	 *
	 * @param SourceLedgerReconciliation $reconciliation The reconciliation.
	 */
	public function __construct(
		private readonly SourceLedgerReconciliation $reconciliation,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Name, description, argument and option.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-7
	 */
	protected function configure(): void {
		$this->setName(name: 'shillinq:ledger:reconcile-source')
			->setDescription(description: 'Compare, per ledger and year, an import\'s posted bookings with the source\'s own balances. Read-only.')
			->addArgument(name: 'batchId', mode: InputArgument::REQUIRED, description: 'The posted import batch')
			->addOption(name: 'connection', mode: InputOption::VALUE_REQUIRED, description: 'The source connection', default: self::DEFAULT_CONNECTION);
	}//end configure()

	/**
	 * Print the table and whether the booking rules are proven.
	 *
	 * @param InputInterface  $input  The input.
	 * @param OutputInterface $output The output.
	 *
	 * @return integer 0 proven, 1 not proven, 2 unknown batch.
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-7
	 */
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$request = ['batchId' => (string) $input->getArgument('batchId'), 'connection' => (string) $input->getOption('connection')];
		try {
			$result = $this->reconciliation->run(request: $request);
		} catch (DomainException $e) {
			$output->writeln('<error>'.$e->getMessage().'</error>');
			return 2;
		}

		self::table(output: $output, rows: $result['rows']);
		return self::verdict(output: $output, proven: $result['proven']);
	}//end execute()

	/**
	 * The table of rows, amounts in euros.
	 *
	 * @param OutputInterface           $output The output.
	 * @param list<array<string,mixed>> $rows   The explained rows.
	 *
	 * @return void
	 */
	private static function table(OutputInterface $output, array $rows): void {
		$table = new Table(output: $output);
		$table->setHeaders(['Ledger', 'Year', 'Derived', 'Source', 'Difference', 'Explained by']);
		foreach ($rows as $row) {
			$cents   = [$row['derived'], $row['source'], $row['difference']];
			$amounts = array_map(callback: static fn (int $amount): string => self::euros(cents: $amount), array: $cents);
			$table->addRow([$row['ledgerId'], $row['year'], ...$amounts, implode(separator: ', ', array: $row['explainedBy'])]);
		}

		$table->render();
	}//end table()

	/**
	 * The closing line and the exit code.
	 *
	 * @param OutputInterface $output The output.
	 * @param bool            $proven Whether every difference is zero or explained.
	 *
	 * @return integer
	 */
	private static function verdict(OutputInterface $output, bool $proven): int {
		if ($proven === true) {
			$output->writeln('<info>Proven: every difference is zero or explained by a finding.</info>');
			return self::SUCCESS;
		}

		$output->writeln('<error>Not proven: at least one difference is not explained by a finding.</error>');
		return self::FAILURE;
	}//end verdict()

	/**
	 * Cents as a euro amount with two decimals.
	 *
	 * @param int $cents The amount in cents.
	 *
	 * @return string
	 */
	private static function euros(int $cents): string {
		return number_format(num: ($cents / 100), decimals: 2, decimal_separator: '.', thousands_separator: '');
	}//end euros()
}//end class
