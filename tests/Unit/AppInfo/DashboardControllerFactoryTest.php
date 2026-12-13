<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\AppInfo;

use OCA\Shillinq\AppInfo\DashboardControllerFactory;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * The dashboard factory hands the settings plane to a controller that takes it.
 *
 * @spec openspec/changes/archive/2026-06-14-add-shillinq-gov-sector-mkb-advanced/specs/bookkeeping-rekenkamer-audit-pack/spec.md
 */
final class DashboardControllerFactoryTest extends TestCase {

	/**
	 * A container answering every id with a distinct object, recording what was asked.
	 *
	 * @param array<int, string> $failing Ids that throw.
	 *
	 * @return ContainerInterface
	 */
	private function container(array $failing = []): ContainerInterface {
		return new class ($failing) implements ContainerInterface {
			/** @var array<string, object> */
			public array $made = [];

			/**
			 * @param array<int, string> $failing Ids that throw.
			 */
			public function __construct(private array $failing) {
			}

			public function get(string $id): mixed {
				if (in_array($id, $this->failing, true) === true) {
					throw new \RuntimeException('no ' . $id);
				}

				return $this->made[$id] ??= new \ArrayObject(['id' => $id]);
			}

			public function has(string $id): bool {
				return true;
			}
		};
	}//end container()

	public function testControllerWithSettingsGetsTheAppsSettingsPlaneAndInitialState(): void {
		$c = $this->container();
		$controller = (new DashboardControllerFactory(
			controllerClass: FakeDashboardWithSettings::class,
			settingsClass: FakeSettingsPlane::class,
			servicesClass: FakeSettingsServices::class
		))->build(c: $c, appId: 'shillinq');

		self::assertInstanceOf(FakeDashboardWithSettings::class, $controller);
		self::assertSame('shillinq', $controller->appName);
		self::assertSame($c->get('OCP\\IRequest'), $controller->request);
		self::assertSame($c->get('OCP\\AppFramework\\Services\\IInitialState'), $controller->initialState);
		self::assertInstanceOf(FakeSettingsPlane::class, $controller->settings);
		self::assertSame('shillinq', $controller->settings->appId);
		self::assertSame($c, $controller->settings->services->container);
		self::assertSame($c->get('OCP\\IGroupManager'), $controller->settings->groupManager);
	}

	public function testOlderControllerKeepsTheTwoArgumentConstruction(): void {
		$controller = (new DashboardControllerFactory(
			controllerClass: FakeDashboardWithoutSettings::class,
			settingsClass: FakeSettingsPlane::class,
			servicesClass: FakeSettingsServices::class
		))->build(c: $this->container(), appId: 'shillinq');

		self::assertInstanceOf(FakeDashboardWithoutSettings::class, $controller);
		self::assertSame('shillinq', $controller->appName);
	}

	public function testSettingsPlaneThatCannotBeBuiltCostsOnlyTheToggles(): void {
		$controller = (new DashboardControllerFactory(
			controllerClass: FakeDashboardWithSettings::class,
			settingsClass: FakeSettingsPlane::class,
			servicesClass: FakeSettingsServices::class
		))->build(c: $this->container(failing: ['OCP\\IUserSession']), appId: 'shillinq');

		self::assertInstanceOf(FakeDashboardWithSettings::class, $controller);
		self::assertNull($controller->settings);
	}

	public function testMissingSettingsClassAlsoLeavesSettingsNull(): void {
		$controller = (new DashboardControllerFactory(
			controllerClass: FakeDashboardWithSettings::class,
			settingsClass: 'OCA\\Nowhere\\NoSettingsPlane',
			servicesClass: FakeSettingsServices::class
		))->build(c: $this->container(), appId: 'shillinq');

		self::assertNull($controller->settings);
	}

	public function testRekenkamerToggleIsDeclaredOffInTheRegisterAndTheManifest(): void {
		$root     = dirname(__DIR__, 3);
		$register = json_decode((string) file_get_contents($root . '/lib/Settings/register.d/add-shillinq-rekenkamer-audit-pack.json'), true);
		$manifest = json_decode((string) file_get_contents($root . '/src/manifest.json'), true);

		foreach (['register' => $register['features'] ?? [], 'manifest' => $manifest['features'] ?? []] as $where => $features) {
			$keyed = array_column($features, null, 'key');
			self::assertArrayHasKey('gov-rekenkamer', $keyed, $where);
			self::assertFalse($keyed['gov-rekenkamer']['default'], $where);
		}
	}
}

/**
 * A dashboard controller as openregister#15610 builds it.
 */
final class FakeDashboardWithSettings {
	public function __construct(
		public string $appName,
		public object $request,
		public ?object $publicPages = null,
		public ?object $initialState = null,
		public ?object $settings = null,
	) {
	}
}

/**
 * A dashboard controller from before openregister#15610.
 */
final class FakeDashboardWithoutSettings {
	public function __construct(
		public string $appName,
		public object $request,
	) {
	}
}

/**
 * The settings plane's platform bundle.
 */
final class FakeSettingsServices {
	public function __construct(
		public object $appConfig,
		public object $appManager,
		public ContainerInterface $container,
		public object $logger,
	) {
	}
}

/**
 * The settings plane.
 */
final class FakeSettingsPlane {
	public function __construct(
		public string $appId,
		public FakeSettingsServices $services,
		public object $groupManager,
		public object $userSession,
	) {
	}
}
