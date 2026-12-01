<?php

/**
 * Contract of TokenConfirmationRunner
 *
 * The public surface of TokenConfirmationRunner that other components call, so they depend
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
 * Contract of TokenConfirmationRunner.
 *
 * @category Kernel
 * @package  OCA\Shillinq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/shillinq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface TokenConfirmationRunnerInterface {

	/**
	 * Confirm the appointment of a validated token: on behalf of the user the
	 * token was issued for, or, when it names none, through a queued job.
	 *
	 * @param array<string,mixed> $token           The validated token record.
	 * @param string              $appointmentId   The appointment's business id.
	 * @param string              $appointmentUuid The appointment's object uuid.
	 * @param string              $confirmedAt     The confirmation time (ISO 8601).
	 *
	 * @return array{queued: bool, saved: mixed} The saved appointment, or queued.
	 *
	 * @throws \Throwable Whatever the transition throws: a refused check or guard, a state it cannot leave.
	 *
	 * @spec exclude Structural contract, no functional requirement.
	 */
	public function confirm(array $token, string $appointmentId, string $appointmentUuid, string $confirmedAt): array;
}//end interface
