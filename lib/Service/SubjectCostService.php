<?php

/**
 * Subject Cost Service
 *
 * The link that was missing between the hours and the money. Reads the
 * `UrenRegistratie` rows booked against one domain object, resolves a wage
 * rate per person through {@see HrmqCostRateAdapter}, and hands both to
 * {@see SubjectCostAggregator}.
 *
 * Until this class existed the aggregator and the rate adapter were complete,
 * unit-tested and unreachable: nothing read an hour set for a subject, so
 * neither could ever be called. The capability was specified, implemented and
 * dead.
 *
 * @category Service
 * @package  OCA\Shillinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://shillinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use OCA\Shillinq\Kernel\Contracts\SubjectCostServiceInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Compose an employer cost for one domain object from its booked hours.
 *
 * WHY THE ADMINISTRATION SCOPE IS APPLIED HERE AND NOT LEFT TO THE READ.
 *
 * `FinancialDashboardService` reads its schemas with an unfiltered
 * `findAll([])` and relies on a claim that OpenRegister scopes the rows; that
 * claim does not hold, which is why `FinancialDashboardController` had to
 * grow a membership guard to close the sharpest sub-case. This class does not
 * repeat that: every row is checked against the administrations the caller can
 * actually reach, and a row carrying no `administrationId` at all is excluded
 * rather than assumed to be in scope.
 *
 * An excluded row is not silently forgotten. `unscopedRowsExcluded` reports
 * how many rows were dropped for having no administration, because a subject
 * whose hours cannot be attributed is a data defect the caller should see,
 * not a smaller number it should trust.
 *
 * @spec openspec/specs/subject-cost-aggregation/spec.md
 */
class SubjectCostService implements SubjectCostServiceInterface {
	/**
	 * The schema holding hours booked against a domain object.
	 *
	 * This is humaniq's `TimeEntry`, NOT shillinq's own `UrenRegistratie`, and
	 * the difference is the whole reason this reads across a register boundary.
	 *
	 * Both apps carry an hour store. `UrenRegistratie` declares
	 * `subjectApp` / `subjectId` and NOTHING WRITES THEM: zero references in
	 * shillinq's src, zero across its 223 manifest pages, only the mock
	 * register and a test fixture. `TimeEntry` declares `domainObjectRef` /
	 * `domainObjectType` and humaniq's `humaniq-hours` leaf (ADR-066) writes
	 * them from a real surface a person can use on any object.
	 *
	 * So the store with the tidy-looking link had no writer, and the store
	 * with the writer is in the other app. Reading the first one made this
	 * endpoint answer 0 hours for every subject on every real instance while
	 * looking entirely correct.
	 *
	 * @var string
	 */
	private const HOURS_SCHEMA = 'TimeEntry';

	/**
	 * Wire collaborators.
	 *
	 * @param ContainerInterface $container Container, for the lazy ObjectService resolve.
	 * @param HrmqCostRateAdapter $rates Wage-rate resolution, and the one place
	 *     that knows which register slug humaniq answers to.
	 * @param SubjectCostAggregator $aggregator Pure aggregation policy.
	 * @param LoggerInterface $logger PSR logger.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/subject-cost-aggregation/spec.md
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly HrmqCostRateAdapter $rates,
		private readonly SubjectCostAggregator $aggregator,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The employer cost of one domain object's booked hours.
	 *
	 * @param string $subjectApp The owning app, as written on the hour row.
	 * @param string $subjectId The domain object id, as written on the hour row.
	 * @param array<int, string>|null $administrationIds Administrations the caller
	 *     may read, or null for an unrestricted (Nextcloud admin) read.
	 * @param string $period Costing period `YYYY-MM`, or '' for the current rate.
	 *
	 * @return array{
	 *     subjectApp: string, subjectId: string, hours: float|null, costCents: int|null,
	 *     complete: bool, currency: string, unscopedRowsExcluded: int, missingApp: string|null,
	 *     perPerson: array<int, array{personId: string, hours: float, centsPerHour: int|null, costCents: int|null}>,
	 *     unpricedPersonIds: array<int, string>
	 * } The aggregate, echoing the subject it describes. When humaniq does not
	 *     answer, hours and costCents are null and missingApp is 'Humaniq':
	 *     an absent app is never reported as zero hours.
	 *
	 * @spec openspec/specs/subject-cost-aggregation/spec.md#requirement-a-subject-cost-is-reachable-over-http
	 * @spec openspec/changes/hours-to-humaniq/specs/hours-to-humaniq/spec.md#requirement-req-h2h-002--an-hours-surface-never-reports-zero-for-a-missing-app
	 */
	public function costFor(
		string $subjectApp,
		string $subjectId,
		?array $administrationIds,
		string $period = '',
	): array {
		$rows = $this->hourRows(subjectApp: $subjectApp, subjectId: $subjectId);
		if ($rows === null) {
			return self::hoursUnavailable(subjectApp: $subjectApp, subjectId: $subjectId);
		}

		return $this->costOfNormalisedRows(
			subject: ['app' => $subjectApp, 'id' => $subjectId],
			scope: ['rows' => $rows, 'administrationIds' => $administrationIds, 'period' => $period],
		);
	}//end costFor()

	/**
	 * The answer when humaniq, where the hours live, does not answer.
	 *
	 * Not a zero. The dossiq hours tile once summed a field nothing wrote and
	 * showed 0 hours on every case; null hours with the missing app named let
	 * a surface say which app is unavailable instead.
	 *
	 * @param string $subjectApp The owning app.
	 * @param string $subjectId  The domain object id.
	 *
	 * @return array<string, mixed> The unavailable aggregate.
	 *
	 * @spec openspec/changes/hours-to-humaniq/specs/hours-to-humaniq/spec.md#requirement-req-h2h-002--an-hours-surface-never-reports-zero-for-a-missing-app
	 */
	private static function hoursUnavailable(string $subjectApp, string $subjectId): array {
		return [
			'subjectApp' => $subjectApp,
			'subjectId' => $subjectId,
			'unscopedRowsExcluded' => 0,
			'missingApp' => 'Humaniq',
			'hours' => null,
			'costCents' => null,
			'complete' => false,
			'currency' => 'EUR',
			'perPerson' => [],
			'unpricedPersonIds' => [],
		];
	}//end hoursUnavailable()

	/**
	 * The employer cost of a given set of one domain object's hour rows.
	 *
	 * For a caller that already read the hours, for example the hours of one
	 * period: costFor() reads every hour ever booked on the object, so a report
	 * over a quarter hands in that quarter's rows. The rows are humaniq
	 * `TimeEntry` rows as stored; rows of another app are dropped and the
	 * administration scoping and aggregation are costFor()'s own.
	 *
	 * @param array{app: string, id: string} $subject The owning app and the domain object id, as written on the hour row.
	 * @param array<int, mixed> $timeEntries The hour rows, as stored.
	 * @param array<int, string>|null $administrationIds Administrations the caller
	 *     may read, or null for an unrestricted (Nextcloud admin) read.
	 * @param string $period Costing period `YYYY-MM`, or '' for the current rate.
	 *
	 * @return array<string, mixed> The aggregate, shaped as costFor() returns it.
	 *
	 * @spec openspec/changes/archive/2026-11-24-iv3-report-takes-case-costs-by-case-type/specs/bookkeeping-iv3-reporting/spec.md#requirement-the-iv3-report-shows-case-costs-per-taakveld-from-the-case-type-classification-req-iv3-010
	 */
	public function costForHours(
		array $subject,
		array $timeEntries,
		?array $administrationIds,
		string $period = '',
	): array {
		$rows = $this->appHourRows(rows: $timeEntries, subjectApp: (string)($subject['app'] ?? ''));

		return $this->costOfNormalisedRows(
			subject: $subject,
			scope: ['rows' => $rows, 'administrationIds' => $administrationIds, 'period' => $period],
		);
	}//end costForHours()

	/**
	 * Scope normalised hour rows to the caller and aggregate them.
	 *
	 * @param array{app: string, id: string} $subject The owning app and the domain object id.
	 * @param array{rows: array, administrationIds: array|null, period: string} $scope The normalised hour rows, the
	 *        administrations the caller may read and the costing period.
	 *
	 * @return array<string, mixed> The aggregate, echoing the subject it describes.
	 */
	private function costOfNormalisedRows(array $subject, array $scope): array {
		$rows = $scope['rows'];
		$administrationIds = $scope['administrationIds'];
		$period = $scope['period'];
		$scoped = $this->scopedRows(rows: $rows, administrationIds: $administrationIds);

		$aggregate = $this->aggregator->aggregate(
			hourRows: $scoped['inScope'],
			rates: $this->rates->ratesFor(personIds: self::personIds(rows: $scoped['inScope']), period: $period)
		);

		return array_merge(
			[
				'subjectApp' => (string)($subject['app'] ?? ''),
				'subjectId' => (string)($subject['id'] ?? ''),
				'unscopedRowsExcluded' => $scoped['unscoped'],
				'missingApp' => null,
			],
			$aggregate
		);
	}//end costOfNormalisedRows()

	/**
	 * The rows the caller may see, and the count of rows without an administration.
	 *
	 * @param array<int, array<string, mixed>> $rows              The subject's hour rows.
	 * @param array<int, string>|null          $administrationIds Readable administrations, or null for all.
	 *
	 * @return array{inScope: array<int, array<string, mixed>>, unscoped: int}
	 */
	private function scopedRows(array $rows, ?array $administrationIds): array {
		$inScope = [];
		$unscoped = 0;
		foreach ($rows as $row) {
			$administrationId = trim((string)($row['administrationId'] ?? ''));
			if ($administrationId === '') {
				// Fail closed. An hour row with no administration cannot be
				// shown to be the caller's, and guessing would hand one
				// tenant's effort to another.
				$unscoped++;
				continue;
			}

			if (self::isReadable(administrationId: $administrationId, administrationIds: $administrationIds) === true) {
				$inScope[] = $row;
			}
		}//end foreach

		return ['inScope' => $inScope, 'unscoped' => $unscoped];

	}//end scopedRows()

	/**
	 * Whether the caller may read an administration: always for an unrestricted read.
	 *
	 * @param string                  $administrationId  The row's administration.
	 * @param array<int, string>|null $administrationIds Readable administrations, or null for all.
	 *
	 * @return bool
	 */
	private static function isReadable(string $administrationId, ?array $administrationIds): bool {
		return $administrationIds === null || in_array($administrationId, $administrationIds, true) === true;

	}//end isReadable()

	/**
	 * The non-blank person ids of the rows, in order.
	 *
	 * @param array<int, array<string, mixed>> $rows The in-scope rows.
	 *
	 * @return array<int, string>
	 */
	private static function personIds(array $rows): array {
		$personIds = [];
		foreach ($rows as $row) {
			$personId = trim((string)($row['personId'] ?? ''));
			if ($personId !== '') {
				$personIds[] = $personId;
			}
		}

		return $personIds;

	}//end personIds()

	/**
	 * The hour rows booked against one subject, or null when humaniq does not answer.
	 *
	 * Both subject fields are passed as filters rather than fetching every
	 * hour row and matching in PHP: the whole point of `subjectApp` /
	 * `subjectId` is that they make an hour attributable, and a full scan
	 * would grow with the ledger rather than with the subject.
	 *
	 * @param string $subjectApp The owning app.
	 * @param string $subjectId The domain object id.
	 *
	 * @return array<int, array<string, mixed>>|null The rows; null when humaniq does not answer.
	 *
	 * @spec openspec/specs/subject-cost-aggregation/spec.md#requirement-a-subject-cost-is-reachable-over-http
	 * @spec openspec/changes/hours-to-humaniq/specs/hours-to-humaniq/spec.md#requirement-req-h2h-002--an-hours-surface-never-reports-zero-for-a-missing-app
	 */
	private function hourRows(string $subjectApp, string $subjectId): ?array {
		try {
			$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
			$rows = $objectService
				->setRegister($this->rates->registerSlug())
				->setSchema(self::HOURS_SCHEMA)
				->findAll(['filters' => ['domainObjectRef' => $subjectId]]);
		} catch (Throwable $e) {
			// An absent humaniq is the ordinary case, not a fault: shillinq
			// does not declare it as a dependency. Logged at debug so an instance
			// without it does not fill the log on every case page.
			$this->logger->debug(
				'SubjectCostService: could not read hours for subject',
				[
					'subjectApp' => $subjectApp,
					'subjectId' => $subjectId,
					'exception' => $e->getMessage(),
				]
			);
			return null;
		}//end try

		if (is_array($rows) === false) {
			return null;
		}

		return $this->appHourRows(rows: $rows, subjectApp: $subjectApp);
	}//end hourRows()

	/**
	 * The rows of the asked app, normalised to person, hours and administration.
	 *
	 * @param array<int, mixed> $rows       The rows the register returned.
	 * @param string            $subjectApp The app the caller asked about.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function appHourRows(array $rows, string $subjectApp): array {
		$normalised = [];
		foreach ($rows as $row) {
			$row = $this->toArray(row: $row);
			if ($row !== null && $this->belongsToApp(row: $row, subjectApp: $subjectApp) === true) {
				$normalised[] = [
					'personId' => trim((string)($row['employeeId'] ?? '')),
					'hours' => ($row['hours'] ?? null),
					'administrationId' => ($row['administrationId'] ?? null),
				];
			}
		}

		return $normalised;

	}//end appHourRows()

	/**
	 * Whether an hour row belongs to the app the caller asked about.
	 *
	 * `domainObjectType` is the `<app>:<schema>` literal the leaf writes, for
	 * example `dossiq:case` (see humaniq's CnHoursWidget). Filtering on
	 * `domainObjectRef` alone would be a uuid match across every app, which is
	 * almost always the same answer and occasionally, silently, not.
	 *
	 * A row carrying no `domainObjectType` is kept: the uuid matched, and
	 * discarding it would drop real effort over a field the writer may
	 * legitimately have left unset.
	 *
	 * @param array<string, mixed> $row The hour row.
	 * @param string $subjectApp The app the caller asked about.
	 *
	 * @return bool True when the row belongs to that app.
	 *
	 * @spec openspec/specs/subject-cost-aggregation/spec.md#requirement-a-subject-cost-is-reachable-over-http
	 */
	private function belongsToApp(array $row, string $subjectApp): bool {
		$type = trim((string)($row['domainObjectType'] ?? ''));
		if ($type === '') {
			return true;
		}

		return str_starts_with($type, $subjectApp . ':');
	}//end belongsToApp()

	/**
	 * Normalise an ObjectService row to an array.
	 *
	 * ObjectService yields ObjectEntity objects as readily as arrays; reading
	 * one with array syntax throws "Cannot use object of type ObjectEntity as
	 * array". House idiom, as in HrmqCostRateAdapter: jsonSerialize(), then
	 * getObject().
	 *
	 * @param mixed $row The row.
	 *
	 * @return array<string, mixed>|null The row as an array, or null.
	 *
	 * @spec openspec/specs/subject-cost-aggregation/spec.md
	 */
	private function toArray(mixed $row): ?array {
		if (is_array($row) === true) {
			return $row;
		}

		if (is_object($row) === false) {
			return null;
		}

		return $this->objectArray(row: $row, method: 'jsonSerialize') ?? $this->objectArray(row: $row, method: 'getObject');
	}//end toArray()

	/**
	 * The array a method of an object returns, or null when the method is absent or returns something else.
	 *
	 * @param object $row    The object.
	 * @param string $method The method to call.
	 *
	 * @return array<string,mixed>|null
	 */
	private function objectArray(object $row, string $method): ?array {
		if (method_exists($row, $method) === false) {
			return null;
		}

		$value = $row->$method();

		if (is_array($value) === true) {
			return $value;
		}

		return null;
	}//end objectArray()

}//end class
