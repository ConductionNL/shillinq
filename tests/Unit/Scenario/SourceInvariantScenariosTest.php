<?php

/**
 * Scenario tests for spec scenarios that state an invariant of the source tree.
 *
 * Each test reads the committed files the scenario names and asserts that a
 * retired construct is gone, so a regression that brings it back fails here.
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
 * @spec openspec/specs/object-store-retirement/spec.md
 * @spec openspec/specs/reports-via-docudesk/spec.md
 * @spec openspec/specs/missing-lifecycle-guards/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Proves retired constructs stay out of the source tree.
 */
class SourceInvariantScenariosTest extends TestCase
{
    /**
     * The app root.
     *
     * @return string
     */
    private function root(): string
    {
        return dirname(__DIR__, 3);
    }

    /**
     * Files under a directory whose content contains a needle.
     *
     * @param string $directory  Path relative to the app root.
     * @param string $needle     The literal to look for.
     * @param array<int,string> $extensions File extensions to read.
     *
     * @return array<int,string> Matching paths relative to the app root.
     */
    private function filesContaining(string $directory, string $needle, array $extensions): array
    {
        $matches = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->root() . '/' . $directory));
        foreach ($files as $file) {
            if ($file->isFile() === false || in_array($file->getExtension(), $extensions, true) === false) {
                continue;
            }

            if (str_contains((string)file_get_contents($file->getPathname()), $needle) === true) {
                $matches[] = substr($file->getPathname(), strlen($this->root()) + 1);
            }
        }

        return $matches;
    }

    /**
     * A register file decoded.
     *
     * @param string $path Path relative to the app root.
     *
     * @return array<string,mixed>
     */
    private function register(string $path): array
    {
        return json_decode((string)file_get_contents($this->root() . '/' . $path), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Scenario: No source file defines defineStore('object').
     *
     * @return void
     *
     * @spec openspec/specs/object-store-retirement/spec.md#scenario-no-source-file-defines-definestore-object
     */
    public function testNoSourceFileDefinesTheRetiredObjectStore(): void
    {
        $stores = $this->filesContaining(directory: 'src', needle: 'defineStore(', extensions: ['js', 'vue']);
        $this->assertNotSame(expected: [], actual: $stores, message: 'the scan reads the stores');

        $objectStores = $this->filesContaining(directory: 'src', needle: "defineStore('object'", extensions: ['js', 'ts', 'vue']);
        $this->assertSame(expected: [], actual: $objectStores);
    }

    /**
     * Scenario: The sanctioned createObjectStore consumer is untouched.
     *
     * The change diff is gone, so the check is the lasting state: the budget BBV
     * mapping store still builds on the library's createObjectStore factory.
     *
     * @return void
     *
     * @spec openspec/specs/object-store-retirement/spec.md#scenario-the-sanctioned-createobjectstore-consumer-is-untouched
     */
    public function testTheBudgetBbvMappingStoreStillBuildsOnCreateObjectStore(): void
    {
        $source = (string)file_get_contents(filename: $this->root() . '/src/store/modules/budgetBBVMappingStore.js');
        $this->assertStringContainsString(needle: "createObjectStore('budget-bbv-mapping'", haystack: $source);
        $this->assertStringNotContainsString(needle: "defineStore('object'", haystack: $source);
    }

    /**
     * Scenario: src/store/modules/object.js no longer exists.
     *
     * @return void
     *
     * @spec openspec/specs/object-store-retirement/spec.md#scenario-src-store-modules-object-js-no-longer-exists
     */
    public function testTheRetiredObjectStoreFileIsGone(): void
    {
        $this->assertDirectoryExists(directory: $this->root() . '/src/store/modules');
        $this->assertFileDoesNotExist(filename: $this->root() . '/src/store/modules/object.js');
    }

    /**
     * Scenario: The fixed register passes with exactly one Contract and one RevenueContract.
     *
     * @return void
     */
    public function testEachContractSlugHasExactlyOneFullDefinition(): void
    {
        $declared = ['Contract' => [], 'RevenueContract' => []];
        foreach (glob($this->root() . '/lib/Settings/register.d/*.json') as $path) {
            $schemas = $this->register(path: substr($path, strlen($this->root()) + 1))['components']['schemas'] ?? [];
            foreach (array_keys($declared) as $slug) {
                $schema = $schemas[$slug] ?? null;
                if (is_array($schema) === true && isset($schema['type'], $schema['required']) === true) {
                    $declared[$slug][] = basename($path);
                }
            }
        }

        $this->assertSame(expected: ['contract-lifecycle-management.json'], actual: $declared['Contract']);
        $this->assertSame(expected: ['bookkeeping-ifrs15-revenue.json'], actual: $declared['RevenueContract']);
    }

    /**
     * Scenario: No raw fetch remains in the object-store code path.
     *
     * @return void
     *
     * @spec openspec/specs/object-store-retirement/spec.md#scenario-no-raw-fetch-remains-in-the-object-store-code-path
     */
    public function testTheStoreEntryHasNoRawFetch(): void
    {
        $store = (string)file_get_contents($this->root() . '/src/store/store.js');

        $this->assertNotSame(expected: '', actual: $store);
        $this->assertStringNotContainsString(needle: 'fetch(', haystack: $store);
    }

    /**
     * Scenario: Zero PhpOffice references in lib.
     *
     * @return void
     *
     * @spec openspec/specs/reports-via-docudesk/spec.md#scenario-zero-phpoffice-references-in-lib
     */
    public function testLibHasNoPhpOfficeReference(): void
    {
        $classes = $this->filesContaining(directory: 'lib', needle: 'namespace OCA\Shillinq', extensions: ['php']);
        $this->assertNotSame(expected: [], actual: $classes, message: 'the scan reads lib');

        $this->assertSame(expected: [], actual: $this->filesContaining(directory: 'lib', needle: 'PhpOffice', extensions: ['php', 'json']));
    }

    /**
     * Scenario: composer.json carries no PhpWord dependency.
     *
     * @return void
     *
     * @spec openspec/specs/reports-via-docudesk/spec.md#scenario-composerjson-carries-no-phpword-dependency
     */
    public function testComposerJsonCarriesNoPhpWordDependency(): void
    {
        $composer = json_decode((string)file_get_contents($this->root() . '/composer.json'), true);

        $this->assertIsArray(actual: $composer);
        $this->assertNotSame(expected: [], actual: $composer['require'] ?? [], message: 'the require section is read');
        $names = array_merge(array_keys($composer['require'] ?? []), array_keys($composer['require-dev'] ?? []));
        $this->assertNotContains(needle: 'phpoffice/phpword', haystack: $names);
    }

    /**
     * Scenario: Reviewer scans for forbidden HTTP.
     *
     * No code in lib/ calls curl_init, Http::request or GuzzleHttp\Client, and no string
     * literal in lib/ holds a digipoort.nl, logius.nl or belastingdienst.nl URL. Comments
     * and doc links are not code and are left out by reading the PHP tokens.
     *
     * @return void
     */
    public function testLibHasNoDirectHttpToTheTaxAuthorities(): void
    {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->root() . '/lib'));
        $scanned = 0;
        $found = [];
        foreach ($files as $file) {
            if ($file->isFile() === false || $file->getExtension() !== 'php') {
                continue;
            }

            $scanned++;
            $source = (string)file_get_contents($file->getPathname());
            foreach (token_get_all($source) as $token) {
                if (is_array($token) === false) {
                    continue;
                }

                [$id, $text] = $token;
                $isCall = ($id === T_STRING && $text === 'curl_init')
                    || ($id === T_NAME_QUALIFIED && $text === 'GuzzleHttp\\Client')
                    || ($id === T_NAME_FULLY_QUALIFIED && $text === '\\GuzzleHttp\\Client');
                $isUrl = in_array($id, [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true) === true
                    && preg_match('~https?://[^\s\'"]*(digipoort|logius|belastingdienst)\.nl~i', $text) === 1;
                $isHttpRequest = $id === T_STRING && $text === 'Http' && str_contains($source, 'Http::request') === true;
                if ($isCall === true || $isUrl === true || $isHttpRequest === true) {
                    $found[] = substr($file->getPathname(), strlen($this->root()) + 1) . ': ' . $text;
                }
            }
        }

        $this->assertGreaterThan(expected: 1000, actual: $scanned, message: 'the scan reads lib');
        $this->assertSame(expected: [], actual: array_values(array_unique($found)));
    }

    /**
     * Scenario: The dead fallbackGuard/guard keys no longer appear in the register source.
     *
     * @return void
     */
    public function testTheDeadGuardKeysAreGoneFromTheTwoAggregations(): void
    {
        $base = $this->register(path: 'lib/Settings/shillinq_register.json');
        $resolveRate = $base['components']['schemas']['RateSchedule']['x-openregister-aggregations']['resolveRate'];
        $this->assertArrayHasKey(key: 'tierPrecedence', array: $resolveRate, message: 'this is the rate-lookup aggregation');
        $this->assertArrayNotHasKey(key: 'fallbackGuard', array: $resolveRate);

        $pack = $this->register(path: 'lib/Settings/register.d/add-shillinq-rekenkamer-audit-pack.json');
        $steekproef = $pack['components']['schemas']['GLTransaction']['x-openregister-aggregations']['steekproef'];
        $this->assertArrayHasKey(key: 'filter', array: $steekproef, message: 'this is the sample aggregation');
        $this->assertArrayNotHasKey(key: 'guard', array: $steekproef);
    }
}
