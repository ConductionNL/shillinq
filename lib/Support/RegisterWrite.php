<?php

/**
 * Shillinq RegisterWrite
 *
 * Builds the OpenRegister write arguments (save options, deletion) for one
 * schema in one register, so callers do not each nest the value objects.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Support;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Factory for OpenRegister save and delete arguments in one register.
 *
 * @spec exclude infrastructure utility with no feature requirement of its own; it is
 *   exercised through the features that call it
 */
final class RegisterWrite {

	/**
	 * Constructor.
	 *
	 * @param string $register The register slug every argument targets.
	 */
	public function __construct(
		private readonly string $register,
	) {
	}//end __construct()

	/**
	 * Save options that target a schema in the register.
	 *
	 * @param string $schema The schema slug.
	 *
	 * @return ObjectSaveOptions
	 *
	 * @spec exclude infrastructure utility with no feature requirement of its own; it is
	 *   exercised through the features that call it
	 */
	public function saveOptions(string $schema): ObjectSaveOptions {
		return new ObjectSaveOptions(target: new ObjectFindTarget(register: $this->register, schema: $schema));
	}//end saveOptions()

	/**
	 * The deletion of one object of a schema in the register.
	 *
	 * @param string $uuid   The object id.
	 * @param string $schema The schema slug.
	 *
	 * @return ObjectDeletion
	 *
	 * @spec exclude infrastructure utility with no feature requirement of its own; it is
	 *   exercised through the features that call it
	 */
	public function deletion(string $uuid, string $schema): ObjectDeletion {
		return new ObjectDeletion(uuid: $uuid, target: new ObjectFindTarget(register: $this->register, schema: $schema));
	}//end deletion()
}//end class
