<?php

/**
 * Scenario tests for the DBA risk score.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Scenario
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Enums\DBAConstants;
use OCA\Shillinq\Guard\DBAScoreCalculator;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Proves the score scenarios of the dba-compliance-marker spec.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 *
 * @spec openspec/specs/dba-compliance-marker/spec.md
 */
class DbaScoringScenariosTest extends TestCase {

	/**
	 * Build the calculator.
	 *
	 * @return DBAScoreCalculator
	 */
	private function calculator(): DBAScoreCalculator {
		return new DBAScoreCalculator($this->createMock(LoggerInterface::class));
	}//end calculator()

	/**
	 * High gezagsverhouding score: daily instructions and team presence fill the gezag subtotal.
	 *
	 * @spec openspec/specs/dba-compliance-marker/spec.md#high-gezagsverhouding-score
	 *
	 * @return void
	 */
	public function testDailyInstructionsAndPresenceScoreHighAuthority(): void {
		$intake = [
			'authorityRelationship' => ['kwaInstructiesScore' => 10, 'kwaResultFreeScore' => 4, 'participatesInTeamMeetingScore' => 5],
			'personalLabour' => ['replaceableScore' => 8, 'replacementActualScore' => 8],
			'financialRisk' => ['invoiceFrequencyScore' => 5, 'paymentRiskScore' => 5, 'investmentOwnResourcesScore' => 4],
			'deliverooCriteria' => ['excluding' => true, 'durationRelationship' => '1_TO_2_YEAR'],
		];
		$calculator = $this->calculator();

		self::assertGreaterThan(15, $calculator->subtotalGezag($intake));
		self::assertLessThanOrEqual(20, $calculator->subtotalGezag($intake));

		$total = $calculator->computeTotal($intake);
		self::assertGreaterThanOrEqual(75, $total);
		self::assertSame('HIGH', DBAConstants::bandFromScore($total));
	}//end testDailyInstructionsAndPresenceScoreHighAuthority()

	/**
	 * Low score for a specialist with own clients and own marketing.
	 *
	 * @spec openspec/specs/dba-compliance-marker/spec.md#low-score-for-specialist-with-own-clients
	 *
	 * @return void
	 */
	public function testSpecialistWithOwnClientsScoresLow(): void {
		$intake = [
			'deliverooCriteria' => [
				'natureActivitiesSpecialist' => true,
				'ownCustomers' => true,
				'ownReclame' => true,
				'modelAgreementPresent' => true,
				'durationRelationship' => 'MINDER_DAN_3_MONTHS',
			],
		];
		$calculator = $this->calculator();

		self::assertLessThan(5, $calculator->subtotalDeliveroo($intake));

		$total = $calculator->computeTotal($intake);
		self::assertLessThan(25, $total);
		self::assertSame('LOW', DBAConstants::bandFromScore($total));
	}//end testSpecialistWithOwnClientsScoresLow()
}//end class
