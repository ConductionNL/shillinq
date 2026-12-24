<?php

/**
 * Tests for GeneratedReportFileStore.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Reporting
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://shillinq.app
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
 * Storing a report fails soft: no user or a storage error answers nulls and logs a warning.
 */
#[CoversClass(GeneratedReportFileStore::class)]
#[UsesClass(GeneratedFile::class)]
final class GeneratedReportFileStoreTest extends TestCase {

	/**
	 * A store over a root folder double and a logger that must warn once.
	 *
	 * @param IRootFolder $root The root folder double.
	 *
	 * @return GeneratedReportFileStore
	 */
	private function store(IRootFolder $root): GeneratedReportFileStore {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		return new GeneratedReportFileStore(
			rootFolder: $root,
			tagManager: $this->createMock(ISystemTagManager::class),
			tagMapper: $this->createMock(ISystemTagObjectMapper::class),
			logger: $logger
		);
	}//end store()

	/**
	 * Without a user session nothing is stored.
	 *
	 * @return void
	 */
	public function testNoUserStoresNothing(): void {
		$result = $this->store(root: $this->createMock(IRootFolder::class))->store(
			administrationId: 'adm-1',
			rendered: new GeneratedFile(fileName: 'r.pdf', mimeType: 'application/pdf', format: 'pdf', content: 'x'),
			userId: ''
		);

		$this->assertSame(['filePath' => null, 'fileId' => null], $result);
	}//end testNoUserStoresNothing()

	/**
	 * A storage error is caught and answered as nulls.
	 *
	 * @return void
	 */
	public function testAStorageErrorAnswersNulls(): void {
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->willThrowException(new RuntimeException('no storage'));

		$result = $this->store(root: $root)->store(
			administrationId: 'adm-1',
			rendered: new GeneratedFile(fileName: 'r.pdf', mimeType: 'application/pdf', format: 'pdf', content: 'x'),
			userId: 'noor'
		);

		$this->assertSame(['filePath' => null, 'fileId' => null], $result);
	}//end testAStorageErrorAnswersNulls()
}//end class
