<?php

/**
 * Spend report from the report engine
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Answers the four spend views by rendering the `spend-analytics` report
 * template on OpenRegister's report engine, instead of aggregating in app
 * code. The template is shipped configuration (register.d); this class only
 * binds the administration, keeps the GLLine backfill gate, and shapes the
 * engine's json into the payload the screen already reads.
 *
 * The engine binds `administrationId` as a plain value and cannot tell two
 * administrations of one organisation apart, so the caller's membership is
 * proven by SpendAnalyticsController before any method here runs.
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
 * @spec openspec/changes/spend-analytics-engine-template/specs/spend-analytics/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use JsonException;
use OCA\OpenRegister\Search\Service\Reporting\ReportParameters;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Kernel\Contracts\GlLineAdministrationBackfillInterface;
use OCA\Shillinq\Kernel\Contracts\SpendAnalyticsServiceInterface;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The four spend views, rendered by the report engine.
 *
 * @spec openspec/specs/spend-analytics/spec.md
 */
class SpendReportEngine implements SpendAnalyticsServiceInterface {
	/**
	 * Where the shipped template lives, relative to this file.
	 *
	 * @var string
	 */
	private const TEMPLATE_FILE = '/../Settings/register.d/30-spend-analytics-template.json';

	/**
	 * The report has no period; the engine wants one, so it gets the widest the stores accept.
	 * The engine's exclusive end is one day later, so the end stays below year 9999.
	 *
	 * @var array{0:string,1:string}
	 */
	private const WIDEST_PERIOD = ['1970-01-01', '9998-12-31'];

	/**
	 * Dimension to the position of its section in the template.
	 *
	 * @var array<string,int>
	 */
	private const SECTION_OF = [
		'supplier' => 0,
		'category' => 1,
		'costCentre' => 2,
		'period' => 3,
	];

	/**
	 * Rendered documents by administration, for the life of the request.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	private array $rendered = [];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container DI container; the engine is fetched lazily.
	 * @param IAppConfig $appConfig App config holding the backfill gate.
	 * @param LoggerInterface $logger Nextcloud logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Spend by expense category, for one administration.
	 *
	 * @param string $administrationId The administration the caller is a member of.
	 *
	 * @return array<string,mixed> `{ dimension, groups:[{key,amount}], total, backend }`.
	 *
	 * @throws RuntimeException When the GLLine backfill gate is shut.
	 *
	 * @spec openspec/changes/spend-analytics-engine-template/specs/spend-analytics/spec.md
	 */
	public function spendByCategory(string $administrationId): array {
		return $this->view(dimension: 'category', administrationId: $administrationId);
	}//end spendByCategory()

	/**
	 * Spend by cost centre, for one administration.
	 *
	 * @param string $administrationId The administration the caller is a member of.
	 *
	 * @return array<string,mixed> `{ dimension, groups:[{key,amount}], total, backend }`.
	 *
	 * @throws RuntimeException When the GLLine backfill gate is shut.
	 *
	 * @spec openspec/changes/spend-analytics-engine-template/specs/spend-analytics/spec.md
	 */
	public function spendByCostCentre(string $administrationId): array {
		return $this->view(dimension: 'costCentre', administrationId: $administrationId);
	}//end spendByCostCentre()

	/**
	 * Spend by fiscal period, for one administration.
	 *
	 * @param string $administrationId The administration the caller is a member of.
	 *
	 * @return array<string,mixed> `{ dimension, groups:[{key,amount}], total, backend }`.
	 *
	 * @throws RuntimeException When the GLLine backfill gate is shut.
	 *
	 * @spec openspec/changes/spend-analytics-engine-template/specs/spend-analytics/spec.md
	 */
	public function spendByPeriod(string $administrationId): array {
		return $this->view(dimension: 'period', administrationId: $administrationId);
	}//end spendByPeriod()

	/**
	 * Spend by supplier, for one administration.
	 *
	 * @param string $administrationId The administration the caller is a member of.
	 *
	 * @return array<string,mixed> `{ dimension, groups:[{key,amount}], total, backend }`.
	 *
	 * @spec openspec/changes/spend-analytics-engine-template/specs/spend-analytics/spec.md
	 */
	public function spendBySupplier(string $administrationId): array {
		return $this->view(dimension: 'supplier', administrationId: $administrationId);
	}//end spendBySupplier()

	/**
	 * One dimension of the rendered report, in the shape the screen reads.
	 *
	 * @param string $dimension The dimension.
	 * @param string $administrationId The authorised administration.
	 *
	 * @return array<string,mixed>
	 */
	private function view(string $dimension, string $administrationId): array {
		if ($dimension !== 'supplier') {
			$this->assertGlScopeIsEnforceable();
		}

		$sections = (array)($this->document(administrationId: $administrationId)['sections'] ?? []);
		$groups = $this->groupsOf(section: (array)($sections[self::SECTION_OF[$dimension]] ?? []));
		$total = array_sum(array_column($groups, 'amount'));

		return ['dimension' => $dimension, 'groups' => $groups, 'total' => (float)$total, 'backend' => 'report-engine'];
	}//end view()

	/**
	 * The `{ key, amount }` rows of one rendered section.
	 *
	 * @param array<string,mixed> $section The engine's section.
	 *
	 * @return array<int,array{key:mixed,amount:float}>
	 */
	private function groupsOf(array $section): array {
		$groups = [];
		foreach ((array)($section['groups'] ?? []) as $group) {
			if (is_array($group) === true) {
				$groups[] = ['key' => ($group['key'] ?? null), 'amount' => (float)($group['value'] ?? 0)];
			}
		}

		return $groups;
	}//end groupsOf()

	/**
	 * Render the template once per administration and read it back as json.
	 *
	 * @param string $administrationId The authorised administration.
	 *
	 * @return array<string,mixed> The engine's json document.
	 *
	 * @throws RuntimeException When the template cannot be read or the engine cannot render it.
	 */
	private function document(string $administrationId): array {
		if (isset($this->rendered[$administrationId]) === true) {
			return $this->rendered[$administrationId];
		}

		$this->rendered[$administrationId] = $this->render(administrationId: $administrationId);

		return $this->rendered[$administrationId];
	}//end document()

	/**
	 * Bind the template to the administration, render it and decode the json.
	 *
	 * @param string $administrationId The authorised administration.
	 *
	 * @return array<string,mixed>
	 *
	 * @throws RuntimeException When the engine answers something that is not json.
	 */
	private function render(string $administrationId): array {
		try {
			$output = $this->container->get(ReportTemplateGenerator::class)->generate(
				template: (new ReportParameters())->bind(
					template: $this->template(),
					values: ['administrationId' => $administrationId]
				),
				period: new ReportPeriod(from: self::WIDEST_PERIOD[0], to: self::WIDEST_PERIOD[1]),
				format: 'json'
			);

			return (array)json_decode((string)$output['bytes'], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			throw new RuntimeException('The report engine answered something that is not json', 0, $e);
		}
	}//end render()

	/**
	 * The shipped `spend-analytics` template object.
	 *
	 * @return array<string,mixed>
	 *
	 * @throws RuntimeException When the file is missing or holds no template.
	 */
	private function template(): array {
		$object = $this->decodedTemplate()['objects'][0] ?? null;
		if (is_array($object) === false) {
			throw new RuntimeException('The spend-analytics template file holds no template');
		}

		unset($object['@self']);

		return $object;
	}//end template()

	/**
	 * The template file, decoded.
	 *
	 * @return array<string,mixed>
	 *
	 * @throws RuntimeException When the file is missing or not json.
	 */
	private function decodedTemplate(): array {
		$raw = file_get_contents(__DIR__ . self::TEMPLATE_FILE);
		if ($raw === false) {
			throw new RuntimeException('The spend-analytics template file is missing');
		}

		try {
			return (array)json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			throw new RuntimeException('The spend-analytics template file is not json', 0, $e);
		}
	}//end decodedTemplate()

	/**
	 * Refuse a GL-backed view until the GLLine administration backfill is proven complete.
	 *
	 * A filter on a column some rows lack answers a silent zero, and a
	 * silently-zeroed bookkeeping total looks like a real one.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the gate is shut.
	 */
	private function assertGlScopeIsEnforceable(): void {
		$gate = $this->appConfig->getValueString(
			AppIdentity::APP_ID,
			GlLineAdministrationBackfillInterface::GATE_CONFIG_KEY,
			''
		);

		if ($gate === GlLineAdministrationBackfillInterface::GATE_CONTRACT_VERSION) {
			return;
		}

		$this->logger->error(
			'SpendReportEngine: refusing a GL-backed spend view, the GLLine administrationId backfill '
			. 'is not proven complete. Run occ maintenance:repair to re-run BackfillGlLineAdministration.',
			['gate' => $gate, 'expected' => GlLineAdministrationBackfillInterface::GATE_CONTRACT_VERSION]
		);

		throw new RuntimeException(
			'GLLine administration backfill is not proven complete; the category / cost-centre / period '
			. 'spend views are unavailable until BackfillGlLineAdministration has re-read every GLLine '
			. 'and found zero without an administrationId.'
		);

	}//end assertGlScopeIsEnforceable()
}//end class
