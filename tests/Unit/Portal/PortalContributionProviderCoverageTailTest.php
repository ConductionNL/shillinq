<?php

/**
 * Coverage-tail tests for PortalContributionProvider: a translator factory
 * that fails leaves the manifest in English.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Portal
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

namespace OCA\Shillinq\Tests\Unit\Portal;

use OCA\Shillinq\Portal\PortalContributionProvider;
use OCP\L10N\IFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The supplier manifest with a failing translator factory.
 */
#[CoversClass(\OCA\Shillinq\Portal\PortalContributionProvider::class)]
final class PortalContributionProviderCoverageTailTest extends TestCase {

	/**
	 * A failing factory is asked once and the manifest equals the untranslated one.
	 *
	 * @return void
	 */
	public function testAFailingTranslatorFactoryLeavesTheManifestInEnglish(): void {
		$factory = $this->createMock(IFactory::class);
		$factory->expects($this->once())
			->method('get')
			->with('shillinq')
			->willThrowException(new RuntimeException('no catalogue'));

		$english = (new PortalContributionProvider())->getContribution(['audience' => 'supplier']);
		$actual  = (new PortalContributionProvider(l10nFactory: $factory))->getContribution(['audience' => 'supplier']);

		$this->assertNotNull($actual);
		$this->assertSame($english, $actual);

	}//end testAFailingTranslatorFactoryLeavesTheManifestInEnglish()
}//end class
