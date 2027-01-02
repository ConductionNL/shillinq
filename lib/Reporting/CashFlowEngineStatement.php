<?php

/**
 * The cash flow statement of a period, answered from the report engine.
 *
 * @category Reporting
 * @package  OCA\Shillinq\Reporting
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/cash-flow-statement-template/specs/bookkeeping-financial-statements/spec.md#requirement-the-cash-flow-statement-is-a-report-template-on-the-engine-req-rcf-005
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Reporting;

use Psr\Container\ContainerInterface;

/**
 * Renders the `statement-cash-flow-statement` template as a json document and answers
 * what CashFlowCalculator::between() answered: the sections with their rows and totals,
 * the summary, the cash and the totals. The figures are the engine's, counted with the
 * rights of whoever asks.
 *
 * @spec openspec/changes/cash-flow-statement-template/specs/bookkeeping-financial-statements/spec.md#requirement-the-cash-flow-statement-is-a-report-template-on-the-engine-req-rcf-005
 */
final class CashFlowEngineStatement {

	/**
	 * The template the statement is rendered from.
	 */
	public const TEMPLATE = 'statement-cash-flow-statement';

	/**
	 * Hold the parts the answer is built from.
	 *
	 * @param StatementCalculator  $statements The chart of accounts, for the row labels.
	 * @param CashFlowEngineRows   $rows       Reads the section rows from the document.
	 * @param CashFlowEngineFigures $figures   Reads the summary, cash and totals from the document.
	 * @param ContainerInterface   $container  The server container, for the engine.
	 */
	public function __construct(
		private readonly StatementCalculator $statements,
		private readonly CashFlowEngineRows $rows,
		private readonly CashFlowEngineFigures $figures,
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The cash flow statement of a period, both dates inclusive.
	 *
	 * @param string $administrationId The administration, already checked for access.
	 * @param string $from             First posting date, YYYY-MM-DD.
	 * @param string $to               Last posting date, YYYY-MM-DD.
	 *
	 * @return array<string, mixed> The same keys CashFlowCalculator::between() answered.
	 *
	 * @throws \RuntimeException When the engine or the template is not there.
	 *
	 * @spec openspec/changes/cash-flow-statement-template/specs/bookkeeping-financial-statements/spec.md#requirement-the-cash-flow-statement-is-a-report-template-on-the-engine-req-rcf-005
	 */
	public function between(string $administrationId, string $from, string $to): array {
		$range    = ['from' => $from, 'to' => $to];
		$report   = new EngineTemplateReport(reportId: 'cash-flow-statement', template: self::TEMPLATE, container: $this->container);
		$document = $report->document(administrationId: $administrationId, range: $range);
		$accounts = $this->statements->accountsByNumber(administrationId: $administrationId);

		return [
			'administrationId' => $administrationId,
			'from' => $from,
			'to' => $to,
			'method' => 'indirect',
		] + $this->rows->blocks(document: $document, range: $range, accounts: $accounts) + $this->figures->blocks(document: $document);
	}//end between()
}//end class
