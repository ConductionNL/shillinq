<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\AppInfo;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * No route in appinfo/routes.php is declared twice for one verb and URL.
 *
 * The router dispatches the first route whose verb and URL match, so a
 * second declaration of the same pair is dead: its controller method can
 * never be reached over HTTP, whatever its unit tests say. Until 10 Dec 2026
 * the four notification#* routes repeated bookingNotification#*'s URLs and
 * were never dispatched. Placeholder names do not matter to the router, so
 * `/api/bookings/{id}` and `/api/bookings/{bookingId}` are the same URL here.
 */
#[CoversClass(\OCA\Shillinq\AppInfo\Application::class)]
final class RouteShadowingTest extends TestCase {

	/**
	 * Every declared route as [name, verb, url], in declaration order.
	 *
	 * @return list<array{0:string,1:string,2:string}>
	 */
	private static function entries(): array {
		$path = __DIR__ . '/../../../appinfo/routes.php';
		self::assertFileExists($path);
		$source = (string)file_get_contents($path);

		$matches = [];
		preg_match_all(
			"/\[\s*'name'\s*=>\s*'([^']+)'\s*,\s*'url'\s*=>\s*'([^']+)'(?:\s*,\s*'verb'\s*=>\s*'([A-Z]+)')?/",
			$source,
			$matches,
			PREG_SET_ORDER
		);

		$out = [];
		foreach ($matches as $m) {
			$out[] = [$m[1], (($m[3] ?? '') !== '' ? $m[3] : 'GET'), $m[2]];
		}

		return $out;
	}//end entries()

	/**
	 * The same verb and URL is declared once.
	 *
	 * @return void
	 */
	public function testNoVerbAndUrlIsDeclaredTwice(): void {
		$first    = [];
		$shadowed = [];
		foreach (self::entries() as [$name, $verb, $url]) {
			$key = $verb . ' ' . (string)preg_replace('/\{[^}]+\}/', '{}', rtrim($url, '/'));
			if (isset($first[$key]) === true) {
				$shadowed[] = $name . ' (' . $key . ') is shadowed by ' . $first[$key];
				continue;
			}

			$first[$key] = $name;
		}

		self::assertSame([], $shadowed, 'A route declared after another with the same verb and URL is never dispatched');
	}//end testNoVerbAndUrlIsDeclaredTwice()

	/**
	 * The parser sees the whole table, so an empty result above means something.
	 *
	 * @return void
	 */
	public function testTheCheckReadsThePopulatedTable(): void {
		$source  = (string)file_get_contents(__DIR__ . '/../../../appinfo/routes.php');
		$entries = self::entries();

		self::assertGreaterThan(300, count($entries));
		self::assertSame(substr_count($source, "'name' =>"), count($entries), 'Every route entry is parsed');
		self::assertContains(['bookingNotification#getBookingTriggers', 'GET', '/api/bookings/{id}/notification-triggers'], $entries);
		self::assertContains(['bookingNotification#updateBookingTriggers', 'PATCH', '/api/bookings/{id}/notification-triggers'], $entries);
	}//end testTheCheckReadsThePopulatedTable()
}//end class
