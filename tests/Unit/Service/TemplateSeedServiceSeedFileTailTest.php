<?php

/**
 * Unit tests for TemplateSeedService's allocation-rule seed file reader.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Service\Seed\SeedImporter;
use OCA\Shillinq\Service\TemplateSeedService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * The shipped allocation-rule seed files always exist and parse, so the
 * reader's "missing" and "not JSON" refusals are driven directly with file
 * names that resolve to a missing file and to a non-JSON fixture.
 */
#[CoversClass(\OCA\Shillinq\Service\TemplateSeedService::class)]
final class TemplateSeedServiceSeedFileTailTest extends TestCase {

	/**
	 * The logger double.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * A missing seed file yields no rules and a "not found" warning naming the path.
	 *
	 * @return void
	 */
	public function testAMissingSeedFileYieldsNoRules(): void {
		$this->logger = $this->createMock(LoggerInterface::class);
		$service = new TemplateSeedService(
			$this->createMock(RegisterLocation::class),
			$this->createMock(SeedImporter::class),
			$this->logger
		);
		$this->logger->expects($this->once())->method('warning')->with(
			$this->logicalAnd(
				$this->stringStartsWith('Shillinq: allocation rule seed file not found at '),
				$this->stringEndsWith('allocation-rules/no-such-rules.json')
			)
		);

		$rules = (new ReflectionMethod(TemplateSeedService::class, 'allocationRules'))->invoke($service, 'no-such-rules.json');

		$this->assertSame([], $rules);
	}//end testAMissingSeedFileYieldsNoRules()

	/**
	 * A seed file that is not JSON yields no rules and a "failed to parse" warning.
	 *
	 * @return void
	 */
	public function testASeedFileThatIsNotJsonYieldsNoRules(): void {
		$name = '../../../../tests/Unit/Service/fixtures/template-seed-not-json.txt';
		$this->logger = $this->createMock(LoggerInterface::class);
		$service = new TemplateSeedService(
			$this->createMock(RegisterLocation::class),
			$this->createMock(SeedImporter::class),
			$this->logger
		);
		$this->logger->expects($this->once())->method('warning')->with('Shillinq: failed to parse allocation rule seed file: ' . $name);

		$rules = (new ReflectionMethod(TemplateSeedService::class, 'allocationRules'))->invoke($service, $name);

		$this->assertSame([], $rules);
	}//end testASeedFileThatIsNotJsonYieldsNoRules()
}//end class
