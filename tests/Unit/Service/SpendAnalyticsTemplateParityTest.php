<?php

/**
 * The spend-analytics report template asks the engine the same questions the old service does.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/spend-analytics-engine-template/specs/spend-analytics/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\Shillinq\Service\Migration\GlLineAdministrationBackfillMigrator;
use OCA\Shillinq\Service\SpendAnalyticsService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * A grouped sum over seeded rows with equality and `in` filters, the slice of the engine both sides use.
 *
 * It answers for the old service (which hands it an AggregationQuery) and for a template section
 * (which hands it the section's own group, field and filters), so the two are measured by one yardstick.
 */
final class ParityEngineDouble {
	/**
	 * Seeded rows by schema.
	 *
	 * @var array<string,array<int,array<string,mixed>>>
	 */
	private array $rows = [];

	/**
	 * Seed the rows of one schema.
	 *
	 * @param string                         $schema The schema.
	 * @param array<int,array<string,mixed>> $rows   The rows.
	 *
	 * @return void
	 */
	public function seed(string $schema, array $rows): void {
		$this->rows[$schema] = $rows;

	}//end seed()

	/**
	 * The call the old service makes.
	 *
	 * @param string           $registerRef The register.
	 * @param string           $schemaRef   The schema.
	 * @param AggregationQuery $query       The query.
	 *
	 * @return array<string,mixed> The envelope.
	 */
	public function runAdhocByRef(string $registerRef, string $schemaRef, AggregationQuery $query): array {
		return $this->sum(schema: $schemaRef, groupBy: (string) $query->getGroupByField(), field: $query->field, filters: $query->filter);

	}//end runAdhocByRef()

	/**
	 * Grouped sum, the one operation both sides ask for.
	 *
	 * @param string              $schema  The schema.
	 * @param string              $groupBy The group field.
	 * @param string              $field   The summed field.
	 * @param array<string,mixed> $filters The filters.
	 *
	 * @return array<string,mixed> The envelope.
	 */
	public function sum(string $schema, string $groupBy, string $field, array $filters): array {
		$buckets = [];
		foreach (($this->rows[$schema] ?? []) as $row) {
			if ($this->matches(row: $row, filters: $filters) === false) {
				continue;
			}

			$key           = (string) ($row[$groupBy] ?? '');
			$buckets[$key] = (($buckets[$key] ?? 0.0) + (float) ($row[$field] ?? 0));
		}

		$groups = [];
		foreach ($buckets as $key => $value) {
			$groups[] = ['key' => (string) $key, 'value' => $value];
		}

		return ['groups' => $groups, 'backend' => 'php-fallback'];

	}//end sum()

	/**
	 * Whether a row passes every filter.
	 *
	 * @param array<string,mixed> $row     The row.
	 * @param array<string,mixed> $filters The filters.
	 *
	 * @return bool
	 */
	private function matches(array $row, array $filters): bool {
		foreach ($filters as $name => $condition) {
			$value = ($row[$name] ?? null);
			if (is_array($condition) === true && isset($condition['in']) === true) {
				if (in_array($value, $condition['in'], true) === false) {
					return false;
				}

				continue;
			}

			if ($value !== $condition) {
				return false;
			}
		}

		return true;

	}//end matches()
}//end class

/**
 * Old service against the shipped template on one fixture: every figure is equal, nothing is added.
 *
 * Both sides ask the same engine operation (a single-field grouped sum), so equal group, field and
 * filters per section is equal figures. The engine's own sum is covered by OpenRegister's suites.
 *
 * Deliberate differences, named: the old result also carries a `backend` word and a `total`, which
 * the engine's render shapes itself; and the old GL views refuse to answer until the GLLine
 * administration backfill is proven, a gate the template does not carry (task 2.2 decides it).
 */
final class SpendAnalyticsTemplateParityTest extends TestCase {
	/**
	 * The service's dimension for each template section.
	 *
	 * @var array<string,string>
	 */
	private const SECTIONS = [
		'spend-by-supplier'    => 'spendBySupplier',
		'spend-by-category'    => 'spendByCategory',
		'spend-by-cost-centre' => 'spendByCostCentre',
		'spend-by-period'      => 'spendByPeriod',
	];

	/**
	 * Every section's figures equal the old service's, for two administrations.
	 *
	 * @return void
	 */
	public function testEverySectionEqualsTheOldFigures(): void {
		$engine   = $this->seededEngine();
		$service  = $this->service(engine: $engine);
		$template = $this->template();

		self::assertSame(array_keys(self::SECTIONS), array_column($template['sections'], 'key'));
		foreach (['ADM-A', 'ADM-B'] as $administration) {
			foreach ($template['sections'] as $section) {
				$method = self::SECTIONS[$section['key']];
				$old    = $service->$method(administrationId: $administration);
				$new    = $engine->sum(
					schema: $section['schema'],
					groupBy: $section['groupBy'],
					field: $section['field'],
					filters: $this->bind(filters: $section['filters'], administrationId: $administration)
				);

				self::assertSame(
					$this->figures(groups: $old['groups']),
					$this->figures(groups: $new['groups']),
					$section['key'] . ' for ' . $administration
				);
				self::assertSame($old['total'], array_sum(array_column($new['groups'], 'value')), $section['key'] . ' total');
			}
		}

	}//end testEverySectionEqualsTheOldFigures()

	/**
	 * The fixture has two administrations whose figures differ, so a template that lost its scope would fail.
	 *
	 * @return void
	 */
	public function testTheScopeIsTheRunTimeParameter(): void {
		$engine   = $this->seededEngine();
		$template = $this->template();

		self::assertSame([['name' => 'administrationId', 'type' => 'string', 'required' => true]], $template['parameters']);
		foreach ($template['sections'] as $section) {
			self::assertSame(['$param' => 'administrationId'], $section['filters']['administrationId'], $section['key']);
			$a = $engine->sum($section['schema'], $section['groupBy'], $section['field'], $this->bind($section['filters'], 'ADM-A'));
			$b = $engine->sum($section['schema'], $section['groupBy'], $section['field'], $this->bind($section['filters'], 'ADM-B'));
			self::assertNotSame($a['groups'], $b['groups'], $section['key'] . ' must differ per administration');
		}

	}//end testTheScopeIsTheRunTimeParameter()

	/**
	 * Replace the `$param` markers in a section's filters with the administration asked for.
	 *
	 * @param array<string,mixed> $filters          The section's filters.
	 * @param string              $administrationId The administration.
	 *
	 * @return array<string,mixed> The bound filters.
	 */
	private function bind(array $filters, string $administrationId): array {
		$bound = [];
		foreach ($filters as $name => $condition) {
			$bound[$name] = $condition;
			if (is_array($condition) === true && ($condition['$param'] ?? null) === 'administrationId') {
				$bound[$name] = $administrationId;
			}
		}

		return $bound;

	}//end bind()

	/**
	 * Group key to amount, sorted by key so the order of the engine's answer does not matter.
	 *
	 * @param array<int,array<string,mixed>> $groups The groups, as `{key, amount}` or `{key, value}`.
	 *
	 * @return array<string,float>
	 */
	private function figures(array $groups): array {
		$figures = [];
		foreach ($groups as $group) {
			$figures[(string) $group['key']] = (float) ($group['amount'] ?? $group['value']);
		}

		ksort($figures);

		return $figures;

	}//end figures()

	/**
	 * The shipped template object.
	 *
	 * @return array<string,mixed>
	 */
	private function template(): array {
		$path = dirname(__DIR__, 3) . '/lib/Settings/register.d/30-spend-analytics-template.json';

		return json_decode((string) file_get_contents($path), true)['objects'][0];

	}//end template()

	/**
	 * The old service over the engine double, with the GLLine backfill gate open.
	 *
	 * @param ParityEngineDouble $engine The engine.
	 *
	 * @return SpendAnalyticsService
	 */
	private function service(ParityEngineDouble $engine): SpendAnalyticsService {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($engine);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($key === GlLineAdministrationBackfillMigrator::GATE_CONFIG_KEY)
				? GlLineAdministrationBackfillMigrator::GATE_CONTRACT_VERSION
				: 'shillinq'
		);

		return new SpendAnalyticsService(container: $container, appConfig: $appConfig, logger: $this->createMock(LoggerInterface::class));

	}//end service()

	/**
	 * Invoices and postings for two administrations, with rows each filter must leave out.
	 *
	 * @return ParityEngineDouble
	 */
	private function seededEngine(): ParityEngineDouble {
		$engine = new ParityEngineDouble();
		$engine->seed(
			'APTransaction',
			[
				['administrationId' => 'ADM-A', 'vendorId' => 'V1', 'totalAmount' => 100.00, 'state' => 'issued'],
				['administrationId' => 'ADM-A', 'vendorId' => 'V1', 'totalAmount' => 50.00, 'state' => 'paid'],
				['administrationId' => 'ADM-A', 'vendorId' => 'V2', 'totalAmount' => 200.00, 'state' => 'overdue'],
				['administrationId' => 'ADM-A', 'vendorId' => 'V2', 'totalAmount' => 999.00, 'state' => 'draft'],
				['administrationId' => 'ADM-A', 'vendorId' => 'V3', 'totalAmount' => 40.00, 'state' => 'voided'],
				['administrationId' => 'ADM-B', 'vendorId' => 'V1', 'totalAmount' => 7000.00, 'state' => 'issued'],
				['administrationId' => 'ADM-B', 'vendorId' => 'V9', 'totalAmount' => 8000.00, 'state' => 'disputed'],
			]
		);
		$engine->seed(
			'GLLine',
			[
				['administrationId' => 'ADM-A', 'accountNumber' => '4000', 'costCenterCode' => 'CC10', 'periodId' => '2026-01', 'amount' => 60.00, 'side' => 'debit', 'subLedgerType' => 'ap'],
				['administrationId' => 'ADM-A', 'accountNumber' => '4000', 'costCenterCode' => 'CC20', 'periodId' => '2026-01', 'amount' => 40.00, 'side' => 'debit', 'subLedgerType' => 'ap'],
				['administrationId' => 'ADM-A', 'accountNumber' => '4100', 'costCenterCode' => 'CC10', 'periodId' => '2026-02', 'amount' => 25.00, 'side' => 'debit', 'subLedgerType' => 'ap'],
				['administrationId' => 'ADM-A', 'accountNumber' => '1600', 'costCenterCode' => 'CC10', 'periodId' => '2026-01', 'amount' => 125.00, 'side' => 'credit', 'subLedgerType' => 'ap'],
				['administrationId' => 'ADM-A', 'accountNumber' => '4000', 'costCenterCode' => 'CC10', 'periodId' => '2026-01', 'amount' => 500.00, 'side' => 'debit', 'subLedgerType' => 'ar'],
				['administrationId' => 'ADM-B', 'accountNumber' => '4000', 'costCenterCode' => 'CC10', 'periodId' => '2026-01', 'amount' => 9000.00, 'side' => 'debit', 'subLedgerType' => 'ap'],
				['administrationId' => 'ADM-B', 'accountNumber' => '4900', 'costCenterCode' => 'CC90', 'periodId' => '2026-03', 'amount' => 7000.00, 'side' => 'debit', 'subLedgerType' => 'ap'],
			]
		);

		return $engine;

	}//end seededEngine()
}//end class
