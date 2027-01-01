<?php

/**
 * Scenario tests for the "reviewer confirms no parallel table" scenarios of
 * the expense-capture-core spec.
 *
 * The scenarios scan the codebase for app-owned storage. This suite runs that
 * scan, so a database mapper or table declaration for expenses or approvals
 * fails the build instead of waiting for a reviewer.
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
 * @spec openspec/specs/expense-capture-core/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use PHPUnit\Framework\TestCase;

/**
 * Proves the app declares no tables and no database mapper classes.
 */
class NoParallelStorageScenariosTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    /**
     * Every PHP file under lib/ that extends a Nextcloud database mapper or entity.
     *
     * @return string[] Relative paths of the offending files
     */
    private function databaseClasses(): array
    {
        $found    = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT . '/lib'));
        foreach ($iterator as $file) {
            if ($file->isFile() === false || $file->getExtension() !== 'php') {
                continue;
            }

            $source = (string) file_get_contents($file->getPathname());
            if (preg_match('/extends\s+\\\\?(?:OCP\\\\AppFramework\\\\Db\\\\)?(QBMapper|Entity)\b/', $source) === 1) {
                $found[] = substr($file->getPathname(), strlen(self::ROOT) + 1);
            }
        }

        return $found;
    }

    /**
     * Table declarations in info.xml and migration classes.
     *
     * @return string[] Descriptions of the declarations found
     */
    private function tableDeclarations(): array
    {
        $found = [];
        $info  = (string) file_get_contents(self::ROOT . '/appinfo/info.xml');
        if (preg_match('/<database[\s>]|<table[\s>]/i', $info) === 1) {
            $found[] = 'appinfo/info.xml declares a database or table';
        }

        if (is_dir(self::ROOT . '/lib/Migration') === true && glob(self::ROOT . '/lib/Migration/Version*.php') !== []) {
            $found[] = 'lib/Migration holds schema migrations';
        }

        return $found;
    }

    /**
     * The PHP files directly under lib/Db.
     *
     * @return string[] Absolute paths
     */
    private function dbFiles(): array
    {
        $files = glob(self::ROOT . '/lib/Db/*.php');
        if (is_array(value: $files) === false) {
            return [];
        }

        return $files;
    }

    /**
     * Scenario: every "reviewer confirms no parallel ... table" scenario.
     *
     * The app owns no database layer, so no mapper, entity or table can carry
     * any domain name: lib/Db holds no PHP class, no class anywhere extends a
     * database mapper, and no table or migration is declared.
     *
     * @return void
     *
     * @spec openspec/specs/wbso-uren-tagging-and-export/spec.md#scenario-reviewer-confirms-no-parallel-wbso-table
     */
    public function testTheAppOwnsNoDatabaseLayerForAnyDomain(): void {
        $this->assertSame(expected: [], actual: $this->dbFiles(), message: 'lib/Db must hold no PHP class');
        $this->assertSame(expected: [], actual: $this->databaseClasses(), message: 'lib/ must hold no QBMapper or Entity class');
        $this->assertSame(expected: [], actual: $this->tableDeclarations(), message: 'the app must declare no table');
        $this->assertDirectoryDoesNotExist(directory: self::ROOT . '/lib/Migration', message: 'no schema migration directory');
    }

    /**
     * Scenario: Reviewer confirms no parallel expense table.
     *
     * @return void
     */
    public function testNoExpenseMapperOrTableExists(): void
    {
        $this->assertSame(expected: [], actual: $this->databaseClasses(), message: 'lib/ must hold no QBMapper or Entity class');
        $this->assertSame(expected: [], actual: $this->tableDeclarations(), message: 'the app must declare no table');
        $this->assertDirectoryDoesNotExist(directory: self::ROOT . '/lib/Db/Mapper', message: 'no lib/Db/Mapper directory');

        $named = [];
        foreach ($this->dbFiles() as $file) {
            if (preg_match(pattern: '/receipt|mileage|per_?diem|expense/i', subject: basename($file)) === 1) {
                $named[] = basename($file);
            }
        }

        $this->assertSame(expected: [], actual: $named, message: 'no lib/Db class may be named for an expense concept');
    }

    /**
     * Scenario: Reviewer confirms no parallel approval table.
     *
     * @return void
     */
    public function testNoApprovalMapperOrTableExists(): void
    {
        $this->assertSame(expected: [], actual: $this->databaseClasses(), message: 'lib/ must hold no QBMapper or Entity class');
        $this->assertSame(expected: [], actual: $this->tableDeclarations(), message: 'the app must declare no table');

        $named = [];
        foreach ($this->dbFiles() as $file) {
            if (preg_match(pattern: '/approval|approver/i', subject: basename($file)) === 1) {
                $named[] = basename($file);
            }
        }

        $this->assertSame(expected: [], actual: $named, message: 'no lib/Db class may be named for an approval concept');
    }

    /**
     * Scenario: Reviewer confirms no app-local escalation table.
     *
     * No expense source file under lib/ or src/ defines an escalation, a dual-control
     * rule, an approval chain or an auto-approve tier: that routing is OpenRegister
     * configuration, not app code. (A guard that reads a policy's threshold and defers
     * to the OpenRegister approval gate is not routing, so it is not matched.)
     *
     * @return void
     *
     * @spec openspec/specs/expense-capture-core/spec.md#scenario-reviewer-confirms-no-app-local-escalation-table
     */
    public function testNoExpenseCodeDefinesApprovalThresholdsOrEscalationRouting(): void
    {
        $offending = [];
        $inspected = 0;
        foreach (['lib', 'src'] as $directory) {
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT . '/' . $directory));
            foreach ($iterator as $file) {
                if ($file->isFile() === false || preg_match(pattern: '/\.(php|vue|js)$/', subject: $file->getFilename()) !== 1) {
                    continue;
                }

                if (preg_match(pattern: '/expense/i', subject: $file->getFilename()) !== 1) {
                    continue;
                }

                $inspected++;
                $source = (string) file_get_contents($file->getPathname());
                if (preg_match(pattern: '/escalat|dual.?control|approval_?chain|auto_?approve|cfo/i', subject: $source) === 1) {
                    $offending[] = substr($file->getPathname(), (strlen(self::ROOT) + 1));
                }
            }
        }

        $this->assertGreaterThan(minimum: 0, actual: $inspected, message: 'the scan must find the expense source files');
        $this->assertSame(expected: [], actual: $offending, message: 'no expense code may define auto-approval tiers or escalation routing');
    }
}
