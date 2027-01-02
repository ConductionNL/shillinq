<?php

/**
 * Unit tests for the admin-only endpoints: a method that carries the admin setting attribute is never also opened
 * to ordinary users or to the public, so the framework middleware turns a non-admin caller away before the body runs.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/security-endpoint-guards/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Reflects over every controller of the app.
 */
final class AdminSettingEndpointsAreClosedToUsersTest extends TestCase {

	/**
	 * The controller classes of the app.
	 *
	 * @return array<int, class-string>
	 */
	private static function controllers(): array {
		$classes = [];
		foreach (glob(dirname(__DIR__, 3) . '/lib/Controller/*Controller.php') as $file) {
			$classes[] = 'OCA\\Shillinq\\Controller\\' . basename($file, '.php');
		}

		return $classes;

	}//end controllers()

	/**
	 * Every admin setting method is closed to ordinary users and to the public, and the app has some.
	 *
	 * @return void
	 */
	public function testNoAdminSettingMethodIsOpenedToUsersOrThePublic(): void {
		$guarded = 0;
		foreach (self::controllers() as $class) {
			$reflection = new ReflectionClass($class);
			$onClass    = $reflection->getAttributes(AuthorizedAdminSetting::class) !== [];
			foreach ($reflection->getMethods() as $method) {
				if ($method->class !== $class || $method->isPublic() === false) {
					continue;
				}

				if ($onClass === false && $method->getAttributes(AuthorizedAdminSetting::class) === []) {
					continue;
				}

				$guarded++;
				$name = $class . '::' . $method->getName();
				self::assertSame([], $method->getAttributes(NoAdminRequired::class), $name . ' is also NoAdminRequired');
				self::assertSame([], $method->getAttributes(PublicPage::class), $name . ' is also a PublicPage');
			}
		}

		self::assertGreaterThan(0, $guarded);

	}//end testNoAdminSettingMethodIsOpenedToUsersOrThePublic()

}//end class
