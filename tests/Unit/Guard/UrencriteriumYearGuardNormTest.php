<?php

/**
 * UrencriteriumYearGuardNormTest — which hours norm applies to a taxpayer and the legal basis it cites.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Guard
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/zzp-urencriterium-tracker/tasks.md#task-14
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Guard;

use OCA\Shillinq\Guard\UrencriteriumYearGuard;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Covers OCA\Shillinq\Guard\UrencriteriumYearGuard: bepaalDoelNorm, bepaalNormGrondslag, bepaalDrempelStatus and bepaalGrotendeelsCriterium.
 */
final class UrencriteriumYearGuardNormTest extends TestCase {

	private UrencriteriumYearGuard $guard;

	protected function setUp(): void {
		$this->guard = new UrencriteriumYearGuard(new NullLogger());
	}

	public function testTheRegularNormAppliesWithoutASpecialCircumstance(): void {
		$this->assertSame(1225, $this->guard->bepaalDoelNorm([]));
		$this->assertSame(1225, $this->guard->bepaalDoelNorm(['arbeidsongeschikt' => false, 'meewerkendePartner' => false]));
	}

	public function testDisabilityGivesTheLowerNormEvenForAWorkingPartner(): void {
		$this->assertSame(800, $this->guard->bepaalDoelNorm(['arbeidsongeschikt' => true]));
		$this->assertSame(800, $this->guard->bepaalDoelNorm(['arbeidsongeschikt' => true, 'meewerkendePartner' => true]));
	}

	public function testAWorkingPartnerGivesTheMeewerkNorm(): void {
		$this->assertSame(525, $this->guard->bepaalDoelNorm(['meewerkendePartner' => true]));
	}

	public function testOnlyAStrictTrueCountsAsASpecialCircumstance(): void {
		$this->assertSame(1225, $this->guard->bepaalDoelNorm(['arbeidsongeschikt' => 'true', 'meewerkendePartner' => 1]));
	}

	public function testEachNormCitesItsOwnLegalBasis(): void {
		$this->assertSame('art. 3.6 lid 5 Wet IB 2001', $this->guard->bepaalNormGrondslag(800));
		$this->assertSame('art. 3.6 lid 1 Wet IB 2001 (meewerkaftrek)', $this->guard->bepaalNormGrondslag(525));
		$this->assertSame('art. 3.6 lid 1 Wet IB 2001', $this->guard->bepaalNormGrondslag(1225));
		$this->assertSame('art. 3.6 lid 1 Wet IB 2001', $this->guard->bepaalNormGrondslag(999));
	}

	public function testTheBasisOfANormPassesTheGuardThatChecksIt(): void {
		foreach ([800, 525, 1225] as $norm) {
			$year = ['purposeNorm' => $norm, 'normBasis' => $this->guard->bepaalNormGrondslag($norm)];
			$this->assertTrue($this->guard->validateOnSave($year), (string)$norm);
		}
	}

	public function testTheThresholdStatusFollowsTheHoursAndTheForecast(): void {
		$this->assertSame('ACHIEVED', $this->guard->bepaalDrempelStatus(1225.0, 0.0, 1225));
		$this->assertSame('ON_RATE', $this->guard->bepaalDrempelStatus(600.0, 1225.0, 1225));
		$this->assertSame('RISK', $this->guard->bepaalDrempelStatus(600.0, 980.0, 1225));
		$this->assertSame('CRITICAL', $this->guard->bepaalDrempelStatus(100.0, 979.0, 1225));
	}

	public function testTheMajorityOfWorkInTheEnterpriseIsStrictlyMoreThanHalf(): void {
		$this->assertSame('LARGELY_ENTERPRISE', $this->guard->bepaalGrotendeelsCriterium(1001.0, 1000.0));
		$this->assertSame('NON_LARGELY_ENTERPRISE', $this->guard->bepaalGrotendeelsCriterium(1000.0, 1000.0));
		$this->assertSame('NON_LARGELY_ENTERPRISE', $this->guard->bepaalGrotendeelsCriterium(500.0, 1500.0));
	}

	public function testWithoutEmploymentHoursTheMajorityTestDoesNotApply(): void {
		$this->assertSame('NON_APPLICABLE', $this->guard->bepaalGrotendeelsCriterium(1500.0, 0.0));
		$this->assertSame('NON_APPLICABLE', $this->guard->bepaalGrotendeelsCriterium(0.0, -5.0));
	}
}
