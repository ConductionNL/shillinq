<?php

/**
 * Contract Yearly Billing Job
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Runs daily and, only on the configured billing day (app config
 * contractBillingDate, default 12-01), drafts the next year's invoice of
 * every active pipelinq contract that came from a signed quote.
 *
 * WHY DAILY AND NOT ON THE DAY ITSELF
 * -----------------------------------
 * The billing day is configuration, and Nextcloud cron cannot schedule on a
 * calendar date. A daily check on ContractBillingPlan::isRunDay keeps the date
 * in config. A second run on the same day writes nothing: the yearly invoice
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
		if (ContractBillingPlan::isRunDay(today: $today, billingDay: $this->plan->billingDay()) === false) {
			return;
		}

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

		$this->logger->info('Shillinq: yearly contract billing finished', ['contracts' => $billed]);
	}//end run()

	/**
	 * One page of active pipelinq contracts, or [] after logging a failed read.
	 *
	 * @param int $offset The page offset.
	 *
	 * @return array<int, mixed>
	 */
	private function contracts(int $offset): array {
		try {
			return $this->objectService
				->setRegister(SignedContractBillingListener::SOURCE_REGISTER)
				->setSchema(SignedContractBillingListener::SOURCE_SCHEMA)
				->findAll(
					['filters' => ['status' => 'active'], 'limit' => self::PAGE_SIZE, 'offset' => $offset],
					_rbac: false,
					_multitenancy: false
				);
		} catch (Throwable $e) {
			$this->logger->error('Shillinq: yearly contract billing could not read the contracts', ['exception' => $e->getMessage()]);
			return [];
		}
	}//end contracts()

	/**
	 * Draft one contract's yearly invoice: 1 when one was written or found, else 0.
	 *
	 * One contract that cannot be billed must not stop the rest.
	 *
	 * @param mixed             $row   One contract row from the store.
	 * @param DateTimeImmutable $today The billing day.
	 *
	 * @return int
	 */
	private function billed(mixed $row, DateTimeImmutable $today): int {
		$contract = self::data(row: $row);
		if ((string) ($contract['sourceQuoteRef'] ?? '') === '') {
			return 0;
		}

		$contractId = ObjectIdentifier::resolve(saved: $row);
		$customerId = $this->customers->idFor(clientRef: (string) ($contract['clientRef'] ?? ''));
		if ($contractId === '' || $customerId === '') {
			$this->logger->warning('Shillinq: yearly contract billing found no single customer', ['contract' => $contractId]);
			return 0;
		}

		try {
			$invoice = ContractInvoices::yearly(contract: $contract, contractId: $contractId, customerId: $customerId, today: $today);
			if ($invoice === null) {
				return 0;
			}

			$this->writer->write(invoices: [$invoice]);
			return 1;
		} catch (Throwable $e) {
			$this->logger->warning(
				'Shillinq: one contract could not be billed for the year',
				['contract' => $contractId, 'exception' => $e->getMessage()]
			);
			return 0;
		}
	}//end billed()

	/**
	 * The contract's data from a store row (an entity or an array).
	 *
	 * @param mixed $row One row from the store.
	 *
	 * @return array<string, mixed>
	 */
	private static function data(mixed $row): array {
		if (is_array($row) === true) {
			return $row;
		}

		if (is_object($row) === true && method_exists($row, 'getObject') === true) {
			$data = $row->getObject();
			if (is_array($data) === true) {
				return $data;
			}
		}

		return [];
	}//end data()
}//end class
