<?php

/**
 * Profit Attribution Change
 *
 * One update of an innovatiebox profit attribution: the stored row, the data
 * that would be saved, and what differs between them.
 *
 * @category Listener
 * @package  OCA\Shillinq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-innovatiebox-administratie/spec.md#req-iba-008
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Listener;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * An update of a profit attribution, seen from the VSO lock.
 *
 * @spec openspec/specs/bookkeeping-innovatiebox-administratie/spec.md#req-iba-008
 */
final class ProfitAttributionChange {
	/**
	 * Construct the change.
	 *
	 * @param ObjectEntity         $subject The stored attribution.
	 * @param array<string, mixed> $before  Its data.
	 * @param array<string, mixed> $after   The data that would be saved.
	 */
	public function __construct(
		public readonly ObjectEntity $subject,
		private readonly array $before,
		private readonly array $after,
	) {
	}//end __construct()

	/**
	 * The fields the update changes.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/specs/bookkeeping-innovatiebox-administratie/spec.md#req-iba-008
	 */
	public function changedKeys(): array {
		$keys = array_unique(array_merge(array_keys($this->before), array_keys($this->after)));

		return array_values(array_filter($keys, fn (int|string $key): bool => ($this->before[$key] ?? null) !== ($this->after[$key] ?? null)));
	}//end changedKeys()

	/**
	 * Whether the update only signs the VSO: `vso_locked` goes from false to true and nothing else changes.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bookkeeping-innovatiebox-administratie/spec.md#req-iba-008
	 */
	public function isSigning(): bool {
		return $this->changedKeys() === ['vso_locked']
			&& ($this->before['vso_locked'] ?? false) === false
			&& ($this->after['vso_locked'] ?? false) === true;
	}//end isSigning()

	/**
	 * Whether the stored row is VSO-locked itself.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bookkeeping-innovatiebox-administratie/spec.md#req-iba-008
	 */
	public function wasLocked(): bool {
		return ($this->before['vso_locked'] ?? false) === true;
	}//end wasLocked()

	/**
	 * The administration of the attribution.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/bookkeeping-innovatiebox-administratie/spec.md#req-iba-008
	 */
	public function administrationId(): string {
		return (string)($this->before['administrationId'] ?? ($this->after['administrationId'] ?? ''));
	}//end administrationId()

	/**
	 * The fiscal year of the attribution.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/bookkeeping-innovatiebox-administratie/spec.md#req-iba-008
	 */
	public function year(): int {
		return (int)($this->before['financialYear'] ?? ($this->after['financialYear'] ?? 0));
	}//end year()

	/**
	 * The audit context of a refused attempt.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/bookkeeping-innovatiebox-administratie/spec.md#req-iba-008
	 */
	public function auditContext(): array {
		return [
			'administrationId' => $this->administrationId(),
			'financialYear' => $this->year(),
			'subject_schema' => 'IBProfitAttribution',
			'subject_id' => (string)$this->subject->getUuid(),
			'reason' => 'vso_locked',
			'details' => ['changed_keys' => $this->changedKeys()],
		];
	}//end auditContext()
}//end class
