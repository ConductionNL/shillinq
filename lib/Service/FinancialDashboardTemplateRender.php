<?php

/**
 * The financial dashboard series rendered by OpenRegister's report engine.
 *
 * @category Service
 * @package  OCA\Shillinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/financial-dashboard-report-template/specs/financial-dashboard-graphs/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use DateTimeImmutable;
use JsonSerializable;
use OCA\OpenRegister\Search\Service\Reporting\ReportParameters;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Renders the `financial-dashboard` template once per month and reads the monthly series.
 *
 * One render per month stands in for a monthly series section until the engine
 * can sum a relation-dated field per month (ConductionNL/openregister#22781).
 * The engine applies the reader's rights, so what a user may not read is not counted.
 *
 * @spec openspec/changes/financial-dashboard-report-template/specs/financial-dashboard-graphs/spec.md
 */
class FinancialDashboardTemplateRender {

	/**
	 * The slug of the template shillinq ships for the dashboard.
	 *
	 * @var string
	 */
	public const SLUG = 'financial-dashboard';

	/**
	 * The open receivables template's slug.
	 *
	 * @var string
	 */
	public const RECEIVABLES = 'financial-open-receivables';

	/**
	 * The open payables template's slug.
	 *
	 * @var string
	 */
	public const PAYABLES = 'financial-open-payables';

	/**
	 * The slug of the approved supplier invoices not yet in payables.
	 *
	 * @var string
	 */
	public const SUPPLIER_INVOICES = 'financial-open-supplier-invoices';

	/**
	 * The slug of the per-administration ledger template of the dashboard widgets.
	 *
	 * @var string
	 */
	public const WIDGET_DASHBOARD = 'financial-widget-dashboard';

	/**
	 * The slug of the per-administration receivables template of the dashboard widgets.
	 *
	 * @var string
	 */
	public const WIDGET_RECEIVABLES = 'financial-widget-receivables';

	/**
	 * OpenRegister's register and schema of report templates.
	 *
	 * @var string
	 */
	private const TEMPLATES = 'report-templates';

	/**
	 * OpenRegister's object service.
	 *
	 * @var string
	 */
	private const OBJECT_SERVICE = 'OCA\OpenRegister\Service\ObjectService';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface                $container Reaches OpenRegister's report engine and object service.
	 * @param FinancialDashboardTemplateFigures $figures   Reads the figures from a render.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly FinancialDashboardTemplateFigures $figures,
	) {
	}//end __construct()

	/**
	 * The monthly series from the first month of `from` to the month of `to`.
	 *
	 * @param string $from The first day, `Y-m-d`.
	 * @param string $to   The last day, `Y-m-d`.
	 *
	 * @return array<string, list<mixed>>
	 *
	 * @throws RuntimeException When OpenRegister, the engine or the template is not installed.
	 *
	 * @spec openspec/changes/financial-dashboard-report-template/specs/financial-dashboard-graphs/spec.md
	 */
	public function series(string $from, string $to): array {
		return $this->seriesForMonths(months: array_keys(self::months(from: $from, to: $to)));
	}//end series()

	/**
	 * The monthly series for the given months, as the dashboard service resolves them.
	 *
	 * @param list<string> $months The months, `YYYY-MM`, in order.
	 *
	 * @return array<string, list<mixed>>
	 *
	 * @throws RuntimeException When OpenRegister, the engine or the template is not installed.
	 *
	 * @spec openspec/changes/financial-dashboard-report-template/specs/financial-dashboard-graphs/spec.md
	 */
	public function seriesForMonths(array $months): array {
		$template = $this->installed();
		$renders = [];
		foreach ($months as $month) {
			$first = new DateTimeImmutable($month . '-01');
			$period = new ReportPeriod(from: $first->format('Y-m-01'), to: $first->format('Y-m-t'));
			$renders[$month] = $this->rendered(template: $template, period: $period);
		}

		return $this->figures->series(renders: $renders);
	}//end seriesForMonths()

	/**
	 * Open debtors, open creditors (AP transactions plus approved supplier invoices) and the all-time cash position.
	 *
	 * The templates are read without a date window.
	 *
	 * @param DateTimeImmutable $now The day the figures are for; it names the render's period only.
	 *
	 * @return array{openDebtors: array{count: int, amount: float}, openCreditors: array{count: int, amount: float}, cashPosition: float}
	 *
	 * @throws RuntimeException When OpenRegister, the engine or a template is not installed.
	 *
	 * @spec openspec/changes/financial-dashboard-report-template/specs/financial-dashboard-graphs/spec.md
	 */
	public function pointInTime(DateTimeImmutable $now): array {
		$period = new ReportPeriod(from: $now->format('Y-m-01'), to: $now->format('Y-m-t'));

		return $this->figures->pointInTime(
			dashboard: $this->rendered(template: $this->installed(), period: $period),
			receivables: $this->rendered(template: $this->installed(slug: self::RECEIVABLES), period: $period),
			payables: $this->rendered(template: $this->installed(slug: self::PAYABLES), period: $period),
			invoices: $this->rendered(template: $this->installed(slug: self::SUPPLIER_INVOICES), period: $period),
		);
	}//end pointInTime()

	/**
	 * One administration's monthly ledger series over the given months, one render per month.
	 *
	 * @param string            $administrationId The administration.
	 * @param array<int,string> $months           Month keys, `Y-m`.
	 *
	 * @return array<string, list<mixed>>
	 *
	 * @throws RuntimeException When OpenRegister, the engine or the template is not installed.
	 *
	 * @spec openspec/changes/financial-dashboard-report-template/specs/financial-dashboard-graphs/spec.md
	 */
	public function widgetSeries(string $administrationId, array $months): array {
		$template = $this->bound(
			template: $this->installed(slug: self::WIDGET_DASHBOARD),
			values: ['administrationId' => $administrationId]
		);
		$renders  = [];
		foreach ($months as $month) {
			$first  = new DateTimeImmutable($month . '-01');
			$period = new ReportPeriod(from: $first->format('Y-m-01'), to: $first->format('Y-m-t'));
			$renders[$month] = $this->rendered(template: $template, period: $period);
		}

		return $this->figures->series(renders: $renders);
	}//end widgetSeries()

	/**
	 * One administration's all-time cash position, from the cashPosition section of its ledger template.
	 *
	 * @param string            $administrationId The administration.
	 * @param DateTimeImmutable $now              The reference date.
	 *
	 * @return float
	 *
	 * @throws RuntimeException When OpenRegister, the engine or the template is not installed.
	 *
	 * @spec openspec/changes/financial-dashboard-report-template/specs/financial-dashboard-graphs/spec.md
	 */
	public function widgetCashPosition(string $administrationId, DateTimeImmutable $now): float {
		$period   = new ReportPeriod(from: $now->format('Y-m-01'), to: $now->format('Y-m-t'));
		$template = $this->bound(
			template: $this->installed(slug: self::WIDGET_DASHBOARD),
			values: ['administrationId' => $administrationId]
		);

		return $this->figures->cashPosition(render: $this->rendered(template: $template, period: $period));
	}//end widgetCashPosition()

	/**
	 * One administration's open and overdue receivables, rendered over the
	 * current month; overdue is judged against the render date.
	 *
	 * @param string            $administrationId The administration.
	 * @param DateTimeImmutable $now              The reference date.
	 *
	 * @return array{count: int, amount: float, overdueCount: int, overdueAmount: float}
	 *
	 * @throws RuntimeException When OpenRegister, the engine or the template is not installed.
	 *
	 * @spec openspec/changes/financial-dashboard-report-template/specs/financial-dashboard-graphs/spec.md
	 */
	public function widgetReceivables(string $administrationId, DateTimeImmutable $now): array {
		$period   = new ReportPeriod(from: $now->format('Y-m-01'), to: $now->format('Y-m-t'));
		$template = $this->bound(
			template: $this->installed(slug: self::WIDGET_RECEIVABLES),
			values: ['administrationId' => $administrationId]
		);

		return $this->figures->receivables(render: $this->rendered(template: $template, period: $period));
	}//end widgetReceivables()

	/**
	 * A template with its parameter values bound into its filters by the engine.
	 *
	 * @param array<string, mixed> $template The template.
	 * @param array<string, mixed> $values   The values by parameter name.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws RuntimeException When the engine's parameter binding is not available.
	 */
	private function bound(array $template, array $values): array {
		$parameters = $this->container->get(ReportParameters::class);
		if (($parameters instanceof ReportParameters) === false) {
			throw new RuntimeException('OpenRegister\'s report parameters are not available');
		}

		return $parameters->bind(template: $template, values: $values);
	}//end bound()

	/**
	 * Every month the range touches, as keys.
	 *
	 * @param string $from The first day.
	 * @param string $to   The last day.
	 *
	 * @return array<string, true>
	 */
	private static function months(string $from, string $to): array {
		$month = new DateTimeImmutable(substr($from, 0, 7) . '-01');
		$last = new DateTimeImmutable(substr($to, 0, 7) . '-01');
		$months = [];
		while ($month <= $last) {
			$months[$month->format('Y-m')] = true;
			$month = $month->modify('+1 month');
		}

		return $months;
	}//end months()

	/**
	 * An installed template.
	 *
	 * @param string $slug The template's slug.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws RuntimeException When OpenRegister or the template is not installed.
	 */
	private function installed(string $slug = self::SLUG): array {
		try {
			$objects = $this->container->get(self::OBJECT_SERVICE);
		} catch (\Throwable $e) {
			throw new RuntimeException('OpenRegister is not available to render the financial dashboard', 0, $e);
		}

		$rows = $objects->setRegister(self::TEMPLATES)->setSchema(self::TEMPLATES)
			->findAll(['filters' => ['slug' => $slug], 'limit' => 1]);
		if (is_array($rows) === false) {
			$rows = [];
		}

		foreach ($rows as $row) {
			$template = self::toArray(row: $row);
			if (($template['slug'] ?? null) === $slug) {
				return $template;
			}
		}

		throw new RuntimeException('The report template ' . $slug . ' is not installed; reimport the shillinq register');
	}//end installed()

	/**
	 * The engine's json render of the template over one period, decoded.
	 *
	 * @param array<string, mixed> $template The template.
	 * @param ReportPeriod         $period   The period.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws RuntimeException When the engine is not available or answers no json.
	 */
	private function rendered(array $template, ReportPeriod $period): array {
		$generator = $this->container->get(ReportTemplateGenerator::class);
		if (($generator instanceof ReportTemplateGenerator) === false) {
			throw new RuntimeException('OpenRegister\'s report engine is not available');
		}

		$document = json_decode((string)($generator->generate(template: $template, period: $period, format: 'json')['bytes'] ?? ''), true);
		if (is_array($document) === false) {
			throw new RuntimeException('The report engine answered no json for ' . (string)($template['slug'] ?? self::SLUG));
		}

		return $document;
	}//end rendered()

	/**
	 * A row of the object service as an array.
	 *
	 * @param mixed $row An array, or an object entity.
	 *
	 * @return array<string, mixed>
	 */
	private static function toArray(mixed $row): array {
		if (is_object($row) === true && method_exists($row, 'getObject') === true) {
			$row = $row->getObject();
		} else if ($row instanceof JsonSerializable) {
			$row = $row->jsonSerialize();
		}

		if (is_array($row) === false) {
			return [];
		}

		return $row;
	}//end toArray()
}//end class
