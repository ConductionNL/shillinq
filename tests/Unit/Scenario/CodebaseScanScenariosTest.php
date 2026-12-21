<?php

/**
 * Scenarios that ask a reviewer to scan the codebase for a thing that must not
 * be there: a direct CBS HTTP call, a parallel journal approval table.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Scenario
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-iv3-reporting/spec.md
 * @spec openspec/specs/bookkeeping-journal-entries/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * One test per scan, over the real source tree.
 */
final class CodebaseScanScenariosTest extends TestCase
{
    /**
     * Every file under a folder of the app with one of the given extensions.
     *
     * @param string             $folder     The folder under the app root.
     * @param array<int,string>  $extensions The extensions to keep.
     *
     * @return array<string,string> The contents, keyed by path under the app root.
     */
    private function files(string $folder, array $extensions): array
    {
        $root  = dirname(__DIR__, 3);
        $found = [];
        $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $folder, FilesystemIterator::SKIP_DOTS));
        foreach ($items as $item) {
            if ($item->isFile() === true && in_array($item->getExtension(), $extensions, true) === true) {
                $found[substr($item->getPathname(), (strlen($root) + 1))] = (string)file_get_contents($item->getPathname());
            }
        }

        $this->assertNotSame([], $found, 'the scan finds files under ' . $folder);

        return $found;
    }//end files()

    /**
     * Scenario: Reviewer scans for forbidden HTTP (no direct cbs.nl call in lib/).
     *
     * @return void
     */
    public function testNoPhpCodeCallsCbsDirectly(): void
    {
        foreach ($this->files(folder: 'lib', extensions: ['php']) as $path => $source) {
            $this->assertStringNotContainsString('cbs.nl', $source, $path . ' names no CBS endpoint');
        }
    }//end testNoPhpCodeCallsCbsDirectly()

    /**
     * Scenario: Reviewer confirms no parallel approval table.
     *
     * @return void
     */
    public function testNoParallelJournalApprovalTableOrMapperExists(): void
    {
        // A table or mapper name: quoted in code, or between tags in info.xml.
        $pattern = '/[\'"`>](oc_)?(journal_approval_|approver_|approval_route_)[a-z_]*[\'"`<]/';

        foreach ($this->files(folder: 'lib', extensions: ['php']) + $this->files(folder: 'appinfo', extensions: ['xml', 'php']) as $path => $source) {
            $this->assertDoesNotMatchRegularExpression($pattern, $source, $path . ' declares no parallel approval storage');
        }

        $mappers = glob(dirname(__DIR__, 3) . '/lib/Db/*Mapper.php');
        $this->assertSame([], $mappers === false ? [] : $mappers, 'lib/Db holds no Mapper class');
    }//end testNoParallelJournalApprovalTableOrMapperExists()
}//end class
