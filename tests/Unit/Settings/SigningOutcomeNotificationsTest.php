<?php

/**
 * The signing and decision outcomes notify through declared rules on the mirror
 * fields, with the owner and the manage group as recipients and nl and en
 * subjects, and the signing classes dispatch nothing themselves.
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
 * @spec openspec/specs/shillinq-delegate-signing/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Reads the register fragments and the signing classes as shipped.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class SigningOutcomeNotificationsTest extends TestCase {

	/**
	 * The rules the spec names, by fragment, schema, rule and the mirror field and value that fire it.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string, 3: string, 4: string}> The cases.
	 */
	public static function rules(): array {
		$market  = 'bookkeeping-market-government-separation';
		$annual  = 'bookkeeping-titel-9-jaarrekening';
		$pension = 'bookkeeping-pension-ias19';

		return [
			'ACM report signed'          => [$market, 'ACMReport', 'signingStatusSigned', 'signingStatus', 'signed'],
			'ACM report declined'        => [$market, 'ACMReport', 'signingStatusDeclined', 'signingStatus', 'declined'],
			'ACM report approved'        => [$market, 'ACMReport', 'decisionOutcomeApproved', 'decisionOutcome', 'approved'],
			'ACM report rejected'        => [$market, 'ACMReport', 'decisionOutcomeRejected', 'decisionOutcome', 'rejected'],
			'Annual report adopted'      => [$annual, 'AnnualReport', 'adoptionApproved', 'decisionOutcome', 'approved'],
			'Annual report not adopted'  => [$annual, 'AnnualReport', 'adoptionRejected', 'decisionOutcome', 'rejected'],
			'Valuation approved'         => [$pension, 'ActuarialValuation', 'decisionApproved', 'decisionOutcome', 'approved'],
			'Valuation rejected'         => [$pension, 'ActuarialValuation', 'decisionRejected', 'decisionOutcome', 'rejected'],
		];
	}//end rules()

	/**
	 * A rule fires on the update that sets the mirror field, notifies the owner and the manage group, and has both subjects.
	 *
	 * @param string $fragment The register.d file, without extension.
	 * @param string $schema   The schema carrying the rule.
	 * @param string $rule     The rule's key.
	 * @param string $field    The mirror field its condition reads.
	 * @param string $value    The value that fires it.
	 *
	 * @spec openspec/specs/shillinq-delegate-signing/spec.md#scenario-finance-users-are-notified-when-the-outcome-arrives
	 *
	 * @return void
	 *
	 */
	#[DataProvider('rules')]
	public function testAnOutcomeNotifiesOwnerAndManagersInBothLanguages(
		string $fragment,
		string $schema,
		string $rule,
		string $field,
		string $value
	): void {
		$json     = file_get_contents(dirname(__DIR__, 3).'/lib/Settings/register.d/'.$fragment.'.json');
		$fragment = json_decode((string)$json, true, 512, JSON_THROW_ON_ERROR);
		$declared = $fragment['components']['schemas'][$schema]['x-openregister-notifications'][$rule];

		self::assertSame('updated', $declared['trigger']['type']);
		self::assertSame(['field' => $field, 'operator' => 'equals', 'value' => $value], $declared['trigger']['condition']);
		self::assertContains(['kind' => 'field', 'field' => 'owner'], $declared['recipients']);
		self::assertContains(['kind' => 'object-acl', 'permission' => 'manage'], $declared['recipients']);
		foreach (['nl', 'en'] as $language) {
			self::assertNotSame('', trim((string)($declared['subject'][$language] ?? '')), $schema.' '.$rule.' lacks an '.$language.' subject.');
		}
	}//end testAnOutcomeNotifiesOwnerAndManagersInBothLanguages()

	/**
	 * No class of the signing delegation sends a notification or a mail itself.
	 *
	 * @spec openspec/specs/shillinq-delegate-signing/spec.md#scenario-finance-users-are-notified-when-the-outcome-arrives
	 *
	 * @return void
	 */
	public function testTheSigningClassesDispatchNothing(): void {
		$files = glob(dirname(__DIR__, 3).'/lib/Service/Signing/*.php');
		self::assertIsArray($files);
		self::assertNotEmpty($files, 'The scan reads the signing classes.');
		foreach ($files as $file) {
			self::assertSame(
				0,
				preg_match('/INotificationManager|INotification\b|IMailer|->notify\(/', (string)file_get_contents($file)),
				basename($file).' must leave notifying to the register rules.'
			);
		}
	}//end testTheSigningClassesDispatchNothing()
}//end class
