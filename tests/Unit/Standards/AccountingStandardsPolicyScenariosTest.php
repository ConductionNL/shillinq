<?php

/**
 * Scenario proofs for accounting-standards-policy.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Standards
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/software/page/eupl
 *
 * @link https://shillinq.app
 *
 * @spec openspec/specs/accounting-standards-policy/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Standards;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Service\StandardsPolicyService;
use OCA\Shillinq\Standards\ComplianceCatalogue;
use PHPUnit\Framework\TestCase;

/**
 * Proves the key enum, the ranked save and the per-jurisdiction applicability.
 */
class AccountingStandardsPolicyScenariosTest extends TestCase {

	/**
	 * The StandardsPolicy framework key enum, read from the shipped register fragment.
	 *
	 * @return array<int,string>
	 */
	private function keyEnum(): array {
		$file = dirname(__DIR__, 3).'/lib/Settings/register.d/add-shillinq-accounting-standards-policy.json';
		$json = json_decode((string)file_get_contents($file), true);

		return $json['components']['schemas']['StandardsPolicy']['properties']['frameworks']['items']['properties']['key']['enum'];

	}//end keyEnum()

	/**
	 * A service over a fake store that records every saved body.
	 *
	 * @param array<int,array<string,mixed>> $saved Receives each saved body.
	 *
	 * @return StandardsPolicyService
	 */
	private function service(array &$saved): StandardsPolicyService {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('setRegister')->willReturnSelf();
		$objects->method('setSchema')->willReturnSelf();
		$objects->method('findAll')->willReturn([]);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()) use (&$saved): ObjectEntityInterface {
				$saved[] = $object;
				$entity = $this->createMock(ObjectEntityInterface::class);
				$entity->method('jsonSerialize')->willReturn(['@self' => ['id' => 'pol-1']] + $object);
				return $entity;
			}
		);

		return new StandardsPolicyService($objects);

	}//end service()

	/**
	 * A policy that enables de-hgb and us-gasb is accepted: both keys are in the schema enum
	 * and the resolver ranks them like any other.
	 *
	 * @return void
	 */
	public function testExtendedEnumIsAccepted(): void {
		$enum = $this->keyEnum();
		self::assertContains('de-hgb', $enum);
		self::assertContains('us-gasb', $enum);

		$saved = [];
		$service = $this->service($saved);
		$frameworks = [
			['key' => 'us-gasb', 'enabled' => true, 'precedence' => 2],
			['key' => 'de-hgb', 'enabled' => true, 'precedence' => 1],
		];
		$service->savePolicy('adm-a', $frameworks);

		self::assertCount(2, $saved[0]['frameworks']);
		self::assertSame('de-hgb', $service->resolveFromPolicy($frameworks));

	}//end testExtendedEnumIsAccepted()

	/**
	 * saf-t and vida are not bases of accounting: the enum refuses them.
	 *
	 * @return void
	 */
	public function testDigitalComplianceKeysAreNotBasesOfAccounting(): void {
		$enum = $this->keyEnum();
		self::assertNotContains('saf-t', $enum);
		self::assertNotContains('vida', $enum);
		self::assertSame(count($enum), count(array_unique($enum)));

	}//end testDigitalComplianceKeysAreNotBasesOfAccounting()

	/**
	 * Enabling IFRS and Dutch GAAP ranked IFRS first persists both enabled, IFRS at the lower
	 * precedence; reordering persists the swapped values.
	 *
	 * @return void
	 */
	public function testEnableRankAndReorderArePersisted(): void {
		$saved = [];
		$service = $this->service($saved);

		$service->savePolicy('adm-a', [
			['key' => 'ifrs', 'enabled' => true, 'precedence' => 1],
			['key' => 'dutch-gaap', 'enabled' => true, 'precedence' => 2],
		]);
		$first = array_column($saved[0]['frameworks'], null, 'key');
		self::assertTrue($first['ifrs']['enabled']);
		self::assertTrue($first['dutch-gaap']['enabled']);
		self::assertLessThan($first['dutch-gaap']['precedence'], $first['ifrs']['precedence']);

		$service->savePolicy('adm-a', [
			['key' => 'ifrs', 'enabled' => true, 'precedence' => 2],
			['key' => 'dutch-gaap', 'enabled' => true, 'precedence' => 1],
		]);
		$second = array_column($saved[1]['frameworks'], null, 'key');
		self::assertSame(2, $second['ifrs']['precedence']);
		self::assertSame(1, $second['dutch-gaap']['precedence']);

	}//end testEnableRankAndReorderArePersisted()

	/**
	 * applicableTo("DE") returns DE's own and EU-wide obligations together, with no other country or US entry
	 * (the spec names NL, which has no own entries in the catalogue yet, so that scenario stays unlinked).
	 *
	 * @return void
	 */
	public function testApplicabilityAddsEuWideToACountrysOwn(): void {
		$de = ComplianceCatalogue::applicableTo('DE');
		$juris = array_unique(array_column($de, 'jurisdiction'));
		sort($juris);

		self::assertContains('DE', $juris);
		self::assertContains('EU', $juris);
		self::assertSame([], array_values(array_diff($juris, ['DE', 'EU'])));

	}//end testApplicabilityAddsEuWideToACountrysOwn()

	/**
	 * The manifest has one page, a custom one, for the standards policy.
	 *
	 * @return void
	 */
	public function testTheStandardsPolicyHasOneScreenInTheManifest(): void {
		$manifest = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/src/manifest.json'), true, flags: JSON_THROW_ON_ERROR);
		$pages = array_values(array_filter($manifest['pages'], static fn (array $page): bool => ($page['component'] ?? '') === 'StandardsPolicyEditor'));

		self::assertCount(1, $pages);
		self::assertSame('custom', $pages[0]['type']);
		self::assertSame('/settings/accounting-standards', $pages[0]['route']);

	}//end testTheStandardsPolicyHasOneScreenInTheManifest()
}//end class
