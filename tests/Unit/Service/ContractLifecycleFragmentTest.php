<?php

/**
 * Unit tests for the contract-lifecycle-management register fragment.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/contract-lifecycle-management/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use PHPUnit\Framework\TestCase;

/**
 * Verifies the contract-lifecycle-management fragment is valid JSON, declares
 * the Contract + ContractObligation schemas with audit trails, the declarative
 * lifecycle (REQ-CLM-002), the renewalDecisionDate calculation (REQ-CLM-001),
 * and the canonical-dialect notification rules (REQ-CLM-004 / ADR-031).
 */
final class ContractLifecycleFragmentTest extends TestCase {

	/**
	 * Absolute path to the change fragment.
	 *
	 * @var string
	 */
	private string $fragmentPath = __DIR__ . '/../../../lib/Settings/register.d/contract-lifecycle-management.json';

	/**
	 * Decode the fragment JSON.
	 *
	 * @return array<mixed> The decoded fragment.
	 */
	private function load(): array {
		$data = json_decode((string)file_get_contents($this->fragmentPath), true);
		self::assertSame(JSON_ERROR_NONE, json_last_error(), json_last_error_msg());
		self::assertIsArray($data);
		return $data;
	}//end load()

	/**
	 * The fragment file is present and valid JSON with a schemas block.
	 *
	 * @return void
	 */
	public function testFragmentIsValidJson(): void {
		self::assertFileExists($this->fragmentPath);
		$data = $this->load();
		self::assertArrayHasKey('schemas', $data['components']);
	}//end testFragmentIsValidJson()

	/**
	 * Both schemas are declared with audit-trail enabled (REQ-CLM-001 / REQ-CLM-003).
	 *
	 * @return void
	 */
	public function testBothSchemasPresentWithAuditTrail(): void {
		$schemas = $this->load()['components']['schemas'];

		foreach (['Contract', 'ContractObligation'] as $name) {
			self::assertArrayHasKey($name, $schemas, "Fragment must declare $name");
			self::assertArrayHasKey('x-openregister-audit-trail', $schemas[$name], "$name must enable audit trail");
			self::assertTrue(
				$schemas[$name]['x-openregister-audit-trail']['enabled'],
				"$name audit trail must be enabled"
			);
		}
	}//end testBothSchemasPresentWithAuditTrail()

	/**
	 * The Contract lifecycle declares all states and key transitions (REQ-CLM-002).
	 *
	 * @return void
	 */
	public function testContractLifecycleStatesAndTransitions(): void {
		$contract = $this->load()['components']['schemas']['Contract'];
		$lifecycle = $contract['x-openregister-lifecycle'];

		self::assertSame('status', $lifecycle['field']);
		self::assertSame('draft', $lifecycle['initialState']);

		foreach (['draft', 'active', 'expiring', 'expired', 'renewed', 'terminated'] as $state) {
			self::assertArrayHasKey($state, $lifecycle['states'], "Lifecycle must declare state $state");
		}

		$transitions = $lifecycle['transitions'];
		foreach (['activate', 'markExpiring', 'expire', 'terminate', 'renew'] as $transition) {
			self::assertArrayHasKey($transition, $transitions, "Lifecycle must declare transition $transition");
		}

		// Activation + termination carry fail-closed PHP guards (REQ-CLM-002).
		self::assertStringContainsString(
			'ContractLifecycleGuard::canActivate',
			$transitions['activate']['requires']
		);
		self::assertStringContainsString(
			'ContractLifecycleGuard::requireTerminationReason',
			$transitions['terminate']['requires']
		);
	}//end testContractLifecycleStatesAndTransitions()

	/**
	 * renewalDecisionDate is declared as an x-openregister-calculations field (REQ-CLM-001).
	 *
	 * @return void
	 */
	public function testRenewalDecisionDateCalculation(): void {
		$contract = $this->load()['components']['schemas']['Contract'];

		self::assertArrayHasKey('x-openregister-calculations', $contract);
		self::assertArrayHasKey('renewalDecisionDate', $contract['x-openregister-calculations']);
		self::assertSame('date', $contract['x-openregister-calculations']['renewalDecisionDate']['type']);
		self::assertTrue($contract['x-openregister-calculations']['renewalDecisionDate']['materialise']);
		self::assertStringContainsString(
			'renewalTerms.noticePeriodDays',
			(string)json_encode($contract['x-openregister-calculations']['renewalDecisionDate']['expression'])
		);
		self::assertArrayHasKey('renewalDecisionDate', $contract['properties']);
	}//end testRenewalDecisionDateCalculation()

	/**
	 * The five notification rules use the canonical dialect (REQ-CLM-004 / ADR-031).
	 *
	 * Asserts trigger.type in {scheduled, updated}, a recipients array, and both
	 * nl + en subjects on each of the five rules across both schemas.
	 *
	 * @return void
	 */
	public function testNotificationRulesUseCanonicalDialect(): void {
		$schemas = $this->load()['components']['schemas'];

		$rules = array_merge(
			$schemas['Contract']['x-openregister-notifications'],
			$schemas['ContractObligation']['x-openregister-notifications']
		);

		$expected = [
			'renewalDecisionWindow',
			'expiredWithoutRenewal',
			'terminated',
			'obligationDeadline',
			'obligationOverdue',
		];
		foreach ($expected as $name) {
			self::assertArrayHasKey($name, $rules, "Notification rule $name must be declared");
		}

		foreach ($rules as $name => $rule) {
			self::assertArrayHasKey('trigger', $rule, "$name must declare a trigger");
			self::assertContains(
				$rule['trigger']['type'],
				['scheduled', 'updated'],
				"$name trigger.type must be scheduled or updated"
			);
			self::assertIsArray($rule['recipients'], "$name must declare a recipients array");
			self::assertNotEmpty($rule['recipients'], "$name recipients must be non-empty");
			self::assertArrayHasKey('subject', $rule, "$name must declare a subject");
			self::assertArrayHasKey('nl', $rule['subject'], "$name subject must have nl");
			self::assertArrayHasKey('en', $rule['subject'], "$name subject must have en");
		}
	}//end testNotificationRulesUseCanonicalDialect()

	/**
	 * The obligation deadline rule reads the register row's status and dueDate and the owner it notifies,
	 * never the linked Nextcloud task, so deleting the task cannot silence it (REQ-CLM-003).
	 *
	 * @return void
	 */
	public function testObligationDeadlineRuleReadsTheRegisterRowNotTheTask(): void {
		$rule  = $this->load()['components']['schemas']['ContractObligation']['x-openregister-notifications']['obligationDeadline'];
		$filter = $rule['trigger']['filter']['all'];

		self::assertSame('scheduled', $rule['trigger']['type']);
		self::assertSame(['status', 'dueDate'], array_column($filter, 'field'));
		self::assertSame(['done', 'waived'], $filter[0]['values']);
		self::assertSame('field', $rule['recipients'][0]['kind']);
		self::assertSame('responsible', $rule['recipients'][0]['field']);
		self::assertStringNotContainsString('taskUri', (string) json_encode($rule));
		self::assertStringNotContainsString('taskLinkStatus', (string) json_encode($rule));

	}//end testObligationDeadlineRuleReadsTheRegisterRowNotTheTask()

	/**
	 * The renewal decision rule reads the contract row, notifies the contract owner, and its subject
	 * is available in nl and en with only contract metadata in it (REQ-CLM-004).
	 *
	 * @return void
	 */
	public function testRenewalDecisionRuleNotifiesTheOwnerWithAMetadataOnlySubject(): void {
		$rule   = $this->load()['components']['schemas']['Contract']['x-openregister-notifications']['renewalDecisionWindow'];
		$filter = $rule['trigger']['filter']['all'];

		self::assertSame('scheduled', $rule['trigger']['type']);
		self::assertSame(['status', 'renewalDecisionDate'], array_column($filter, 'field'));
		self::assertSame(['renewed', 'terminated', 'expired'], $filter[0]['values']);
		self::assertSame('field', $rule['recipients'][0]['kind']);
		self::assertSame('contractOwner', $rule['recipients'][0]['field']);

		foreach (['nl', 'en'] as $language) {
			self::assertNotSame('', trim((string)$rule['subject'][$language]), "The $language subject must not be empty");
			preg_match_all('/\{\{\s*([A-Za-z0-9_.]+)\s*\}\}/', (string)$rule['subject'][$language], $placeholders);
			self::assertSame(
				['contractNumber', 'title', 'renewalDecisionDate'],
				$placeholders[1],
				"The $language subject may carry only the contract number, title and decision date"
			);
		}
	}//end testRenewalDecisionRuleNotifiesTheOwnerWithAMetadataOnlySubject()

	/**
	 * No legacy notification dialect (object.create / title / message) appears (gate-18).
	 *
	 * @return void
	 */
	public function testNoLegacyNotificationDialect(): void {
		$raw = (string)file_get_contents($this->fragmentPath);

		self::assertStringNotContainsString('object.create', $raw, 'Legacy object.create dialect must not appear');
		self::assertStringNotContainsString('object.update', $raw, 'Legacy object.update dialect must not appear');

		$schemas = $this->load()['components']['schemas'];
		$rules = array_merge(
			$schemas['Contract']['x-openregister-notifications'],
			$schemas['ContractObligation']['x-openregister-notifications']
		);
		foreach ($rules as $name => $rule) {
			self::assertArrayNotHasKey('title', $rule, "$name must not use the legacy title key");
			self::assertArrayNotHasKey('message', $rule, "$name must not use the legacy message key");
		}
	}//end testNoLegacyNotificationDialect()

	/**
	 * The spend rollup is honestly chained — no active aggregation rules target
	 * absent schemas; only a descriptive x-chained-aggregations note exists
	 * (REQ-CLM-006).
	 *
	 * @return void
	 */
	public function testSpendRollupIsHonestlyChained(): void {
		$contract = $this->load()['components']['schemas']['Contract'];

		self::assertArrayNotHasKey(
			'x-openregister-aggregations',
			$contract,
			'No active aggregation rules may target the unmerged PurchaseOrder/APInvoice/ARInvoice schemas'
		);
		self::assertArrayHasKey('x-chained-aggregations', $contract);
		self::assertArrayHasKey('committedSpend', $contract['x-chained-aggregations']);
		self::assertArrayHasKey('invoicedSpend', $contract['x-chained-aggregations']);
	}//end testSpendRollupIsHonestlyChained()

	/**
	 * No Party / Customer / Supplier schema is invented; counterparty is a field (REQ-CLM-001).
	 *
	 * @return void
	 */
	public function testNoCounterpartySchemaInvented(): void {
		$schemas = $this->load()['components']['schemas'];

		foreach (['Party', 'Customer', 'Supplier', 'Counterparty'] as $forbidden) {
			self::assertArrayNotHasKey($forbidden, $schemas, "No $forbidden schema may be declared");
		}

		self::assertArrayHasKey(
			'counterpartyReference',
			$schemas['Contract']['properties'],
			'Counterparty must be a contact-reference field'
		);
	}//end testNoCounterpartySchemaInvented()
}//end class
