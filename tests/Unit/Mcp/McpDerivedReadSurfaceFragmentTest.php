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
 * Every x-openregister-mcp block in the register files is the whole derived MCP surface.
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
     * The MCP declaration of every schema in every register file, by schema name.
     *
     * @return array<string,array<string,mixed>> Schema name to its x-openregister-mcp block.
     */
    private function declarations(): array
    {
        $root  = dirname(path: __DIR__, levels: 3).'/lib/Settings';
        $files = array_merge(glob(pattern: $root.'/*.json'), glob(pattern: $root.'/register.d/*.json'));
        $out   = [];
        foreach ($files as $file) {
            $json = json_decode(json: (string) file_get_contents(filename: $file), associative: true);
            foreach (($json['components']['schemas'] ?? []) as $name => $schema) {
                $block = ($schema['configuration']['x-openregister-mcp'] ?? $schema['x-openregister-mcp'] ?? null);
                if ($block !== null) {
                    $out[$name] = $block;
                }
            }
        }

        return $out;
    }

    /**
     * Thirteen schemas, two verbs each: 26 tools. The spec's REQ-MCP-002 still says 12 and 24: HelpArticle (platform-help-agent) is the thirteenth.
     *
     * @return void
     */
    public function testSurfaceIsThirteenSchemasTimesSearchAndGet(): void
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

        self::assertCount(expectedCount: 13, haystack: $declared);
        self::assertArrayHasKey(key: 'HelpArticle', array: $declared);
        self::assertSame(expected: 26, actual: $tools);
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
