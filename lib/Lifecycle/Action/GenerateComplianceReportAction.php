<?php

/**
 * Writes a treasury account's ComplianceReport when the account is activated.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Lifecycle
 * @package  OCA\Shillinq\Lifecycle\Action
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/compliance-report-score/specs/bookkeeping-schatkistbankieren/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Lifecycle\Action;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Lifecycle\LifecycleActionContext;
use OCA\OpenRegister\Lifecycle\LifecycleActionInterface;
use OCA\Shillinq\Lifecycle\ComplianceValidator;
use OCA\Shillinq\Support\RegisterSlug;
use OCP\IAppConfig;

/**
 * Saves a draft ComplianceReport with every active rule's result and the score.
 *
 * The rules are evaluated by the activation guard's own seam (ComplianceValidator), because a
 * rule's pass or fail depends on the account and cannot be declared as a calculation.
 *
 * @spec openspec/changes/compliance-report-score/specs/bookkeeping-schatkistbankieren/spec.md
 */
class GenerateComplianceReportAction implements LifecycleActionInterface {

	/**
	 * Wire the rule evaluator, the object store and the register setting.
	 *
	 * @param ComplianceValidator    $validator     Evaluates the banking rules.
	 * @param ObjectServiceInterface $objectService Saves the report.
	 * @param IAppConfig             $appConfig     Holds the register slug.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ComplianceValidator $validator,
		private readonly ObjectServiceInterface $objectService,
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * Save the report for the account being activated and return the account unchanged.
	 *
	 * @param LifecycleActionContext $context The transition's context.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/changes/compliance-report-score/specs/bookkeeping-schatkistbankieren/spec.md
	 */
	public function execute(LifecycleActionContext $context): array {
		$account = $context->objectData;

		$target = new ObjectFindTarget(register: RegisterSlug::fromConfig(config: $this->appConfig), schema: 'ComplianceReport');
		$this->objectService->saveObject(
			object: $this->report(account: $account, now: new DateTimeImmutable()),
			options: new ObjectSaveOptions(target: $target)
		);

		return $account;
	}//end execute()

	/**
	 * The report's fields for an account at a moment.
	 *
	 * @param array<string,mixed> $account The treasury account.
	 * @param DateTimeImmutable   $now     When the report is generated.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/changes/compliance-report-score/specs/bookkeeping-schatkistbankieren/spec.md
	 */
	public function report(array $account, DateTimeImmutable $now): array {
		$results = $this->validator->criteriaResults(account: $account);
		$accountRef = (string)($account['id'] ?? $account['accountNumber'] ?? '');

		return [
			'reportNumber' => 'CR-'.$now->format('Ymd-His').'-'.$accountRef,
			'reportPeriod' => $now->format('Y-m'),
			'generatedAt' => $now->format(DATE_ATOM),
			'treasuryAccountId' => $accountRef,
			'administrationId' => (string)($account['administrationId'] ?? ''),
			'status' => 'draft',
			'criteriaResults' => $results,
			'complianceScore' => $this->validator->complianceScore(results: $results),
		];
	}//end report()
}//end class
