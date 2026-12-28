<?php

/**
 * Layout of the background job classes: one directory, and no live reference to the old namespaces.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\AppInfo
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/background-job-consolidation/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\AppInfo;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Proves the job directory layout and that no live code names a moved class by its old FQCN.
 */
class BackgroundJobLayoutTest extends TestCase
{
    /**
     * The root of the app.
     *
     * @return string
     */
    private function root(): string
    {
        return dirname(__DIR__, 3);
    }

    /**
     * Scenario: The deprecated job directories no longer exist.
     *
     * @return void
     */
    public function testTheDeprecatedJobDirectoriesDoNotExist(): void
    {
        $this->assertDirectoryDoesNotExist(directory: $this->root() . '/lib/Cron');
        $this->assertDirectoryDoesNotExist(directory: $this->root() . '/lib/Job');
        $this->assertDirectoryExists(directory: $this->root() . '/lib/BackgroundJob');
    }

    /**
     * Scenario: PipelinqTimelineRetryJob's consumers import the new namespace.
     *
     * @return void
     */
    public function testTheTimelineRetryConsumersImportTheNewNamespace(): void
    {
        $files = [
            '/lib/Controller/TimelineDeadLetterController.php',
            '/lib/Service/Pipelinq/PersistentTimelineRetryQueue.php',
        ];

        foreach ($files as $file) {
            $this->assertStringContainsString(
                needle: 'use OCA\Shillinq\BackgroundJob\PipelinqTimelineRetryJob;',
                haystack: (string) file_get_contents($this->root() . $file),
                message: $file
            );
        }
    }

    /**
     * Scenario: no consumer references a moved class by its old FQCN.
     *
     * @return void
     */
    public function testNoSourceOrTestReferencesTheOldJobNamespaces(): void
    {
        $offenders = [];
        foreach (['lib', 'tests'] as $directory) {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->root() . '/' . $directory, RecursiveDirectoryIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if ($file->getExtension() !== 'php' || $file->getRealPath() === __FILE__) {
                    continue;
                }

                if (preg_match('/Shillinq\\\\(Cron|Job)\\\\/', (string) file_get_contents($file->getRealPath())) === 1) {
                    $offenders[] = $file->getRealPath();
                }
            }
        }

        $this->assertSame(expected: [], actual: $offenders);
    }
}
