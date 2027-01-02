<?php

/**
 * Unit tests for the structure of the documentation site: the canonical folders, the draft stubs, the Dutch
 * locale and the API documentation plugin the docs spec asks for (REQ-001 and the later docs requirements).
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Docs
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\Shillinq\Tests\Unit\Docs;

use PHPUnit\Framework\TestCase;

/**
 * Reads the docs folder and its Docusaurus configuration from the repository.
 */
class DocsSiteStructureTest extends TestCase {

	/**
	 * The absolute path of a file or folder under docs/.
	 *
	 * @param string $path The path below docs/.
	 *
	 * @return string
	 */
	private static function docs(string $path): string {
		return dirname(__DIR__, 3) . '/docs/' . $path;

	}//end docs()

	/**
	 * The user guide has its admin and user folders and the old tutorials folder is gone.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/docs/spec.md#scenario-user-navigates-user-guide-content
	 */
	public function testTheUserGuideReplacesTheTutorialsFolder(): void {
		$this->assertDirectoryExists(self::docs('user-guide/admin'));
		$this->assertDirectoryExists(self::docs('user-guide/user'));
		$this->assertDirectoryDoesNotExist(self::docs('tutorials'));

	}//end testTheUserGuideReplacesTheTutorialsFolder()

	/**
	 * The features index, the architecture page and the installation page sit where the spec puts them.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/docs/spec.md#scenario-features-page-is-reachable
	 * @spec openspec/specs/docs/spec.md#scenario-technical-architecture-is-reachable
	 */
	public function testTheCanonicalPagesExist(): void {
		$this->assertFileExists(self::docs('Features/index.md'));
		$this->assertFileExists(self::docs('Technical/architecture.md'));
		$this->assertFileExists(self::docs('installation.md'));

	}//end testTheCanonicalPagesExist()

	/**
	 * The use-cases stub is a draft, so the build skips it instead of failing on it.
	 *
	 * @return void
	 */
	public function testTheUseCasesStubIsADraft(): void {
		$this->assertFileExists(self::docs('Integrations/index.md'));
		$this->assertMatchesRegularExpression('/\A---\n(?:[^\n]*\n)*?draft: true\n/', (string)file_get_contents(self::docs('UseCases/index.md')));

	}//end testTheUseCasesStubIsADraft()

	/**
	 * The site is configured for English and Dutch.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/docs/spec.md#scenario-locale-config-includes-nl
	 */
	public function testTheLocaleListIncludesDutch(): void {
		$this->assertMatchesRegularExpression("/locales:\s*\[\s*'en',\s*'nl'\s*\]/", (string)file_get_contents(self::docs('docusaurus.config.js')));

	}//end testTheLocaleListIncludesDutch()

	/**
	 * The API documentation plugin is a dependency and the navbar links to it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/docs/spec.md#scenario-redocusaurus-is-installable
	 * @spec openspec/specs/docs/spec.md#scenario-navbar-contains-api-documentation-link
	 */
	public function testTheApiDocumentationPluginAndNavbarLinkAreDeclared(): void {
		$package = json_decode((string)file_get_contents(self::docs('package.json')), true, flags: JSON_THROW_ON_ERROR);
		$config  = (string)file_get_contents(self::docs('docusaurus.config.js'));

		$this->assertSame('^2.0.0', $package['dependencies']['redocusaurus']);
		$this->assertMatchesRegularExpression("/href:\s*'\/api',\s*label:\s*'API Documentation',\s*position:\s*'right'/", $config);

	}//end testTheApiDocumentationPluginAndNavbarLinkAreDeclared()
}//end class
