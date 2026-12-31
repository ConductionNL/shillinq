<?php

/**
 * Unit tests for AbstractDocumentReportGenerator's array rows and file-name fallback.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Reporting
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Reporting;

use OCA\Shillinq\Reporting\Generator\AbstractDocumentReportGenerator;
use OCA\Shillinq\Reporting\ReportSection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * A single object the store answers as a plain array is returned as that
 * array; a file name whose every part sanitises away falls back to the
 * report type itself.
 */
#[CoversClass(\OCA\Shillinq\Reporting\Generator\AbstractDocumentReportGenerator::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectIdentifier::class)]
final class AbstractDocumentReportGeneratorTailTest extends TestCase {

	/**
	 * A generator of the given type over a container serving this object service.
	 *
	 * @param string      $type    The report type.
	 * @param object|null $service The object service, or none.
	 *
	 * @return AbstractDocumentReportGenerator
	 */
	private function generator(string $type, ?object $service = null): AbstractDocumentReportGenerator {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('has')->willReturn($service !== null);
		$container->method('get')->willReturn($service);

		$generator = new class ($container) extends AbstractDocumentReportGenerator {

			/**
			 * The report type answered.
			 *
			 * @var string
			 */
			public static string $type = '';

			/**
			 * @return string
			 */
			public static function reportType(): string {
				return self::$type;
			}

			/**
			 * @return string
			 */
			protected function documentTitle(): string {
				return 'Tail';
			}

			/**
			 * @param ReportSection        $section The section.
			 * @param array<string, mixed> $context The context.
			 *
			 * @return void
			 */
			protected function build(ReportSection $section, array $context): void {
			}

			/**
			 * @param string $schema The schema.
			 * @param string $id     The id.
			 *
			 * @return array<string, mixed>|null
			 */
			public function object(string $schema, string $id): ?array {
				return $this->loadObject($schema, $id);
			}

			/**
			 * @param array<string, mixed> $context The context.
			 * @param string               $format  The format.
			 *
			 * @return string
			 */
			public function name(array $context, string $format): string {
				return $this->fileName($context, $format);
			}
		};
		$generator::$type = $type;

		return $generator;
	}//end generator()

	/**
	 * A plain-array answer is returned as is.
	 *
	 * @return void
	 */
	public function testAPlainArrayObjectIsReturnedAsIs(): void {
		$service = new class {

			/**
			 * Ids asked for.
			 *
			 * @var list<string>
			 */
			public array $asked = [];

			/**
			 * @param string $register Register.
			 *
			 * @return self
			 */
			public function setRegister(string $register): self {
				return $this;
			}

			/**
			 * @param string $schema Schema.
			 *
			 * @return self
			 */
			public function setSchema(string $schema): self {
				return $this;
			}

			/**
			 * @param string $id      The id.
			 * @param mixed  ...$rest Options.
			 *
			 * @return array<string, mixed>
			 */
			public function find(string $id, mixed ...$rest): array {
				$this->asked[] = $id;
				return ['id' => $id, 'name' => 'Kas'];
			}
		};

		$this->assertSame(['id' => 'a-1', 'name' => 'Kas'], $this->generator('tail', $service)->object('Account', 'a-1'));
		$this->assertSame(['a-1'], $service->asked);
	}//end testAPlainArrayObjectIsReturnedAsIs()

	/**
	 * Parts that sanitise to nothing fall back to a fixed 'report' stem, never the
	 * unsanitised report type; otherwise the sanitised parts are joined.
	 *
	 * @return void
	 */
	public function testAFileNameThatSanitisesAwayFallsBackToAFixedStem(): void {
		$this->assertSame('report.pdf', $this->generator('§§')->name(['period' => '***', 'administrationId' => '//'], 'pdf'));
		$this->assertSame('report.pdf', $this->generator('../')->name([], 'pdf'));
		$this->assertSame('tail-2026-Q1.odt', $this->generator('tail')->name(['period' => '2026 Q1'], 'odt'));
	}//end testAFileNameThatSanitisesAwayFallsBackToAFixedStem()
}//end class
