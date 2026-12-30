<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction b.v. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Every `{placeholder}` in a route URL must be a parameter of the action it names.
 *
 * Nextcloud binds a path segment to the controller argument of the SAME name. A
 * route `/api/dba/audit-report/{opdrachtId}` on an action that takes
 * `$assignmentId` never binds the id: the framework answers a bare, empty 400
 * before the app runs, so the action can never be called (found by a fleet scan
 * after stackiq#2703, 13 Dec 2026). The route table is evaluated, not grepped.
 *
 * @spec openspec/specs/dba-compliance-marker/spec.md
 */
class RoutePlaceholderBindingTest extends TestCase {
	/**
	 * Each route whose URL carries a placeholder, as [name, url, placeholders with a route default].
	 *
	 * A placeholder with a route `defaults` entry (the SPA catch-all `/{path}`) is
	 * a routing pattern only: it can never leave a required argument unbound.
	 *
	 * @return array<string, array{0: string, 1: string, 2: list<string>}>
	 */
	public static function routesWithPlaceholders(): array {
		$table = require __DIR__ . '/../../appinfo/routes.php';
		$cases = [];
		foreach (($table['routes'] ?? []) as $route) {
			if (preg_match('/\{\w+\}/', (string)$route['url']) !== 1) {
				continue;
			}

			$key = $route['name'] . ' ' . ($route['verb'] ?? 'GET') . ' ' . $route['url'];
			$cases[$key] = [(string)$route['name'], (string)$route['url'], array_keys($route['defaults'] ?? [])];
		}

		return $cases;
	}//end routesWithPlaceholders()

	/**
	 * The named action takes every placeholder of its URL as a parameter.
	 *
	 * @param string       $name     The route name, `controller#action`.
	 * @param string       $url      The route URL.
	 * @param list<string> $defaults Placeholders with a route default.
	 *
	 *
	 * @return void
	 */
	#[DataProvider('routesWithPlaceholders')]
	public function testEveryPlaceholderBindsToAParameter(string $name, string $url, array $defaults): void {
		[$controller, $action] = explode('#', $name);
		$class = 'OCA\\Shillinq\\Controller\\' . ucfirst($controller) . 'Controller';
		if (class_exists($class) === false) {
			// Shared actions (the SPA page, the store) are served by OpenRegister's
			// AppHost controllers, aliased in at boot; OpenRegister tests those.
			$this->markTestSkipped("$name: served by an aliased AppHost controller, not $class");
		}

		$this->assertTrue(method_exists($class, $action), "$name: action $class::$action exists");

		$params = array_map(
			static fn (\ReflectionParameter $p): string => $p->getName(),
			(new ReflectionMethod($class, $action))->getParameters()
		);
		preg_match_all('/\{(\w+)\}/', $url, $m);
		foreach (array_diff($m[1], $defaults) as $placeholder) {
			$this->assertContains(
				$placeholder,
				$params,
				"$name: {{$placeholder}} in $url is not a parameter of $action(" . implode(', ', $params) . ')'
			);
		}
	}//end testEveryPlaceholderBindsToAParameter()
}//end class
