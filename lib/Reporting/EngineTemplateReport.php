<?php

/**
 * A catalogue report rendered by OpenRegister's report engine.
 *
 * @category Reporting
 * @package  OCA\Shillinq\Reporting
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/trial-balance-report-template/specs/bookkeeping-trial-balance/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Reporting;

use DateTimeImmutable;
use OCA\Shillinq\Kernel\Model\GeneratedFile;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Renders a report template shillinq ships in OpenRegister's report-templates
 * register, through OpenRegister's template-report contract, with the
 * administration and fiscal period of the request as its parameters.
 *
 * The template selects its objects by those parameters and has no date
 * window (`dateField: none`), so the relative period the contract asks for
 * narrows nothing.
 *
 * @spec openspec/changes/trial-balance-report-template/specs/bookkeeping-trial-balance/spec.md
 */
final class EngineTemplateReport implements ReportGeneratorInterface {

	/**
	 * OpenRegister's contract that renders one report template to a file.
	 */
	public const RENDERER = 'OCA\OpenRegister\Kernel\Contracts\ScheduledTemplateReportInterface';

	/**
	 * OpenRegister's object service, through which the template is found.
	 */
	public const OBJECTS = 'OCA\OpenRegister\Service\ObjectService';

	/**
	 * The register and schema the templates live in.
	 */
	public const TEMPLATE_REGISTER = 'report-templates';

	/**
	 * The engine's file formats.
	 */
	private const FORMATS = ['csv', 'xlsx', 'ods', 'html', 'pdf'];

	/**
	 * The mime type per format.
	 */
	private const MIME_TYPES = [
		'csv' => 'text/csv',
		'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
		'ods' => 'application/vnd.oasis.opendocument.spreadsheet',
		'html' => 'text/html',
		'pdf' => 'application/pdf',
	];

	/**
	 * Hold the template and the container.
	 *
	 * @param string             $reportId  The catalogue id, used in the file name.
	 * @param string             $template  The template's slug.
	 * @param ContainerInterface $container The server container.
	 */
	public function __construct(
		private readonly string $reportId,
		private readonly string $template,
		private readonly ContainerInterface $container,
	) {

	}//end __construct()

	/**
	 * The report type; engine reports are registered by their catalogue id.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/trial-balance-report-template/specs/bookkeeping-trial-balance/spec.md
	 */
	public static function reportType(): string {
		return 'engine-template';

	}//end reportType()

	/**
	 * The formats the engine writes.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/changes/trial-balance-report-template/specs/bookkeeping-trial-balance/spec.md
	 */
	public static function supportedFormats(): array {
		return self::FORMATS;

	}//end supportedFormats()

	/**
	 * Render the template for the request's administration and period.
	 *
	 * @param array<string, mixed> $context The request: administrationId and period.
	 * @param string               $format  One of the engine's formats.
	 *
	 * @return GeneratedFile
	 *
	 * @throws RuntimeException When OpenRegister has no template renderer or the template is not installed.
	 *
	 * @spec openspec/changes/trial-balance-report-template/specs/bookkeeping-trial-balance/spec.md
	 */
	public function generate(array $context, string $format): GeneratedFile {
		if ($this->isOpenRegisterAvailable() === false) {
			throw new RuntimeException('This OpenRegister cannot render report templates.');
		}

		$rendered = $this->container->get(self::RENDERER)->run($this->runOptions(context: $context, format: $format), new DateTimeImmutable());

		return new GeneratedFile(
			fileName: $this->fileName(context: $context, format: $format),
			mimeType: (self::MIME_TYPES[$format] ?? 'application/octet-stream'),
			format: $format,
			content: (string)$rendered['bytes'],
		);

	}//end generate()

	/**
	 * Render the template as the engine's json document for an administration and a date range.
	 *
	 * @param string               $administrationId The administration, already checked for access.
	 * @param array<string, mixed> $range            The `from` and `to` days, YYYY-MM-DD.
	 *
	 * @return EngineReportDocument The document, read by section key.
	 *
	 * @throws RuntimeException When OpenRegister has no template renderer, the template is not installed or the
	 *                          engine's answer is no document.
	 *
	 * @spec openspec/changes/cash-flow-statement-template/specs/bookkeeping-financial-statements/spec.md#requirement-the-cash-flow-statement-is-a-report-template-on-the-engine-req-rcf-005
	 */
	public function document(string $administrationId, array $range): EngineReportDocument {
		if ($this->isOpenRegisterAvailable() === false) {
			throw new RuntimeException('This OpenRegister cannot render report templates.');
		}

		$options = [
			'templateId' => $this->templateRow()['id'],
			'period' => 'previous-month',
			'format' => 'json',
			'parameters' => ['administrationId' => $administrationId, 'from' => (string)($range['from'] ?? ''), 'to' => (string)($range['to'] ?? '')],
		];
		$rendered = $this->container->get(self::RENDERER)->run($options, new DateTimeImmutable());

		try {
			return EngineReportDocument::fromJson(json: (string)$rendered['bytes']);
		} catch (\InvalidArgumentException $e) {
			throw new RuntimeException($e->getMessage(), 0, $e);
		}

	}//end document()

	/**
	 * Whether OpenRegister offers the template renderer and the object
	 * service this report reads its template through.
	 *
	 * @return bool
	 */
	private function isOpenRegisterAvailable(): bool {
		return $this->container->has(self::RENDERER) === true && $this->container->has(self::OBJECTS) === true;

	}//end isOpenRegisterAvailable()

	/**
	 * The renderer's options: the template, the format, and the administration
	 * and period as parameters. A template that declares `from` and `to`
	 * parameters also gets the period's first and last day, so a date-range
	 * template renders from the same catalogue request. The engine's relative
	 * period narrows nothing: the templates have no date window of their own.
	 *
	 * @param array<string, mixed> $context The request.
	 * @param string               $format  The format.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws RuntimeException When the template needs dates and the period names none.
	 */
	private function runOptions(array $context, string $format): array {
		$template   = $this->templateRow();
		$period     = (string)($context['period'] ?? '');
		$parameters = [
			'administrationId' => (string)($context['administrationId'] ?? ''),
			'periodId' => $period,
		];
		$declared = $template['parameters'];
		if (in_array('from', $declared, true) === true && in_array('to', $declared, true) === true) {
			$window = self::periodWindow(period: $period);
			if ($window === null) {
				$reason = 'The report template %s needs a period of a year, quarter or month, such as 2026, 2026-Q3 or 2026-07.';
				throw new RuntimeException(sprintf($reason, $this->template));
			}

			$parameters += $window;
		}

		return [
			'templateId' => $template['id'],
			'period' => 'previous-month',
			'format' => $format,
			'parameters' => $parameters,
		];

	}//end runOptions()

	/**
	 * The first and last day of a report period (2026, 2026-Q3 or 2026-07).
	 *
	 * @param string $period The report period.
	 *
	 * @return array{from: string, to: string}|null Null when it is none of the three.
	 *
	 * @spec openspec/changes/cash-flow-statement-template/specs/bookkeeping-financial-statements/spec.md#requirement-the-cash-flow-statement-is-a-report-template-on-the-engine-req-rcf-005
	 */
	public static function periodWindow(string $period): ?array {
		$period = trim($period);
		$months = null;
		if (preg_match('/^(\d{4})-Q([1-4])$/', $period, $match) === 1) {
			$months = [(int)$match[1], ((int)$match[2] * 3) - 2, 3];
		} else if (preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $period, $match) === 1) {
			$months = [(int)$match[1], (int)$match[2], 1];
		} else if (preg_match('/^\d{4}$/', $period) === 1) {
			$months = [(int)$period, 1, 12];
		}

		if ($months === null) {
			return null;
		}

		$first = new \DateTimeImmutable(sprintf('%04d-%02d-01', $months[0], $months[1]), new \DateTimeZone('UTC'));
		$last  = $first->modify('+' . $months[2] . ' months')->modify('-1 day');

		return ['from' => $first->format('Y-m-d'), 'to' => $last->format('Y-m-d')];

	}//end periodWindow()

	/**
	 * The installed template's id and the names of the parameters it declares.
	 *
	 * @return array{id: string, parameters: array<int, string>}
	 *
	 * @throws RuntimeException When the template is not installed.
	 */
	private function templateRow(): array {
		$rows = $this->container->get(self::OBJECTS)
			->setRegister(self::TEMPLATE_REGISTER)
			->setSchema(self::TEMPLATE_REGISTER)
			->findAll(['limit' => 1, 'filters' => ['slug' => $this->template]]);

		foreach ((array)$rows as $row) {
			if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
				$row = (array)$row->jsonSerialize();
			}

			$id = self::rowId(row: $row);
			if ($id !== '') {
				return ['id' => $id, 'parameters' => self::parameterNames(row: (array)$row)];
			}
		}

		throw new RuntimeException(sprintf('The report template %s is not installed.', $this->template));

	}//end templateRow()

	/**
	 * The names of the parameters a template object declares.
	 *
	 * @param array<string, mixed> $row The template object.
	 *
	 * @return array<int, string>
	 */
	private static function parameterNames(array $row): array {
		$names = [];
		foreach ((array)($row['parameters'] ?? []) as $parameter) {
			if (is_array($parameter) === true && is_string($parameter['name'] ?? null) === true) {
				$names[] = $parameter['name'];
			}
		}

		return $names;

	}//end parameterNames()

	/**
	 * A found object's id, whether it came back as an array or an entity.
	 *
	 * @param mixed $row The found object.
	 *
	 * @return string '' when it has none
	 */
	private static function rowId(mixed $row): string {
		if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
			$row = (array)$row->jsonSerialize();
		}

		$row = (array)$row;

		return (string)($row['id'] ?? $row['@self']['id'] ?? '');

	}//end rowId()

	/**
	 * The file name as the shillinq generators wrote it: catalogue id and period.
	 *
	 * @param array<string, mixed> $context The request.
	 * @param string               $format  The format.
	 *
	 * @return string
	 */
	private function fileName(array $context, string $format): string {
		$period = trim((string)($context['period'] ?? ''));
		$suffix = gmdate('Y-m-d');
		if ($period !== '') {
			$suffix = (string)preg_replace('/[^A-Za-z0-9_-]/', '', $period);
		}

		return $this->reportId . '-' . $suffix . '.' . $format;

	}//end fileName()
}//end class
