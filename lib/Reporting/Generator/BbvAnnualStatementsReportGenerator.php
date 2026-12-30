<?php

/**
 * BBV annual statements report generator
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Renders the BBV annual statements (jaarstukken) through OpenRegister's report
 * engine: the template `statement-bbv-annual-statements` computes the figures for
 * one fiscal year, the engine's writers produce the file. The app keeps no
 * layout code for this report.
 *
 * @category Reporting
 * @package  OCA\Shillinq\Reporting\Generator
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/bbv-annual-statements-engine-template/specs/bookkeeping-bbv-compliance/spec.md
 */

// phpcs:disable CustomSniffs.Functions.NamedParameters -- the trait's helpers take positional arguments.

declare(strict_types=1);

namespace OCA\Shillinq\Reporting\Generator;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportFiscalYear;
use OCA\OpenRegister\Search\Service\Reporting\ReportParameters;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use OCA\Shillinq\Kernel\Model\GeneratedFile;
use OCA\Shillinq\Reporting\ReportGeneratorInterface;
use Psr\Container\ContainerInterface;

/**
 * Engine-backed generator for the `bbv-jaarstukken` report type.
 *
 * @spec openspec/changes/bbv-annual-statements-engine-template/specs/bookkeeping-bbv-compliance/spec.md
 */
final class BbvAnnualStatementsReportGenerator implements ReportGeneratorInterface {

	use ReportDataTrait;

	private const TEMPLATE_SLUG = 'statement-bbv-annual-statements';

	private const TEMPLATE_REGISTER = 'report-templates';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface                  $container The container, for OpenRegister's object and report services.
	 * @param \Psr\Log\LoggerInterface            $logger    The logger the shared report data trait writes to.
	 * @param ReportTemplateGenerator|null        $engine    The report engine; resolved from the container when null.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		protected readonly \Psr\Log\LoggerInterface $logger,
		private readonly ?ReportTemplateGenerator $engine=null,
	) {

	}//end __construct()

	/**
	 * The report type this generator serves.
	 *
	 * @return string The catalogue id.
	 *
	 * @spec openspec/changes/bbv-annual-statements-engine-template/specs/bookkeeping-bbv-compliance/spec.md
	 */
	public static function reportType(): string {
		return 'bbv-jaarstukken';
	}//end reportType()

	/**
	 * The formats the engine writes for this template.
	 *
	 * @return array<int, string> The formats, preferred first.
	 *
	 * @spec openspec/changes/bbv-annual-statements-engine-template/specs/bookkeeping-bbv-compliance/spec.md
	 */
	public static function supportedFormats(): array {
		return ['pdf', 'xlsx', 'ods', 'csv', 'html'];
	}//end supportedFormats()

	/**
	 * Render the statements of the fiscal year the context's period names.
	 *
	 * @param array<string, mixed> $context `{ reportType, period, administrationId }`; the period holds the fiscal year.
	 * @param string               $format  One of supportedFormats().
	 *
	 * @return GeneratedFile The rendered file.
	 *
	 * @throws InvalidArgumentException When the period names no fiscal year.
	 *
	 * @spec openspec/changes/bbv-annual-statements-engine-template/specs/bookkeeping-bbv-compliance/spec.md
	 */
	public function generate(array $context, string $format): GeneratedFile {
		$year = self::fiscalYearOf(period: $this->contextString($context, 'period'));
		$template = (new ReportParameters())->bind(template: $this->template(), values: ['fiscalYear' => $year]);
		$period = (new ReportFiscalYear(startMonth: (int)($template['fiscalYearStart'] ?? 1)))->period(year: $year);
		$rendered = $this->engine()->generate(template: $template, period: $period, format: $format);

		return new GeneratedFile(
			fileName: $this->fileName(self::reportType(), $context, $format),
			mimeType: (string)$rendered['mime'],
			format: $format,
			content: (string)$rendered['bytes'],
		);

	}//end generate()

	/**
	 * The fiscal year in a period such as "2026" or "FY2026".
	 *
	 * @param string $period The period.
	 *
	 * @return int The four-digit year.
	 *
	 * @throws InvalidArgumentException When the period holds no four-digit year.
	 *
	 * @spec openspec/changes/bbv-annual-statements-engine-template/specs/bookkeeping-bbv-compliance/spec.md
	 */
	public static function fiscalYearOf(string $period): int {
		if (preg_match('/(\d{4})/', $period, $found) !== 1) {
			throw new InvalidArgumentException('The BBV annual statements need a period that names a fiscal year, such as 2026.');
		}

		return (int)$found[1];
	}//end fiscalYearOf()

	/**
	 * The report engine.
	 *
	 * @return ReportTemplateGenerator The engine.
	 */
	private function engine(): ReportTemplateGenerator {
		return ($this->engine ?? $this->container->get(ReportTemplateGenerator::class));
	}//end engine()

	/**
	 * The stored template object.
	 *
	 * @return array<string, mixed> The template.
	 *
	 * @throws InvalidArgumentException When the template is not stored.
	 */
	private function template(): array {
		$rows = $this->container->get('OCA\OpenRegister\Service\ObjectService')
			->setRegister(self::TEMPLATE_REGISTER)
			->setSchema(self::TEMPLATE_REGISTER)
			->findAll(['limit' => 1, 'filters' => ['slug' => self::TEMPLATE_SLUG]]);
		$found = $this->normaliseRows($rows);
		if ($found === []) {
			throw new InvalidArgumentException('The report template ' . self::TEMPLATE_SLUG . ' is not installed.');
		}

		return $found[0];
	}//end template()
}//end class
