<?php

/**
 * Unit tests for merging the register fragments' seed objects.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Checks that `components.objects` written as a list in some fragments and as a
 * map keyed by slug in others merges into one list holding every object
 * (shillinq#5565), and that the shipped fragments lose none of their objects.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class RegisterFragmentObjectsMergeTest extends TestCase {

	/**
	 * Invoke the private static SettingsService::deepMergeConfig().
	 *
	 * @param array<mixed> $base    Base config.
	 * @param array<mixed> $overlay Fragment.
	 *
	 * @return array<mixed> Merged config.
	 */
	private function merge(array $base, array $overlay): array {
		$m = new ReflectionMethod(SettingsService::class, 'deepMergeConfig');
		$m->setAccessible(true);
		return $m->invoke(null, $base, $overlay);
	}//end merge()

	/**
	 * A config holding only the given objects.
	 *
	 * @param array<mixed> $objects The objects, as a list or a keyed map.
	 *
	 * @return array<mixed>
	 */
	private function withObjects(array $objects): array {
		return ['components' => ['objects' => $objects]];
	}//end withObjects()

	/**
	 * The slugs of the merged objects, in order.
	 *
	 * @param array<mixed> $config The merged config.
	 *
	 * @return list<string>
	 */
	private function slugs(array $config): array {
		return array_map(
			static fn (array $object): string => $object['@self']['slug'],
			$config['components']['objects']
		);
	}//end slugs()

	/**
	 * A seed object with the given slug.
	 *
	 * @param string $slug The slug.
	 *
	 * @return array<mixed>
	 */
	private function seed(string $slug): array {
		return ['@self' => ['slug' => $slug], 'name' => $slug];
	}//end seed()

	/**
	 * A list, then a keyed map, then another list keeps all five objects in order.
	 *
	 * @return void
	 */
	public function testListMapListKeepsEveryObject(): void {
		$config = $this->withObjects([$this->seed('a'), $this->seed('b')]);
		$config = $this->merge($config, $this->withObjects(['c-key' => $this->seed('c')]));
		$config = $this->merge($config, $this->withObjects([$this->seed('d'), $this->seed('e')]));

		self::assertSame(['a', 'b', 'c', 'd', 'e'], $this->slugs($config));
		self::assertTrue(array_is_list($config['components']['objects']));
	}//end testListMapListKeepsEveryObject()

	/**
	 * A keyed map first, then a list, keeps both sides' objects.
	 *
	 * @return void
	 */
	public function testMapThenListKeepsEveryObject(): void {
		$config = $this->withObjects(['x-key' => $this->seed('x'), 'y-key' => $this->seed('y')]);
		$config = $this->merge($config, $this->withObjects([$this->seed('z')]));

		self::assertSame(['x', 'y', 'z'], $this->slugs($config));
	}//end testMapThenListKeepsEveryObject()

	/**
	 * Two keyed maps still union by key, so keyed sections such as schemas are unchanged.
	 *
	 * @return void
	 */
	public function testTwoMapsStillUnionByKey(): void {
		$base = ['components' => ['schemas' => ['A' => ['type' => 'object']]]];
		$merged = $this->merge($base, ['components' => ['schemas' => ['B' => ['type' => 'object']]]]);

		self::assertSame(['A', 'B'], array_keys($merged['components']['schemas']));
	}//end testTwoMapsStillUnionByKey()

	/**
	 * Merging every shipped fragment keeps as many objects as the fragments list.
	 *
	 * @return void
	 */
	public function testShippedFragmentsLoseNoObject(): void {
		$dir = __DIR__ . '/../../../lib/Settings/register.d';
		$files = glob($dir . '/*.json');
		sort($files);

		$config = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/shillinq_register.json'), true);
		$expected = count($config['components']['objects'] ?? []);
		foreach ($files as $file) {
			$fragment = json_decode((string)file_get_contents($file), true);
			$expected += count($fragment['components']['objects'] ?? []);
			$config = $this->merge($config, $fragment);
		}

		self::assertGreaterThan(0, $expected);
		self::assertCount($expected, $config['components']['objects']);
	}//end testShippedFragmentsLoseNoObject()
}//end class
