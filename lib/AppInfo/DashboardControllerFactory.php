<?php

/**
 * Dashboard Controller Factory
 *
 * Builds OpenRegister's generic dashboard controller for shillinq's page, with
 * the app's settings plane so the SPA receives its feature toggles.
 *
 * @category AppInfo
 * @package  OCA\Shillinq\AppInfo
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-14-add-shillinq-gov-sector-mkb-advanced/specs/bookkeeping-rekenkamer-audit-pack/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\AppInfo;

use Psr\Container\ContainerInterface;
use ReflectionClass;
use ReflectionParameter;

/**
 * Builds the generic dashboard controller that serves shillinq's SPA page.
 *
 * The nextcloud-vue CnAppRoot reads an admin's feature-toggle overrides from
 * initial state `features`, and OpenRegister's GenericDashboardController
 * provides that state only when it is handed the leaf's settings plane
 * (openregister#15610). shillinq keeps its own SettingsService, so it has no
 * settings plane in its container: this factory builds one for the app id.
 * Without it a toggle that defaults to off (`gov-rekenkamer`) could never be
 * switched on in the browser.
 *
 * Every OpenRegister class is named by string and checked before use, so an
 * OpenRegister whose controller does not take the settings plane yet keeps
 * the old two-argument construction, and a settings plane that cannot be
 * built costs only the toggles: the page still opens.
 *
 * @spec openspec/changes/archive/2026-06-14-add-shillinq-gov-sector-mkb-advanced/specs/bookkeeping-rekenkamer-audit-pack/spec.md
 */
final class DashboardControllerFactory {

	public const CONTROLLER_CLASS = 'OCA\\OpenRegister\\AppHost\\Controller\\GenericDashboardController';

	public const SETTINGS_CLASS = 'OCA\\OpenRegister\\AppHost\\Service\\AppHostSettingsService';

	public const SETTINGS_SERVICES_CLASS = 'OCA\\OpenRegister\\AppHost\\Service\\AppHostSettingsServices';

	/**
	 * Constructor.
	 *
	 * @param string $controllerClass The dashboard controller class.
	 * @param string $settingsClass The settings plane class.
	 * @param string $servicesClass The settings plane's platform bundle class.
	 */
	public function __construct(
		private readonly string $controllerClass = self::CONTROLLER_CLASS,
		private readonly string $settingsClass = self::SETTINGS_CLASS,
		private readonly string $servicesClass = self::SETTINGS_SERVICES_CLASS,
	) {
	}//end __construct()

	/**
	 * Build the dashboard controller for one app.
	 *
	 * @param ContainerInterface $c The app's container.
	 * @param string $appId The app id.
	 *
	 * @return object The controller.
	 *
	 * @spec openspec/changes/archive/2026-06-14-add-shillinq-gov-sector-mkb-advanced/specs/bookkeeping-rekenkamer-audit-pack/spec.md
	 */
	public function build(ContainerInterface $c, string $appId): object {
		$class = $this->controllerClass;
		$args  = [
			'appName' => $appId,
			'request' => $c->get('OCP\\IRequest'),
		];

		if ($this->controllerTakesSettings() === true) {
			$args['initialState'] = $c->get('OCP\\AppFramework\\Services\\IInitialState');
			$args['settings']     = $this->settingsPlane(c: $c, appId: $appId);
		}

		return new $class(...$args);
	}//end build()

	/**
	 * Whether the installed controller accepts the settings plane.
	 *
	 * @return bool
	 */
	private function controllerTakesSettings(): bool {
		if (class_exists($this->controllerClass) === false) {
			return false;
		}

		$constructor = (new ReflectionClass($this->controllerClass))->getConstructor();
		if ($constructor === null) {
			return false;
		}

		$names = array_map(
			static fn (ReflectionParameter $parameter): string => $parameter->getName(),
			$constructor->getParameters()
		);

		return in_array('settings', $names, true) === true && in_array('initialState', $names, true) === true;
	}//end controllerTakesSettings()

	/**
	 * The app's settings plane, or null when it cannot be built.
	 *
	 * @param ContainerInterface $c The app's container.
	 * @param string $appId The app id.
	 *
	 * @return object|null
	 */
	private function settingsPlane(ContainerInterface $c, string $appId): ?object {
		try {
			$services = $this->servicesClass;
			$settings = $this->settingsClass;
			return new $settings(
				appId: $appId,
				services: new $services(
					appConfig: $c->get('OCP\\IAppConfig'),
					appManager: $c->get('OCP\\App\\IAppManager'),
					container: $c,
					logger: $c->get('Psr\\Log\\LoggerInterface')
				),
				groupManager: $c->get('OCP\\IGroupManager'),
				userSession: $c->get('OCP\\IUserSession')
			);
		} catch (\Throwable) {
			return null;
		}
	}//end settingsPlane()

}//end class
