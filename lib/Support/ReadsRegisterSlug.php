<?php

/**
 * ReadsRegisterSlug (the configured register slug, for a class that holds an app config).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Support
 * @package  OCA\Shillinq\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec exclude infrastructure utility with no feature requirement of its own; it is
 *   exercised through the features that call it
 */

declare(strict_types=1);

namespace OCA\Shillinq\Support;

/**
 * The register slug for a class that holds `$this->appConfig` (IAppConfig).
 */
trait ReadsRegisterSlug {

	/**
	 * Return the configured register slug, falling back to 'shillinq'.
	 *
	 * @return string
	 */
	private function getRegisterSlug(): string {
		return RegisterSlug::fromConfig(config: $this->appConfig);
	}//end getRegisterSlug()
}//end trait
