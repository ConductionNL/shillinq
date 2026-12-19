<?php

/**
 * Accounting Source Reconciliation Controller
 *
 * GET /api/administrations/{administrationId}/accounting-source-reconciliation:
 * the trial balance of one period, the accounting source next to shillinq.
 * Members of the administration only; anyone else gets the masked 404.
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
 * @spec openspec/specs/administration-import-migration/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Controller;

use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Kernel\Contracts\AdministrationContextServiceInterface;
use OCA\Shillinq\Service\Import\AccountingSourceReader;
use OCA\Shillinq\Service\Import\ImportPipelineService;
use OCA\Shillinq\Service\Import\ReconciliationService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads the source's balances through integriq and compares them with the trial balance.
 *
 * @spec openspec/specs/administration-import-migration/spec.md
 */
class AccountingSourceReconciliationController extends Controller {

	/**
	 * The connection read when the request names none.
	 *
	 * @var string
	 */
	public const DEFAULT_CONNECTION = 'eboekhouden';

	/**
	 * Constructor.
	 *
	 * @param IRequest                              $request               The request.
	 * @param AdministrationContextServiceInterface $administrationContext Membership check.
	 * @param LoggerInterface                       $logger                Records a failed comparison.
	 * @param IL10N                                 $l10n                  Translates the error messages.
	 * @param AccountingSourceReader                $reader                Reads the source's balances.
	 * @param ReconciliationService                 $reconciliation        Compares them with the trial balance.
	 */
	public function __construct(
		IRequest $request,
		private readonly AdministrationContextServiceInterface $administrationContext,
		private readonly LoggerInterface $logger,
		private readonly IL10N $l10n,
		private readonly AccountingSourceReader $reader,
		private readonly ReconciliationService $reconciliation,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The period's reconciliation: rows, whether it is reconciled, and the source's findings.
	 *
	 * Query: periodId, periodFrom and periodTo (YYYY-MM-DD), connection (optional).
	 *
	 * @param string $administrationId The administration.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/administration-import-migration/spec.md
	 */
	#[NoAdminRequired]
	public function show(string $administrationId): JSONResponse {
		if ($this->administrationContext->canAccess(administrationId: $administrationId) === false) {
			return new JSONResponse(['error' => 'not-found'], Http::STATUS_NOT_FOUND);
		}

		$query = $this->periodQuery();
		if (self::isValidPeriod(query: $query) === false) {
			return $this->failure(error: 'invalid-period');
		}

		$query['source'] = $this->reader->readBalances(period: $query);
		if ($query['source']['balances'] === [] && self::hasError(findings: $query['source']['findings']) === true) {
			return $this->failure(error: 'source-unavailable', findings: $query['source']['findings']);
		}

		return $this->compare(administrationId: $administrationId, query: $query);

	}//end show()

	/**
	 * The comparison of the source's balances with the trial balance.
	 *
	 * @param string              $administrationId The administration.
	 * @param array<string,mixed> $query            The period query, with the source's answer under `source`
	 *                                              (balances, findings).
	 *
	 * @return JSONResponse
	 */
	private function compare(string $administrationId, array $query): JSONResponse {
		try {
			$period = ['administrationId' => $administrationId, 'periodId' => $query['periodId']];
			$result = $this->reconciliation->reconcile(period: $period, sourceBalances: $query['source']['balances']);
		} catch (Throwable $e) {
			$this->logger->error('AccountingSourceReconciliationController: the comparison failed', ['exception' => $e->getMessage()]);
			return new JSONResponse(['error' => 'reconcile-failed'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		$extra = ['connection' => $query['sourceConnection'], 'findings' => $query['source']['findings']];
		return new JSONResponse(array_merge($result, $extra));

	}//end compare()

	/**
	 * A refused request with its translated message.
	 *
	 * @param string                    $error    The error code: invalid-period (400) or source-unavailable (502).
	 * @param list<array<string,mixed>> $findings The source's findings, if any.
	 *
	 * @return JSONResponse
	 */
	private function failure(string $error, array $findings=[]): JSONResponse {
		if ($error === 'invalid-period') {
			$message = $this->l10n->t('Choose a period with a first and a last day.');
			return new JSONResponse(['error' => $error, 'message' => $message], Http::STATUS_BAD_REQUEST);
		}

		$message = $this->l10n->t('The accounting source could not be read. Check the connection in Integriq.');
		return new JSONResponse(['error' => $error, 'message' => $message, 'findings' => $findings], Http::STATUS_BAD_GATEWAY);

	}//end failure()

	/**
	 * The period the request asks for.
	 *
	 * @return array{periodId:string,periodFrom:string,periodTo:string,sourceConnection:string}
	 */
	private function periodQuery(): array {
		return [
			'periodId'         => (string)$this->request->getParam('periodId', ''),
			'periodFrom'       => (string)$this->request->getParam('periodFrom', ''),
			'periodTo'         => (string)$this->request->getParam('periodTo', ''),
			'sourceConnection' => (string)$this->request->getParam('connection', self::DEFAULT_CONNECTION),
		];

	}//end periodQuery()

	/**
	 * Whether the query names a period with a first and a last day, in order.
	 *
	 * @param array{periodId:string,periodFrom:string,periodTo:string} $query The period query.
	 *
	 * @return bool
	 */
	private static function isValidPeriod(array $query): bool {
		$dates = self::isDate(value: $query['periodFrom']) === true && self::isDate(value: $query['periodTo']) === true;
		return $query['periodId'] !== '' && $dates === true && $query['periodFrom'] <= $query['periodTo'];

	}//end isValidPeriod()


	/**
	 * Whether the value is a YYYY-MM-DD date.
	 *
	 * @param string $value The value.
	 *
	 * @return bool
	 */
	private static function isDate(string $value): bool {
		return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1;
	}//end isDate()

	/**
	 * Whether any finding is an error.
	 *
	 * @param list<array<string,mixed>> $findings The findings.
	 *
	 * @return bool
	 */
	private static function hasError(array $findings): bool {
		foreach ($findings as $finding) {
			if (($finding['severity'] ?? '') === ImportPipelineService::SEVERITY_ERROR) {
				return true;
			}
		}

		return false;
	}//end hasError()
}//end class
