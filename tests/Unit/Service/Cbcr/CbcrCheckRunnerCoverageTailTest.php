<?php

/**
 * Coverage-tail tests for CbcrCheckRunner: a period without a year and a
 * blank register setting.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Cbcr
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

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\Shillinq\Tests\Unit\Service\Cbcr;

use OCA\Shillinq\Service\Cbcr\CbcrCheckRunner;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use OCA\Shillinq\Support\RegisterSlug;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * GIR records over an in-memory register with a blank register setting.
 */
#[CoversClass(\OCA\Shillinq\Service\Cbcr\CbcrCheckRunner::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectIdentifier::class)]
#[UsesClass(RegisterSlug::class)]
final class CbcrCheckRunnerCoverageTailTest extends TestCase {

	/**
	 * A period naming no four-digit year scopes the GIR records to FY0, and a
	 * blank register setting reads the shillinq register.
	 *
	 * @return void
	 */
	public function testAPeriodWithoutAYearIsFyZeroInTheShillinqRegister(): void {
		$store = new InMemoryObjectServiceStub(
			[
				'GroupEntityRegistry' => [['id' => 'ge-holding', 'entityName' => 'Holding']],
				'CbcrJurisdictionSummary' => [
					['id' => 's-0', 'ultimateParentEntity' => 'ge-holding', 'period' => 'FY0', 'jurisdiction' => 'nl'],
					['id' => 's-26', 'ultimateParentEntity' => 'ge-holding', 'period' => 'FY2026', 'jurisdiction' => 'de'],
				],
			]
		);
		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($key === 'register' ? '' : $default)
		);

		$records = (new CbcrCheckRunner($store, $appConfig))->girRecords(['ultimateParent' => 'ge-holding', 'period' => 'next year']);

		$this->assertSame(['NL'], $records['jurisdictions']);
		$this->assertSame('shillinq', $store->getCurrentRegisterEntity()?->getSlug());

	}//end testAPeriodWithoutAYearIsFyZeroInTheShillinqRegister()
}//end class
