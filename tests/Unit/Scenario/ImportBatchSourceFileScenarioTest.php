<?php

/**
 * Scenario of administration-import-migration that states how an ImportBatch holds its source file: a reference to
 * the file in Nextcloud Files, never a copy, on a batch that starts as a draft.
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
 * @spec openspec/specs/administration-import-migration/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * One test per scenario, over the real merged register.
 */
final class ImportBatchSourceFileScenarioTest extends TestCase
{
    /**
     * The ImportBatch schema as imported.
     *
     * @return array<string,mixed>
     */
    private function schema(): array
    {
        RegisterSchema::schema(slug: 'ImportBatch');

        return (new ReflectionProperty(RegisterSchema::class, 'register'))->getValue()['components']['schemas']['ImportBatch'];
    }//end schema()

    /**
     * Scenario: A batch points at the user's file.
     *
     * @spec openspec/specs/administration-import-migration/spec.md#scenario-a-batch-points-at-the-users-file
     *
     * @return void
     */
    public function testABatchReferencesTheFileAndStoresNoCopy(): void
    {
        $schema = $this->schema();

        $file = $schema['properties']['sourceFiles']['items'];
        $this->assertSame('array', $schema['properties']['sourceFiles']['type']);
        $this->assertSame(['path'], $file['required'], 'a source file is a path in Nextcloud Files');
        $this->assertArrayHasKey('fileId', $file['properties']);
        foreach ($file['properties'] as $name => $property) {
            $this->assertNotContains($property['format'] ?? '', ['binary', 'byte'], $name . ' holds no file bytes');
            $this->assertNotContains($name, ['content', 'data', 'body', 'bytes'], 'no property of a source file holds the file');
        }

        $this->assertSame('draft', $schema['properties']['status']['default']);
        $this->assertSame('draft', $schema['x-openregister-lifecycle']['initialState']);
    }//end testABatchReferencesTheFileAndStoresNoCopy()
}//end class
