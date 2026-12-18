<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * Writes and tags generated report files in Nextcloud Files
 *
 * Holds the Files side of report generation so ReportGenerationService only
 * orchestrates: it stores the rendered bytes under
 * /Shillinq/Reports/<administrationId>/ in the user's home and applies the
 * system tags the generated-reports index finds the file by. Every failure is
 * logged as a warning and degrades to a null result.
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
 * @spec exclude Same reporting capability as ReportGenerationService, which has no canonical spec (#525).
 */

declare(strict_types=1);

namespace OCA\Shillinq\Reporting;

use OCA\Shillinq\Kernel\Model\GeneratedFile;
use OCP\Files\IRootFolder;
use OCP\SystemTag\ISystemTagManager;
use OCP\SystemTag\ISystemTagObjectMapper;
use Psr\Log\LoggerInterface;

/**
 * Stores a rendered report in the user's Files home and tags it.
 */
final class GeneratedReportFileStore {

	/**
	 * Constructor.
	 *
	 * @param IRootFolder            $rootFolder Nextcloud Files root.
	 * @param ISystemTagManager      $tagManager Resolves/creates the system tags.
	 * @param ISystemTagObjectMapper $tagMapper  Maps the tags onto the stored file.
	 * @param LoggerInterface        $logger     Fail-soft warning logger.
	 */
	public function __construct(
		private readonly IRootFolder $rootFolder,
		private readonly ISystemTagManager $tagManager,
		private readonly ISystemTagObjectMapper $tagMapper,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * Write the rendered bytes under the user's /Shillinq/Reports/<administrationId>/ folder.
	 *
	 * @param string        $administrationId Administration the file is scoped to.
	 * @param GeneratedFile $rendered         The rendered report payload.
	 * @param string        $userId           The owning user id (storage home).
	 *
	 * @return array{filePath: string|null, fileId: int|null} The stored path + id (nulls on failure).
	 */
	public function store(string $administrationId, GeneratedFile $rendered, string $userId): array {
		if ($userId === '') {
			$this->logger->warning('ReportGenerationService: no user session, cannot store report file');
			return ['filePath' => null, 'fileId' => null];
		}

		try {
			$userFolder = $this->rootFolder->getUserFolder($userId);

			$segments = ['Shillinq', 'Reports'];
			if (trim($administrationId) !== '') {
				$segments[] = $administrationId;
			}

			$folder = $this->fileStore()->ensureFolder(base: $userFolder, segments: $segments);
			if ($folder === null) {
				return ['filePath' => null, 'fileId' => null];
			}

			$fileName = $this->fileStore()->uniqueName(folder: $folder, name: $rendered->fileName);

			$file = $folder->newFile($fileName, $rendered->content);

			return ['filePath' => $file->getPath(), 'fileId' => $file->getId()];
		} catch (\Throwable $e) {
			$this->logger->warning(
				'ReportGenerationService: failed to store report file',
				['administrationId' => $administrationId, 'exception' => $e->getMessage()]
			);
			return ['filePath' => null, 'fileId' => null];
		}//end try

	}//end store()

	/**
	 * Apply the system tags to a stored file.
	 *
	 * @param int           $fileId The stored file id.
	 * @param array<string> $tags   The tag names.
	 *
	 * @return void
	 */
	public function applyTags(int $fileId, array $tags): void {
		$this->fileStore()->applyTags(fileId: $fileId, tags: $tags);

	}//end applyTags()

	/**
	 * The store this class writes its files through, logging in its own words.
	 *
	 * @return TaggedFileStore
	 */
	private function fileStore(): TaggedFileStore {
		$messages = new TaggedFileStoreMessages(
			notFolder: 'ReportGenerationService: report path segment is not a folder',
			tagFailed: 'ReportGenerationService: failed to apply system tag',
		);
		$tags = new SystemTagAssigner(tagManager: $this->tagManager, tagMapper: $this->tagMapper);
		return new TaggedFileStore(tags: $tags, log: new TaggedFileStoreLog(logger: $this->logger, messages: $messages));
	}//end fileStore()
}//end class
