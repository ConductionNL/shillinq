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
	 * and period as parameters. The template has no date window, so the
	 * relative period narrows nothing.
	 *
	 * @param array<string, mixed> $context The request.
	 * @param string               $format  The format.
	 *
	 * @return array<string, mixed>
	 */
	private function runOptions(array $context, string $format): array {
		return [
			'templateId' => $this->templateId(),
			'period' => 'previous-month',
			'format' => $format,
			'parameters' => [
				'administrationId' => (string)($context['administrationId'] ?? ''),
				'periodId' => (string)($context['period'] ?? ''),
			],
		];

	}//end runOptions()

	/**
	 * The installed template's id.
	 *
	 * @return string
	 *
	 * @throws RuntimeException When the template is not installed.
	 */
	private function templateId(): string {
		$rows = $this->container->get(self::OBJECTS)
			->setRegister(self::TEMPLATE_REGISTER)
			->setSchema(self::TEMPLATE_REGISTER)
			->findAll(['limit' => 1, 'filters' => ['slug' => $this->template]]);

		foreach ((array)$rows as $row) {
			$id = self::rowId(row: $row);
			if ($id !== '') {
				return $id;
			}
		}

		throw new RuntimeException(sprintf('The report template %s is not installed.', $this->template));

	}//end templateId()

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
