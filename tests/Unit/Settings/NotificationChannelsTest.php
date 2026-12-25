<?php

/**
 * Every notification rule in shillinq's register files uses a channel OpenRegister knows.
 *
 * OpenRegister delivers a notification only on the channels in
 * `NotificationAnnotationValidator::VALID_CHANNELS`. A rule that names another
 * channel, such as the `in-app` several rules used to declare, is dropped
 * without an error, so nobody notices that the notification never appears.
 * This test reads every register file and checks the channels of every rule
 * under `x-openregister-notifications` and under a lifecycle's `notifications`.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Checks the channels of every notification rule in lib/Settings.
 *
 * @coversNothing Guards declarative register files, not a PHP class.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class NotificationChannelsTest extends TestCase {

	/**
	 * The channels OpenRegister delivers on (`NotificationAnnotationValidator::VALID_CHANNELS`).
	 */
	private const VALID_CHANNELS = ['nc-notification', 'email', 'activity', 'webhook', 'talk', 'web-push'];

	/**
	 * Channels outside that list that are known, as `file|rule|channel`, with the story that resolves them.
	 *
	 * Remove an entry when its rule is fixed; the test fails on an entry that no longer matches.
	 */
	private const KNOWN_EXCEPTIONS = [
		'register.d/bookings-sms-reminder-channel.json|BookingSmsReminderChannel.x-openregister-notifications.onBookingReminderDue|sms' => 'shillinq#4308',
		'shillinq_register.json|InventoryReorderRule.x-openregister-notifications.lowStockAlert|{alertChannel}' => 'shillinq#4308',
		'shillinq_register.json|InventoryReorderRule.x-openregister-notifications.spendingLimitExceeded|dashboard' => 'shillinq#4308',
	];

	/**
	 * Every channel outside OpenRegister's list is a recorded exception.
	 *
	 * @return void
	 */
	public function testEveryRuleUsesAChannelOpenRegisterKnows(): void {
		$unknown = [];
		foreach ($this->channels() as $entry) {
			if (in_array($entry['channel'], self::VALID_CHANNELS, true) === false) {
				$unknown[] = $entry['file'].'|'.$entry['rule'].'|'.$entry['channel'];
			}
		}

		$unrecorded = array_values(array_diff($unknown, array_keys(self::KNOWN_EXCEPTIONS)));
		self::assertSame([], $unrecorded, 'These notification rules name a channel OpenRegister does not deliver on.');

		$stale = array_values(array_diff(array_keys(self::KNOWN_EXCEPTIONS), $unknown));
		self::assertSame([], $stale, 'These recorded exceptions no longer occur; remove them.');
	}//end testEveryRuleUsesAChannelOpenRegisterKnows()

	/**
	 * The unknown `in-app` channel appears in no register file at all.
	 *
	 * @return void
	 */
	public function testNoRegisterFileNamesTheInAppChannel(): void {
		foreach ($this->files() as $name => $path) {
			self::assertStringNotContainsString('"in-app"', (string)file_get_contents($path), $name.' names the "in-app" channel; use "nc-notification".');
		}
	}//end testNoRegisterFileNamesTheInAppChannel()

	/**
	 * The test finds the rules it is meant to check.
	 *
	 * @return void
	 */
	public function testTheRulesAreFound(): void {
		self::assertGreaterThan(50, count($this->channels()));
	}//end testTheRulesAreFound()

	/**
	 * The register files, by their path under lib/Settings.
	 *
	 * @return array<string, string>
	 */
	private function files(): array {
		$root  = dirname(__DIR__, 3).'/lib/Settings/';
		$files = [];
		foreach (array_merge(glob($root.'*.json'), glob($root.'register.d/*.json')) as $path) {
			$files[substr($path, strlen($root))] = $path;
		}

		return $files;
	}//end files()

	/**
	 * Every channel of every notification rule, with its file and rule.
	 *
	 * @return list<array{file: string, rule: string, channel: string}>
	 */
	private function channels(): array {
		$found = [];
		foreach ($this->files() as $name => $path) {
			$register = json_decode((string)file_get_contents($path), true);
			foreach ((array)($register['components']['schemas'] ?? []) as $schemaName => $schema) {
				if (is_array($schema) === false) {
					continue;
				}

				$blocks = [
					'x-openregister-notifications' => ($schema['x-openregister-notifications'] ?? []),
					'x-openregister-lifecycle.notifications' => ($schema['x-openregister-lifecycle']['notifications'] ?? []),
				];
				foreach ($blocks as $blockName => $rules) {
					foreach ((array)$rules as $ruleName => $rule) {
						foreach ($this->ruleChannels(rule: $rule) as $channel) {
							$found[] = ['file' => $name, 'rule' => $schemaName.'.'.$blockName.'.'.$ruleName, 'channel' => $channel];
						}
					}
				}
			}
		}

		return $found;
	}//end channels()

	/**
	 * The channels one rule names, under `channels` or `channel`.
	 *
	 * @param mixed $rule The rule.
	 *
	 * @return list<string>
	 */
	private function ruleChannels(mixed $rule): array {
		if (is_array($rule) === false) {
			return [];
		}

		$channels = ($rule['channels'] ?? ($rule['channel'] ?? []));

		return array_values(array_map('strval', (array)$channels));
	}//end ruleChannels()
}//end class
