<?php

/**
 * Legacy-backed stand-in for the engine render in the service tests
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Support;

use OCA\Shillinq\Service\FinancialDashboardTemplateRender;
use OCA\Shillinq\Service\FinancialSeriesCalculator;

/**
 * Answers the monthly series from a fixture with the calculator the template
 * replaces; FinancialDashboardTemplateParityTest proves the two agree.
 */
final class LegacySeriesRender extends FinancialDashboardTemplateRender {

	/**
	 * The fixture the series is computed from.
	 *
	 * @param array<int,array<string,mixed>> $accounts     The chart of accounts.
	 * @param array<int,array<string,mixed>> $transactions The ledger transactions.
	 * @param array<int,array<string,mixed>> $lines        The ledger lines.
	 * @param bool                           $unavailable  Whether OpenRegister's engine is down, so the render throws.
	 */
	public function __construct(
		private readonly array $accounts=[],
		private readonly array $transactions=[],
		private readonly array $lines=[],
		private readonly bool $unavailable=false,
	) {
	}//end __construct()

	/**
	 * The monthly series for the given months.
	 *
	 * @param list<string> $months The months, `YYYY-MM`.
	 *
	 * @return array<string, list<mixed>>
	 */
	public function seriesForMonths(array $months): array {
		if ($this->unavailable === true) {
			throw new \RuntimeException('OpenRegister is not available to render the financial dashboard');
		}

		return (new FinancialSeriesCalculator())->monthlyFinancialSeries(
			input: ['accounts' => $this->accounts, 'transactions' => $this->transactions, 'lines' => $this->lines, 'months' => $months]
		);
	}//end seriesForMonths()
}//end class
