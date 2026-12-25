<?php

/**
 * Standards Policy Service
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Resolves which accounting/reporting framework wins when an administration is
 * subject to several at once (REQ-ASP-003). An administrator declares the
 * applicable frameworks and their order of precedence via the
 * StandardsPolicyEditor settings page, persisted as a single StandardsPolicy
 * object (REQ-ASP-001/002). This service is the single seam future posting and
 * valuation logic consults: resolve(topic) returns the highest-precedence
 * enabled framework key for a conflict topic (revenue, leases, inventory,
 * development costs — see docs/standards/comparisons.md), or null when no
 * framework is enabled.
 *
 * The ranking logic lives in the pure, unit-tested resolveFromPolicy(); resolve()
 * loads the policy through the real OpenRegister ObjectService (ADR-022) and
 * delegates. Per the proposal this resolver is wired but NOT yet applied to any
 * real GL/valuation path — the topic argument is reserved for future per-topic
 * framework applicability.
 *
 * @category Service
 * @package  OCA\Shillinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/accounting-standards-policy/spec.md
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters, Squiz.PHP.DisallowInlineIf
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Kernel\Contracts\StandardsPolicyServiceInterface;
use Throwable;

/**
 * Resolves the precedence-winning accounting framework from the StandardsPolicy.
 */
class StandardsPolicyService implements StandardsPolicyServiceInterface {

	/**
	 * OpenRegister register slug the StandardsPolicy object lives in.
	 *
	 * @var string
	 */
	private const REGISTER_SLUG = 'shillinq';

	/**
	 * StandardsPolicy schema slug.
	 *
	 * @var string
	 */
	private const SCHEMA = 'StandardsPolicy';

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object service, injected per ADR-083.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
	) {

	}//end __construct()

	/**
	 * Resolve the highest-precedence enabled framework for a conflict topic.
	 *
	 * Loads the administration's StandardsPolicy (the default policy when
	 * $administrationId is null) and returns the winning framework key, or null
	 * when the policy is missing or has no enabled framework. The $topic argument
	 * is reserved for future per-topic applicability and does not yet narrow the
	 * result.
	 *
	 * @param string|null $topic Conflict topic (e.g. 'leases', 'revenue'); reserved.
	 * @param string|null $administrationId Optional administration scope.
	 *
	 * @return string|null The winning framework key, or null.
	 */
	public function resolve(?string $topic = null, ?string $administrationId = null): ?string {
		return $this->resolveFromPolicy($this->loadFrameworks($administrationId), $topic);
	}//end resolve()

	/**
	 * Pure ranking logic: pick the enabled framework with the lowest precedence.
	 *
	 * Disabled frameworks are ignored; ties break on the original order. Returns
	 * null when no framework is enabled. Side-effect free and fully unit-tested
	 * (REQ-ASP-003).
	 *
	 * @param array<int, array<string, mixed>> $frameworks The policy's frameworks[] list.
	 * @param string|null $topic Conflict topic; reserved for future use.
	 *
	 * @return string|null The winning framework key, or null.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $topic is explicitly
	 *     reserved for future use per its own docblock line above.
	 */
	public function resolveFromPolicy(array $frameworks, ?string $topic = null): ?string {
		$enabled = array_values(
			array_filter(
				$frameworks,
				static function ($framework): bool {
					return is_array($framework) === true
						&& ($framework['enabled'] ?? false) === true
						&& isset($framework['key']) === true
						&& is_string($framework['key']) === true;
				}
			)
		);

		if (empty($enabled) === true) {
			return null;
		}

		usort(
			$enabled,
			static function (array $left, array $right): int {
				return ((int)($left['precedence'] ?? PHP_INT_MAX)) <=> ((int)($right['precedence'] ?? PHP_INT_MAX));
			}
		);

		return (string)$enabled[0]['key'];
	}//end resolveFromPolicy()

	/**
	 * The administration's own policy: its object id and frameworks.
	 *
	 * @param string $administrationId The administration.
	 *
	 * @return array{id:?string,frameworks:array<int,array<string,mixed>>}
	 *
	 * @spec openspec/specs/accounting-standards-policy/spec.md#requirement-req-asp-002-administrator-can-declare-and-order-frameworks
	 */
	public function policyFor(string $administrationId): array {
		$policy = $this->findPolicy(administrationId: $administrationId);
		if ($policy === null) {
			return ['id' => null, 'frameworks' => []];
		}

		$frameworks = ($policy['frameworks'] ?? []);

		return [
			'id' => $this->policyId(policy: $policy),
			'frameworks' => is_array($frameworks) === true ? array_values($frameworks) : [],
		];
	}//end policyFor()

	/**
	 * Save the administration's frameworks, creating its policy on first save.
	 *
	 * The caller has checked that the user manages the administration.
	 *
	 * @param string $administrationId The administration.
	 * @param array<int,mixed> $frameworks The frameworks: `{key, enabled, precedence}` each.
	 *
	 * @return array{id:?string,frameworks:array<int,array<string,mixed>>}
	 *
	 * @throws InvalidArgumentException When an entry is malformed or a key repeats.
	 *
	 * @spec openspec/specs/accounting-standards-policy/spec.md#requirement-req-asp-002-administrator-can-declare-and-order-frameworks
	 */
	public function savePolicy(string $administrationId, array $frameworks): array {
		$clean = $this->normaliseFrameworks(frameworks: $frameworks);
		$existing = $this->findPolicy(administrationId: $administrationId);
		$payload = array_merge(
			($existing ?? ['name' => 'Accounting standards policy']),
			['administrationId' => $administrationId, 'frameworks' => $clean]
		);
		unset($payload['@self'], $payload['id']);

		$saved = $this->normalise(
			$this->objectService->saveObject(
				object: $payload,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: self::REGISTER_SLUG, schema: self::SCHEMA),
					uuid: $existing !== null ? $this->policyId(policy: $existing) : null
				),
				_rbac: false,
				_multitenancy: false
			)
		);

		return ['id' => $this->policyId(policy: $saved), 'frameworks' => $clean];
	}//end savePolicy()

	/**
	 * Validate and normalise a frameworks list.
	 *
	 * @param array<int,mixed> $frameworks The submitted entries.
	 *
	 * @return array<int,array{key:string,enabled:bool,precedence:int}>
	 *
	 * @throws InvalidArgumentException When an entry is malformed or a key repeats.
	 */
	private function normaliseFrameworks(array $frameworks): array {
		$clean = [];
		foreach ($frameworks as $entry) {
			if ($this->isValidFramework($entry) === false) {
				throw new InvalidArgumentException('Each framework needs a key, an enabled flag and a precedence of 0 or more.');
			}

			if (isset($clean[$entry['key']]) === true) {
				throw new InvalidArgumentException('A framework appears more than once.');
			}

			$clean[$entry['key']] = ['key' => $entry['key'], 'enabled' => $entry['enabled'], 'precedence' => $entry['precedence']];
		}

		return array_values($clean);
	}//end normaliseFrameworks()

	/**
	 * Whether one framework entry has a key, an enabled flag and a precedence of 0 or more.
	 *
	 * @param mixed $entry The entry.
	 *
	 * @return bool
	 */
	private function isValidFramework(mixed $entry): bool {
		if (is_array($entry) === false) {
			return false;
		}

		return is_string($entry['key'] ?? null) === true
			&& $entry['key'] !== ''
			&& is_bool($entry['enabled'] ?? null) === true
			&& is_int($entry['precedence'] ?? null) === true
			&& $entry['precedence'] >= 0;
	}//end isValidFramework()

	/**
	 * The stored policy object of one administration, or null.
	 *
	 * @param string $administrationId The administration.
	 *
	 * @return array<string,mixed>|null
	 */
	private function findPolicy(string $administrationId): ?array {
		if ($administrationId === '') {
			return null;
		}

		$rows = $this->objectService
			->setRegister(self::REGISTER_SLUG)
			->setSchema(self::SCHEMA)
			->findAll(['filters' => ['administrationId' => $administrationId], 'limit' => 1]);

		foreach ($rows as $row) {
			$policy = $this->normalise($row);
			if ($policy !== []) {
				return $policy;
			}
		}

		return null;
	}//end findPolicy()

	/**
	 * The object id of a stored policy.
	 *
	 * @param array<string,mixed> $policy The normalised policy object.
	 *
	 * @return string|null
	 */
	private function policyId(array $policy): ?string {
		$id = ($policy['@self']['id'] ?? ($policy['id'] ?? null));

		return is_scalar($id) === true && (string)$id !== '' ? (string)$id : null;
	}//end policyId()

	/**
	 * Load the StandardsPolicy frameworks[] list through the real ObjectService.
	 *
	 * Returns the frameworks of the first matching StandardsPolicy object, or an
	 * empty array when no policy exists (or OpenRegister is unavailable). Read
	 * via the fluent setRegister/setSchema/findAll API per ADR-022.
	 *
	 * @param string|null $administrationId Optional administration scope.
	 *
	 * @return array<int, array<string, mixed>> The frameworks list (possibly empty).
	 */
	private function loadFrameworks(?string $administrationId): array {
		try {
			$filters = $this->policyFilters(administrationId: $administrationId);

			$rows = $this->objectService
				->setRegister(self::REGISTER_SLUG)
				->setSchema(self::SCHEMA)
				->findAll(
					[
						'filters' => $filters,
						'limit' => 1,
					]
				);
		} catch (Throwable $e) {
			return [];
		}

		return $this->firstPolicyFrameworks(rows: $rows);
	}//end loadFrameworks()

	/**
	 * The StandardsPolicy filters, scoped to the administration when one is given.
	 *
	 * @param string|null $administrationId Optional administration scope.
	 *
	 * @return array<string, string>
	 */
	private function policyFilters(string|null $administrationId): array {
		$filters = [];
		if ($administrationId !== null) {
			$filters['administrationId'] = $administrationId;
		}

		return $filters;
	}//end policyFilters()

	/**
	 * The frameworks of the first policy row, or an empty list.
	 *
	 * @param mixed $rows The findAll() result.
	 *
	 * @return array<int, array<string, mixed>> The frameworks list (possibly empty).
	 */
	private function firstPolicyFrameworks(mixed $rows): array {
		if (empty($rows) === true) {
			return [];
		}

		$policy = $this->normalise($rows[0]);
		$frameworks = ($policy['frameworks'] ?? []);

		return is_array($frameworks) === true ? $frameworks : [];
	}//end firstPolicyFrameworks()

	/**
	 * Normalise an ObjectService row (ObjectEntity or array) to a plain array.
	 *
	 * @param mixed $row Raw row from ObjectService::findAll().
	 *
	 * @return array<string, mixed> The object as an associative array.
	 */
	private function normalise(mixed $row): array {
		if (is_array($row) === true) {
			return $row;
		}

		if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
			$serialised = $row->jsonSerialize();
			return is_array($serialised) === true ? $serialised : [];
		}

		if (is_object($row) === true) {
			return (array)$row;
		}

		return [];
	}//end normalise()
}//end class
