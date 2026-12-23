<?php

/**
 * The payment term a customer without its own term is invoiced with.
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
 * @spec openspec/changes/payment-term-default-14/specs/bookkeeping-accounts-receivable-core/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use OCA\Shillinq\Kernel\AppIdentity;
use OCP\IAppConfig;

/**
 * One home for the default payment term: the app setting
 * `default_payment_term_days`, 30 days when unset. Every invoice path asks
 * for it when a customer carries no term of its own, and a customer's own
 * term (0 to 365) always wins.
 *
 * @spec openspec/changes/payment-term-default-14/specs/bookkeeping-accounts-receivable-core/spec.md
 */
final class PaymentTerm {

	/**
	 * The app config key holding the default term, in days.
	 *
	 * @var string
	 */
	public const CONFIG_KEY = 'default_payment_term_days';

	/**
	 * Days after the invoice date an invoice is due when nothing is configured.
	 *
	 * @var int
	 */
	public const DEFAULT_DAYS = 30;

	/**
	 * The longest term a customer or the setting may carry, in days.
	 *
	 * @var int
	 */
	public const MAX_DAYS = 365;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app config the default term is read from.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * Days after the invoice date an invoice is due when the customer has no term.
	 *
	 * An unset, non-numeric or out-of-range setting counts as unset.
	 *
	 * @return int Days, 0 to 365.
	 *
	 * @spec openspec/changes/payment-term-default-14/specs/bookkeeping-accounts-receivable-core/spec.md
	 */
	public function defaultDays(): int {
		$stored = $this->appConfig->getValueString(AppIdentity::APP_ID, self::CONFIG_KEY, '');

		return self::validDays(value: $stored) ?? self::DEFAULT_DAYS;
	}//end defaultDays()

	/**
	 * The days a customer's own term stands for, else the default term.
	 *
	 * @param mixed $own The customer's own term.
	 *
	 * @return int Days, 0 to 365.
	 *
	 * @spec openspec/changes/payment-term-default-14/specs/bookkeeping-accounts-receivable-core/spec.md
	 */
	public function daysFor(mixed $own): int {
		return self::validDays(value: $own) ?? $this->defaultDays();
	}//end daysFor()

	/**
	 * A term as whole days when it lies within 0 to 365, else null.
	 *
	 * @param mixed $value The term to check.
	 *
	 * @return int|null
	 *
	 * @spec openspec/changes/payment-term-default-14/specs/bookkeeping-accounts-receivable-core/spec.md
	 */
	public static function validDays(mixed $value): ?int {
		if (is_string($value) === true && trim($value) === '') {
			return null;
		}

		$days = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => self::MAX_DAYS]]);

		if ($days === false) {
			return null;
		}

		return $days;
	}//end validDays()
}//end class
