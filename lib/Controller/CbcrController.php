<?php

/**
 * Shillinq CbC and Minimum Tax Controller
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The actions of the Group entities, Country-by-country reports and
 * Minimum tax returns pages: assess a group's scope, read an entity's
 * figures from the books, prepare a CbC report's figures for every entity
 * of the group, run the safe harbour tests, apply the Dutch QDMTT, and show
 * the checks of a CbC report or GloBE information return (design D6,
 * REQ-CBC-011).
 *
 * Authenticated (#[NoAdminRequired]) and authorised per administration:
 * the caller must be a member of the administration that keeps the books
 * the action reads, and for a group action of the ultimate parent's
 * administration, through AdministrationContextService::canAccess(). A
 * refusal answers 404, as for an unknown record (ADR-005, REQ-MA-001).
 *
 * @category Controller
 * @package  OCA\Shillinq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-6.1
 */

declare(strict_types=1);

namespace OCA\Shillinq\Controller;

use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Kernel\Exception\CbcrFiguresRefusedException;
use OCA\Shillinq\Service\Cbcr\CbcrCheckRunner;
use OCA\Shillinq\Service\Cbcr\CbcrCorrectionService;
use OCA\Shillinq\Service\Cbcr\CbcrFiguresService;
use OCA\Shillinq\Service\Cbcr\GroupEntityRecords;
use OCA\Shillinq\Service\Cbcr\GroupScopeService;
use OCA\Shillinq\Service\Cbcr\Pillar2SafeHarbourService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * CbC and minimum tax page actions.
 *
 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-6.1
 */
class CbcrController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest                              $request     The request.
	 * @param GroupScopeService                     $scope       The scope assessment.
	 * @param CbcrFiguresService                    $figures     Figures from the books.
	 * @param Pillar2SafeHarbourService             $safeHarbour Safe harbour tests and QDMTT.
	 * @param CbcrCheckRunner                       $checks      The CbC and GIR checks.
	 * @param CbcrCorrectionService                 $corrections Creates the correction of a submitted CbC report.
	 * @param GroupEntityRecords                    $records     The group entities and returns, and who may use them.
	 * @param IUserSession                          $session     The caller.
	 * @param IL10N                                 $l10n        Translated refusals.
	 * @param LoggerInterface                       $logger      Logger.
	 */
	public function __construct(
		IRequest $request,
		private readonly GroupScopeService $scope,
		private readonly CbcrFiguresService $figures,
		private readonly Pillar2SafeHarbourService $safeHarbour,
		private readonly CbcrCheckRunner $checks,
		private readonly CbcrCorrectionService $corrections,
		private readonly GroupEntityRecords $records,
		private readonly IUserSession $session,
		private readonly IL10N $l10n,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Assess the group's scope for a fiscal year ("Assess scope" on the ultimate parent).
	 *
	 * @param string $entityId The ultimate parent's GroupEntityRegistry id.
	 *
	 * @return JSONResponse The stored assessment.
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-6.1
	 */
	#[NoAdminRequired]
	public function assessScope(string $entityId): JSONResponse {
		$entity = $this->records->entityFor(id: $entityId);
		if ($entity === null || $this->records->canAccessBooks(entity: $entity) === false) {
			return $this->notFound();
		}

		$entered = [];
		foreach ((array)$this->request->getParam('enteredRevenue', []) as $year => $amount) {
			if (is_numeric($year) === true && is_numeric($amount) === true) {
				$entered[(int)$year] = (float)$amount;
			}
		}

		return $this->run(
			work: fn (int $year): array => $this->scope->assess(
				upeId: $entityId,
				fiscalYear: $year,
				run: ['entered' => $entered, 'actor' => (string)($this->session->getUser()?->getUID() ?? 'system')]
			)
		);
	}//end assessScope()

	/**
	 * Read one entity's figures for a fiscal year from its books ("Read figures from the books").
	 *
	 * @param string $entityId The GroupEntityRegistry id.
	 *
	 * @return JSONResponse The stored figures.
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-6.1
	 */
	#[NoAdminRequired]
	public function readFigures(string $entityId): JSONResponse {
		$entity = $this->records->entityFor(id: $entityId);
		if ($entity === null || $this->records->canAccessBooks(entity: $entity) === false) {
			return $this->notFound();
		}

		return $this->run(work: fn (int $year): array => $this->figures->readFromBooks(entityId: $entityId, fiscalYear: $year));
	}//end readFigures()

	/**
	 * Read the figures of every group entity that keeps its books here, and sum
	 * them per jurisdiction ("Prepare from the books" on a CbC report).
	 *
	 * @param string $entityId The ultimate parent's GroupEntityRegistry id.
	 *
	 * @return JSONResponse The summaries, the skipped jurisdictions, the entities without figures and the entities that could not be read.
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-6.2
	 */
	#[NoAdminRequired]
	public function prepare(string $entityId): JSONResponse {
		$entity = $this->records->entityFor(id: $entityId);
		if ($entity === null || $this->records->canAccessBooks(entity: $entity) === false) {
			return $this->notFound();
		}

		return $this->run(work: fn (int $year): array => $this->prepareYear(upeId: $entityId, year: $year));
	}//end prepare()

	/**
	 * "Prepare from the books" on a CbC report: the report's group and year.
	 *
	 * @param string $returnId The CbcrReturn id.
	 *
	 * @return JSONResponse As prepare().
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-6.2
	 */
	#[NoAdminRequired]
	public function prepareReturn(string $returnId): JSONResponse {
		$return = $this->records->record(schema: 'CbcrReturn', id: $returnId);
		$entity = $this->records->entityFor(id: (string)($return['reportingEntity'] ?? ''));
		$upe    = $this->records->upeOf(entity: ($entity ?? []));
		$year   = self::yearOf(period: (string)($return['period'] ?? ''));
		if ($return === null || $entity === null || $this->records->canAccessBooks(entity: $upe) === false) {
			return $this->notFound();
		}

		return $this->runForYear(year: $year, work: fn (int $fiscalYear): array => $this->prepareYear(upeId: (string)$upe['id'], year: $fiscalYear));
	}//end prepareReturn()

	/**
	 * "Run safe harbour tests" on a minimum tax return: the return's group and year.
	 *
	 * @param string $returnId The GlobeInformationReturn id.
	 *
	 * @return JSONResponse As safeHarbour().
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-6.3
	 */
	#[NoAdminRequired]
	public function safeHarbourReturn(string $returnId): JSONResponse {
		$return = $this->records->record(schema: 'GlobeInformationReturn', id: $returnId);
		$upeId  = (string)($return['ultimateParent'] ?? '');
		$entity = $this->records->entityFor(id: $upeId);
		if ($return === null || $entity === null || $this->records->canAccessBooks(entity: $entity) === false) {
			return $this->notFound();
		}

		return $this->runForYear(
			year: self::yearOf(period: (string)($return['period'] ?? '')),
			work: fn (int $fiscalYear): array => ['jurisdictions' => $this->safeHarbour->test(upeId: $upeId, fiscalYear: $fiscalYear)]
		);
	}//end safeHarbourReturn()

	/**
	 * Run the safe harbour tests of a minimum tax year ("Run safe harbour tests").
	 *
	 * @param string $entityId The ultimate parent's GroupEntityRegistry id.
	 *
	 * @return JSONResponse Per jurisdiction: the tests passed and the draft computation.
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-6.3
	 */
	#[NoAdminRequired]
	public function safeHarbour(string $entityId): JSONResponse {
		$entity = $this->records->entityFor(id: $entityId);
		if ($entity === null || $this->records->canAccessBooks(entity: $entity) === false) {
			return $this->notFound();
		}

		return $this->run(work: fn (int $year): array => ['jurisdictions' => $this->safeHarbour->test(upeId: $entityId, fiscalYear: $year)]);
	}//end safeHarbour()

	/**
	 * Apply the Dutch QDMTT to a jurisdiction computation.
	 *
	 * @param string $computationId The Pillar2JurisdictionComputation id.
	 *
	 * @return JSONResponse The QDMTT return, or null when no QDMTT applies.
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-6.3
	 */
	#[NoAdminRequired]
	public function qdmtt(string $computationId): JSONResponse {
		$computation = $this->records->record(schema: 'Pillar2JurisdictionComputation', id: $computationId);
		$entity      = $this->records->entityFor(id: (string)($computation['ultimateParentEntity'] ?? ''));
		if ($computation === null || $entity === null || $this->records->canAccessBooks(entity: $entity) === false) {
			return $this->notFound();
		}

		try {
			return new JSONResponse(['qdmttReturn' => $this->safeHarbour->applyQdmtt(computationId: $computationId)]);
		} catch (Throwable $e) {
			return $this->failed(error: $e);
		}
	}//end qdmtt()

	/**
	 * The checks of a CbC report.
	 *
	 * @param string $returnId The CbcrReturn id.
	 *
	 * @return JSONResponse Every check with pass or fail, and the blocking failures.
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-6.2
	 */
	#[NoAdminRequired]
	public function cbcChecks(string $returnId): JSONResponse {
		$return = $this->records->record(schema: 'CbcrReturn', id: $returnId);
		$entity = $this->records->entityFor(id: (string)($return['reportingEntity'] ?? ''));
		if ($return === null || $entity === null || $this->records->canAccessBooks(entity: $this->records->upeOf(entity: $entity)) === false) {
			return $this->notFound();
		}

		return $this->checksResponse(results: $this->checks->runCbc(return: $return));
	}//end cbcChecks()

	/**
	 * The checks of a GloBE information return.
	 *
	 * @param string $returnId The GlobeInformationReturn id.
	 *
	 * @return JSONResponse Every check with pass or fail, and the blocking failures.
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-6.3
	 */
	#[NoAdminRequired]
	public function girChecks(string $returnId): JSONResponse {
		$return = $this->records->record(schema: 'GlobeInformationReturn', id: $returnId);
		$entity = $this->records->entityFor(id: (string)($return['ultimateParent'] ?? ''));
		if ($return === null || $entity === null || $this->records->canAccessBooks(entity: $entity) === false) {
			return $this->notFound();
		}

		return $this->checksResponse(results: $this->checks->runGir(return: $return));
	}//end girChecks()

	/**
	 * "Create correction" on a submitted CbC report: a new draft report that
	 * corrects it, or the correction already open for it (REQ-CBC-013).
	 *
	 * @param string $returnId The submitted CbcrReturn id.
	 *
	 * @return JSONResponse 201 with the new correction, 200 with the open one;
	 *                      422 when the report was not submitted; 404 for a
	 *                      report the caller may not see.
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-6.2
	 */
	#[NoAdminRequired]
	public function createCorrection(string $returnId): JSONResponse {
		$return = $this->records->record(schema: 'CbcrReturn', id: $returnId);
		$entity = $this->records->entityFor(id: (string)($return['reportingEntity'] ?? ''));
		if ($return === null || $entity === null || $this->records->canAccessBooks(entity: $this->records->upeOf(entity: $entity)) === false) {
			return $this->notFound();
		}

		try {
			$result = $this->corrections->createCorrection(return: $return);
		} catch (Throwable $e) {
			return $this->failed(error: $e);
		}

		if ($result['created'] === true) {
			return new JSONResponse($result['correction'], Http::STATUS_CREATED);
		}

		return new JSONResponse($result['correction']);
	}//end createCorrection()

	/**
	 * Read every bookkeeping entity of the group, then summarise.
	 *
	 * @param string $upeId The ultimate parent.
	 * @param int    $year  The fiscal year.
	 *
	 * @return array<string,mixed>
	 */
	private function prepareYear(string $upeId, int $year): array {
		$failed = [];
		foreach ($this->records->groupEntities(upeId: $upeId) as $member) {
			$id = (string)($member['id'] ?? '');
			if (trim((string)($member['administrationId'] ?? '')) === '') {
				continue;
			}

			if ($this->records->canAccessBooks(entity: $member) === false) {
				$failed[$id] = $this->l10n->t('You have no access to this entity\'s administration.');
				continue;
			}

			$failure = $this->readEntity(id: $id, year: $year);
			if ($failure !== null) {
				$failed[$id] = $failure;
			}
		}

		return $this->figures->summarise(upeId: $upeId, fiscalYear: $year) + ['notRead' => $failed];
	}//end prepareYear()

	/**
	 * Read one entity's figures from its books.
	 *
	 * @param string $id   The entity.
	 * @param int    $year The fiscal year.
	 *
	 * @return string|null Why it was not read, or null when it was.
	 */
	private function readEntity(string $id, int $year): ?string {
		try {
			$this->figures->readFromBooks(entityId: $id, fiscalYear: $year);
		} catch (CbcrFiguresRefusedException $refusal) {
			return $refusal->getMessage();
		} catch (Throwable $e) {
			// Not a refusal: its text is logged, never passed on (REQ-003).
			$this->logger->error('CbcrController: reading figures failed', ['entityId' => $id, 'exception' => $e->getMessage()]);
			return $this->l10n->t('The figures could not be read.');
		}

		return null;
	}//end readEntity()

	/**
	 * Run one year-bound action and answer with its result.
	 *
	 * @param callable(int):array<string,mixed> $work The action, given the fiscal year.
	 *
	 * @return JSONResponse
	 */
	private function run(callable $work): JSONResponse {
		return $this->runForYear(year: (int)$this->request->getParam('fiscalYear', 0), work: $work);
	}//end run()

	/**
	 * Run one action for a fiscal year and answer with its result.
	 *
	 * @param int                               $year The fiscal year.
	 * @param callable(int):array<string,mixed> $work The action, given the fiscal year.
	 *
	 * @return JSONResponse
	 */
	private function runForYear(int $year, callable $work): JSONResponse {
		if ($year < 2000 || $year > 2100) {
			return new JSONResponse(['error' => $this->l10n->t('Give the fiscal year, for example 2026.')], Http::STATUS_BAD_REQUEST);
		}

		try {
			return new JSONResponse($work($year));
		} catch (Throwable $e) {
			return $this->failed(error: $e);
		}
	}//end runForYear()

	/**
	 * The answer for a refused or failed action: the reason for a refusal, a generic line otherwise.
	 *
	 * @param Throwable $error The error.
	 *
	 * @return JSONResponse
	 */
	private function failed(Throwable $error): JSONResponse {
		if ($error instanceof CbcrFiguresRefusedException) {
			// Only the services' own refusals, worded for the caller, reach the response (REQ-003).
			return new JSONResponse(['message' => $error->getMessage(), 'error' => $error->slug], Http::STATUS_UNPROCESSABLE_ENTITY);
		}

		$this->logger->error('CbcrController: action failed', ['exception' => $error->getMessage()]);

		return new JSONResponse(['error' => $this->l10n->t('The action could not be completed.')], Http::STATUS_INTERNAL_SERVER_ERROR);
	}//end failed()

	/**
	 * The checks answer, each check's statement in the caller's language.
	 *
	 * The rule catalogue holds the statement in English; the Checks tab shows it
	 * translated, and an untranslated statement shows as written.
	 *
	 * @param array<int,array{id:string,severity:string,passed:bool,source:string,statement:string}> $results The results.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-7.1
	 */
	private function checksResponse(array $results): JSONResponse {
		$blocking = CbcrCheckRunner::blockingFailures(results: $results);
		foreach ($results as $index => $result) {
			$results[$index]['statement'] = $this->l10n->t(CbcrCheckRunner::statementKey(statement: $result['statement']));
		}

		return new JSONResponse(['checks' => $results, 'blocking' => $blocking]);
	}//end checksResponse()

	/**
	 * The fiscal year in a period such as FY2026.
	 *
	 * @param string $period The period.
	 *
	 * @return int 0 when it names none.
	 */
	private static function yearOf(string $period): int {
		if (preg_match('/(\d{4})/', $period, $match) === 1) {
			return (int)$match[1];
		}

		return 0;
	}//end yearOf()

	/**
	 * The 404 every refusal answers with.
	 *
	 * @return JSONResponse
	 */
	private function notFound(): JSONResponse {
		return new JSONResponse(['error' => $this->l10n->t('Not found')], Http::STATUS_NOT_FOUND);
	}//end notFound()
}//end class
