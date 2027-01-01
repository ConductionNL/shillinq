<?php

/**
 * Scenario test for "Reviewer confirms no file blob in the register" of the
 * bookkeeping-journal-entries spec.
 *
 * A journal entry links its source document by URI (REQ-JE-006). This suite
 * reads the JournalEntry schema from every register file that declares it and
 * the journal controllers, so a property that would embed file content, or a
 * journal endpoint that takes an upload, fails the build.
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
 * @spec openspec/specs/bookkeeping-journal-entries/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use PHPUnit\Framework\TestCase;

/**
 * Proves the JournalEntry schema holds no file content and no journal endpoint takes an upload.
 */
class JournalEntryNoBlobScenarioTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    /**
     * The JournalEntry properties of every register file, keyed by "file#property".
     *
     * @return array<string,array<string,mixed>>
     */
    private function journalEntryProperties(): array
    {
        $fragments = glob(self::ROOT . '/lib/Settings/register.d/*.json');
        if ($fragments === false) {
            $fragments = [];
        }

        $files      = array_merge([self::ROOT . '/lib/Settings/shillinq_register.json'], $fragments);
        $properties = [];
        foreach ($files as $file) {
            $register = json_decode((string) file_get_contents($file), true);
            $schema   = $register['components']['schemas']['JournalEntry']['properties'] ?? [];
            foreach ($schema as $name => $definition) {
                $properties[basename($file) . '#' . $name] = (array) $definition;
            }
        }

        return $properties;
    }

    /**
     * The properties among the given ones that would hold file content.
     *
     * @param array<string,array<string,mixed>> $properties Properties keyed by "file#property".
     *
     * @return string[] The keys of the properties that would embed a file
     */
    private function blobProperties(array $properties): array
    {
        $found = [];
        foreach ($properties as $key => $definition) {
            $format   = strtolower((string) ($definition['format'] ?? ''));
            $encoding = strtolower((string) ($definition['contentEncoding'] ?? ''));
            $encoded  = in_array($format, ['binary', 'byte', 'base64'], true) || $encoding !== '' || isset($definition['contentMediaType']) === true;
            $numeric  = in_array(($definition['items']['type'] ?? ''), ['integer', 'number'], true);
            $bytes    = (($definition['type'] ?? '') === 'array') && $numeric === true && stripos((string) $key, 'byte') !== false;
            if ($encoded === true || $bytes === true) {
                $found[] = $key;
            }
        }

        return $found;
    }

    /**
     * Scenario: Reviewer confirms no file blob in the register. The schema
     * links the source document by URI and declares no binary, byte or base64
     * field in any register file.
     *
     * @return void
     *
     * @spec openspec/specs/bookkeeping-journal-entries/spec.md#scenario-reviewer-confirms-no-file-blob-in-the-register
     */
    public function testTheJournalEntrySchemaHoldsNoFileContent(): void
    {
        $properties = $this->journalEntryProperties();

        $this->assertArrayHasKey(key: 'add-shillinq-bookkeeping-foundation.json#sourceDocumentUri', array: $properties);
        $this->assertSame(expected: 'uri', actual: $properties['add-shillinq-bookkeeping-foundation.json#sourceDocumentUri']['format'] ?? null);
        $this->assertSame(expected: [], actual: $this->blobProperties(properties: $properties));
    }

    /**
     * The scan finds an embedded file, so the scenario test can fail.
     *
     * @return void
     */
    public function testTheScanFindsAnEmbeddedFile(): void
    {
        $found = $this->blobProperties(
            properties: [
                'x.json#sourceDocumentUri' => ['type' => 'string', 'format' => 'uri'],
                'x.json#pdf'               => ['type' => 'string', 'format' => 'binary'],
                'x.json#scan'              => ['type' => 'string', 'contentEncoding' => 'base64'],
                'x.json#rawBytes'          => ['type' => 'array', 'items' => ['type' => 'integer']],
            ]
        );

        $this->assertSame(expected: ['x.json#pdf', 'x.json#scan', 'x.json#rawBytes'], actual: $found);
    }

    /**
     * Scenario: Reviewer confirms no file blob in the register. No controller
     * that handles journal entries reads an uploaded file: journal entries are
     * written through OpenRegister, and the import controllers that take an
     * upload never write one.
     *
     * @return void
     *
     * @spec openspec/specs/bookkeeping-journal-entries/spec.md#scenario-reviewer-confirms-no-file-blob-in-the-register
     */
    public function testNoJournalControllerTakesAnUpload(): void
    {
        $found = [];
        $controllers = glob(self::ROOT . '/lib/Controller/*.php');
        if ($controllers === false) {
            $controllers = [];
        }

        foreach ($controllers as $file) {
            $source  = (string) file_get_contents($file);
            $journal = preg_match('/JournalEntry|journal-entr|journalEntr/i', $source) === 1;
            if ($journal === true && preg_match('/getUploadedFile|multipart\/form-data|\$_FILES/', $source) === 1) {
                $found[] = basename($file);
            }
        }

        $this->assertSame(expected: [], actual: $found);
    }
}
