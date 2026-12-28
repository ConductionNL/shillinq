<?php

/**
 * WebpackBundleHygieneConfigTest — webpack.config.js keeps the bundle hygiene settings the spec requires.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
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
 * @spec openspec/specs/frontend-bundle-hygiene/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Reads webpack.config.js and package.json as text: no build runs.
 */
final class WebpackBundleHygieneConfigTest extends TestCase {

	/**
	 * The webpack config source.
	 *
	 * @return string
	 */
	private function config(): string {
		return (string)file_get_contents(dirname(__DIR__, 3) . '/webpack.config.js');
	}//end config()

	/**
	 * The text of one cacheGroup block of the config.
	 *
	 * @param string $name The cacheGroup key.
	 *
	 * @return string
	 */
	private function group(string $name): string {
		$this->assertSame(1, preg_match('/\t\t\t' . $name . ': \{(.*?)\n\t\t\t\},/s', $this->config(), $match), 'cacheGroup ' . $name . ' exists');
		return $match[1];
	}//end group()

	/**
	 * Source maps are fast in development and absent in production.
	 *
	 * @return void
	 */
	public function testSourceMapsAreCheapInDevAndOffInProduction(): void {
		$this->assertStringContainsString("webpackConfig.devtool = isDev ? 'cheap-source-map' : false", $this->config());
	}//end testSourceMapsAreCheapInDevAndOffInProduction()

	/**
	 * The shared framework groups only extract what two entries share and never hoist async chunks.
	 *
	 * @return void
	 */
	public function testSharedGroupsNeedTwoEntriesAndAreInitialOnly(): void {
		foreach (['ncVue', 'vendor'] as $name) {
			$group = $this->group($name);
			$this->assertMatchesRegularExpression('/\n\t\t\t\tminChunks: 2,/', $group, $name . ' needs two entries');
			$this->assertMatchesRegularExpression("/\n\t\t\t\tchunks: 'initial',/", $group, $name . ' is initial only');
		}
	}//end testSharedGroupsNeedTwoEntriesAndAreInitialOnly()

	/**
	 * The embeddable widget is excluded from chunk splitting by name, so it stays one script.
	 *
	 * @return void
	 */
	public function testTheWidgetBundleIsNeverSplit(): void {
		$this->assertStringContainsString("chunks: (chunk) => chunk.name !== 'widget',", $this->config());
	}//end testTheWidgetBundleIsNeverSplit()

	/**
	 * The dev-instance copy hook copies the whole js directory, so a new chunk needs no change to it.
	 *
	 * @return void
	 */
	public function testTheCopyHookCopiesTheWholeJsDirectory(): void {
		$package = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/package.json'), true, 512, JSON_THROW_ON_ERROR);
		foreach (['postbuild', 'postdev'] as $script) {
			$this->assertStringContainsString('cp -r js/. ../openregister/custom_apps/shillinq/js/', $package['scripts'][$script]);
		}
	}//end testTheCopyHookCopiesTheWholeJsDirectory()
}//end class
