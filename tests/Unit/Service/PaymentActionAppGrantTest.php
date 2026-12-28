<?php

/**
 * Unit tests for PaymentActionAppGrant.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/payment-request-app-caller/specs/object-payment-requests/spec.md (REQ-SOPR-010)
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\PaymentActionAppGrant;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * An app may act only when the admin-granted list names it for that action
 * and the app is enabled.
 *
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(\OCA\Shillinq\Service\PaymentActionAppGrant::class)]
final class PaymentActionAppGrantTest extends TestCase {

	/**
	 * A grant over the given stored config value and app-enabled answer.
	 *
	 * @param string $stored  The stored paymentActionApps JSON.
	 * @param bool   $enabled What isEnabledForAnyone() answers.
	 *
	 * @return PaymentActionAppGrant The grant.
	 */
	private function grant(string $stored, bool $enabled = true): PaymentActionAppGrant {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->with('shillinq', PaymentActionAppGrant::CONFIG_ACTION_APPS, '')->willReturn($stored);
		$apps = $this->createMock(IAppManager::class);
		$apps->method('isEnabledForAnyone')->willReturn($enabled);

		return new PaymentActionAppGrant(appConfig: $config, appManager: $apps);
	}//end grant()

	/**
	 * A listed, enabled app is allowed; disabled it is not.
	 *
	 * @return void
	 */
	public function testAListedEnabledAppIsAllowed(): void {
		$stored = '{"request.create":["dossiq"]}';

		self::assertTrue($this->grant($stored)->allows('dossiq', 'request.create'));
		self::assertFalse($this->grant($stored, enabled: false)->allows('dossiq', 'request.create'));
	}//end testAListedEnabledAppIsAllowed()

	/**
	 * A malformed app id, unreadable config, a non-list grant or an unlisted app is refused.
	 *
	 * @return void
	 */
	public function testEverythingElseIsRefused(): void {
		self::assertFalse($this->grant('{"request.create":["Dossiq"]}')->allows('Dossiq', 'request.create'), 'not an app id');
		self::assertFalse($this->grant('not json')->allows('dossiq', 'request.create'), 'unreadable config');
		self::assertFalse($this->grant('')->allows('dossiq', 'request.create'), 'nothing stored');
		self::assertFalse($this->grant('{"request.create":"dossiq"}')->allows('dossiq', 'request.create'), 'not a list');
		self::assertFalse($this->grant('{"request.create":["other"]}')->allows('dossiq', 'request.create'), 'not listed');
		self::assertFalse($this->grant('{"invoice.credit":["dossiq"]}')->allows('dossiq', 'request.create'), 'other action');
	}//end testEverythingElseIsRefused()
}//end class
