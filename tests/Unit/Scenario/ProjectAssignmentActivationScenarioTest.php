<?php

/**
 * A planned project assignment can be activated, and hours may then reference it.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Scenario
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://shillinq.nl
 *
 * @spec openspec/specs/bookkeeping-consultancy-project-accounting/spec.md#scenario-a-planned-assignment-can-be-activated
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

final class ProjectAssignmentActivationScenarioTest extends TestCase {

	/**
	 * A planned assignment with the minimum field set, and the same assignment once active, both validate.
	 *
	 * @return void
	 */
	public function testAPlannedAssignmentAndItsActiveFormBothValidate(): void {
		$assignment = [
			'projectId'      => '6f9619ff-8b86-4011-b42d-00c04fc964ff',
			'personId'       => 'user-1',
			'rateCardId'     => 'rc-1',
			'recognisedRate' => 180,
			'startDate'      => '2026-01-15',
			'state'          => 'planned',
		];

		$this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'ProjectAssignment', object: $assignment));
		$this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'ProjectAssignment', object: ['state' => 'active'] + $assignment));
	}//end testAPlannedAssignmentAndItsActiveFormBothValidate()

	/**
	 * The lifecycle starts planned and its activate transition leads from planned to active.
	 *
	 * @return void
	 */
	public function testTheLifecycleActivatesAPlannedAssignment(): void {
		$lifecycle = RegisterSchema::schema(slug: 'ProjectAssignment')['x-openregister-lifecycle'];

		$this->assertSame(expected: 'state', actual: $lifecycle['field']);
		$this->assertSame(expected: 'planned', actual: $lifecycle['initialState']);
		$this->assertSame(expected: 'planned', actual: $lifecycle['transitions']['activate']['from']);
		$this->assertSame(expected: 'active', actual: $lifecycle['transitions']['activate']['to']);
		$this->assertArrayNotHasKey(key: 'requires', array: $lifecycle['transitions']['activate'], message: 'activation is not gated, the save succeeds');
	}//end testTheLifecycleActivatesAPlannedAssignment()

	/**
	 * A state outside the three declared ones is refused on save.
	 *
	 * @return void
	 */
	public function testAStateOutsideTheLifecycleIsRefused(): void {
		$errors = RegisterSchema::errors(
			slug: 'ProjectAssignment',
			object: [
				'projectId'      => '6f9619ff-8b86-4011-b42d-00c04fc964ff',
				'personId'       => 'user-1',
				'rateCardId'     => 'rc-1',
				'recognisedRate' => 180,
				'startDate'      => '2026-01-15',
				'state'          => 'paused',
			]
		);

		$this->assertNotSame(expected: [], actual: $errors);
	}//end testAStateOutsideTheLifecycleIsRefused()

}//end class
