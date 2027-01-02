<?php

/**
 * Contract of DeadlineGuard
 *
 * The public surface of DeadlineGuard that other components call, so they depend
 * on this contract instead of the implementation.
 *
 * @category  Kernel
 * @package   OCA\Shillinq\Kernel\Contracts
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/shillinq
 *
 * @spec exclude Structural contract, no functional requirement.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Kernel\Contracts;

/**
 * Contract of DeadlineGuard.
 *
 * @category Kernel
 * @package  OCA\Shillinq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/shillinq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface DeadlineGuardInterface {

	/**
	 * True iff the record may be published: it names a publication source and its bid deadline is in the future.
	 *
	 * @param string $recordId The record id (call-signature parity; unused).
	 * @param array<string,mixed>|null $object The record being transitioned.
	 *
	 * @return bool True when the record may be published.
	 *
	 * @spec openspec/changes/contract-management-tenders/specs/tender-management/spec.md
	 */
	public function canPublish(string $recordId, ?array $object = null): bool;

	/**
	 * True iff the award may become final: the standstill period, when there is one, has ended.
	 *
	 * @param string $recordId The record id (call-signature parity; unused).
	 * @param array<string,mixed>|null $object The record being transitioned.
	 *
	 * @return bool True when the award may be made final.
	 *
	 * @spec openspec/changes/contract-management-tenders/specs/tender-management/spec.md
	 */
	public function canAward(string $recordId, ?array $object = null): bool;

	/**
	 * True iff the bid may be admitted: a bid received on time, or a late bid that carries a written reason.
	 *
	 * @param string $recordId The record id (call-signature parity; unused).
	 * @param array<string,mixed>|null $object The record being transitioned.
	 *
	 * @return bool True when the bid may be admitted.
	 *
	 * @spec openspec/changes/contract-management-tenders/specs/tender-management/spec.md
	 */
	public function canAdmit(string $recordId, ?array $object = null): bool;
}//end interface
