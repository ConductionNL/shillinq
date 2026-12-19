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
 * @spec openspec/changes/accounting-source-import/specs/administration-import-migration/spec.md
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
 * @spec openspec/changes/accounting-source-import/specs/administration-import-migration/spec.md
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
	 * @param AccountingSourceReader                $reader                Reads the source's balances.
	 * @param ReconciliationService                 $reconciliation        Compares them with the trial balance.
	 * @param AdministrationContextServiceInterface $administrationContext Membership check.
	 * @param IL10N                                 $l10n                  Translates the error messages.
	 * @param LoggerInterface                       $logger                Records a failed comparison.
	 */
	public function __construct(
		IRequest $request,
		private readonly AccountingSourceReader $reader,
		private readonly ReconciliationService $reconciliation,
		private readonly AdministrationContextServiceInterface $administrationContext,
		private readonly IL10N $l10n,
		private readonly LoggerInterface $logger,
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
	 * @spec openspec/changes/accounting-source-import/specs/administration-import-migration/spec.md
	 */
	#[NoAdminRequired]
	public function show(string $administrationId): JSONResponse {
		if ($this->administrationContext->canAccess(administrationId: $administrationId) === false) {
			return new JSONResponse(['error' => 'not-found'], Http::STATUS_NOT_FOUND);
		}

		$periodId   = (string)$this->request->getParam('periodId', '');
		$periodFrom = (string)$this->request->getParam('periodFrom', '');
		$periodTo   = (string)$this->request->getParam('periodTo', '');
		$connection = (string)$this->request->getParam('connection', self::DEFAULT_CONNECTION);
		if ($periodId === '' || self::isDate(value: $periodFrom) === false || self::isDate(value: $periodTo) === false || $periodFrom > $periodTo) {
			$message = $this->l10n->t('Choose a period with a first and a last day.');
			return new JSONResponse(['error' => 'invalid-period', 'message' => $message], Http::STATUS_BAD_REQUEST);
		}

		$source = $this->reader->readBalances(connection: $connection, periodFrom: $periodFrom, periodTo: $periodTo);
		if ($source['balances'] === [] && self::hasError(findings: $source['findings']) === true) {
			$message = $this->l10n->t('The accounting source could not be read. Check the connection in Integriq.');
			return new JSONResponse(['error' => 'source-unavailable', 'message' => $message, 'findings' => $source['findings']], Http::STATUS_BAD_GATEWAY);
		}

		try {
			$result = $this->reconciliation->reconcile(administrationId: $administrationId, periodId: $periodId, sourceBalances: $source['balances']);
		} catch (Throwable $e) {
			$this->logger->error('AccountingSourceReconciliationController: the comparison failed', ['exception' => $e->getMessage()]);
			return new JSONResponse(['error' => 'reconcile-failed'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new JSONResponse(array_merge($result, ['connection' => $connection, 'findings' => $source['findings']]));
	}//end show()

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
