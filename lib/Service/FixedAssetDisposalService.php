<?php

/**
 * Fixed-Asset Disposal Service
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Change revive-gl-tax-capabilities: the missing disposal-posting trigger.
 * {@see \OCA\Shillinq\Service\DisposalJournalEmitter} shapes a balanced
 * closing `GLTransaction` for a retired `FixedAsset` (REQ-FA-006 /
 * REQ-FA-008) and is fully unit-tested — but nothing ever called it
 * (hydra gate-52, shillinq#417/#446), so an asset could be retired while
 * its carrying amount stayed on the balance sheet forever and the
 * boekwinst/boekverlies never reached the P&L.
 *
 * This service is the orchestrator between the lifecycle transition and
 * the pure-logic emitter:
 *
 *   1. Normalises the persisted `FixedAsset` record into the shape the
 *      emitter expects. The shipped schema names the fields
 *      `purchaseCost` / `capitalizationAccountNumber` /
 *      `accumulatedDepreciationAccountNumber` / `retirementDate` /
 *      `salvageProceeds`, while the emitter (and the demo seed) use
 *      `acquisitionCost` / `assetAccountNumber` /
 *      `accumulatedDepAccountNumber` / `disposalDate` /
 *      `disposalProceeds`. Passing a raw record straight through would
 *      have produced an EMPTY journal — balanced, silent, worthless
 *      (design D4).
 *   2. Resolves the accumulated depreciation that was actually POSTED,
 *      from the latest `DepreciationSchedule` row for the asset, and
 *      hands the resulting book value to the emitter. Reversing a
 *      recomputed figure instead would leave a residual balance on the
 *      accumulated-depreciation account (design D3).
 *   3. Asserts the emitted lines balance (the emitter's own
 *      `linesBalance()`, mirroring `JournalEntryGuard::canPost`) and
 *      refuses to persist an unbalanced journal.
 *   4. Persists the header + lines through the real OpenRegister
 *      ObjectService API, exactly as
 *      {@see \OCA\Shillinq\Service\GRIRClearingService} does.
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
 * @spec openspec/specs/revive-gl-tax-capabilities/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use OCA\Shillinq\Support\Cents;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Kernel\Contracts\FixedAssetDisposalServiceInterface;
use OCA\Shillinq\Service\Asset\ReinvestmentReserves;
use OCA\Shillinq\Support\RegisterSlug;
use OCA\Shillinq\Util\ObjectRows;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Posts the closing GL journal for a disposed FixedAsset (REQ-GLTAX-001).
 *
 * @phpstan-type DisposalJournal array{header: array<string,mixed>, lines: array<int,array<string,mixed>>, bookValue: float, gain: float, loss: float}
 * @psalm-type DisposalJournal = array{header: array<string,mixed>, lines: array<int,array<string,mixed>>, bookValue: float, gain: float, loss: float}
 *
 * @spec openspec/specs/revive-gl-tax-capabilities/spec.md
 */
class FixedAssetDisposalService implements FixedAssetDisposalServiceInterface {

	/**
	 * App-config key holding the disposal-gain P&L account.
	 *
	 * @var string
	 */
	public const CFG_GAIN_ACCOUNT = 'fixed_asset_disposal_gain_account';

	/**
	 * App-config key holding the disposal-loss P&L account.
	 *
	 * @var string
	 */
	public const CFG_LOSS_ACCOUNT = 'fixed_asset_disposal_loss_account';

	/**
	 * App-config key holding the disposal-proceeds clearing account.
	 *
	 * @var string
	 */
	public const CFG_CLEARING_ACCOUNT = 'fixed_asset_disposal_clearing_account';

	/**
	 * DepreciationSchedule schema slug.
	 *
	 * @var string
	 */
	private const SCHEMA_SCHEDULE = 'DepreciationSchedule';

	/**
	 * GLTransaction schema slug.
	 *
	 * @var string
	 */
	private const SCHEMA_GL_TXN = 'GLTransaction';

	/**
	 * GLLine schema slug.
	 *
	 * @var string
	 */
	private const SCHEMA_GL_LINE = 'GLLine';

	/**
	 * Journal code prefix for the disposal transaction number.
	 *
	 * @var string
	 */
	private const JOURNAL_CODE = 'FA-DISP';

	/**
	 * The emitter's field names, each with the spellings it accepts in order
	 * (the shipped schema's first, the demo seed's second; design D4).
	 *
	 * @var array<string,list<string>>
	 */
	private const FIELD_ALIASES = [
		'acquisitionCost' => ['acquisitionCost', 'purchaseCost'],
		'assetAccountNumber' => ['assetAccountNumber', 'capitalizationAccountNumber'],
		'accumulatedDepAccountNumber' => ['accumulatedDepAccountNumber', 'accumulatedDepreciationAccountNumber'],
		'disposalProceeds' => ['disposalProceeds', 'salvageProceeds'],
	];

	/**
	 * The aliased fields that hold amounts rather than codes.
	 *
	 * @var array<string,true>
	 */
	private const NUMERIC_FIELDS = [
		'acquisitionCost' => true,
		'disposalProceeds' => true,
	];

	/**
	 * The result when the asset carries no acquisition cost.
	 *
	 * @var array{posted:bool,message:string}
	 */
	private const SKIPPED_WITHOUT_COST = [
		'posted' => false,
		'message' => 'FixedAsset carries no acquisition cost; disposal posting skipped',
	];

	/**
	 * The result when the disposal produced no GL lines.
	 *
	 * @var array{posted:bool,message:string}
	 */
	private const SKIPPED_WITHOUT_LINES = [
		'posted' => false,
		'message' => 'Disposal produced no GL lines; nothing to post',
	];

	/**
	 * Construct the service.
	 *
	 * @param IAppConfig $appConfig App config (account codes + register slug).
	 * @param DisposalJournalEmitter $emitter The pure-logic disposal journal kernel.
	 * @param AdministrationContextService $administrationContext IDOR + tenant scope (ADR-005).
	 * @param LoggerInterface $logger Logger (no sensitive payloads).
	 * @param ObjectServiceInterface $objectService OpenRegister's object service, injected per ADR-083.
	 * @param ReinvestmentReserves|null $reserves Forms a reinvestment reserve from the gain when the asset asks for it.
	 *
	 * @SuppressWarnings(PHPMD.LongVariable) administrationContext is the
	 * canonical name fleet-wide.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly DisposalJournalEmitter $emitter,
		private readonly AdministrationContextService $administrationContext,
		private readonly LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
		private readonly ?ReinvestmentReserves $reserves = null,
	) {

	}//end __construct()

	/**
	 * Materialise the disposal journal for a retired FixedAsset (REQ-GLTAX-001).
	 *
	 * Wired by {@see \OCA\Shillinq\Listener\FixedAssetDisposalListener} on
	 * the `FixedAsset` `active -> retired` transition.
	 *
	 * @param string $administrationId Tenant scope (server-resolved).
	 * @param array<string,mixed> $asset The retired FixedAsset record.
	 *
	 * @return array<string,mixed> Result envelope: {posted:bool, transaction:?array,
	 *                             lines:array, bookValue:float, gain:float, loss:float,
	 *                             amountCents:int, message:string}.
	 *
	 * @throws \RuntimeException When the administration is inaccessible or the
	 *                           emitted lines do not balance.
	 *
	 * @spec openspec/specs/revive-gl-tax-capabilities/spec.md
	 */
	public function postDisposalJournal(string $administrationId, array $asset): array {
		$this->assertAccess(administrationId: $administrationId);

		$normalised = $this->normaliseAsset(asset: $asset);
		if (Cents::fromEuros(amount: (float)($normalised['acquisitionCost'] ?? 0)) <= 0) {
			return self::SKIPPED_WITHOUT_COST;
		}

		$run = new AssetDisposalRun();
		$run->administrationId = $administrationId;
		$run->asset            = $normalised;
		$run->disposal         = $this->disposalTerms(asset: $normalised);
		$run->toReserve        = $this->gainGoesToReserve(asset: $normalised);

		return $this->postJournal(run: $run);

	}//end postDisposalJournal()

	/**
	 * Emit, check and persist the disposal journal, forming the reserve when
	 * the gain goes to one.
	 *
	 * @param AssetDisposalRun $run The disposal being posted.
	 *
	 * @return array<string,mixed> Result envelope.
	 *
	 * @throws \RuntimeException When the lines do not balance or persistence fails.
	 */
	private function postJournal(AssetDisposalRun $run): array {
		$journal = $this->emitJournal(run: $run);
		if ($this->emitter->linesBalance(lines: $journal['lines']) === false) {
			throw new RuntimeException('FixedAssetDisposalService: GL balance invariant failed for the disposal journal');
		}

		if ($journal['lines'] === []) {
			return self::SKIPPED_WITHOUT_LINES;
		}

		$result = $this->persist(run: $run, journal: $journal);

		// REQ-AMCR-004: the gain went to the reserve account; keep it as a reserve for a replacement.
		if ($run->toReserve === true && (float)($journal['gain'] ?? 0) > 0) {
			$result['reserve'] = $this->reserves?->form(asset: $run->asset, gain: (float)$journal['gain'], formedOn: $run->disposal['disposalDate']);
		}

		return $result;
	}//end postJournal()

	/**
	 * The disposal journal for the asset, valued at the posted book value and
	 * booked on the configured (or reserve) accounts.
	 *
	 * @param AssetDisposalRun $run The disposal being posted.
	 *
	 * @return DisposalJournal The emitter's journal.
	 */
	private function emitJournal(AssetDisposalRun $run): array {
		$bookValue = $this->postedBookValue(administrationId: $run->administrationId, asset: $run->asset);

		$accounts = $this->accounts();
		if ($run->toReserve === true) {
			$accounts['gainAccountNumber'] = $this->reserves?->reserveAccount(administrationId: $run->administrationId);
		}

		return $this->emitter->emit(
			asset: $run->asset,
			disposal: $run->disposal,
			accounts: $accounts,
			bookValue: $bookValue
		);
	}//end emitJournal()

	/**
	 * Whether the asset asks for its gain to form a reinvestment reserve, and
	 * reserves are wired.
	 *
	 * @param array<string,mixed> $asset The normalised FixedAsset record.
	 *
	 * @return bool
	 */
	private function gainGoesToReserve(array $asset): bool {
		return $this->reserves !== null && filter_var(($asset['disposalGainToReserve'] ?? false), FILTER_VALIDATE_BOOLEAN) === true;
	}//end gainGoesToReserve()

	/**
	 * Disposal date, accounting treatment and proceeds of the asset.
	 *
	 * @param array<string,mixed> $asset The normalised FixedAsset record.
	 *
	 * @return array<string,mixed>
	 */
	private function disposalTerms(array $asset): array {
		return [
			'disposalDate' => $this->disposalDate(asset: $asset),
			'disposalAccountingTreatment' => (string)($asset['disposalAccountingTreatment'] ?? 'sale'),
			'disposalProceeds' => (float)($asset['disposalProceeds'] ?? 0),
		];
	}//end disposalTerms()

	/**
	 * Normalise a persisted FixedAsset into the shape the emitter reads (design D4).
	 *
	 * The shipped schema and the demo seed disagree on five field names; both
	 * spellings are accepted so hand-created and seeded records post the same
	 * journal.
	 *
	 * @param array<string,mixed> $asset The raw FixedAsset record.
	 *
	 * @return array<string,mixed> The normalised record.
	 *
	 * @spec openspec/specs/revive-gl-tax-capabilities/spec.md
	 */
	private function normaliseAsset(array $asset): array {
		$normalised = $asset;

		$normalised['assetNumber'] = $this->firstNonEmpty(
			candidates: [
				($asset['assetNumber'] ?? null),
				($asset['id'] ?? null),
				(($asset['@self'] ?? [])['id'] ?? null),
			]
		);

		$normalised = array_merge($normalised, $this->aliasedFields(asset: $asset));
		$normalised['currency'] = $this->firstNonEmpty(candidates: [($asset['currency'] ?? null), 'EUR']);

		return $normalised;
	}//end normaliseAsset()

	/**
	 * The value of every aliased field: the first numeric spelling for an
	 * amount, the first non-empty one for a code.
	 *
	 * @param array<string,mixed> $asset The raw FixedAsset record.
	 *
	 * @return array<string,float|string> Field => value, in FIELD_ALIASES order.
	 */
	private function aliasedFields(array $asset): array {
		$fields = [];
		foreach (self::FIELD_ALIASES as $field => $aliases) {
			$candidates = array_map(static fn (string $alias): mixed => ($asset[$alias] ?? null), $aliases);
			if (isset(self::NUMERIC_FIELDS[$field]) === true) {
				$fields[$field] = $this->firstNumeric(candidates: $candidates);
				continue;
			}

			$fields[$field] = $this->firstNonEmpty(candidates: $candidates);
		}

		return $fields;
	}//end aliasedFields()

	/**
	 * Resolve the disposal date from the record (design D4).
	 *
	 * @param array<string,mixed> $asset The normalised FixedAsset record.
	 *
	 * @return string Disposal date (Y-m-d).
	 */
	private function disposalDate(array $asset): string {
		$date = $this->firstNonEmpty(
			candidates: [
				($asset['disposalDate'] ?? null),
				($asset['retirementDate'] ?? null),
			]
		);

		if ($date === '') {
			return date('Y-m-d');
		}

		return substr($date, 0, 10);
	}//end disposalDate()

	/**
	 * Net book value at disposal, derived from the depreciation actually POSTED (design D3).
	 *
	 * Sums nothing: `DepreciationSchedule.accumulatedDepreciation` is already
	 * cumulative through `periodEndDate`, so the latest schedule row on or
	 * before the disposal date carries the total. Returns null when the asset
	 * has no schedule rows at all — the emitter then falls back to
	 * `DepreciationCalculator::currentBookValue()` exactly as before.
	 *
	 * @param string $administrationId Tenant scope.
	 * @param array<string,mixed> $asset The normalised FixedAsset record.
	 *
	 * @return float|null The posted book value, or null when no schedule exists.
	 *
	 * @spec openspec/specs/revive-gl-tax-capabilities/spec.md
	 */
	private function postedBookValue(string $administrationId, array $asset): ?float {
		$rows = $this->scheduleRows(administrationId: $administrationId, asset: $asset);
		if ($rows === []) {
			return null;
		}

		$accumulatedCents = $this->accumulatedCentsAt(rows: $rows, disposalDate: $this->disposalDate(asset: $asset));
		if ($accumulatedCents === null) {
			return null;
		}

		$costCents = Cents::fromEuros(amount: (float)($asset['acquisitionCost'] ?? 0));
		$bookCents = max(0, ($costCents - $accumulatedCents));

		return round(($bookCents / 100.0), 2);
	}//end postedBookValue()

	/**
	 * The asset's depreciation schedule rows in the tenant: by asset id, else
	 * by asset number.
	 *
	 * @param string              $administrationId Tenant scope.
	 * @param array<string,mixed> $asset            The normalised FixedAsset record.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function scheduleRows(string $administrationId, array $asset): array {
		$assetId     = (string)($asset['id'] ?? (($asset['@self'] ?? [])['id'] ?? ''));
		$assetNumber = (string)($asset['assetNumber'] ?? '');

		$rows = [];
		if ($assetId !== '') {
			$rows = $this->findAll(schema: self::SCHEMA_SCHEDULE, filters: ['assetRef' => $assetId, 'administrationId' => $administrationId]);
		}

		if ($rows === [] && $assetNumber !== '') {
			$rows = $this->findAll(schema: self::SCHEMA_SCHEDULE, filters: ['assetNumber' => $assetNumber, 'administrationId' => $administrationId]);
		}

		return $rows;
	}//end scheduleRows()

	/**
	 * Accumulated depreciation, in cents, of the latest posted row ending on
	 * or before the disposal date (a later row on the same date wins); null
	 * when no row qualifies.
	 *
	 * @param array<int,array<string,mixed>> $rows         Schedule rows.
	 * @param string                         $disposalDate Disposal date (Y-m-d).
	 *
	 * @return int|null
	 */
	private function accumulatedCentsAt(array $rows, string $disposalDate): ?int {
		$bestDate         = '';
		$accumulatedCents = null;
		foreach ($rows as $row) {
			$periodEnd = substr((string)($row['periodEndDate'] ?? ''), 0, 10);
			if ($this->isPostedBy(row: $row, disposalDate: $disposalDate) === false || $periodEnd < $bestDate) {
				continue;
			}

			$bestDate         = $periodEnd;
			$accumulatedCents = Cents::fromEuros(amount: (float)($row['accumulatedDepreciation'] ?? 0));
		}

		return $accumulatedCents;
	}//end accumulatedCentsAt()

	/**
	 * Whether a schedule row is posted (not planned) and does not end after
	 * the disposal date.
	 *
	 * @param array<string,mixed> $row          One schedule row.
	 * @param string              $disposalDate Disposal date (Y-m-d).
	 *
	 * @return bool
	 */
	private function isPostedBy(array $row, string $disposalDate): bool {
		$periodEnd = substr((string)($row['periodEndDate'] ?? ''), 0, 10);
		return (string)($row['status'] ?? '') !== 'planned'
			&& ($periodEnd === '' || $periodEnd <= $disposalDate);
	}//end isPostedBy()

	/**
	 * Persist the emitted header + lines through the real ObjectService API.
	 *
	 * @param AssetDisposalRun    $run     The disposal being posted.
	 * @param DisposalJournal $journal The emitter's payload.
	 *
	 * @return array<string,mixed> Result envelope.
	 *
	 * @throws \RuntimeException When persistence fails.
	 */
	private function persist(AssetDisposalRun $run, array $journal): array {
		$header = $journal['header'];
		$run->postingDate = (string)($header['postingDate'] ?? date('Y-m-d'));
		$run->periodId    = $this->periodId(postingDate: $run->postingDate);
		$transaction      = $this->transactionFor(run: $run, header: $header);

		try {
			$run->transaction = $this->saveOnSchema(schema: self::SCHEMA_GL_TXN, data: $transaction);
			$this->persistLines(run: $run, journal: $journal);
			return $this->postedResult(run: $run, journal: $journal);
		} catch (\Throwable $e) {
			$this->logger->error(
				'FixedAssetDisposalService: failed to persist the disposal journal',
				[
					'transactionNumber' => $transaction['transactionNumber'],
					'exception' => $e->getMessage(),
				]
			);
			throw new RuntimeException('Failed to persist the fixed-asset disposal journal');
		}//end try

	}//end persist()

	/**
	 * The draft GLTransaction header of the disposal.
	 *
	 * @param AssetDisposalRun    $run    The disposal being posted.
	 * @param array<string,mixed> $header The emitter's header.
	 *
	 * @return array<string,mixed>
	 */
	private function transactionFor(AssetDisposalRun $run, array $header): array {
		return [
			'transactionNumber' => self::JOURNAL_CODE . '-' . (string)($run->asset['assetNumber'] ?? ''),
			'postingDate' => $run->postingDate,
			'periodId' => $run->periodId,
			'currency' => (string)($header['currency'] ?? 'EUR'),
			'description' => (string)($header['description'] ?? 'Fixed asset disposal'),
			'sourceReference' => (string)($header['sourceReference'] ?? ''),
			'state' => 'draft',
			'administrationId' => $run->administrationId,
		];
	}//end transactionFor()

	/**
	 * Save every emitted line, numbered from 1, under the saved header.
	 *
	 * @param AssetDisposalRun    $run     The disposal being posted.
	 * @param DisposalJournal $journal The emitter's payload.
	 *
	 * @return void
	 */
	private function persistLines(AssetDisposalRun $run, array $journal): void {
		$headerId = (string)($run->transaction['id'] ?? (($run->transaction['@self'] ?? [])['id'] ?? ''));
		$currency = (string)($journal['header']['currency'] ?? 'EUR');
		foreach (array_values($journal['lines']) as $index => $line) {
			$run->lines[] = $this->saveOnSchema(
				schema: self::SCHEMA_GL_LINE,
				data: [
					'transactionId' => $headerId,
					'lineNumber' => ($index + 1),
					'accountNumber' => (string)($line['accountNumber'] ?? ''),
					'side' => (string)($line['side'] ?? ''),
					'amount' => round(((float)($line['amount'] ?? 0)), 2),
					'currency' => $currency,
					'description' => (string)($line['description'] ?? ''),
					'subLedgerType' => 'fixed-asset',
					'subLedgerRef' => (string)($run->asset['assetNumber'] ?? ''),
					'costCenterCode' => (string)($run->asset['costCenterCode'] ?? ''),
					'periodId' => $run->periodId,
					'administrationId' => $run->administrationId,
				]
			);
		}
	}//end persistLines()

	/**
	 * The posted result envelope.
	 *
	 * @param AssetDisposalRun    $run     The posted disposal.
	 * @param DisposalJournal $journal The emitter's payload.
	 *
	 * @return array<string,mixed>
	 */
	private function postedResult(AssetDisposalRun $run, array $journal): array {
		$debitCents = 0;
		foreach ($journal['lines'] as $line) {
			if ((string)($line['side'] ?? '') === 'debit') {
				$debitCents += Cents::fromEuros(amount: (float)($line['amount'] ?? 0));
			}
		}

		return [
			'posted' => true,
			'transaction' => $run->transaction,
			'lines' => $run->lines,
			'bookValue' => (float)($journal['bookValue'] ?? 0),
			'gain' => (float)($journal['gain'] ?? 0),
			'loss' => (float)($journal['loss'] ?? 0),
			'amountCents' => $debitCents,
			'message' => 'Fixed-asset disposal journal materialised',
		];
	}//end postedResult()

	/**
	 * Resolve the configured gain / loss / clearing accounts.
	 *
	 * An unset key falls through to the emitter's own RGS-3.5 placeholder
	 * defaults (it merges over them), so a missing configuration never
	 * produces an empty account number on a line.
	 *
	 * @return array<string,string> Account overrides for the emitter.
	 */
	private function accounts(): array {
		$accounts = [];
		$map = [
			'gainAccountNumber' => self::CFG_GAIN_ACCOUNT,
			'lossAccountNumber' => self::CFG_LOSS_ACCOUNT,
			'clearingAccountNumber' => self::CFG_CLEARING_ACCOUNT,
		];

		foreach ($map as $key => $configKey) {
			$value = trim($this->appConfig->getValueString(AppIdentity::APP_ID, $configKey, ''));
			if ($value !== '') {
				$accounts[$key] = $value;
			}
		}

		return $accounts;
	}//end accounts()

	/**
	 * Derive the fiscal period id (YYYY-MM) from a posting date.
	 *
	 * @param string $postingDate Posting date (Y-m-d).
	 *
	 * @return string Period id.
	 */
	private function periodId(string $postingDate): string {
		if (preg_match('/^(\d{4})-(\d{2})/', $postingDate, $matches) === 1) {
			return $matches[1] . '-' . $matches[2];
		}

		return date('Y-m');
	}//end periodId()

	/**
	 * First non-empty string from the candidates.
	 *
	 * @param array<int,mixed> $candidates Candidate values.
	 *
	 * @return string The first non-empty candidate, '' when none.
	 */
	private function firstNonEmpty(array $candidates): string {
		foreach ($candidates as $candidate) {
			if ($candidate === null) {
				continue;
			}

			$value = trim((string)$candidate);
			if ($value !== '') {
				return $value;
			}
		}

		return '';
	}//end firstNonEmpty()

	/**
	 * First numeric value from the candidates.
	 *
	 * @param array<int,mixed> $candidates Candidate values.
	 *
	 * @return float The first numeric candidate, 0.0 when none.
	 */
	private function firstNumeric(array $candidates): float {
		foreach ($candidates as $candidate) {
			if ($candidate === null || is_numeric($candidate) === false) {
				continue;
			}

			return (float)$candidate;
		}

		return 0.0;
	}//end firstNumeric()

	/**
	 * Persist on the configured register, returning the canonical array payload.
	 *
	 * @param string $schema Schema slug.
	 * @param array<string,mixed> $data Record body.
	 *
	 * @return array<string,mixed>
	 *
	 * @throws \RuntimeException When the row type is unsupported.
	 */
	private function saveOnSchema(string $schema, array $data): array {
		$saved = $this->objectService
			->setRegister($this->register())
			->setSchema($schema)
			->saveObject($data);

		// ADR-084: saveObject() is declared `: ObjectEntityInterface`, which
		// extends JsonSerializable and declares `getObject(): array` — so the
		// is_object()/method_exists() guards that used to wrap these two calls
		// could never be false, and the trailing throw was unreachable.
		// jsonSerialize() still returns mixed, so that check stays.
		$out = $saved->jsonSerialize();
		if (is_array($out) === true) {
			return $out;
		}

		return $saved->getObject();
	}//end saveOnSchema()

	/**
	 * Find all records via the real ObjectService API (findAll).
	 *
	 * @param string $schema Schema slug.
	 * @param array<string,mixed> $filters Equality filters.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function findAll(string $schema, array $filters): array {
		try {
			$rows = ObjectRows::all(rows: $this->objectService
				->setRegister($this->register())
				->setSchema($schema)
				->findAll(['filters' => $filters]));
		} catch (\Throwable $e) {
			$this->logger->error(
				'FixedAssetDisposalService: failed to query OpenRegister',
				['schema' => $schema, 'exception' => $e->getMessage()]
			);
			return [];
		}

		$result = [];
		foreach ($rows as $row) {
			if (is_array($row) === true) {
				$result[] = $row;
			}
		}

		return $result;
	}//end findAll()

	/**
	 * Resolve the OR register slug from app config.
	 *
	 * @return string
	 */
	private function register(): string {
		return RegisterSlug::fromConfig(config: $this->appConfig);
	}//end register()

	/**
	 * Assert the caller can access the requested administration; mask as
	 * not-found per ADR-005.
	 *
	 * @param string $administrationId Administration scope.
	 *
	 * @return void
	 *
	 * @throws \RuntimeException When the administration is not accessible.
	 */
	private function assertAccess(string $administrationId): void {
		if ($administrationId === '') {
			throw new RuntimeException('administrationId is required');
		}

		if ($this->administrationContext->canAccess(administrationId: $administrationId) === false) {
			throw new RuntimeException('Administration not found');
		}

	}//end assertAccess()
}//end class
