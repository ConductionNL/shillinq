<?php

/**
 * Create Compliance Report Action
 *
 * The declared action of TreasuryAccount.activate. After a passing activation
 * it writes one draft ComplianceReport for the account; OpenRegister's declared
 * calculations on the schema fill in the score and the per-rule results.
 *
 * @category Lifecycle
 * @package  OCA\Shillinq\Lifecycle\Action
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-schatkistbankieren/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Lifecycle\Action;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Lifecycle\LifecycleActionContext;
use OCA\OpenRegister\Lifecycle\LifecycleActionInterface;
use OCA\Shillinq\Kernel\Contracts\RegisterLocationInterface;

/**
 * Writes the draft ComplianceReport of an activated treasury account.
 */
class CreateComplianceReportAction implements LifecycleActionInterface {

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface   $objectService OpenRegister's object service.
	 * @param RegisterLocationInterface $settings     Where the register lives.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly RegisterLocationInterface $settings,
	) {
	}//end __construct()

	/**
	 * Save one draft report for the account and leave the account untouched.
	 *
	 * @param LifecycleActionContext $context The transition; its objectData is the TreasuryAccount.
	 *
	 * @return array<string, mixed> The account data, unchanged.
	 */
	public function execute(LifecycleActionContext $context): array {
		$objectData = $context->objectData;
		$now        = new DateTimeImmutable();

		$this->objectService
			->setRegister($this->settings->getRegisterSlug())
			->setSchema('ComplianceReport')
			->saveObject(object: self::reportFor(account: $objectData, now: $now));

		return $objectData;
	}//end execute()

	/**
	 * The draft report for an account at a moment.
	 *
	 * @param array<string, mixed> $account The TreasuryAccount.
	 * @param DateTimeImmutable    $now     When the report is generated.
	 *
	 * @return array<string, mixed> The ComplianceReport payload.
	 */
	public static function reportFor(array $account, DateTimeImmutable $now): array {
		$accountNumber = (string)($account['accountNumber'] ?? $account['id'] ?? 'unknown');

		return [
			'reportNumber'      => 'CR-'.$accountNumber.'-'.$now->format('YmdHis'),
			'reportPeriod'      => $now->format('Y-m'),
			'generatedAt'       => $now->format('c'),
			'status'            => 'draft',
			'administrationId'  => (string)($account['administrationId'] ?? ''),
			'treasuryAccountId' => (string)($account['id'] ?? ''),
		];
	}//end reportFor()
}//end class
