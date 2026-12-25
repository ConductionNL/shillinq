<?php

/**
 * Signed contract billing job test
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/recurring-invoicing/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\BackgroundJob;

use OCA\OpenRegister\Service\Deferral\DeferredListenerContext;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\Shillinq\BackgroundJob\SignedContractBillingJob;
use OCA\Shillinq\Service\Billing\ContractSigningBiller;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * Every buffered contract is billed by uuid; one failure does not stop the rest.
 */
final class SignedContractBillingJobTest extends TestCase {

	/**
	 * Each entry's uuid reaches the biller, also after one of them fails.
	 *
	 * @return void
	 */
	public function testBillsEveryEntryFailSoft(): void {
		$billed = [];
		$biller = $this->createMock(ContractSigningBiller::class);
		$biller->method('billByUuid')->willReturnCallback(
			static function (string $uuid) use (&$billed): void {
				$billed[] = $uuid;
				if ($uuid === 'a') {
					throw new RuntimeException('boom');
				}
			}
		);

		$job = new SignedContractBillingJob(
			$this->createMock(ITimeFactory::class),
			$this->createMock(IUserSession::class),
			$this->createMock(IUserManager::class),
			$this->createMock(OrganisationService::class),
			new NullLogger(),
			$biller
		);
		$job->runForTest(new DeferredListenerContext(userId: 'alice', orgUuid: null, entries: [['uuid' => 'a'], ['uuid' => 'b'], []]));

		$this->assertSame(['a', 'b', ''], $billed);
	}//end testBillsEveryEntryFailSoft()
}//end class
