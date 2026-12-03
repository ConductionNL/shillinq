<?php

/**
 * An IFactory that hands out shillinq's translator for one language, read from
 * the app's own l10n/<language>.json, as Nextcloud would.
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/portal-words-in-the-readers-language/specs/portal-contribution/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Portal;

use OCP\IL10N;
use OCP\L10N\IFactory;

/**
 * For a TestCase: builds the factory mock.
 */
trait CatalogueFactory {
	/**
	 * A factory whose shillinq translator reads `l10n/<language>.json`.
	 *
	 * @param string $language The catalogue to read, e.g. `nl` or `en`.
	 *
	 * @return IFactory The factory.
	 */
	private function catalogueFactory(string $language): IFactory {
		$path  = __DIR__ . '/../../../l10n/' . $language . '.json';
		$words = json_decode((string)file_get_contents($path), true, 512, JSON_THROW_ON_ERROR)['translations'];

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text): string => (is_string($words[$text] ?? null) === true ? $words[$text] : $text)
		);

		$factory = $this->createMock(IFactory::class);
		$factory->method('get')->willReturnCallback(
			static fn (string $app): IL10N => ($app === 'shillinq' ? $l10n : throw new \RuntimeException('not shillinq'))
		);

		return $factory;
	}//end catalogueFactory()
}//end class
