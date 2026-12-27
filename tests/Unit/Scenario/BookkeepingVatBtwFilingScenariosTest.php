<?php

/**
 * Scenario tests for the VatReturn schema scenarios of the BTW filing spec.
 *
 * Each test validates the payload a scenario names against the real merged
 * register schema, so a schema change that breaks the scenario fails here.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Scenario
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Proves the VatReturn schema accepts a draft quarter return and refuses one that misses a required field.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
class BookkeepingVatBtwFilingScenariosTest extends TestCase {

	/**
	 * A draft quarter return with the required fields of the merged schema.
	 *
	 * @return array<string,mixed>
	 */
	private function draftReturn(): array {
		return [
			'administrationId' => 'adm-1',
			'periodType'       => 'quarter',
			'periodYear'       => 2026,
			'periodStart'      => '2026-01-01',
			'periodEnd'        => '2026-03-31',
			'rubrieken'        => ['1a' => ['omzet' => 1000.0, 'btw' => 210.0]],
			'dueSalesTax'      => 210.0,
			'inputVat'         => 50.0,
			'payableOrRefund'  => 160.0,
			'state'            => 'draft',
		];
	}//end draftReturn()

	/**
	 * Scenario: A minimal draft return validates.
	 *
	 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md#scenario-a-minimal-draft-return-validates
	 *
	 * @return void
	 */
	public function testAMinimalDraftReturnValidates(): void {
		self::assertSame([], RegisterSchema::errors(slug: 'VatReturn', object: $this->draftReturn()));

		foreach (['administrationId', 'periodType', 'periodStart', 'periodEnd', 'rubrieken'] as $field) {
			$without = $this->draftReturn();
			unset($without[$field]);
			self::assertNotSame([], RegisterSchema::errors(slug: 'VatReturn', object: $without), 'a return without ' . $field . ' is refused');
		}
	}//end testAMinimalDraftReturnValidates()

	/**
	 * The state and period type are closed lists.
	 *
	 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md#scenario-a-minimal-draft-return-validates
	 *
	 * @return void
	 */
	public function testAnUnknownStateOrPeriodTypeIsRefused(): void {
		self::assertNotSame([], RegisterSchema::errors(slug: 'VatReturn', object: ['state' => 'bogus'] + $this->draftReturn()));
		self::assertNotSame([], RegisterSchema::errors(slug: 'VatReturn', object: ['periodType' => 'decade'] + $this->draftReturn()));
		self::assertSame([], RegisterSchema::errors(slug: 'VatReturn', object: ['periodType' => 'month'] + $this->draftReturn()));
	}//end testAnUnknownStateOrPeriodTypeIsRefused()

	/**
	 * Scenario: A submitted return without submittedAt is rejected (drift pinned).
	 *
	 * The submit transition guards the balance, not submittedAt, and the guard
	 * still reads field names the schema no longer has.
	 *
	 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md#scenario-a-submitted-return-without-submittedat-is-rejected
	 *
	 * @return void
	 */
	public function testTheSubmitTransitionGuardsTheBalanceNotSubmittedAt(): void {
		$schema = RegisterSchema::schema(slug: 'VatReturn');
		$submit = $schema['x-openregister-lifecycle']['transitions']['submit'];

		self::assertArrayHasKey('balanceCheck', $submit['preconditions']);
		self::assertStringNotContainsString('submittedAt', json_encode($submit['preconditions']));
		self::assertNotContains('submittedAt', $schema['required']);
	}//end testTheSubmitTransitionGuardsTheBalanceNotSubmittedAt()
}
