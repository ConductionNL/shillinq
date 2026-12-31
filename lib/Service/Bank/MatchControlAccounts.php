<?php

/**
 * Shillinq MatchControlAccounts
 *
 * The receivables and payables control account a match's payment posts against (design D8d).
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Bank
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Bank;

use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Lifecycle\Action\MaterialiseGlTransactionAction;
use OCP\IAppConfig;

/**
 * Reads the control accounts from the settings the materialise action reads, with its defaults.
 *
 * @spec openspec/changes/ledger-booking-types/specs/bookkeeping-journal-entries/spec.md
 */
final class MatchControlAccounts {

	/**
	 * The setting per match type.
	 *
	 * @var array<string,string>
	 */
	private const KEYS = [
		'ar-invoice' => MaterialiseGlTransactionAction::CFG_AR_CONTROL_ACCOUNT,
		'ap-invoice' => MaterialiseGlTransactionAction::CFG_AP_CONTROL_ACCOUNT,
	];

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app configuration.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * The control account number per match type.
	 *
	 * @return array<string,string>
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function byMatchType(): array {
		$controls = [];
		foreach (self::KEYS as $type => $key) {
			$controls[$type] = trim($this->appConfig->getValueString(AppIdentity::APP_ID, $key, ''));
			if ($controls[$type] === '') {
				$controls[$type] = MaterialiseGlTransactionAction::DEFAULT_ACCOUNTS[$key];
			}
		}

		return $controls;
	}//end byMatchType()
}//end class
