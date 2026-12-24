<?php

/**
 * VAT Return Service
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Tier-3 BTW-aangifte preparation engine for the
 * bookkeeping-vat-btw-filing change (issue #127). Composes the
 * declarative VATReturn / VATDeclaration / VATLine schemas (ADR-031,
 * ADR-037) with PHP code that exercises the real OpenRegister
 * ObjectService API (find / findAll / saveObject / deleteObject) to:
 *
 *  - createReturn()       — instantiate a draft VATReturn for a period
 *                           and trigger GL derivation;
 *  - deriveVATLines()     — scan GL transactions in the period where
 *                           Account.vatApplicable = true and create
 *                           VATLine records grouped into VATDeclarations
 *                           by (type, taxRate) (REQ-VAT-002, REQ-VAT-011);
 *  - submitReturn()       — validate totals and run the return's declared
 *                           `submit` transition, which files it through
 *                           its XBRL instance (REQ-VAT-005, REQ-TDF-001);
 *  - rebaseReturn()       — transition submitted → draft, drop the old
 *                           lines, re-derive from GL (REQ-VAT-008).
 *
 * Per ADR-031 the equivalent declarative shape lives on the schema
 * (x-openregister-aggregations.totalsByReturn); this service is the
 * engine-side fallback for the per-return GL → VATLine mapping the
 * declarative engine cannot yet express.
 *
 * Money is handled with multipleOf 0.01 (2-decimal Euro precision)
 * via the calculator helpers.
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
 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\Shillinq\Kernel\Contracts\ObjectTransitionRunnerInterface;
use OCA\Shillinq\Kernel\Contracts\VATReturnServiceInterface;
use OCA\Shillinq\Service\Vat\VatFiscalUnityMemberException;
use OCA\Shillinq\Service\Vat\VatFiscalUnityResolver;
use OCA\Shillinq\Service\Vat\VatLineStamper;
use OCA\Shillinq\Service\Vat\VatReturnBox;
use OCA\Shillinq\Support\RegisterSlug;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCA\Shillinq\Util\ObjectRows;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\Shillinq\Service\Jurisdiction\AdministrationJurisdiction;
use OCA\Shillinq\Service\Jurisdiction\JurisdictionRefusedException;

/**
 * Composes VAT returns from GL transactions using the real OpenRegister API.
 *
 * Reads + writes are delegated to OpenRegister's ObjectService and scoped
 * to the server-resolved administration, never to a client-supplied trust
 * boundary (REQ-VAT-001..REQ-VAT-011, REQ-VAT-008).
 *
 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
 *
 * @SuppressWarnings(PHPMD.ElseExpression)
 * @SuppressWarnings(PHPMD.ShortVariable)
 * Pre-existing debt (issue #506): early-return refactor and variable
 * renames deferred pending a dedicated pass.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Creating, computing and filing a return share one declaration model.
 */
class VATReturnService implements VATReturnServiceInterface {
	/**
	 * The totals a KOR return carries: KOR exempts both collected and paid VAT (REQ-VAT-004).
	 *
	 * @var array{totalVATCollected:float,totalVATPaid:float,vatBalance:float,totalTaxableAmount:float}
	 */
	private const KOR_TOTALS = [
		'totalVATCollected' => 0.0,
		'totalVATPaid' => 0.0,
		'vatBalance' => 0.0,
		'totalTaxableAmount' => 0.0,
	];

	/**
	 * Construct the service with lazy DI of OpenRegister's ObjectService.
	 *
	 * @param IAppConfig $appConfig App config for the register slug.
	 * @param LoggerInterface $logger Logger for diagnostics.
	 * @param ObjectServiceInterface $objectService OpenRegister's object service, injected per ADR-083.
	 * @param AdministrationJurisdiction|null $jurisdiction The administration's jurisdiction; built from the object service when absent.
	 * @param ObjectTransitionRunnerInterface|null $transitions OpenRegister's transition engine seam, which runs the return's `submit`.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
		private readonly ?AdministrationJurisdiction $jurisdiction=null,
		private readonly ?ObjectTransitionRunnerInterface $transitions=null,
	) {
	}//end __construct()

	/**
	 * Create a new VAT return for a period + regime and derive its lines (REQ-VAT-001).
	 *
	 * @param string $administrationId Server-resolved administration scope.
	 * @param array{period: string, periodYear: int, periodNumber: int} $span The filing period: period is one of
	 *                                quarter | month | year, periodYear the fiscal year (e.g. 2026) and
	 *                                periodNumber the period within the year (Q: 1-4, M: 1-12, Y: 1).
	 * @param string $regime One of standard | kor | reverse-charge.
	 *
	 * @return array<string,mixed> The created VATReturn record (incl. id).
	 *
	 * @throws VatFiscalUnityMemberException When the administration is a member of a VAT fiscal unity that covers the period.
	 * @throws JurisdictionRefusedException When the administration is not under Dutch rules.
	 *
	 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
	 * @spec openspec/changes/tax-vat-return-from-books/tasks.md#task-5.1
	 * @spec openspec/changes/archive/2026-11-24-ledger-foreign-legislation/specs/bookkeeping-multi-administratie/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) VatFiscalUnityResolver's static helpers read the unity record; they hold no state.
	 */
	public function createReturn(
		string $administrationId,
		array $span,
		string $regime,
	): array {
		$period = $span['period'];
		$periodYear = $span['periodYear'];
		$periodNumber = $span['periodNumber'];
		// The BTW return is a Dutch filing: refuse an administration kept under other rules (REQ-LFL-004).
		$this->jurisdiction()->assertIs(administrationId: $administrationId, output: 'Dutch VAT return');

		[$startDate, $endDate] = $this->resolvePeriodBounds(spec: ['period' => $period, 'year' => $periodYear, 'number' => $periodNumber]);

		// REQ-TVRB-003: a member of a VAT fiscal unity files no return of its own in a period the unity covers.
		$unity = $this->unityResolver()->covering(administrationId: $administrationId, startDate: $startDate, endDate: $endDate);
		if ($unity !== null && $unity['role'] === VatFiscalUnityResolver::ROLE_MEMBER) {
			throw new VatFiscalUnityMemberException(unityName: VatFiscalUnityResolver::nameOf(unity: $unity['unity']));
		}

		$returnNumber = $this->buildReturnNumber(spec: ['period' => $period, 'year' => $periodYear, 'number' => $periodNumber], regime: $regime);
		$vatReturn = [
			'returnNumber' => $returnNumber,
			'period' => $period,
			'periodYear' => $periodYear,
			'periodNumber' => $periodNumber,
			'startDate' => $startDate,
			'endDate' => $endDate,
			'regime' => $regime,
			'administrationId' => $administrationId,
			'statusCode' => 'draft',
			'submissionDate' => null,
			'verificationDate' => null,
			'filingReference' => null,
			'totalVATCollected' => 0.0,
			'totalVATPaid' => 0.0,
			'vatBalance' => 0.0,
			'totalTaxableAmount' => 0.0,
			'notes' => null,
		];
		if ($unity !== null) {
			$vatReturn['fiscalUnityId'] = ObjectIdentifier::resolve(saved: $unity['unity']);
			$vatReturn['vatNumber'] = (string)($unity['unity']['vatNumber'] ?? '');
		}

		$persisted = $this->saveObject(schema: 'BtwAangifte', data: $vatReturn);
		$returnId = (string)($persisted['id'] ?? ($persisted['@self']['id'] ?? ''));

		if ($returnId === '') {
			throw new RuntimeException('VATReturn save did not return an identifier.');
		}

		$this->deriveVATLines(
			returnId: $returnId,
			administrationId: $administrationId,
			startDate: $startDate,
			endDate: $endDate,
			regime: $regime
		);

		// Re-read the return so totals reflect the derived lines.
		return $this->fetchReturn(returnId: $returnId);
	}//end createReturn()

	/**
	 * Derive VATLine + VATDeclaration records from the booked ledger lines in the period (REQ-VBTW-004).
	 *
	 * Sums the posted GLLine records of the period per VAT return box and
	 * amount kind, as booked, and writes one VATDeclaration per box and one
	 * VATLine per contributing ledger line, both carrying `returnBox`. Totals
	 * are rolled up into the parent VATReturn.
	 *
	 * KOR returns short-circuit to zero totals per REQ-VAT-004.
	 *
	 * @param string $returnId The VATReturn id.
	 * @param string $administrationId Administration scope.
	 * @param string $startDate Period start (inclusive, ISO-8601).
	 * @param string $endDate Period end (inclusive, ISO-8601).
	 * @param string $regime Regime variant.
	 *
	 * @return array{lineCount:int,totalVATCollected:float,totalVATPaid:float,vatBalance:float,totalTaxableAmount:float}
	 *
	 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
	 * @spec openspec/changes/tax-vat-return-from-books/tasks.md#task-2.1
	 */
	public function deriveVATLines(
		string $returnId,
		string $administrationId,
		string $startDate,
		string $endDate,
		string $regime = 'standard',
	): array {
		if ($regime === 'kor') {
			return $this->writeKorTotals(returnId: $returnId);
		}

		$scan = $this->scanRubrieken(window: ['administrationId' => $administrationId, 'startDate' => $startDate, 'endDate' => $endDate]);
		$scope = new VatReturnScope(returnId: $returnId, administrationId: $administrationId);

		return $this->persistScan(scope: $scope, scan: $scan);

	}//end deriveVATLines()

	/**
	 * Write the zero totals of a KOR return, which exempts both collected and paid VAT (REQ-VAT-004).
	 *
	 * @param string $returnId The VATReturn id.
	 *
	 * @return array{lineCount:int,totalVATCollected:float,totalVATPaid:float,vatBalance:float,totalTaxableAmount:float}
	 */
	private function writeKorTotals(string $returnId): array {
		$this->updateReturnTotals(returnId: $returnId, totals: self::KOR_TOTALS);

		return ['lineCount' => 0] + self::KOR_TOTALS;
	}//end writeKorTotals()

	/**
	 * Persist the scanned declarations with their lines and roll the totals up into the return.
	 *
	 * @param VatReturnScope $scope The return and administration the rows belong to.
	 * @param array<string,mixed> $scan The result of scanRubrieken().
	 *
	 * @return array{lineCount:int,totalVATCollected:float,totalVATPaid:float,vatBalance:float,totalTaxableAmount:float}
	 */
	private function persistScan(VatReturnScope $scope, array $scan): array {
		// Persist declarations + their lines.
		foreach ($scan['declarationsByKey'] as $group) {
			$this->persistDeclarationGroup(scope: $scope, group: $group);
		}

		$totals = $this->scanTotals(scan: $scan);
		$this->updateReturnTotals(returnId: $scope->returnId, totals: $totals, memberSubtotals: $scan['memberSubtotals']);

		return ['lineCount' => $scan['lineNumber']] + $totals;
	}//end persistScan()

	/**
	 * Non-mutating recompute of the GL-derived per-rubriek grouping (REQ-VBTW-013).
	 *
	 * Mirrors the scan `deriveVATLines()` performs but never persists anything
	 * — no `VATLine`, `VATDeclaration`, or `VATReturn` write. Used by
	 * `VatSuppletieDetectionService::detect()` to compute "what the return
	 * would look like today" without disturbing the filed record, which is
	 * exactly the as-filed snapshot because nothing else re-derives it
	 * outside of an explicit `rebase`.
	 *
	 * @param string $administrationId Administration scope.
	 * @param string $startDate Period start (inclusive, ISO-8601).
	 * @param string $endDate Period end (inclusive, ISO-8601).
	 *
	 * @return array<int,array{type:string,taxRate:float,returnBox:string,totalVATAmount:float,totalTaxableAmount:float,lineCount:int}>
	 *
	 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
	 * @spec openspec/changes/tax-vat-return-from-books/tasks.md#task-2.1
	 */
	public function computeCurrentDeclarations(string $administrationId, string $startDate, string $endDate): array {
		$scan = $this->scanRubrieken(window: ['administrationId' => $administrationId, 'startDate' => $startDate, 'endDate' => $endDate]);
		$result = [];
		foreach ($scan['declarationsByKey'] as $group) {
			$result[] = [
				'type' => $group['type'],
				'taxRate' => $group['taxRate'],
				'returnBox' => $group['returnBox'],
				'totalVATAmount' => $this->fromCents(cents: $group['totalVATAmountCents']),
				'totalTaxableAmount' => $this->fromCents(cents: $group['totalTaxableCents']),
				'lineCount' => $group['lineCount'],
			];
		}

		return $result;
	}//end computeCurrentDeclarations()

	/**
	 * The running VAT position of a period per return box, read from the same
	 * stamped lines a prepared return reads (REQ-VPS-001).
	 *
	 * Each box carries its base and VAT as booked so far and the ledger lines
	 * behind it; the totals carry the VAT collected, the VAT paid and the
	 * amount payable (collected minus paid; negative is a refund). Because it
	 * runs the one derivation `deriveVATLines()` runs, the position of a
	 * closed period equals the return prepared for it.
	 *
	 * @param string $administrationId Administration scope.
	 * @param string $startDate Period start (inclusive, ISO-8601).
	 * @param string $endDate Period end (inclusive, ISO-8601).
	 *
	 * @return array{boxes:list<array{returnBox:string,type:string,taxRate:float,base:float,vat:float,lineCount:int,lines:list<array<string,mixed>>}>,totalVATCollected:float,totalVATPaid:float,totalTaxableAmount:float,payable:float}
	 *
	 * @spec openspec/changes/archive/2026-11-24-tax-vat-position-and-suppletie/tasks.md#task-1.1
	 */
	public function positionByBox(string $administrationId, string $startDate, string $endDate): array {
		$scan = $this->scanRubrieken(window: ['administrationId' => $administrationId, 'startDate' => $startDate, 'endDate' => $endDate]);

		$boxes = [];
		foreach ($scan['declarationsByKey'] as $group) {
			$boxes[] = [
				'returnBox' => $group['returnBox'],
				'type' => $group['type'],
				'taxRate' => $group['taxRate'],
				'base' => $this->fromCents(cents: $group['totalTaxableCents']),
				'vat' => $this->fromCents(cents: $group['totalVATAmountCents']),
				'lineCount' => $group['lineCount'],
				'lines' => $group['pendingLines'],
			];
		}

		$totals = $this->scanTotals(scan: $scan);

		return [
			'boxes' => $boxes,
			'totalVATCollected' => $totals['totalVATCollected'],
			'totalVATPaid' => $totals['totalVATPaid'],
			'totalTaxableAmount' => $totals['totalTaxableAmount'],
			'payable' => $this->fromCents(cents: ($scan['totalVATCollectedCt'] - $scan['totalVATPaidCt'])),
		];
	}//end positionByBox()

	/**
	 * Fetch the persisted (as-filed) `VATDeclaration` rows for a return, grouped
	 * the same shape `computeCurrentDeclarations()` returns, so callers can diff
	 * the two directly (REQ-VBTW-013).
	 *
	 * @param string $returnId The VATReturn id.
	 *
	 * @return array<int,array{type:string,taxRate:float,returnBox:string,totalVATAmount:float,totalTaxableAmount:float,lineCount:int}>
	 *
	 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
	 * @spec openspec/changes/tax-vat-return-from-books/tasks.md#task-2.1
	 */
	public function fetchFiledDeclarations(string $returnId): array {
		$rows = ObjectRows::all(rows: $this->objectService
			->setRegister($this->register())
			->setSchema('VATDeclaration')
			->findAll(['filters' => ['returnId' => $returnId]]));

		$result = [];
		foreach ($rows as $row) {
			$result[] = [
				'type' => (string)($row['type'] ?? ''),
				'taxRate' => (float)($row['taxRate'] ?? 0.0),
				'returnBox' => (string)($row['returnBox'] ?? ''),
				'totalVATAmount' => (float)($row['totalVATAmount'] ?? 0.0),
				'totalTaxableAmount' => (float)($row['totalTaxableAmount'] ?? 0.0),
				'lineCount' => (int)($row['lineCount'] ?? 0),
			];
		}

		return $result;
	}//end fetchFiledDeclarations()

	/**
	 * Public accessor for a VATReturn record, used by
	 * VatSuppletieDetectionService to resolve the administration + period
	 * bounds it needs for detection without duplicating the OR lookup.
	 *
	 * @param string $returnId The VATReturn id.
	 *
	 * @return array<string,mixed> The VATReturn record.
	 *
	 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
	 */
	public function getReturn(string $returnId): array {
		return $this->fetchReturn(returnId: $returnId);
	}//end getReturn()

	/**
	 * The key by which a filed and a current declaration are compared.
	 *
	 * A declaration prepared from stamped lines is one per box, so the box is
	 * its key. A declaration filed before boxes existed has none and keeps its
	 * old key of type and rate, so a correction check on such a return
	 * compares the way it did when it was filed.
	 *
	 * @param array<string,mixed> $bucket A declaration as computeCurrentDeclarations() or fetchFiledDeclarations() return it.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/tax-vat-return-from-books/tasks.md#task-2.1
	 */
	public function declarationKey(array $bucket): string {
		$box = (string)($bucket['returnBox'] ?? '');
		if ($box !== '') {
			return $box;
		}

		return ((string)($bucket['type'] ?? '')) . ':' . number_format((float)($bucket['taxRate'] ?? 0.0), 2, '.', '');
	}//end declarationKey()

	/**
	 * Sum the booked ledger lines of the period per VAT return box (REQ-VBTW-004).
	 *
	 * Reads the GLLine records of the administration that carry a box and an
	 * amount kind, keeps those of a booked transaction posted in the period,
	 * and adds each line's amount as booked to its box: the base lines to the
	 * box's base, the VAT lines to its VAT. No VAT is recalculated from a
	 * rate. A line booked on the opposite side of its box (a credit note)
	 * lowers the box. Shared core of `deriveVATLines()` (persists) and
	 * `computeCurrentDeclarations()` (read-only), so the derivation exists
	 * exactly once.
	 *
	 * @param array{administrationId: string, startDate: string, endDate: string} $window Administration scope, period start and end (inclusive,
	 *                                                                                    ISO-8601).
	 *
	 * @return array{declarationsByKey:array<string,array<string,mixed>>,totalVATCollectedCt:int,totalVATPaidCt:int,totalTaxableCt:int,lineNumber:int}
	 */
	private function scanRubrieken(array $window): array {
		// REQ-TVRB-003: the representative of a VAT fiscal unity reads the lines of every member too.
		$unity = $this->unityResolver()->covering(
			administrationId: $window['administrationId'],
			startDate: $window['startDate'],
			endDate: $window['endDate']
		);
		$administrationIds = $this->scannedAdministrationIds(administrationId: $window['administrationId'], unity: $unity);

		$scan = $this->emptyScan(administrationIds: $administrationIds);
		$stampedLines = $this->collectScanInputs(scan: $scan, window: $window);
		foreach ($stampedLines as $line) {
			$this->scanLine(scan: $scan, line: $line);
		}

		return $this->scanResult(scan: $scan, unity: $unity);

	}//end scanRubrieken()

	/**
	 * The result of a finished scan: the boxes in key order with settled
	 * rates, the totals and the member subtotals.
	 *
	 * @param array<string, mixed>      $scan  The finished scan state.
	 * @param array<string, mixed>|null $unity The fiscal unity covering the return, if any.
	 *
	 * @return array<string, mixed> The scanRubrieken() result.
	 */
	private function scanResult(array $scan, ?array $unity): array {
		ksort($scan['declarationsByKey']);

		return [
			'declarationsByKey' => $this->settleBoxRates(declarationsByKey: $scan['declarationsByKey']),
			'totalVATCollectedCt' => $scan['totals']['collected'],
			'totalVATPaidCt' => $scan['totals']['paid'],
			'totalTaxableCt' => $scan['totals']['taxable'],
			'lineNumber' => $scan['lineNumber'],
			'memberSubtotals' => $this->memberSubtotals(unity: $unity, byAdministration: $scan['byAdministration']),
		];

	}//end scanResult()

	/**
	 * The administrations a return scans: the representative of a VAT fiscal
	 * unity scans every member (REQ-TVRB-003), any other administration only itself.
	 *
	 * @param string                    $administrationId The administration the return is for.
	 * @param array<string, mixed>|null $unity            The fiscal unity covering it, if any.
	 *
	 * @return array<int, string> The administration ids to scan.
	 */
	private function scannedAdministrationIds(string $administrationId, ?array $unity): array {
		if (($unity['role'] ?? null) === VatFiscalUnityResolver::ROLE_REPRESENTATIVE) {
			return ($unity['administrationIds'] ?? [$administrationId]);
		}

		return [$administrationId];

	}//end scannedAdministrationIds()

	/**
	 * The empty running state of a scan over the given administrations.
	 *
	 * @param array<int, string> $administrationIds The administrations scanned.
	 *
	 * @return array<string, mixed> The scan state.
	 */
	private function emptyScan(array $administrationIds): array {
		$zero = ['collected' => 0, 'paid' => 0, 'taxable' => 0];

		return [
			'administrationIds' => $administrationIds,
			'transactions' => [],
			'tariffs' => new VatLineStamper(objectService: $this->objectService, register: $this->register()),
			'boxes' => new VatReturnBox(),
			'declarationsByKey' => [],
			'totals' => $zero,
			'byAdministration' => array_fill_keys($administrationIds, $zero),
			'lineNumber' => 0,
		];

	}//end emptyScan()

	/**
	 * Read the booked transactions of every scanned administration into the
	 * scan, and return their stamped lines, each tagged with its administration.
	 *
	 * @param array<string, mixed>                                                 $scan   The scan state (receives the transactions).
	 * @param array{administrationId: string, startDate: string, endDate: string} $window The period window.
	 *
	 * @return array<int, array<string, mixed>> The stamped lines, in administration order.
	 */
	private function collectScanInputs(array &$scan, array $window): array {
		$stampedLines = [];
		foreach ($scan['administrationIds'] as $scanned) {
			$scan['transactions'] += $this->fetchBookedTransactions(span: ['administrationId' => $scanned] + $window);
			$stampedLines = array_merge(
				$stampedLines,
				array_map(
					static fn (array $line): array => ['administrationId' => $scanned] + $line,
					$this->fetchStampedLines(administrationId: $scanned)
				)
			);
		}

		return $stampedLines;

	}//end collectScanInputs()

	/**
	 * Add one stamped line of a booked transaction to its box, the totals and
	 * its administration's subtotal; a line of an unbooked transaction is skipped.
	 *
	 * @param array<string, mixed> $scan The scan state.
	 * @param array<string, mixed> $line The stamped line.
	 *
	 * @return void
	 */
	private function scanLine(array &$scan, array $line): void {
		$transactionId = (string)($line['transactionId'] ?? '');
		if (isset($scan['transactions'][$transactionId]) === false) {
			return;
		}

		$facts = $this->lineFacts(scan: $scan, line: $line);
		$box = $facts['box'];

		$scan['declarationsByKey'][$box] ??= $this->emptyDeclaration(type: $facts['type'], taxRate: $facts['taxRate'], box: $box);
		$scan['declarationsByKey'][$box]['rates'][number_format($facts['taxRate'], 2, '.', '')] = $facts['taxRate'];
		$scan['declarationsByKey'][$box]['totalVATAmountCents'] += $facts['vatCt'];
		$scan['declarationsByKey'][$box]['totalTaxableCents'] += $facts['baseCt'];
		$scan['declarationsByKey'][$box]['lineCount']++;

		$scan['lineNumber']++;
		$this->addToTotals(scan: $scan, facts: $facts);

		$scan['declarationsByKey'][$box]['pendingLines'][] = $this->pendingLine(scan: $scan, facts: $facts);

	}//end scanLine()

	/**
	 * The box, type, rate and booked cents of one stamped line.
	 *
	 * @param array<string, mixed> $scan The scan state.
	 * @param array<string, mixed> $line The stamped line.
	 *
	 * @return array<string, mixed> The line with box, type, code, taxRate, vatCt and baseCt added.
	 */
	private function lineFacts(array $scan, array $line): array {
		$box = (string)$line['vatReturnBox'];
		$code = (string)($line['vatTariffCode'] ?? '');
		[$vatCt, $baseCt] = $this->splitBookedCents(line: $line, cents: $scan['boxes']->bookedCents(line: $line, box: $box));

		return [
			'line' => $line,
			'box' => $box,
			'type' => $scan['boxes']->type(box: $box),
			'code' => $code,
			'taxRate' => ($scan['tariffs']->ratePercentage(code: $code) ?? 0.0),
			'vatCt' => $vatCt,
			'baseCt' => $baseCt,
		];

	}//end lineFacts()

	/**
	 * Add a line's base and VAT to the return totals and to its administration's subtotal.
	 *
	 * @param array<string, mixed> $scan  The scan state.
	 * @param array<string, mixed> $facts The line facts from lineFacts().
	 *
	 * @return void
	 */
	private function addToTotals(array &$scan, array $facts): void {
		$total = $scan['boxes']->totalOf(box: $facts['box']);
		$source = (string)$facts['line']['administrationId'];

		$scan['totals']['taxable'] += $facts['baseCt'];
		$scan['totals'][$total] += $facts['vatCt'];
		$scan['byAdministration'][$source]['taxable'] += $facts['baseCt'];
		$scan['byAdministration'][$source][$total] += $facts['vatCt'];

	}//end addToTotals()

	/**
	 * The pending VAT return line for one scanned ledger line.
	 *
	 * @param array<string, mixed> $scan  The scan state.
	 * @param array<string, mixed> $facts The line facts from lineFacts().
	 *
	 * @return array<string, mixed> The pending line.
	 */
	private function pendingLine(array $scan, array $facts): array {
		$line = $facts['line'];
		$transactionId = (string)($line['transactionId'] ?? '');

		return [
			'lineNumber' => $scan['lineNumber'],
			'returnBox' => $facts['box'],
			'glAccountNumber' => (string)($line['accountNumber'] ?? ''),
			'glTransactionId' => $transactionId,
			'type' => $facts['type'],
			'taxableAmount' => $this->fromCents(cents: $facts['baseCt']),
			'taxRate' => $facts['taxRate'],
			'vatAmount' => $this->fromCents(cents: $facts['vatCt']),
			'description' => (string)($line['description'] ?? ($scan['transactions'][$transactionId]['description'] ?? '')),
			'reverseChargeApplicable' => $scan['tariffs']->isReverseCharge(code: $facts['code']),
			'sourceAdministrationId' => (string)$line['administrationId'],
		];

	}//end pendingLine()

	/**
	 * The subtotal per administration of a fiscal unity's return, the
	 * representative first (REQ-TVRB-003); empty for a return of one
	 * administration.
	 *
	 * @param array<string,mixed>|null                             $unity            The covering unity, if any.
	 * @param array<string,array{collected:int,paid:int,taxable:int}> $byAdministration Cents per administration.
	 *
	 * @return list<array{administrationId:string,totalVATCollected:float,totalVATPaid:float,vatBalance:float,totalTaxableAmount:float}>
	 *
	 * @spec openspec/changes/tax-vat-return-from-books/tasks.md#task-5.1
	 */
	private function memberSubtotals(?array $unity, array $byAdministration): array {
		if ($unity === null || $unity['role'] !== VatFiscalUnityResolver::ROLE_REPRESENTATIVE) {
			return [];
		}

		$subtotals = [];
		foreach ($byAdministration as $administrationId => $cents) {
			$subtotals[] = [
				'administrationId' => (string)$administrationId,
				'totalVATCollected' => $this->fromCents(cents: $cents['collected']),
				'totalVATPaid' => $this->fromCents(cents: $cents['paid']),
				'vatBalance' => $this->fromCents(cents: ($cents['paid'] - $cents['collected'])),
				'totalTaxableAmount' => $this->fromCents(cents: $cents['taxable']),
			];
		}

		return $subtotals;
	}//end memberSubtotals()

	/**
	 * The resolver of VAT fiscal unities over this register.
	 *
	 * @return VatFiscalUnityResolver
	 */
	private function unityResolver(): VatFiscalUnityResolver {
		return new VatFiscalUnityResolver(objectService: $this->objectService, register: $this->register());
	}//end unityResolver()

	/**
	 * Split a line's booked cents into its VAT part and its base part by the line's amount kind.
	 *
	 * @param array<string,mixed> $line  The stamped GLLine.
	 * @param int                 $cents The line's booked cents on its box.
	 *
	 * @return array{0:int,1:int} [vatCt, baseCt].
	 *
	 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
	 */
	private function splitBookedCents(array $line, int $cents): array {
		$vatCt = 0;
		$baseCt = $cents;
		if ($line['vatAmountKind'] === 'vat') {
			$vatCt = $cents;
			$baseCt = 0;
		}

		return [$vatCt, $baseCt];
	}//end splitBookedCents()

	/**
	 * A box's declaration before any line is added to it.
	 *
	 * @param string $type    The box's declaration type.
	 * @param float  $taxRate The first line's tariff rate.
	 * @param string $box     The VAT return box.
	 *
	 * @return array<string,mixed> The empty declaration.
	 *
	 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
	 */
	private function emptyDeclaration(string $type, float $taxRate, string $box): array {
		return [
			'type' => $type,
			'taxRate' => $taxRate,
			'returnBox' => $box,
			'rates' => [],
			'totalVATAmountCents' => 0,
			'totalTaxableCents' => 0,
			'lineCount' => 0,
			'pendingLines' => [],
		];
	}//end emptyDeclaration()

	/**
	 * Set each box's shown rate from the tariffs it collected and drop the collected rates.
	 *
	 * @param array<string,array<string,mixed>> $declarationsByKey The declarations per box.
	 *
	 * @return array<string,array<string,mixed>> The declarations with a final taxRate and no `rates`.
	 *
	 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
	 */
	private function settleBoxRates(array $declarationsByKey): array {
		foreach ($declarationsByKey as $box => $group) {
			// A box of one tariff shows that tariff's rate; a box that mixes tariffs (5b) shows none.
			$declarationsByKey[$box]['taxRate'] = 0.0;
			if (count($group['rates']) === 1) {
				$declarationsByKey[$box]['taxRate'] = (float)current($group['rates']);
			}

			unset($declarationsByKey[$box]['rates']);
		}

		return $declarationsByKey;
	}//end settleBoxRates()

	/**
	 * Submit a VAT return (REQ-VAT-005): a draft with non-negative totals runs
	 * its declared `submit` transition.
	 *
	 * The transition is the only way out of draft: the schema's lifecycle
	 * (tax-digipoort-filing) takes `submit` to `handed-off` through
	 * FileVatReturnAction, which builds, validates and hands the return's XBRL
	 * instance to integriq, and refuses when no filing connection is
	 * configured. Writing `statusCode: submitted` directly is refused by
	 * OpenRegister ("No transition allows moving statusCode from draft to
	 * submitted"), so the REST submit and the MCP `shillinq.vat_return.submit`
	 * failed on every instance until they went through the transition.
	 *
	 * @param string $returnId The VATReturn id.
	 * @param string $userId The actor's user id (for the audit-trail log line).
	 *
	 * @return array<string,mixed> The VATReturn record after the transition.
	 *
	 * @throws RuntimeException When the return is not a draft, has negative totals, or no transition engine is available.
	 *
	 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
	 * @spec openspec/changes/archive/2026-11-30-tax-digipoort-filing/specs/bookkeeping-sbr-xbrl-reporting/spec.md#requirement-submission-hands-the-instance-to-integriq-and-follows-its-reports-req-tdf-004
	 * @spec openspec/changes/archive/2026-12-07-mcp-action-tool-surface/tasks.md
	 */
	public function submitReturn(string $returnId, string $userId): array {
		$vatReturn = $this->fetchReturn(returnId: $returnId);
		// Submission goes to the Dutch tax authority over SBR (REQ-LFL-004).
		$this->jurisdiction()->assertIs(administrationId: (string)($vatReturn['administrationId'] ?? ''), output: 'Dutch VAT return submission (SBR)');
		$status = (string)($vatReturn['statusCode'] ?? '');
		if ($status !== 'draft') {
			throw new RuntimeException(
				sprintf('VATReturn %s is %s, only draft returns can be submitted.', $returnId, $status)
			);
		}

		if (((float)($vatReturn['totalVATCollected'] ?? 0)) < 0
			|| ((float)($vatReturn['totalVATPaid'] ?? 0)) < 0
		) {
			throw new RuntimeException('VATReturn totals must be non-negative before submission.');
		}

		if ($this->transitions === null) {
			throw new RuntimeException('VATReturn submission needs OpenRegister\'s transition engine, which is not available.');
		}

		$objectId = (string)($vatReturn['id'] ?? $returnId);
		$this->transitions->run(objectId: $objectId, action: 'submit');
		$this->logger->info(
			'VATReturnService: submitted return',
			[
				'returnId' => $returnId,
				'userId' => $userId,
			]
		);

		return $this->fetchReturn(returnId: $objectId);
	}//end submitReturn()

	/**
	 * Rebase a submitted return back to draft and re-derive its VAT lines (REQ-VAT-008).
	 *
	 * @param string $returnId The VATReturn id.
	 * @param string $userId Actor for the audit-trail log line.
	 *
	 * @return array<string,mixed> The refreshed VATReturn record.
	 *
	 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
	 */
	public function rebaseReturn(string $returnId, string $userId): array {
		$vatReturn = $this->fetchReturn(returnId: $returnId);
		$status = (string)($vatReturn['statusCode'] ?? '');
		if ($status !== 'submitted') {
			throw new RuntimeException(
				sprintf('VATReturn %s is %s, only submitted returns can be rebased.', $returnId, $status)
			);
		}

		$vatReturn['statusCode'] = 'draft';
		$vatReturn['submissionDate'] = null;
		$vatReturn['verificationDate'] = null;
		$vatReturn['filingReference'] = null;

		$this->saveObject(schema: 'BtwAangifte', data: $vatReturn);

		// Drop existing VATLines + VATDeclarations for the return then re-derive.
		$this->purgeChildren(returnId: $returnId);

		$this->deriveVATLines(
			returnId: $returnId,
			administrationId: (string)($vatReturn['administrationId'] ?? ''),
			startDate: (string)($vatReturn['startDate'] ?? ''),
			endDate: (string)($vatReturn['endDate'] ?? ''),
			regime: (string)($vatReturn['regime'] ?? 'standard')
		);

		$this->logger->info(
			'VATReturnService: rebased return',
			[
				'returnId' => $returnId,
				'userId' => $userId,
			]
		);

		return $this->fetchReturn(returnId: $returnId);
	}//end rebaseReturn()

	/**
	 * Resolve [startDate, endDate] for a period + year + number.
	 *
	 * @param array{period: string, year: int, number: int} $spec The period (quarter | month | year), the fiscal year and the period within the year.
	 *
	 * @return array{0:string,1:string} [startDate, endDate] in ISO-8601.
	 */
	private function resolvePeriodBounds(array $spec): array {
		if ($spec['period'] === 'year') {
			return [sprintf('%04d-01-01', $spec['year']), sprintf('%04d-12-31', $spec['year'])];
		}

		if ($spec['period'] === 'month') {
			$monthNumber = max(1, min(12, $spec['number']));
			$startDate = sprintf('%04d-%02d-01', $spec['year'], $monthNumber);
			$endTs = strtotime(datetime: sprintf('last day of %s', $startDate));
			if ($endTs === false) {
				throw new RuntimeException(sprintf('Cannot resolve month-end for %s', $startDate));
			}

			return [$startDate, date(format: 'Y-m-d', timestamp: $endTs)];
		}

		// Default = quarter.
		$quarter = max(1, min(4, $spec['number']));
		$startM = (1 + (($quarter - 1) * 3));
		$endM = ($startM + 2);
		$startDate = sprintf('%04d-%02d-01', $spec['year'], $startM);
		$endTs = strtotime(datetime: sprintf('last day of %04d-%02d-01', $spec['year'], $endM));
		if ($endTs === false) {
			throw new RuntimeException(sprintf('Cannot resolve quarter-end for %s', $startDate));
		}

		return [$startDate, date(format: 'Y-m-d', timestamp: $endTs)];
	}//end resolvePeriodBounds()

	/**
	 * Build a returnNumber identifier.
	 *
	 * @param array{period: string, year: int, number: int} $spec The period (quarter | month | year), the fiscal year and the period within the year.
	 * @param string $regime standard | kor | reverse-charge.
	 *
	 * @return string A NL-style identifier (e.g. NL-2026-Q1, NL-2026-M03-KOR).
	 */
	private function buildReturnNumber(array $spec, string $regime): string {
		['period' => $period, 'year' => $periodYear, 'number' => $periodNumber] = $spec;
		$tag = match ($period) {
			'month' => sprintf('M%02d', $periodNumber),
			'year' => 'Y',
			default => sprintf('Q%d', $periodNumber),
		};

		$suffix = match ($regime) {
			'kor' => '-KOR',
			'reverse-charge' => '-RC',
			default => '',
		};

		return sprintf('NL-%04d-%s%s', $periodYear, $tag, $suffix);
	}//end buildReturnNumber()

	/**
	 * Persist one scanned declaration group: its VATDeclaration row, then each of its VATLine rows.
	 *
	 * @param VatReturnScope $scope The return and administration the rows belong to.
	 * @param array<string,mixed> $group One entry of the scan's declarationsByKey.
	 *
	 * @return void
	 */
	private function persistDeclarationGroup(VatReturnScope $scope, array $group): void {
		$declarationId = $this->persistDeclaration(scope: $scope, group: $group);

		foreach ($group['pendingLines'] as $line) {
			$line['returnId'] = $scope->returnId;
			$line['declarationId'] = $declarationId;
			$line['administrationId'] = $scope->administrationId;
			$this->saveObject(schema: 'VATLine', data: $line);
		}

	}//end persistDeclarationGroup()

	/**
	 * Persist (or upsert) a VATDeclaration row and return its id.
	 *
	 * @param VatReturnScope $scope The return and administration the declaration belongs to.
	 * @param array<string,mixed> $group One entry of the scan's declarationsByKey.
	 *
	 * @return string The persisted VATDeclaration id.
	 */
	private function persistDeclaration(VatReturnScope $scope, array $group): string {
		$declaration = $this->declarationRecord(scope: $scope, group: $group);
		$persisted = $this->saveObject(schema: 'VATDeclaration', data: $declaration);

		return (string)($persisted['id'] ?? ($persisted['@self']['id'] ?? $declaration['declarationNumber']));
	}//end persistDeclaration()

	/**
	 * Build the VATDeclaration row for one scanned group.
	 *
	 * The group carries the VAT return box the declaration totals, its type
	 * (collected | paid | reverse-charge), the box's tariff rate (0 when the box
	 * mixes tariffs), the VAT and taxable totals in cents and the number of
	 * underlying VATLine rows.
	 *
	 * @param VatReturnScope $scope The return and administration the declaration belongs to.
	 * @param array<string,mixed> $group One entry of the scan's declarationsByKey.
	 *
	 * @return array<string,mixed> The declaration row.
	 */
	private function declarationRecord(VatReturnScope $scope, array $group): array {
		return [
			'declarationNumber' => $this->declarationNumber(returnId: $scope->returnId, returnBox: $group['returnBox']),
			'returnId' => $scope->returnId,
			'returnBox' => $group['returnBox'],
			'type' => $group['type'],
			'taxRate' => $group['taxRate'],
			'totalVATAmount' => $this->fromCents(cents: $group['totalVATAmountCents']),
			'totalTaxableAmount' => $this->fromCents(cents: $group['totalTaxableCents']),
			'lineCount' => $group['lineCount'],
			'administrationId' => $scope->administrationId,
		];
	}//end declarationRecord()

	/**
	 * Build the declarationNumber of a return's box.
	 *
	 * @param string $returnId Parent VATReturn id.
	 * @param string $returnBox The VAT return box.
	 *
	 * @return string The declaration number (e.g. VAT-<return>-1A).
	 */
	private function declarationNumber(string $returnId, string $returnBox): string {
		return sprintf(
			'VAT-%s-%s',
			substr(string: $returnId, offset: 0, length: 32),
			strtoupper(string: $returnBox)
		);
	}//end declarationNumber()

	/**
	 * Convert the scan's cent totals to the return totals.
	 *
	 * @param array<string,mixed> $scan The result of scanRubrieken().
	 *
	 * @return array{totalVATCollected:float,totalVATPaid:float,vatBalance:float,totalTaxableAmount:float}
	 */
	private function scanTotals(array $scan): array {
		return [
			'totalVATCollected' => $this->fromCents(cents: $scan['totalVATCollectedCt']),
			'totalVATPaid' => $this->fromCents(cents: $scan['totalVATPaidCt']),
			'vatBalance' => $this->fromCents(cents: ($scan['totalVATPaidCt'] - $scan['totalVATCollectedCt'])),
			'totalTaxableAmount' => $this->fromCents(cents: $scan['totalTaxableCt']),
		];
	}//end scanTotals()

	/**
	 * Re-write the rolled-up totals on the parent VATReturn.
	 *
	 * The totals are the sum of collected VAT, the sum of paid + reverse-charge
	 * VAT, the balance (totalVATPaid - totalVATCollected) and the sum of
	 * taxable amounts.
	 *
	 * A fiscal unity's return also carries the subtotal per administration;
	 * any other return carries none.
	 *
	 * @param string $returnId VATReturn id.
	 * @param array{totalVATCollected:float,totalVATPaid:float,vatBalance:float,totalTaxableAmount:float} $totals The totals.
	 * @param list<array<string,mixed>> $memberSubtotals The subtotals per administration of a fiscal unity.
	 *
	 * @return void
	 */
	private function updateReturnTotals(string $returnId, array $totals, array $memberSubtotals = []): void {
		$vatReturn = $this->fetchReturn(returnId: $returnId);

		$vatReturn['totalVATCollected'] = $totals['totalVATCollected'];
		$vatReturn['totalVATPaid'] = $totals['totalVATPaid'];
		$vatReturn['vatBalance'] = $totals['vatBalance'];
		$vatReturn['totalTaxableAmount'] = $totals['totalTaxableAmount'];
		if ($memberSubtotals !== [] || isset($vatReturn['memberSubtotals']) === true) {
			$vatReturn['memberSubtotals'] = $memberSubtotals;
		}

		$this->saveObject(schema: 'BtwAangifte', data: $vatReturn);

	}//end updateReturnTotals()

	/**
	 * Drop existing VATDeclaration + VATLine children of a return.
	 *
	 * @param string $returnId VATReturn id.
	 *
	 * @return void
	 */
	private function purgeChildren(string $returnId): void {
		$register = $this->register();

		$lines = ObjectRows::all(rows: $this->objectService
			->setRegister($register)
			->setSchema('VATLine')
			->findAll(['filters' => ['returnId' => $returnId]]));
		foreach ($lines as $line) {
			$id = (string)($line['id'] ?? ($line['@self']['id'] ?? ''));
			if ($id !== '') {
				$this->objectService->setRegister($register)->setSchema('VATLine')->deleteObject(new ObjectDeletion(uuid: $id));
			}
		}

		$declarations = ObjectRows::all(rows: $this->objectService
			->setRegister($register)
			->setSchema('VATDeclaration')
			->findAll(['filters' => ['returnId' => $returnId]]));
		foreach ($declarations as $declaration) {
			$id = (string)($declaration['id'] ?? ($declaration['@self']['id'] ?? ''));
			if ($id !== '') {
				$this->objectService->setRegister($register)->setSchema('VATDeclaration')->deleteObject(new ObjectDeletion(uuid: $id));
			}
		}

	}//end purgeChildren()

	/**
	 * Delete a VAT return. The caller checks first that it is a draft the
	 * caller may reach.
	 *
	 * @param string $returnId The VATReturn id.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
	 */
	public function deleteReturn(string $returnId): void {
		$this->objectService
			->setRegister($this->register())
			->setSchema('BtwAangifte')
			->deleteObject(new ObjectDeletion(uuid: $returnId));
	}//end deleteReturn()

	/**
	 * Look a VATReturn up by id, returning null when it genuinely does not exist.
	 *
	 * This is the ONLY correct way to resolve a BtwAangifte by id. OpenRegister's
	 * `ObjectService::find()` is declared `: ?ObjectEntity` — null when the row
	 * genuinely does not exist, an ObjectEntity when it does, and NEVER an array.
	 * Every caller therefore has to normalise the entity before reading fields
	 * off it; callers that tested `is_array()` on the return value reported "not
	 * found" for every row that WAS found (see VATReturnController::show()).
	 *
	 * Exposed so HTTP callers can distinguish "absent" (404) from "present"
	 * without catching an exception, while `fetchReturn()` keeps the
	 * throw-on-missing contract the internal pipeline relies on.
	 *
	 * @param string $returnId VATReturn id.
	 *
	 * @return array<string,mixed>|null The VATReturn record, or null when absent.
	 *
	 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
	 */
	public function findReturn(string $returnId): ?array {
		$found = ObjectIdentifier::findScopedOrNull(
			scoped: $this->objectService->setRegister($this->register())->setSchema('BtwAangifte'),
			id: $returnId
		);

		if ($found === null) {
			return null;
		}

		return $this->normaliseRow(row: $found, context: 'find(' . $returnId . ')');
	}//end findReturn()

	/**
	 * Fetch a VATReturn by id.
	 *
	 * @param string $returnId VATReturn id.
	 *
	 * @return array<string,mixed> The VATReturn record.
	 */
	private function fetchReturn(string $returnId): array {
		$record = $this->findReturn(returnId: $returnId);
		if ($record === null) {
			throw new RuntimeException(sprintf('BtwAangifte %s not found', $returnId));
		}

		return $record;
	}//end fetchReturn()

	/**
	 * The booked GLTransaction rows of the administration posted in the
	 * period, keyed by id. A reversed transaction stays booked: its reversal
	 * is a posted transaction of its own that cancels it. A draft is not
	 * booked.
	 *
	 * @param array{administrationId: string, startDate: string, endDate: string} $span   Administration scope, period start and end (ISO-8601).
	 *
	 * @return array<string,array<string,mixed>> GLTransaction by id.
	 */
	private function fetchBookedTransactions(array $span): array {
		$rows = $this->objectService
			->setRegister($this->register())
			->setSchema('GLTransaction')
			->findAll(['filters' => ['administrationId' => $span['administrationId']]]);

		$booked = [];
		foreach ($rows as $row) {
			$row = $this->normaliseRow(row: $row, context: 'findAll(GLTransaction)');
			$id = (string)($row['id'] ?? ($row['@self']['id'] ?? ''));
			$date = substr((string)($row['postingDate'] ?? ''), 0, 10);
			$state = (string)($row['state'] ?? '');
			if ($id === '' || $date < $span['startDate'] || $date > $span['endDate'] || in_array($state, ['posted', 'reversed'], true) === false) {
				continue;
			}

			$booked[$id] = $row;
		}

		return $booked;
	}//end fetchBookedTransactions()

	/**
	 * The GLLine rows of the administration that carry a VAT return box and
	 * an amount kind (stamped at posting, or by the backfill).
	 *
	 * @param string $administrationId Administration scope.
	 *
	 * @return array<int,array<string,mixed>> GLLine rows.
	 */
	private function fetchStampedLines(string $administrationId): array {
		$rows = $this->objectService
			->setRegister($this->register())
			->setSchema('GLLine')
			->findAll(['filters' => ['administrationId' => $administrationId]]);

		$stamped = [];
		foreach ($rows as $row) {
			$row = $this->normaliseRow(row: $row, context: 'findAll(GLLine)');
			if ((string)($row['vatReturnBox'] ?? '') === ''
				|| in_array(($row['vatAmountKind'] ?? null), ['base', 'vat'], true) === false
			) {
				continue;
			}

			$stamped[] = $row;
		}

		return $stamped;
	}//end fetchStampedLines()

	/**
	 * Persist a record via the real OR ObjectService API.
	 *
	 * OpenRegister's `ObjectService::saveObject()` is declared `: ObjectEntity`
	 * — it NEVER returns an array. This method used to demand one and throw
	 * otherwise, so every VAT write threw unconditionally:
	 *
	 *   RuntimeException: ObjectService::saveObject(...) did not return an array
	 *
	 * which VATReturnController turned into HTTP 500 on POST /api/vat-returns.
	 * The bug was invisible for as long as the VATReturn/VatReturn slug
	 * collision existed, because OR rejected the payload on the WRONG schema's
	 * required list before the return value was ever inspected. Fixing the
	 * collision simply moved the 500 one line down.
	 *
	 * Normalisation follows the same house idiom as CogsPosterService,
	 * FifoValuationService, AccountantDashboardService and
	 * AdministrationContextService: jsonSerialize(), then getObject(), then
	 * give up loudly rather than silently returning an empty row.
	 *
	 * @param string $schema Schema slug.
	 * @param array<string,mixed> $data Record body.
	 *
	 * @return array<string,mixed> The saved record (with id).
	 *
	 * @throws RuntimeException When the row cannot be normalised to an array.
	 */
	private function saveObject(string $schema, array $data): array {
		$saved = $this->objectService
			->setRegister($this->register())
			->setSchema($schema)
			->saveObject($data);

		return $this->normaliseRow(row: $saved, context: 'saveObject(' . $schema . ')');
	}//end saveObject()

	/**
	 * Normalise an OpenRegister row (ObjectEntity or array) to a plain array.
	 *
	 * @param mixed $row The value returned by ObjectService.
	 * @param string $context Caller description, used in the failure message.
	 *
	 * @return array<string,mixed> The row as a plain array.
	 *
	 * @throws RuntimeException When the value is neither an array nor a
	 *                          convertible object.
	 */
	private function normaliseRow(mixed $row, string $context): array {
		if (is_array($row) === true) {
			return $row;
		}

		// An ObjectEntity converts through jsonSerialize() first, getObject() second.
		$converters = [];
		if (is_object($row) === true) {
			$converters = array_filter(
				['jsonSerialize', 'getObject'],
				static fn (string $method): bool => method_exists($row, $method)
			);
		}

		foreach ($converters as $method) {
			$out = $row->{$method}();
			if (is_array($out) === true) {
				return $out;
			}
		}

		// UNREACHABLE under the ADR-084 contract, and deliberately kept: both
		// callers hold an ObjectServiceInterface, whose find()/saveObject() can
		// only return an ObjectEntityInterface, and that interface DECLARES
		// getObject(): array — so the loop above always returns. It becomes
		// reachable again if $objectService is ever widened to an untyped or
		// duck-typed source, or if ObjectEntityInterface stops declaring
		// getObject(): array. Cheap tripwire at a type boundary; not dead code
		// left behind by accident.
		throw new RuntimeException(
			sprintf('VATReturnService: unsupported row type from ObjectService::%s', $context)
		);

	}//end normaliseRow()

	/**
	 * Convert integer cents back to a 2-decimal float.
	 *
	 * @param int $cents Whole cents.
	 *
	 * @return float 2-decimal float.
	 */
	private function fromCents(int $cents): float {
		return round(($cents / 100), 2);
	}//end fromCents()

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
