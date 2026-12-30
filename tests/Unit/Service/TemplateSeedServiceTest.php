<?php

/**
 * Unit tests for TemplateSeedService: what a seed answers when its file
 * cannot be read or holds no rows.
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
 * @spec openspec/changes/archive/2026-06-14-add-shillinq-archiefwet-retention/tasks.md#task-11
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Service\Seed\SeedImporter;
use OCA\Shillinq\Service\TemplateSeedService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The service over a mocked importer.
 */
#[CoversClass(TemplateSeedService::class)]
final class TemplateSeedServiceTest extends TestCase {
	/**
	 * The importer.
	 *
	 * @var SeedImporter&MockObject
	 */
	private SeedImporter $importer;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The service, with OpenRegister available.
	 *
	 * @return TemplateSeedService
	 */
	private function service(): TemplateSeedService {
		$location = $this->createMock(RegisterLocation::class);
		$location->method('isOpenRegisterAvailable')->willReturn(true);
		$this->importer->method('failed')->willReturnCallback(static fn (string $message): array => ['success' => false, 'message' => $message]);

		return new TemplateSeedService($location, $this->importer, $this->logger);
	}//end service()

	/**
	 * Fresh doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->importer = $this->createMock(SeedImporter::class);
		$this->logger   = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * A missing selectielijst file is answered as the importer reported it, and logged with its path.
	 *
	 * @return void
	 */
	public function testAMissingSelectielijstIsLogged(): void {
		$missing = ['success' => false, 'message' => 'Seed file selectielijst-gemeenten-2020.json not found.'];
		$this->importer->expects($this->once())->method('read')
			->with('selectielijst-gemeenten-2020.json', $this->arrayHasKey('missing'))
			->willReturn(['error' => $missing]);
		$this->importer->expects($this->never())->method('importAsSystem');
		$this->logger->expects($this->once())->method('error')
			->with($this->stringStartsWith('Shillinq: selectielijst-gemeenten-2020.json not found at '));

		$this->assertSame($missing, $this->service()->seedSelectielijst());
	}//end testAMissingSelectielijstIsLogged()

	/**
	 * An unreadable selectielijst file is answered without the not-found log.
	 *
	 * @return void
	 */
	public function testAnUnreadableSelectielijstIsNotLoggedAsMissing(): void {
		$unreadable = ['success' => false, 'message' => 'Failed to read selectielijst seed file.'];
		$this->importer->method('read')->willReturn(['error' => $unreadable]);
		$this->logger->expects($this->never())->method('error');

		$this->assertSame($unreadable, $this->service()->seedSelectielijst());
	}//end testAnUnreadableSelectielijstIsNotLoggedAsMissing()

	/**
	 * A seed file without rows fails with the seed's own message, and imports nothing.
	 *
	 * @return void
	 */
	public function testASeedFileWithoutRowsFails(): void {
		$this->importer->method('read')->willReturn(['data' => ['policies' => []]]);
		$this->importer->expects($this->never())->method('importAsSystem');

		$this->assertSame(
			['success' => false, 'message' => 'Retention policy seed file contains no policies.'],
			$this->service()->seedRetentionPolicies()
		);
	}//end testASeedFileWithoutRowsFails()
}//end class
