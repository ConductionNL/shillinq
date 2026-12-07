<?php

/**
 * Shillinq FilingNotConfiguredException
 *
 * Filing with Digipoort was asked for while no filing connection is
 * configured (integriq and its Digipoort connector are absent or dormant).
 * Not a conflict with the return's state: the service behind it is missing,
 * so the API answers 503 and names the cause.
 *
 * @category Lifecycle
 * @package  OCA\Shillinq\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-30-tax-digipoort-filing/tasks.md#task-3.2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Lifecycle;

use RuntimeException;

/**
 * The filing connection is not configured; the message names what is missing.
 *
 * @spec openspec/changes/archive/2026-11-30-tax-digipoort-filing/tasks.md#task-3.2
 */
class FilingNotConfiguredException extends RuntimeException {
}//end class
