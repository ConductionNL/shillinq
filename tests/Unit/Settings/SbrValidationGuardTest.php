<?php

/**
 * An SBR document is validated only when every account is mapped and the ledger balances.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-sbr-xbrl-reporting/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The register's declaration of the draft to validated transition of SBRDocumentType:
 * its guards, and the aggregations they read. OpenRegister runs the declaration;
 * this test pins what it says, so a guard cannot be dropped or pointed at a missing aggregation.
 */
final class SbrValidationGuardTest extends TestCase {

	/**
	 * The SBRDocumentType schema from the SBR fragment.
	 *
	 * @return array<string, mixed> The schema.
	 */
	private function schema(): array {
		$file     = __DIR__ . '/../../../lib/Settings/register.d/bookkeeping-sbr-xbrl-reporting.json';
		$fragment = json_decode((string) file_get_contents($file), true);
		self::assertIsArray($fragment);

		return $fragment['components']['schemas']['SBRDocumentType'];
	}//end schema()

	/**
	 * Validating a draft needs no unmapped account and a balanced ledger, and both guards read declared aggregations.
	 *
	 * @return void
	 */
	public function testValidatingNeedsFullMappingCoverageAndABalancedLedger(): void {
		$schema     = $this->schema();
		$validate   = $schema['x-openregister-lifecycle']['transitions']['validate'];
		$aggregates = $schema['x-openregister-aggregations'];

		self::assertSame(['draft', 'validated'], [$validate['from'], $validate['to']]);

		$guards = [];
		foreach ($validate['guards'] as $guard) {
			$guards[$guard['aggregation']] = [$guard['operator'], $guard['value']];
			self::assertArrayHasKey($guard['aggregation'], $aggregates, 'a guard reads an aggregation the schema does not declare');
			self::assertNotSame('', trim((string) $guard['errorMessage']));
		}

		self::assertSame(['unmappedAccountCount' => ['eq', 0], 'glBalanceDelta' => ['eq', 0]], $guards);

	}//end testValidatingNeedsFullMappingCoverageAndABalancedLedger()

	/**
	 * The unmapped count covers active accounts without an active mapping for the document's taxonomy version.
	 *
	 * @return void
	 */
	public function testTheUnmappedCountLooksForActiveAccountsWithoutAnActiveMappingForTheVersion(): void {
		$count = $this->schema()['x-openregister-aggregations']['unmappedAccountCount'];

		self::assertSame('Account', $count['source']);
		self::assertTrue($count['count']);
		self::assertSame('active', $count['filter']['status']);

		$missing = $count['filter']['_not_exists'];
		self::assertSame('XBRLMapping', $missing['schema']);
		self::assertSame(
			['sourceAccountId' => '@source.id', 'taxonomyVersion' => '@self.taxonomyVersion', 'status' => 'active'],
			$missing['match']
		);

	}//end testTheUnmappedCountLooksForActiveAccountsWithoutAnActiveMappingForTheVersion()

	/**
	 * A draft cannot be submitted: submit leaves only the validated state.
	 *
	 * @return void
	 */
	public function testOnlyAValidatedDocumentCanBeSubmitted(): void {
		$submit = $this->schema()['x-openregister-lifecycle']['transitions']['submit'];

		self::assertSame(['validated', 'submitted'], [$submit['from'], $submit['to']]);

	}//end testOnlyAValidatedDocumentCanBeSubmitted()
}//end class
