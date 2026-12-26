<?php

/**
 * Unit tests for the derived MCP read surface declared in the register fragment.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Mcp
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/shillinq-mcp-tool-surface/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Mcp;

use PHPUnit\Framework\TestCase;

/**
 * The fragment lib/Settings/register.d/zzz-mcp-tool-surface.json is the whole derived MCP surface.
 *
 * It must stay search + get on the curated schemas, read only, and say nothing
 * about the schemas that are deliberately off the surface.
 */
final class McpDerivedReadSurfaceFragmentTest extends TestCase
{
    /**
     * Schemas the spec keeps off the surface (REQ-MCP-002 "a non-curated schema produces no tools").
     */
    private const OFF_SURFACE = [
        'GLLine',
        'Employee',
        'XBRLMapping',
        'MatchingRule',
    ];

    /**
     * The MCP declaration of every schema in the fragment, by schema name.
     *
     * @return array<string,array<string,mixed>> Schema name to its x-openregister-mcp block.
     */
    private function declarations(): array
    {
        $path = dirname(path: __DIR__, levels: 3).'/lib/Settings/register.d/zzz-mcp-tool-surface.json';
        $json = json_decode(json: (string) file_get_contents(filename: $path), associative: true, flags: JSON_THROW_ON_ERROR);
        $out  = [];
        foreach ($json['components']['schemas'] as $name => $schema) {
            $out[$name] = $schema['configuration']['x-openregister-mcp'];
        }

        return $out;
    }

    /**
     * Twelve schemas, two verbs each: 24 tools and nothing else.
     *
     * @return void
     */
    public function testSurfaceIsTwelveSchemasTimesSearchAndGet(): void
    {
        $declared = $this->declarations();
        $tools    = 0;
        foreach ($declared as $name => $block) {
            self::assertTrue(condition: $block['enabled'], message: $name.' is enabled');
            $verbs = array_keys(array: $block['tools']);
            sort(array: $verbs);
            self::assertSame(expected: ['get', 'search'], actual: $verbs, message: $name.' declares exactly search and get');
            $tools += count(value: $verbs);
        }

        self::assertCount(expectedCount: 12, haystack: $declared);
        self::assertSame(expected: 24, actual: $tools);
    }

    /**
     * Every declared tool is a read, flagged read only; there is no write verb.
     *
     * @return void
     */
    public function testEveryDeclaredToolIsReadOnly(): void
    {
        foreach ($this->declarations() as $name => $block) {
            foreach ($block['tools'] as $verb => $tool) {
                self::assertSame(expected: 'read', actual: $tool['scope'], message: $name.'.'.$verb.' scope');
                self::assertTrue(condition: $tool['readOnlyHint'], message: $name.'.'.$verb.' readOnlyHint');
                self::assertNotSame(expected: '', actual: trim(string: $tool['description']), message: $name.'.'.$verb.' description');
            }
        }
    }

    /**
     * No tool can delete from the ledger, and no off-surface schema is declared.
     *
     * @return void
     */
    public function testLedgerCannotBeDeletedFromAndOffSchemasStayOff(): void
    {
        $declared = $this->declarations();

        self::assertArrayHasKey(key: 'GLTransaction', array: $declared);
        $verbs = array_keys(array: $declared['GLTransaction']['tools']);
        sort(array: $verbs);
        self::assertSame(expected: ['get', 'search'], actual: $verbs);
        foreach (self::OFF_SURFACE as $name) {
            self::assertArrayNotHasKey(key: $name, array: $declared, message: $name.' must stay off the MCP surface');
        }
    }

    /**
     * Search filters are listed as plain property names, never empty.
     *
     * @return void
     */
    public function testSearchFiltersArePlainPropertyNames(): void
    {
        foreach ($this->declarations() as $name => $block) {
            foreach (($block['tools']['search']['filters'] ?? []) as $filter) {
                self::assertMatchesRegularExpression(pattern: '/^[A-Za-z][A-Za-z0-9_]*$/', string: $filter, message: $name.' filter '.$filter);
            }
        }
    }
}
