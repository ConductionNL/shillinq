<?php

/**
 * Scenarios of accounting-standards-policy that state the shape of the
 * StandardsPolicy schema and the absence of navigation for reference data.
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
 * @spec openspec/specs/accounting-standards-policy/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use PHPUnit\Framework\TestCase;

/**
 * One test per scenario, over the real register fragment and app files.
 */
final class StandardsPolicySchemaScenariosTest extends TestCase
{
    /**
     * The framework key enum of the StandardsPolicy schema.
     *
     * @return array<int,string>
     */
    private function frameworkKeys(): array
    {
        $fragment = json_decode(
            (string)file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/register.d/add-shillinq-accounting-standards-policy.json'),
            true,
            flags: JSON_THROW_ON_ERROR
        );

        return $fragment['components']['schemas']['StandardsPolicy']['properties']['frameworks']['items']['properties']['key']['enum'];
    }//end frameworkKeys()

    /**
     * Scenario: extended enum is accepted.
     *
     * @return void
     */
    public function testTheExtendedEnumAcceptsTheEuAndUsBases(): void
    {
        $keys = $this->frameworkKeys();

        foreach (['de-hgb', 'us-gasb'] as $key) {
            $this->assertContains($key, $keys, $key . ' is a framework key');
        }

        $this->assertSame(
            ['ifrs', 'ifrs-eu', 'dutch-gaap', 'de-hgb', 'fr-pcg', 'it-oic', 'es-pgc', 'dutch-tax', 'us-gaap', 'us-tax-basis', 'us-cash-basis', 'us-modified-cash', 'us-frf-smes', 'ipsas', 'bbv', 'us-gasb', 'us-fasab', 'esrs', 'ifrs-sustainability'],
            $keys,
            'the enum covers exactly the EU and US bases of accounting'
        );
        $this->assertSame($keys, array_values(array_unique($keys)), 'no key twice');
    }//end testTheExtendedEnumAcceptsTheEuAndUsBases()

    /**
     * Scenario: digital-compliance keys are NOT bases of accounting.
     *
     * @return void
     */
    public function testDigitalComplianceKeysAreNotBasesOfAccounting(): void
    {
        $keys = $this->frameworkKeys();

        foreach (['saf-t', 'vida', 'e-invoicing', 'vat'] as $obligation) {
            $this->assertNotContains($obligation, $keys, $obligation . ' is a ComplianceCatalogue obligation, not a ranked basis');
        }
    }//end testDigitalComplianceKeysAreNotBasesOfAccounting()

    /**
     * Scenario: no navigation is added for reference data.
     *
     * @return void
     */
    public function testNoNavigationIsAddedForReferenceData(): void
    {
        $root = dirname(__DIR__, 3);

        $info = simplexml_load_file($root . '/appinfo/info.xml');
        $this->assertNotFalse($info);
        $ids = [];
        foreach ($info->navigations->navigation as $navigation) {
            $ids[] = (string)$navigation->id;
        }

        $this->assertSame(['shillinq'], $ids, 'one app navigation, none for the rule corpus or the compliance catalogue');

        foreach (['/appinfo/routes.php', '/src/manifest.json'] as $file) {
            $this->assertDoesNotMatchRegularExpression('/compliance[-_ ]?catalogue|rule[-_ ]?catalogue/i', (string)file_get_contents($root . $file), $file . ' names no reference-data page');
        }

        foreach ((array)glob($root . '/lib/Controller/*.php') as $controller) {
            $this->assertDoesNotMatchRegularExpression('/ComplianceCatalogue|RuleCatalogue/', (string)file_get_contents($controller), basename($controller) . ' does not serve reference data');
        }
    }//end testNoNavigationIsAddedForReferenceData()
}//end class
