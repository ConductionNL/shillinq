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
use Psr\Log\LoggerInterface;

/**
 * Refuses a SepaMandate save whose reference another mandate of the same creditor already carries.
 *
 * Fail-closed: any unexpected error denies the save (CWE-863).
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
	 * @param LoggerInterface        $logger           Logger for the refusal reason.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly RegisterLocation $registerLocation,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether no other mandate of the creditor carries this mandate's reference.
	 *
	 * @param array<string, mixed> $mandate The SepaMandate being saved.
	 *
	 * @return bool True when the mandate may be saved.
	 *
	 * @spec openspec/specs/bookkeeping-sepa-direct-debit/spec.md
	 */
	public function validateOnSave(array $mandate): bool {
		try {
			return $this->isUnique(mandate: $mandate);
		} catch (\Throwable $e) {
			$this->logger->error(
				'MandateReferenceGuard: validateOnSave failed, denying save (fail-closed)',
				['exception' => $e->getMessage()]
			);
			return false;
		}
	}//end validateOnSave()

	/**
	 * Whether the reference is free for this creditor, ignoring the mandate itself.
	 *
	 * @param array<string, mixed> $mandate The SepaMandate being saved.
	 *
	 * @return bool
	 */
	private function isUnique(array $mandate): bool {
		$reference = trim((string)($mandate['mandateReference'] ?? ''));
		$creditor = trim((string)($mandate['creditorIdentifier'] ?? ''));
		if ($reference === '') {
			return true;
		}

		$ownId = (string)($mandate['id'] ?? '');
		$filters = ['mandateReference' => $reference, 'creditorIdentifier' => $creditor];
		$rows = $this->objectService
			->setRegister($this->registerLocation->getRegisterSlug())
			->setSchema('SepaMandate')
			->findAll(['filters' => $filters, 'limit' => self::READ_LIMIT]);
		foreach ($rows as $row) {
			$other = ObjectIdentifier::recordWithId(candidate: $row);
			if ($other === null || (string)$other['id'] === $ownId) {
				continue;
			}

			if ((string)($other['mandateReference'] ?? '') === $reference && (string)($other['creditorIdentifier'] ?? '') === $creditor) {
				$this->logger->info(self::DUPLICATE_REFERENCE . ': refusing save', ['reference' => $reference]);
				return false;
			}
		}

		return true;

	}//end isUnique()
}//end class
