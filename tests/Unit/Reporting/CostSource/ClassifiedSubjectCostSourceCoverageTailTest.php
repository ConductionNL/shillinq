<?php

/**
 * Tail coverage for ClassifiedSubjectCostSource's hours read.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Reporting\CostSource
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

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\Shillinq\Tests\Unit\Reporting\CostSource;

use ArrayIterator;
use OCA\Shillinq\Reporting\CostSource\ClassifiedSubjectCostSource;
use OCA\Shillinq\Service\HrmqCostRateAdapter;
use OCA\Shillinq\Service\SubjectCostService;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * An hours read that answers something other than an array leaves the source
 * without rows, and no cost is computed.
 */
#[CoversClass(\OCA\Shillinq\Reporting\CostSource\ClassifiedSubjectCostSource::class)]
#[UsesClass(\OCA\Shillinq\Reporting\CostSource\SubjectCostSourceConfiguration::class)]
#[UsesClass(\OCA\Shillinq\Reporting\CostSource\ReportPeriod::class)]
#[UsesClass(\OCA\Shillinq\Support\FleetAppId::class)]
final class ClassifiedSubjectCostSourceCoverageTailTest extends TestCase {

	/**
	 * A non-array hours result reads as no hours.
	 *
	 * @return void
	 */
	public function testANonArrayHoursResultLeavesNoRows(): void {
		$hours = new class {
			/**
			 * Schemas asked for.
			 *
			 * @var list<string>
			 */
			public array $asked = [];

			/**
			 * Set the register.
			 *
			 * @param string $register The register.
			 *
			 * @return static
			 */
			public function setRegister(string $register): static {
				$this->asked[] = $register;
				return $this;
			}

			/**
			 * Set the schema.
			 *
			 * @param string $schema The schema.
			 *
			 * @return static
			 */
			public function setSchema(string $schema): static {
				$this->asked[] = $schema;
				return $this;
			}

			/**
			 * An iterator holding a period hour row, not an array.
			 *
			 * @param array<string,mixed> $config The query.
			 *
			 * @return ArrayIterator<int,array<string,mixed>>
			 */
			public function findAll(array $config = []): ArrayIterator {
				return new ArrayIterator([['date' => '2026-07-01', 'domainObjectRef' => 'c1', 'domainObjectType' => 'procest:case', 'hours' => 2.0]]);
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with('OCA\\OpenRegister\\Service\\ObjectService')->willReturn($hours);
		$apps = $this->createMock(IAppManager::class);
		$apps->method('isInstalled')->willReturn(true);
		$rates = $this->getMockBuilder(HrmqCostRateAdapter::class)->disableOriginalConstructor()->getMock();
		$rates->method('registerSlug')->willReturn('humaniq');
		$costs = $this->getMockBuilder(SubjectCostService::class)->disableOriginalConstructor()->getMock();
		$costs->expects(self::never())->method('costForHours');

		$source = new ClassifiedSubjectCostSource($container, $apps, $costs, $rates, $this->createMock(LoggerInterface::class));
		$definition = ['id' => 'procest-cases', 'app' => 'procest', 'appName' => 'Procest'];
		$section = $source->readSource($definition, '2026-Q3');

		self::assertSame(['source' => $definition, 'missingApp' => null, 'missingKind' => null, 'rows' => []], $section);
		self::assertSame(['humaniq', 'TimeEntry'], $hours->asked);
	}//end testANonArrayHoursResultLeavesNoRows()
}//end class
