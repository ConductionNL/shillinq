<?php

/**
 * Unit tests for GeneratedReportFileStore.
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

use OCA\Shillinq\Kernel\Model\GeneratedFile;
use OCA\Shillinq\Reporting\GeneratedReportFileStore;
use OCP\Files\IRootFolder;
use OCP\SystemTag\ISystemTagManager;
use OCP\SystemTag\ISystemTagObjectMapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A report that cannot be stored answers no path and no id, and logs why.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(GeneratedReportFileStore::class)]
#[UsesClass(GeneratedFile::class)]
final class GeneratedReportFileStoreTest extends TestCase {

	/**
	 * A rendered report.
	 *
	 * @return GeneratedFile
	 */
	private static function rendered(): GeneratedFile {
		return new GeneratedFile('report.pdf', 'application/pdf', 'pdf', '%PDF-1.7');
	}

	/**
	 * The store under test over the given Files root and logger.
	 *
	 * @param IRootFolder $root The Files root.
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return GeneratedReportFileStore
	 */
	private function store(IRootFolder $root, LoggerInterface $logger): GeneratedReportFileStore {
		return new GeneratedReportFileStore(
			$root,
			$this->createMock(ISystemTagManager::class),
			$this->createMock(ISystemTagObjectMapper::class),
			$logger
		);
	}

	/**
	 * Without a user there is no Files home, so nothing is stored.
	 *
	 * @return void
	 */
	public function testWithoutAUserNothingIsStored(): void {
		$root = $this->createMock(IRootFolder::class);
		$root->expects($this->never())->method('getUserFolder');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('no user session'));

		$this->assertSame(['filePath' => null, 'fileId' => null], $this->store($root, $logger)->store('adm-1', self::rendered(), ''));
	}

	/**
	 * A Files home that cannot be opened is logged with the administration, and nothing is stored.
	 *
	 * @return void
	 */
	public function testAFilesFailureIsLoggedAndStoresNothing(): void {
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->willThrowException(new RuntimeException('storage offline'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('failed to store report file'),
			['administrationId' => 'adm-1', 'exception' => 'storage offline']
		);

		$this->assertSame(['filePath' => null, 'fileId' => null], $this->store($root, $logger)->store('adm-1', self::rendered(), 'alice'));
	}
}
