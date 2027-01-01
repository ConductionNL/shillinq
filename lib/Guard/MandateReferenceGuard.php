<?php

/**
 * Mandate Reference Guard
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ADR-031 exception-path save precondition for the SepaMandate schema: a mandate
 * reference is unique per creditor (REQ-SDD-001), which needs a read of the
 * creditor's other mandates and so cannot be declared as a schema rule.
 *
 * Referenced from the SepaMandate schema's x-openregister-lifecycle.preconditions.save in
 * lib/Settings/register.d/bookkeeping-sepa-direct-debit.json.
 *
 * @category Guard
 * @package  OCA\Shillinq\Guard
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-sepa-direct-debit/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Guard;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Util\ObjectIdentifier;

/**
 * Refuses a SepaMandate save whose reference another mandate of the same creditor already carries.
 *
 * @spec openspec/specs/bookkeeping-sepa-direct-debit/spec.md
 */
class MandateReferenceGuard {

	/**
	 * The error code of a duplicate mandate reference.
	 *
	 * @var string
	 */
	public const DUPLICATE_REFERENCE = 'sdd.mandate.reference.duplicate';

	/**
	 * The most mandates read for one reference.
	 *
	 * @var int
	 */
	private const READ_LIMIT = 50;

	/**
	 * Construct the guard.
	 *
	 * @param ObjectServiceInterface $objectService    OpenRegister's object service.
	 * @param RegisterLocation       $registerLocation Where the register lives.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly RegisterLocation $registerLocation,
	) {
	}//end __construct()

	/**
	 * Whether no other mandate of the creditor carries this mandate's reference.
	 *
	 * An error while reading the creditor's mandates propagates and so refuses the save.
	 *
	 * @param array<string, mixed> $mandate The SepaMandate being saved.
	 *
	 * @return bool True when the mandate may be saved.
	 *
	 * @spec openspec/specs/bookkeeping-sepa-direct-debit/spec.md
	 */
	public function validateOnSave(array $mandate): bool {
		$reference = trim((string)($mandate['mandateReference'] ?? ''));
		if ($reference === '') {
			return true;
		}

		$creditor = trim((string)($mandate['creditorIdentifier'] ?? ''));
		foreach ($this->sameReference(reference: $reference, creditor: $creditor) as $other) {
			if ((string)$other['id'] !== ObjectIdentifier::resolve(saved: $mandate)) {
				return false;
			}
		}

		return true;

	}//end validateOnSave()

	/**
	 * The stored mandates of the creditor that carry the reference.
	 *
	 * @param string $reference The mandate reference.
	 * @param string $creditor  The creditor identifier.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function sameReference(string $reference, string $creditor): array {
		$rows = $this->objectService
			->setRegister($this->registerLocation->getRegisterSlug())
			->setSchema('SepaMandate')
			->findAll(['filters' => ['mandateReference' => $reference, 'creditorIdentifier' => $creditor], 'limit' => self::READ_LIMIT]);
		$found = [];
		foreach ($rows as $row) {
			$record = ObjectIdentifier::recordWithId(candidate: $row);
			if ($record !== null) {
				$found[] = $record;
			}
		}

		return $found;

	}//end sameReference()
}//end class
