<?php

/**
 * Scenario tests for the "reviewer confirms no ..." scenarios of the
 * bookkeeping-bank-connectors, bookkeeping-document-attachment-integration
 * and bookkeeping-sbr-xbrl-reporting specs.
 *
 * Each scenario scans the codebase for something the app must delegate to
 * another app. This suite runs that scan, so reintroducing it fails the build.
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
 * @spec openspec/specs/bookkeeping-bank-connectors/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use PHPUnit\Framework\TestCase;

/**
 * Proves the app embeds no aggregator client, OAuth flow, poll job or proxy.
 */
class NoEmbeddedBankingCodeScenariosTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    /**
     * The PHP files under a directory, recursively.
     *
     * @param string $directory Path relative to the app root
     *
     * @return string[] Absolute file paths
     */
    private function phpFiles(string $directory): array
    {
        $files = [];
        $path  = self::ROOT . '/' . $directory;
        if (is_dir($path) === false) {
            return $files;
        }

        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path));
        foreach ($iterator as $file) {
            if ($file->isFile() === true && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }

    /**
     * Base names of the PHP files under a directory matching a pattern.
     *
     * @param string $directory Path relative to the app root
     * @param string $pattern   Regular expression for the base name
     *
     * @return string[] The matching base names
     */
    private function namedLike(string $directory, string $pattern): array
    {
        $found = [];
        foreach ($this->phpFiles(directory: $directory) as $file) {
            if (preg_match(pattern: $pattern, subject: basename($file)) === 1) {
                $found[] = basename($file);
            }
        }

        return $found;
    }

    /**
     * Scenario: Reviewer confirms no proxy controller.
     *
     * @return void
     */
    public function testNoAttachmentOrDocumentProxyController(): void
    {
        $this->assertSame(expected: [], actual: $this->namedLike(directory: 'lib/Controller', pattern: '/Attachment|Document.*Proxy/i'));
    }

    /**
     * Scenario: Reviewer confirms no custom XBRL service classes.
     *
     * @return void
     */
    public function testNoCustomXbrlSbrOrReportingServiceClasses(): void
    {
        $pattern = '/^(XBRL|SBR|Reporting)[^\/]*\.php$/';
        $this->assertSame(expected: [], actual: $this->namedLike(directory: 'lib/Service', pattern: $pattern));
    }

    /**
     * Scenario: Reviewer confirms no TimedJob for polling.
     *
     * @return void
     */
    public function testNoBankPollingJobExists(): void
    {
        $this->assertSame(expected: [], actual: $this->namedLike(directory: 'lib', pattern: '/^Bank.*Job\.php$/'));
    }

    /**
     * Scenario: Reviewer confirms no embedded OAuth flow.
     *
     * @return void
     */
    public function testNoOAuthLibraryIsRequiredOrImported(): void
    {
        $composer = json_decode(json: (string) file_get_contents(self::ROOT . '/composer.json'), associative: true);
        $required = array_merge(array_keys((array) ($composer['require'] ?? [])), array_keys((array) ($composer['require-dev'] ?? [])));
        $oauth    = array_values(array_filter($required, static fn (string $name): bool => str_contains($name, 'oauth')));
        $this->assertSame(expected: [], actual: $oauth, message: 'composer.json must not require an OAuth library');

        $imports = [];
        foreach ($this->phpFiles(directory: 'lib') as $file) {
            if (preg_match(pattern: '/^use\s+League\\\\OAuth2/m', subject: (string) file_get_contents($file)) === 1) {
                $imports[] = basename($file);
            }
        }

        $this->assertSame(expected: [], actual: $imports, message: 'no lib file may import an OAuth library');
    }

    /**
     * Scenario: Reviewer confirms no embedded aggregator client.
     *
     * @return void
     */
    public function testNoBankServiceEmbedsAnHttpClient(): void
    {
        $offending = [];
        $files     = array_merge(
            $this->phpFiles(directory: 'lib/Service/Bank'),
            $this->phpFiles(directory: 'lib/Service/Psd2'),
            $this->phpFiles(directory: 'lib/Service/Aggregator')
        );
        $pattern   = '/curl_init|Guzzle|Symfony\\\\Component\\\\HttpClient|IClientService/';
        foreach ($files as $file) {
            if (preg_match(pattern: $pattern, subject: (string) file_get_contents($file)) === 1) {
                $offending[] = basename($file);
            }
        }

        $this->assertSame(expected: [], actual: $offending);
    }

    /**
     * Scenario: Reviewer confirms no credentials in the schema.
     *
     * @return void
     */
    public function testBankConnectionSchemaCarriesNoCredentialField(): void
    {
        $properties = [];
        $iterator   = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT . '/lib/Settings'));
        foreach ($iterator as $file) {
            if ($file->isFile() === false || $file->getExtension() !== 'json') {
                continue;
            }

            $decoded = json_decode(json: (string) file_get_contents($file->getPathname()), associative: true);
            if (is_array($decoded) === true) {
                $this->collectBankConnectionProperties(node: $decoded, properties: $properties);
            }
        }

        $this->assertNotSame(expected: [], actual: $properties, message: 'the BankConnection schema must be found');
        $pattern     = '/secret|clientid|apikey|token/i';
        $credentials = array_values(
            array_filter($properties, static fn (string $name): bool => preg_match(pattern: $pattern, subject: $name) === 1)
        );
        $this->assertSame(expected: [], actual: $credentials);
    }

    /**
     * Collect the property names of every BankConnection schema in a decoded document.
     *
     * @param array<mixed> $node       The decoded node
     * @param string[]     $properties The names found so far, by reference
     *
     * @return void
     */
    private function collectBankConnectionProperties(array $node, array &$properties): void
    {
        foreach ($node as $key => $value) {
            if ($key === 'BankConnection' && is_array($value) === true && isset($value['properties']) === true) {
                $properties = array_merge($properties, array_keys((array) $value['properties']));
            }

            if (is_array($value) === true) {
                $this->collectBankConnectionProperties(node: $value, properties: $properties);
            }
        }
    }
}
