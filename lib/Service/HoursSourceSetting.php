<?php

/**
 * Hours source setting
 *
 * Says where one administration's statutory hour counts are read from: the
 * UrenRegistratie rows (the default) or the TimeEntry rows humaniq holds.
 *
 * @category Service
 * @package  OCA\Shillinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://shillinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/hours-to-humaniq/tasks.md#4-repoint-each-consumer-statutory-ones-last
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use OCP\IAppConfig;

/**
 * The per-administration choice of hours source, default UrenRegistratie.
 *
 * An administration moves to humaniq only by setting `hours_source_<administrationId>`
 * to `humaniq` after its two cutover comparisons have exited 0. Any other value,
 * an empty one or none keeps UrenRegistratie, so a typo never cuts a statutory
 * guard over by accident.
 *
 * @spec openspec/changes/hours-to-humaniq/tasks.md#4-repoint-each-consumer-statutory-ones-last
 */
class HoursSourceSetting {

	/**
	 * The source before the cutover.
	 *
	 * @var string
	 */
	public const REGISTERED = 'UrenRegistratie';

	/**
	 * The source after the cutover.
	 *
	 * @var string
	 */
	public const HUMANIQ = 'humaniq';

	/**
	 * Wire collaborators.
	 *
	 * @param IAppConfig $appConfig App config holding one key per administration.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * The source an administration's hours are read from.
	 *
	 * @param string $administrationId The administration.
	 *
	 * @return string `humaniq` or `UrenRegistratie`.
	 *
	 * @spec openspec/changes/hours-to-humaniq/tasks.md#4-repoint-each-consumer-statutory-ones-last
	 */
	public function sourceFor(string $administrationId): string {
		$id = trim($administrationId);
		if ($id === '') {
			return self::REGISTERED;
		}

		$value = $this->appConfig->getValueString(app: 'shillinq', key: 'hours_source_' . $id, default: self::REGISTERED);
		if ($value === self::HUMANIQ) {
			return self::HUMANIQ;
		}

		return self::REGISTERED;
	}//end sourceFor()
}//end class
