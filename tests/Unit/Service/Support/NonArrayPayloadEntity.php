<?php

/**
 * An OpenRegister entity whose jsonSerialize() does not answer an array.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Support;

use OCA\OpenRegister\Contract\ObjectEntityInterface;

/**
 * jsonSerialize() is declared `mixed` by JsonSerializable, so a saved entity
 * may serialise to something other than an array; getObject() still answers
 * the payload.
 */
final class NonArrayPayloadEntity implements ObjectEntityInterface {

	/**
	 * Constructor.
	 *
	 * @param mixed               $serialized What jsonSerialize() answers.
	 * @param array<string,mixed> $object     What getObject() answers.
	 */
	public function __construct(
		private readonly mixed $serialized = null,
		private readonly array $object = [],
	) {
	}//end __construct()

	/**
	 * The serialised form.
	 *
	 * @return mixed
	 */
	public function jsonSerialize(): mixed {
		return $this->serialized;

	}//end jsonSerialize()

	/**
	 * The payload.
	 *
	 * @return array<string,mixed>
	 */
	public function getObject(): array {
		return $this->object;

	}//end getObject()

	/**
	 * No schema.
	 *
	 * @return string|null
	 */
	public function getSchema(): ?string {
		return null;

	}//end getSchema()

	/**
	 * No register.
	 *
	 * @return string|null
	 */
	public function getRegister(): ?string {
		return null;

	}//end getRegister()

	/**
	 * The payload's id.
	 *
	 * @return string|null
	 */
	public function getUuid(): ?string {
		$id = ($this->object['id'] ?? null);
		return $id === null ? null : (string)$id;

	}//end getUuid()

	/**
	 * No owner.
	 *
	 * @return string|null
	 */
	public function getOwner(): ?string {
		return null;

	}//end getOwner()

	/**
	 * No organisation.
	 *
	 * @return string|null
	 */
	public function getOrganisation(): ?string {
		return null;

	}//end getOrganisation()
}//end class
