<?php

/**
 * Scenarios of app-administration that compare the app's metadata files with
 * each other.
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
 * @spec openspec/specs/app-administration/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use PHPUnit\Framework\TestCase;

/**
 * One test per metadata scenario, over the real files.
 */
final class AppMetadataScenariosTest extends TestCase
{
    /**
     * The contents of a file under the app root.
     *
     * @param string $path The path under the app root.
     *
     * @return string
     */
    private function read(string $path): string
    {
        $content = file_get_contents(dirname(__DIR__, 3) . '/' . $path);
        $this->assertNotFalse($content, $path . ' is readable');

        return (string)$content;
    }//end read()

    /**
     * Scenario: Licence element agrees with every other licence declaration.
     *
     * @return void
     */
    public function testTheLicenceElementAgreesWithEveryOtherLicenceDeclaration(): void
    {
        $info = simplexml_load_string($this->read(path: 'appinfo/info.xml'));
        $this->assertNotFalse($info);
        $this->assertSame('EUPL-1.2', (string)$info->licence, 'info.xml <licence>');

        $this->assertStringContainsString('EUROPEAN UNION PUBLIC LICENCE v. 1.2', $this->read(path: 'LICENSE'));

        $composer = json_decode($this->read(path: 'composer.json'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('EUPL-1.2', $composer['license'], 'composer.json');

        $this->assertMatchesRegularExpression('/^legal:\R\s+license: EUPL-1\.2$/m', $this->read(path: 'publiccode.yml'), 'publiccode.yml');

        $config = json_decode($this->read(path: 'openspec/app-config.json'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('EUPL-1.2', $config['license'], 'openspec/app-config.json');

        foreach ($info->description as $description) {
            $this->assertMatchesRegularExpression('/EUPL-1\.2/', (string)$description, 'info.xml description (' . (string)$description['lang'] . ')');
        }

        $this->assertDoesNotMatchRegularExpression('/agpl/i', $this->read(path: 'appinfo/info.xml'), 'no leftover agpl declaration');
    }//end testTheLicenceElementAgreesWithEveryOtherLicenceDeclaration()
}//end class
