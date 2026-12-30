<?php

/**
 * Scenario tests for the AnalyticalDimension scenarios of bookkeeping-cost-centers-dimensions.
 *
 * Each test validates a dimension the way OpenRegister does on save, against
 * the merged register schema.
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
 * @spec openspec/specs/bookkeeping-cost-centers-dimensions/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * A custom dimension names its reference schema, a sub cost center names its
 * parent, and the enterprise-activity flag defaults to false.
 */
final class BookkeepingCostCentersDimensionsScenariosTest extends TestCase {

	/**
	 * A valid cost-center dimension payload.
	 *
	 * @param array<string,mixed> $override Fields to replace.
	 *
	 * @return array<string,mixed>
	 */
	private function dimension(array $override=[]): array {
		return array_merge(
			[
				'code'             => '100',
				'name'             => 'Operations',
				'dimensionType'    => 'cost-center',
				'administrationId' => 'adm-1',
				'lifecycleState'   => 'active',
			],
			$override
		);
	}//end dimension()

	/**
	 * Scenario: A custom dimension with a reference list.
	 *
	 * @return void
	 */
	public function testACustomDimensionWithAReferenceListNamesItsSchema(): void {
		$region = $this->dimension(
			[
				'code'            => 'REGION',
				'name'            => 'Region',
				'dimensionType'   => 'custom',
				'dataType'        => 'reference',
				'referenceSchema' => 'Region',
			]
		);
		$this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'AnalyticalDimension', object: $region));

		$unknownType = RegisterSchema::errors(slug: 'AnalyticalDimension', object: array_merge($region, ['dataType' => 'list']));
		$this->assertArrayHasKey(key: '/dataType', array: $unknownType);

		$schema = RegisterSchema::schema(slug: 'AnalyticalDimension');
		$this->assertContains(needle: 'custom', haystack: $schema['properties']['dimensionType']['enum']);
		$this->assertContains(needle: 'reference', haystack: $schema['properties']['dataType']['enum']);
		$this->assertSame(expected: 'string', actual: $schema['properties']['referenceSchema']['type']);
	}//end testACustomDimensionWithAReferenceListNamesItsSchema()

	/**
	 * Scenario: A sub cost center.
	 *
	 * @return void
	 */
	public function testASubCostCenterIsSavedWithItsParentCode(): void {
		$this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'AnalyticalDimension', object: $this->dimension()));

		$child = $this->dimension(['code' => '110', 'name' => 'Operations North', 'parentCode' => '100']);
		$this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'AnalyticalDimension', object: $child));

		$badParent = RegisterSchema::errors(slug: 'AnalyticalDimension', object: array_merge($child, ['parentCode' => 100]));
		$this->assertArrayHasKey(key: '/parentCode', array: $badParent);

		$schema = RegisterSchema::schema(slug: 'AnalyticalDimension');
		$this->assertArrayHasKey(key: 'parentCode', array: $schema['properties']);
		$this->assertSame(expected: 'parentCode', actual: $this->parentCodeInFormula(schema: $schema));
	}//end testASubCostCenterIsSavedWithItsParentCode()

	/**
	 * The calculation that rolls a child into its parent follows parentCode.
	 *
	 * @param array<string,mixed> $schema The AnalyticalDimension schema.
	 *
	 * @return string The self-relation the allocatedBudget formula descends, or ''.
	 */
	private function parentCodeInFormula(array $schema): string {
		$formula = $schema['x-openregister-calculations']['allocatedBudget']['formula'];
		if (str_contains(haystack: $formula, needle: '@children(parentCode)') === true) {
			return 'parentCode';
		}

		return '';
	}//end parentCodeInFormula()

	/**
	 * Scenario: A Vpb-liable activity.
	 *
	 * @return void
	 */
	public function testTheEnterpriseActivityFlagDefaultsToFalseAndAcceptsTrue(): void {
		$schema = RegisterSchema::schema(slug: 'AnalyticalDimension');
		$flag   = $schema['properties']['enterpriseActivity'];
		$this->assertSame(expected: 'boolean', actual: $flag['type']);
		$this->assertFalse(condition: $flag['default']);

		$activity = $this->dimension(['code' => '200', 'name' => 'Enterprise activity', 'enterpriseActivity' => true]);
		$this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'AnalyticalDimension', object: $activity));

		$notBoolean = RegisterSchema::errors(slug: 'AnalyticalDimension', object: array_merge($activity, ['enterpriseActivity' => 'yes']));
		$this->assertArrayHasKey(key: '/enterpriseActivity', array: $notBoolean);
	}//end testTheEnterpriseActivityFlagDefaultsToFalseAndAcceptsTrue()
}//end class
