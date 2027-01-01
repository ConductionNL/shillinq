<?php

/**
 * KostenpostCategoryEnumTest — the expenseCategory enum holds every category the R&D regelingen allow.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-r-d-subsidies-mkb/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Reads the Kostenpost schema of lib/Settings/shillinq_register.json.
 */
final class KostenpostCategoryEnumTest extends TestCase {

	/**
	 * The categories each regeling allows, as the spec's table lists them (REQ-RDS-002).
	 */
	private const REGELINGEN = [
		'mit'        => ['personnel', 'materials', 'external-services', 'equipment-depreciation', 'other-direct'],
		'sbir'       => ['personnel', 'materials', 'equipment-depreciation', 'other-direct'],
		'eu-horizon' => ['personnel', 'subcontracting', 'other-direct', 'indirect-25-percent'],
		'efro'       => ['personnel', 'external-services', 'materials', 'equipment', 'other', 'indirect-flat-rate'],
		'react-eu'   => ['personnel', 'external-services', 'materials', 'equipment', 'other', 'indirect-flat-rate', 'green-recovery'],
	];

	/**
	 * The kostencategorie enum of the Kostenpost schema.
	 *
	 * @return array<int, string>
	 */
	private function enum(): array {
		$register = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/shillinq_register.json'), true, 512, JSON_THROW_ON_ERROR);
		return $register['components']['schemas']['Kostenpost']['properties']['expenseCategory']['enum'];
	}//end enum()

	/**
	 * The subsidyScheme enum of one schema.
	 *
	 * @param string $schema The schema name.
	 *
	 * @return array<int, string>
	 */
	private function schemes(string $schema): array {
		$register = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/shillinq_register.json'), true, 512, JSON_THROW_ON_ERROR);
		return $register['components']['schemas'][$schema]['properties']['subsidyScheme']['enum'];
	}//end schemes()

	/**
	 * A Subsidie can carry each regeling, and its Kostenpost carries the same set.
	 *
	 * @return void
	 */
	public function testSubsidieAndKostenpostCarryTheRegelingSet(): void {
		$expected = [...array_keys(self::REGELINGEN), 'other'];
		$this->assertEqualsCanonicalizing($expected, $this->schemes('Subsidie'));
		$this->assertEqualsCanonicalizing($expected, $this->schemes('Kostenpost'));
	}//end testSubsidieAndKostenpostCarryTheRegelingSet()

	/**
	 * Every category of every regeling is a value of the enum, so no regeling's category is refused for lack of a value.
	 *
	 * @return void
	 */
	public function testEveryRegelingCategoryIsAnEnumValue(): void {
		$enum = $this->enum();
		foreach (self::REGELINGEN as $regeling => $categories) {
			foreach ($categories as $category) {
				$this->assertContains($category, $enum, $regeling . ' category ' . $category);
			}
		}
	}//end testEveryRegelingCategoryIsAnEnumValue()

	/**
	 * The enum holds no category outside the union of the five regelingen.
	 *
	 * @return void
	 */
	public function testTheEnumHoldsNoCategoryNoRegelingAllows(): void {
		$union = array_unique(array_merge(...array_values(self::REGELINGEN)));
		$this->assertEqualsCanonicalizing($union, $this->enum());
	}//end testTheEnumHoldsNoCategoryNoRegelingAllows()
}//end class
