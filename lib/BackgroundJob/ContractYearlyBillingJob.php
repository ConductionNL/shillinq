<?php

/**
 * Contract Yearly Billing Job
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Runs daily and, once a year on or after the configured billing day (app
 * config contractBillingDate, default 12-01), drafts the next year's invoice
 * of every active pipelinq contract that came from a signed quote. The year
 * of the last complete run is kept in app config contractYearlyBilledYear, so
 * a job that starts after the billing day still runs that year, and a read
 * failure leaves the year unrecorded and is retried the next day.
 *
 * WHY DAILY AND NOT ON THE DAY ITSELF
 * -----------------------------------
 * The billing day is configuration, and Nextcloud cron cannot schedule on a
 * calendar date. A daily check on ContractBillingPlan::yearlyRunDue keeps the
 * date in config. A second run on the same day writes nothing: the yearly invoice
 * shares its number with a December signing's next-year invoice, and
 * ContractInvoiceWriter writes each number once.
 *
 * @category BackgroundJob
 * @package  OCA\Shillinq\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/recurring-invoicing/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\BackgroundJob;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Listener\SignedContractBillingListener;
use OCA\Shillinq\Service\Billing\ContractBillingPlan;
use OCA\Shillinq\Service\Billing\ContractCustomers;
use OCA\Shillinq\Service\Billing\ContractInvoiceContext;
use OCA\Shillinq\Service\Billing\ContractInvoices;
use OCA\Shillinq\Service\Billing\ContractInvoiceWriter;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Drafts the yearly invoices of the signed contracts on the billing day.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) ContractBillingPlan, ContractInvoices and ObjectIdentifier are pure static rules.
 *
 * @spec openspec/specs/recurring-invoicing/spec.md
 */
class ContractYearlyBillingJob extends TimedJob {

	/**
	 * Daily interval in seconds.
	 *
	 * @var int
	 */
	public const INTERVAL_SECONDS = 86400;

	/**
	 * Contracts read per page.
	 *
	 * @var int
	 */
	public const PAGE_SIZE = 200;

	/**
	 * The warning when one contract's yearly invoice could not be written.
	 *
	 * @var string
	 */
	private const NOT_BILLED = 'Shillinq: one contract could not be billed for the year';

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory           $time          Nextcloud's clock.
	 * @param ContractBillingPlan    $plan          The configured billing day.
	 * @param ContractCustomers      $customers     Maps a client to its shillinq customer.
	 * @param ContractInvoiceWriter  $writer        Writes each invoice once.
	 * @param ObjectServiceInterface $objectService OpenRegister's object service.
	 * @param LoggerInterface        $logger        Logger.
	 *
	 * @return void
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly ContractBillingPlan $plan,
		private readonly ContractCustomers $customers,
		private readonly ContractInvoiceWriter $writer,
		private readonly ObjectServiceInterface $objectService,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(time: $time);
		$this->setInterval(seconds: self::INTERVAL_SECONDS);
		$this->setTimeSensitivity(sensitivity: IJob::TIME_INSENSITIVE);
		$this->setAllowParallelRuns(allow: false);
	}//end __construct()

	/**
	 * On the billing day, draft next year's invoice of every signed contract.
	 *
	 * @param mixed $argument Job argument (unused).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/recurring-invoicing/spec.md
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $argument is required by
	 * TimedJob's run() signature; this job takes no argument.
	 */
	protected function run($argument): void {
		$today = (new DateTimeImmutable('@'.$this->time->getTime()))
			->setTimezone(new DateTimeZone(date_default_timezone_get()));
		if ($this->plan->yearlyRunDue(today: $today) === false) {
			return;
		}

		try {
			$billed = $this->billAll(today: $today);
		} catch (Throwable $e) {
			$this->logger->error('Shillinq: yearly contract billing could not read the contracts; retried tomorrow', ['exception' => $e->getMessage()]);
			return;
		}

		$this->plan->recordYearlyRun(today: $today);
		$this->logger->info('Shillinq: yearly contract billing finished', ['contracts' => $billed]);
	}//end run()

	/**
	 * Bill every active contract, page by page.
	 *
	 * @param DateTimeImmutable $today The billing day.
	 *
	 * @return int How many contracts got their yearly invoice.
	 */
	private function billAll(DateTimeImmutable $today): int {
		$billed = 0;
		$offset = 0;
		do {
			$rows = $this->contracts(offset: $offset);
			foreach ($rows as $row) {
				$billed += $this->billed(row: $row, today: $today);
			}

			$offset += self::PAGE_SIZE;
			$full    = count($rows) === self::PAGE_SIZE;
		} while ($full === true);

		return $billed;
	}//end billAll()

	/**
	 * One page of active pipelinq contracts, or [] after logging a failed read.
	 *
	 * @param int $offset The page offset.
	 *
	 * @return array<int, mixed>
	 */
	private function contracts(int $offset): array {
		return $this->objectService
			->setRegister(SignedContractBillingListener::SOURCE_REGISTER)
			->setSchema(SignedContractBillingListener::SOURCE_SCHEMA)
			->findAll(
				['filters' => ['status' => 'active'], 'limit' => self::PAGE_SIZE, 'offset' => $offset],
				_rbac: false,
				_multitenancy: false
			);
	}//end contracts()

	/**
	 * Draft one contract's yearly invoice; 1 when it was written, else 0.
	 *
	 * @param mixed             $row   The contract row.
	 * @param DateTimeImmutable $today The billing day.
	 *
	 * @return int
	 */
	private function billed(mixed $row, DateTimeImmutable $today): int {
		$invoice = $this->yearlyInvoice(row: $row, today: $today);
		if ($invoice === null) {
			return 0;
		}

		try {
			$this->writer->write(invoices: [$invoice]);
			return 1;
		} catch (Throwable $e) {
			$this->logger->warning(self::NOT_BILLED, ['contract' => ObjectIdentifier::resolve(saved: $row), 'exception' => $e->getMessage()]);
			return 0;
		}
	}//end billed()

	/**
	 * The yearly invoice of a billable contract with a single customer; null otherwise.
	 *
	 * @param mixed             $row   The contract row.
	 * @param DateTimeImmutable $today The billing day.
	 *
	 * @return array<string, mixed>|null
	 */
	private function yearlyInvoice(mixed $row, DateTimeImmutable $today): ?array {
		$contract = ContractCustomers::dataOf(row: $row);
		$context  = $this->contextFor(row: $row, contract: $contract);
		if ($context === null) {
			return null;
		}

		return (new ContractInvoices(context: $context))->yearly(contract: $contract, today: $today);
	}//end yearlyInvoice()

	/**
	 * The invoice context of a billable contract; null, with a warning when no single customer matches.
	 *
	 * @param mixed                $row      The contract row.
	 * @param array<string, mixed> $contract Its data.
	 *
	 * @return ContractInvoiceContext|null
	 */
	private function contextFor(mixed $row, array $contract): ?ContractInvoiceContext {
		if (ContractCustomers::billable(contract: $contract) === false) {
			return null;
		}

		$context = $this->customers->contextFor(row: $row, billingDay: $this->plan->billingDay());
		if ($context === null) {
			$this->logger->warning('Shillinq: yearly contract billing found no single customer', ['contract' => ObjectIdentifier::resolve(saved: $row)]);
		}

		return $context;
	}//end contextFor()
}//end class
