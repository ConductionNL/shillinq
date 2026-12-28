<?php

/**
 * ICP Service
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Tier-3 intra-community supplies (ICP) computation (REQ-ICP-002, REQ-ICP-003,
 * REQ-ICP-004). Reads IcpSupply / IcpOpgaaf / VatReturn / ViesValidation data for
 * one administration from OpenRegister via the real ObjectService API
 * (find / findAll) and applies the side-effect-free IcpCalculator to produce the
 * ICP ledger (aggregated lines + totals), the periodicity-threshold decision, and
 * the reconciliation outcome against the BTW-aangifte rubriek 3b.
 *
 * Per ADR-031 the equivalent declarative shapes live on the schemas
 * (x-openregister-aggregations.icpLedgerByBuyerSupplyType,
 * x-openregister-calculations.xmlPayload, x-openregister-lifecycle on IcpOpgaaf);
 * this service is the engine-side fallback for the period-window selection and the
 * cross-schema reconciliation join the declarative engine cannot yet express.
 *
 * @category Service
 * @package  OCA\Shillinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-icp-opgaaf/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Kernel\Contracts\IcpServiceInterface;
use OCA\Shillinq\Service\Icp\IcpInvoiceSupplies;
use OCA\Shillinq\Service\Icp\IcpPeriodicity;
use OCA\Shillinq\Service\Jurisdiction\AdministrationJurisdiction;
use OCA\Shillinq\Service\Jurisdiction\JurisdictionRefusedException;
use OCA\Shillinq\Support\RegisterSlug;
use OCA\Shillinq\Util\ObjectRows;
use OCP\IAppConfig;

/**
 * Computes the ICP ledger, periodicity decision, and reconciliation for a period.
 *
 * Reads are scoped to a single administration (REQ-ICP-001, REQ-ICP-004): callers
 * pass the administrationId resolved from the authenticated user's context, never
 * a client-supplied trust boundary. The OpenRegister ObjectService enforces the
 * multitenancy / RBAC boundary on every find.
 *
 * @spec openspec/specs/bookkeeping-icp-opgaaf/spec.md
 */
class IcpService implements IcpServiceInterface {
	/**
	 * Construct the service with lazy DI of OpenRegister's ObjectService.
	 *
	 * @param IAppConfig $appConfig App config for the register slug.
	 * @param IcpCalculator $calculator Pure-logic ICP helper.
	 * @param ObjectServiceInterface $objectService OpenRegister's object service, injected per ADR-083.
	 * @param AdministrationJurisdiction|null $jurisdiction The administration's jurisdiction; built from the object service when absent.
	 * @param IcpInvoiceSupplies|null $invoiceSupplies The reading of posted invoices as ICP supplies.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly IcpCalculator $calculator,
		private readonly ObjectServiceInterface $objectService,
		private readonly ?AdministrationJurisdiction $jurisdiction=null,
		private readonly ?IcpInvoiceSupplies $invoiceSupplies=null,
	) {
	}//end __construct()

	/**
	 * Compute the ICP ledger (aggregated lines + totals) for one period (REQ-ICP-003).
	 *
	 * Fetches the administration's IcpSupply records whose supplyDate falls in the
	 * requested period, aggregates them by (buyerVatId, supplyType), and sums the
	 * goods / services / triangulation totals. Returns the lines, totals, and the
	 * source supply count.
	 *
	 * @param string $administrationId Administration scope (server-resolved, REQ-ICP-001).
	 * @param string $period Filing period (YYYY-Qn or YYYY-MM).
	 *
	 * @return array{period:string,lines:array<int,array<string,mixed>>,total:float,totalGoods:float,totalServices:float,totalTriangulation:float,supplyCount:int}
	 *
	 * @spec openspec/specs/bookkeeping-icp-opgaaf/spec.md
	 */
	public function ledger(string $administrationId, string $period): array {
		$supplies = $this->suppliesForPeriod(administrationId: $administrationId, period: $period);
		$lines = $this->calculator->aggregateLines(supplies: $supplies);
		$totals = $this->calculator->totals(lines: $lines);

		return [
			'period' => $period,
			'lines' => $lines,
			'total' => $totals['total'],
			'totalGoods' => $totals['totalGoods'],
			'totalServices' => $totals['totalServices'],
			'totalTriangulation' => $totals['totalTriangulation'],
			'supplyCount' => count($supplies),
		];

	}//end ledger()

	/**
	 * Decide whether a quarter's goods supplies breach the EUR 50,000 threshold (REQ-ICP-002).
	 *
	 * @param string $administrationId Administration scope.
	 * @param string $quarter Calendar quarter (YYYY-Qn).
	 *
	 * @return array{quarter:string,breached:bool,goodsCumulative:float,switch:array<string,mixed>|null} The switch in force after
	 *                                                                                                  the check, null while quarterly.
	 *
	 * @spec openspec/specs/bookkeeping-icp-opgaaf/spec.md
	 */
	public function periodicityCheck(string $administrationId, string $quarter): array {
		$supplies = $this->suppliesForPeriod(administrationId: $administrationId, period: $quarter);
		$decision = $this->calculator->periodicityBreach(quarterSupplies: $supplies);

		return [
			'quarter' => $quarter,
			'breached' => $decision['breached'],
			'goodsCumulative' => $decision['goodsCumulative'],
			'switch' => $this->periodicity()->recordBreach(administrationId: $administrationId, quarterSupplies: $supplies),
		];

	}//end periodicityCheck()

	/**
	 * The ICP filing periodicity in force on a date, and whether going back to quarterly is offered (REQ-ICP-002).
	 *
	 * A breach in the date's quarter or the one before it is stored first, so the screen that reads the
	 * status also records a switch nobody checked for yet.
	 *
	 * @param string $administrationId The administration.
	 * @param string $date             The date (Y-m-d).
	 *
	 * @return array{date:string,periodicity:string,switch:array<string,mixed>|null,revertOffered:bool}
	 *
	 * @spec openspec/specs/bookkeeping-icp-opgaaf/spec.md#REQ-ICP-002
	 */
	public function periodicityStatus(string $administrationId, string $date): array {
		$this->recordRecentBreaches(administrationId: $administrationId, date: $date);

		return [
			'date' => $date,
			'periodicity' => $this->periodicity()->periodicityOn(administrationId: $administrationId, date: $date),
			'switch' => $this->periodicity()->activeSwitch(administrationId: $administrationId),
			'revertOffered' => $this->revertOffered(administrationId: $administrationId, year: (int)substr($date, 0, 4)),
		];
	}//end periodicityStatus()

	/**
	 * Store a breach of a date's quarter or the quarter before it, so a screen that reads the status records it.
	 *
	 * @param string $administrationId The administration.
	 * @param string $date             The date (Y-m-d).
	 *
	 * @return void
	 */
	private function recordRecentBreaches(string $administrationId, string $date): void {
		$year = (int)substr($date, 0, 4);
		$quarter = (intdiv(((int)substr($date, 5, 2) - 1), 3) + 1);
		// In the first quarter the previous quarter is Q4 of last year.
		$previous = sprintf('%d-Q%d', $year, ($quarter - 1));
		if ($quarter === 1) {
			$previous = sprintf('%d-Q4', ($year - 1));
		}

		foreach ([$previous, sprintf('%d-Q%d', $year, $quarter)] as $period) {
			$this->periodicity()->recordBreach(
				administrationId: $administrationId,
				quarterSupplies: $this->suppliesForPeriod(administrationId: $administrationId, period: $period)
			);
		}
	}//end recordRecentBreaches()

	/**
	 * Go back to quarterly filing from 1 January of a year, once the bookkeeper confirms the offer (REQ-ICP-002).
	 *
	 * @param string $administrationId The administration.
	 * @param int    $year             The year quarterly filing starts again.
	 *
	 * @return array<string,mixed> The new switch back to quarterly.
	 *
	 * @throws \InvalidArgumentException When the revert is not offered for that year.
	 *
	 * @spec openspec/specs/bookkeeping-icp-opgaaf/spec.md#REQ-ICP-002
	 */
	public function revertToQuarterly(string $administrationId, int $year): array {
		if ($this->revertOffered(administrationId: $administrationId, year: $year) === false) {
			throw new InvalidArgumentException(sprintf('Going back to quarterly ICP filing is not offered for %d.', $year));
		}

		return $this->periodicity()->revertToQuarterly(administrationId: $administrationId, year: $year);
	}//end revertToQuarterly()

	/**
	 * Whether a monthly filer may go back to quarterly from 1 January of a year.
	 *
	 * @param string $administrationId The administration.
	 * @param int    $year             The year.
	 *
	 * @return bool
	 */
	private function revertOffered(string $administrationId, int $year): bool {
		$breaches = [];
		foreach ([1, 2, 3, 4] as $quarter) {
			$supplies = $this->suppliesForPeriod(administrationId: $administrationId, period: sprintf('%d-Q%d', ($year - 1), $quarter));
			$breaches[] = $this->calculator->periodicityBreach(quarterSupplies: $supplies)['breached'];
		}

		return $this->periodicity()->quietYear(breaches: $breaches)
			&& $this->periodicity()->periodicityOn(administrationId: $administrationId, date: sprintf('%d-12-31', ($year - 1))) === 'monthly';
	}//end revertOffered()

	/**
	 * Reconcile a period's ICP ledger total against the BTW-aangifte rubriek 3b (REQ-ICP-004).
	 *
	 * Reads the period's VatReturn (BTW-aangifte) and compares its rubriek 3b value
	 * (the zero-rated intra-community supplies amount) against the computed ICP
	 * total within the EUR 1 tolerance. When no BTW-aangifte exists for the period,
	 * the outcome is flagged missing so the caller can surface icp.btw.missing.
	 *
	 * @param string $administrationId Administration scope.
	 * @param string $period Filing period.
	 *
	 * @return array{period:string,icpTotal:float,rubriek3b:float|null,matches:bool,missing:bool,difference:float}
	 *
	 * @spec openspec/specs/bookkeeping-icp-opgaaf/spec.md
	 */
	public function reconcile(string $administrationId, string $period): array {
		$ledger = $this->ledger(administrationId: $administrationId, period: $period);
		$rubriek3b = $this->rubriek3bForPeriod(administrationId: $administrationId, period: $period);
		$outcome = $this->calculator->reconcile(icpTotal: $ledger['total'], rubriek3b: $rubriek3b);

		return [
			'period' => $period,
			'icpTotal' => $ledger['total'],
			'rubriek3b' => $rubriek3b,
			'matches' => $outcome['matches'],
			'missing' => $outcome['missing'],
			'difference' => $this->calculator->fromCents(cents: $outcome['differenceCents']),
		];

	}//end reconcile()

	/**
	 * Return the administration's IcpSupply records whose supplyDate is in the period.
	 *
	 * Public read accessor reused by IcpFilingService for the audit-trail export
	 * (REQ-ICP-010); the administration scope is server-resolved (REQ-ICP-001).
	 *
	 * @param string $administrationId Administration scope (server-resolved).
	 * @param string $period Filing period (YYYY-Qn or YYYY-MM).
	 *
	 * @return array<int,array<string,mixed>> In-period IcpSupply records.
	 *
	 * @spec openspec/specs/bookkeeping-icp-opgaaf/spec.md
	 */
	public function suppliesInPeriod(string $administrationId, string $period): array {
		return $this->suppliesForPeriod(administrationId: $administrationId, period: $period);
	}//end suppliesInPeriod()

	/**
	 * Fetch the administration's IcpSupply records whose supplyDate is in the period.
	 *
	 * @param string $administrationId Administration scope (REQ-ICP-001).
	 * @param string $period Filing period (YYYY-Qn or YYYY-MM).
	 *
	 * @return array<int,array<string,mixed>> In-period IcpSupply records.
	 *
	 * @throws JurisdictionRefusedException When the administration is not under Dutch rules.
	 */
	private function suppliesForPeriod(string $administrationId, string $period): array {
		// The ICP return is a Dutch filing: refuse an administration kept under other rules (REQ-LFL-004).
		$this->jurisdiction()->assertIs(administrationId: $administrationId, output: 'Dutch ICP return');
		$supplies = ObjectRows::all(rows: $this->objectService
			->setRegister($this->register())
			->setSchema('IcpSupply')
			->findAll(['filters' => ['administrationId' => $administrationId]]));

		$supplies = $this->rows(rows: $supplies);
		$supplies = array_merge($supplies, $this->invoiceSuppliesNotRecorded(administrationId: $administrationId, recorded: $supplies));

		$inPeriod = [];
		foreach ($supplies as $supply) {
			if ($this->supplyDateInPeriod(supplyDate: (string)($supply['supplyDate'] ?? ''), period: $period) === true) {
				$inPeriod[] = $supply;
			}
		}

		return $inPeriod;
	}//end suppliesForPeriod()

	/**
	 * The ICP supplies of the administration's posted invoices that no
	 * IcpSupply record already names (REQ-ICR-002): the statement is
	 * prepared from the books, and a supply recorded by hand for an invoice
	 * is not counted twice.
	 *
	 * @param string                         $administrationId Administration scope.
	 * @param array<int,array<string,mixed>> $recorded         The IcpSupply records.
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec openspec/changes/archive/2026-11-24-tax-icp-and-reverse-charge/tasks.md#task-2.1
	 */
	private function invoiceSuppliesNotRecorded(string $administrationId, array $recorded): array {
		$named = [];
		foreach ($recorded as $supply) {
			$invoiceId = trim((string)($supply['invoiceId'] ?? ''));
			if ($invoiceId !== '') {
				$named[$invoiceId] = true;
			}
		}

		$reader = ($this->invoiceSupplies ?? new IcpInvoiceSupplies());
		$invoices = [];
		foreach ($this->rows(rows: $this->objectService
			->setRegister($this->register())
			->setSchema('ARInvoice')
			->findAll(['filters' => ['administrationId' => $administrationId]])) as $invoice) {
			if (array_intersect_key($named, array_flip($reader->keysOf(invoice: $invoice))) === []) {
				$invoices[] = $invoice;
			}
		}

		return $reader->fromInvoices(invoices: $invoices, administrationId: $administrationId);
	}//end invoiceSuppliesNotRecorded()

	/**
	 * ObjectService rows as plain arrays.
	 *
	 * @param mixed $rows The rows from findAll().
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function rows(mixed $rows): array {
		$out = [];
		if (is_iterable($rows) === false) {
			return $out;
		}

		foreach ($rows as $row) {
			if (is_array($row) === true) {
				$out[] = $row;
				continue;
			}

			if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
				$serialised = $row->jsonSerialize();
				if (is_array($serialised) === true) {
					$out[] = $serialised;
				}
			}
		}

		return $out;
	}//end rows()

	/**
	 * Read the BTW-aangifte rubriek 3b value for a period (REQ-ICP-004).
	 *
	 * Resolves the period's VatReturn for the administration and returns its rubriek
	 * 3b amount (the intra-community supplies field). Returns null when no return
	 * exists for the period. Until the VatReturn schema carries a dedicated
	 * rubriek3b field, the return's `amount` is read as the reconciliation proxy and
	 * an explicit `rubriek3b` field is honoured when present.
	 *
	 * @param string $administrationId Administration scope.
	 * @param string $period Filing period.
	 *
	 * @return float|null The rubriek 3b value, or null when no BTW-aangifte exists.
	 */
	private function rubriek3bForPeriod(string $administrationId, string $period): ?float {
		$returns = $this->objectService
			->setRegister($this->register())
			->setSchema('VatReturn')
			->findAll(['filters' => ['administrationId' => $administrationId]]);

		foreach ($returns as $return) {
			if ($this->vatReturnPeriod(return: $return) === $period) {
				return $this->rubriek3bOf(return: $return);
			}
		}

		return $this->box3bFromBooks(administrationId: $administrationId, period: $period);
	}//end rubriek3bForPeriod()

	/**
	 * Box 3b of the VAT return prepared from the books for the period: the
	 * taxable amount of its declarations in box 3b. A filed return wins over
	 * a draft. Null when no such return exists.
	 *
	 * @param string $administrationId Administration scope.
	 * @param string $period           Filing period (YYYY-Qn or YYYY-MM).
	 *
	 * @return float|null
	 *
	 * @spec openspec/changes/archive/2026-11-24-tax-icp-and-reverse-charge/tasks.md#task-2.1
	 */
	private function box3bFromBooks(string $administrationId, string $period): ?float {
		$wanted = $this->bookPeriod(period: $period);
		if ($wanted === null) {
			return null;
		}

		$chosen = $this->preparedReturn(administrationId: $administrationId, wanted: $wanted);
		if ($chosen === null) {
			return null;
		}

		return $this->box3bAmount(returnId: (string)($chosen['@self']['id'] ?? ($chosen['id'] ?? '')));
	}//end box3bFromBooks()

	/**
	 * The VAT return of the wanted period: a filed one wins over a draft; null when none exists.
	 *
	 * @param string               $administrationId Administration scope.
	 * @param array<string, mixed> $wanted           The period: period kind, year and number.
	 *
	 * @return array<string, mixed>|null
	 */
	private function preparedReturn(string $administrationId, array $wanted): ?array {
		$chosen = null;
		foreach ($this->returnsOf(administrationId: $administrationId) as $return) {
			if (self::isOfPeriod(return: $return, wanted: $wanted) === false) {
				continue;
			}

			if (self::isFiled(return: $return) === true) {
				return $return;
			}

			$chosen = ($chosen ?? $return);
		}

		return $chosen;
	}//end preparedReturn()

	/**
	 * The VAT returns of an administration.
	 *
	 * @param string $administrationId Administration scope.
	 *
	 * @return iterable<array<string, mixed>>
	 */
	private function returnsOf(string $administrationId): iterable {
		return $this->rows(rows: ObjectRows::all(rows: $this->objectService
			->setRegister($this->register())
			->setSchema('BtwAangifte')
			->findAll(['filters' => ['administrationId' => $administrationId]])));
	}//end returnsOf()

	/**
	 * Whether a VAT return is for the wanted period.
	 *
	 * @param array<string, mixed> $return The VAT return.
	 * @param array<string, mixed> $wanted The period: period kind, year and number.
	 *
	 * @return bool
	 */
	private static function isOfPeriod(array $return, array $wanted): bool {
		return (string)($return['period'] ?? '') === $wanted['period']
			&& (int)($return['periodYear'] ?? 0) === $wanted['year']
			&& (int)($return['periodNumber'] ?? 0) === $wanted['number'];
	}//end isOfPeriod()

	/**
	 * Whether a VAT return has left draft.
	 *
	 * @param array<string, mixed> $return The VAT return.
	 *
	 * @return bool
	 */
	private static function isFiled(array $return): bool {
		return (string)($return['statusCode'] ?? 'draft') !== 'draft';
	}//end isFiled()

	/**
	 * The taxable amount of a return's declarations in box 3b.
	 *
	 * @param string $returnId The VAT return id.
	 *
	 * @return float
	 */
	private function box3bAmount(string $returnId): float {
		$cents = 0;
		foreach ($this->rows(rows: ObjectRows::all(rows: $this->objectService
			->setRegister($this->register())
			->setSchema('VATDeclaration')
			->findAll(['filters' => ['returnId' => $returnId]]))) as $declaration) {
			if ((string)($declaration['returnBox'] ?? '') === '3b') {
				$cents += $this->calculator->toCents(amount: ($declaration['totalTaxableAmount'] ?? 0));
			}
		}

		return $this->calculator->fromCents(cents: $cents);
	}//end box3bAmount()

	/**
	 * A filing period as the book return's period kind, year and number.
	 *
	 * @param string $period YYYY-Qn or YYYY-MM.
	 *
	 * @return array{period:string,year:int,number:int}|null
	 */
	private function bookPeriod(string $period): ?array {
		if (preg_match('/^(\d{4})-Q([1-4])$/', $period, $match) === 1) {
			return ['period' => 'quarter', 'year' => (int)$match[1], 'number' => (int)$match[2]];
		}

		if (preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $period, $match) === 1) {
			return ['period' => 'month', 'year' => (int)$match[1], 'number' => (int)$match[2]];
		}

		return null;
	}//end bookPeriod()

	/**
	 * A VatReturn's rubriek 3b: the explicit field, else the `amount` proxy,
	 * else 0.
	 *
	 * @param array<string,mixed> $return The VatReturn record.
	 *
	 * @return float
	 */
	private function rubriek3bOf(array $return): float {
		foreach (['rubriek3b', 'amount'] as $field) {
			if (isset($return[$field]) === true) {
				return (float)$return[$field];
			}
		}

		return 0.0;
	}//end rubriek3bOf()

	/**
	 * Derive a VatReturn's period string from its period fields.
	 *
	 * @param array<string,mixed> $return The VatReturn record.
	 *
	 * @return string The period string (YYYY-Qn or YYYY-MM), or '' when undetermined.
	 */
	private function vatReturnPeriod(array $return): string {
		$year = (string)($return['periodYear'] ?? '');
		$typed = '';
		if ($year !== '') {
			$typed = $this->typedPeriod(return: $return, year: $year);
		}

		if ($typed !== '') {
			return $typed;
		}

		return (string)($return['period'] ?? '');
	}//end vatReturnPeriod()

	/**
	 * The period string from a return's quarter or month fields, or '' when
	 * its type or index is missing.
	 *
	 * @param array<string,mixed> $return The VatReturn record.
	 * @param string              $year   Its periodYear.
	 *
	 * @return string
	 */
	private function typedPeriod(array $return, string $year): string {
		$type = (string)($return['periodType'] ?? '');
		$quarter = (string)($return['periodQuarter'] ?? '');
		if (in_array($type, ['quarter', 'quarterly'], true) === true && $quarter !== '') {
			return $year . '-Q' . ltrim($quarter, 'Q');
		}

		$month = (string)($return['periodMonth'] ?? '');
		if (in_array($type, ['month', 'monthly'], true) === true && $month !== '') {
			return $year . '-' . str_pad($month, 2, '0', STR_PAD_LEFT);
		}

		return '';
	}//end typedPeriod()

	/**
	 * Decide whether a supply date falls within a filing period (YYYY-Qn or YYYY-MM).
	 *
	 * @param string $supplyDate Supply date (YYYY-MM-DD).
	 * @param string $period Filing period (YYYY-Qn or YYYY-MM).
	 *
	 * @return bool True when the supply date belongs to the period.
	 */
	private function supplyDateInPeriod(string $supplyDate, string $period): bool {
		if (preg_match('/^(\d{4})-(\d{2})-\d{2}$/', $supplyDate, $dateParts) !== 1) {
			return false;
		}

		return in_array($period, $this->periodLabels(year: $dateParts[1], month: (int)$dateParts[2]), true);
	}//end supplyDateInPeriod()

	/**
	 * The filing periods a supply month belongs to: its month (YYYY-MM) and,
	 * for months 1-12, its quarter (YYYY-Qn).
	 *
	 * @param string  $year  Four-digit year.
	 * @param integer $month Two-digit month as read from the date.
	 *
	 * @return array<int,string>
	 */
	private function periodLabels(string $year, int $month): array {
		$labels = [sprintf('%s-%02d', $year, $month)];
		$quarter = (int)ceil($month / 3);
		if ($quarter >= 1 && $quarter <= 4) {
			$labels[] = $year . '-Q' . $quarter;
		}

		return $labels;
	}//end periodLabels()

	/**
	 * The periodicity switches of this register (REQ-ICP-002).
	 *
	 * @return IcpPeriodicity
	 */
	private function periodicity(): IcpPeriodicity {
		return new IcpPeriodicity(objectService: $this->objectService, register: $this->register(), calculator: $this->calculator);
	}//end periodicity()

	/**
	 * The administration jurisdiction lookup.
	 *
	 * @return AdministrationJurisdiction
	 */
	private function jurisdiction(): AdministrationJurisdiction {
		return ($this->jurisdiction ?? new AdministrationJurisdiction(objectService: $this->objectService, appConfig: $this->appConfig));
	}//end jurisdiction()

	/**
	 * Resolve the configured OpenRegister register slug, defaulting to 'shillinq'.
	 *
	 * @return string The register slug.
	 */
	private function register(): string {
		return RegisterSlug::fromConfig(config: $this->appConfig);
	}//end register()
}//end class
