<?php

/**
 * Renew Contract Action
 *
 * Runs on the Contract renew transition (REQ-CLM-002): creates the successor
 * draft and links the two records.
 *
 * @category Lifecycle
 * @package  OCA\Shillinq\Lifecycle\Action
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/contract-lifecycle-management/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Lifecycle\Action;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Lifecycle\LifecycleActionContext;
use OCA\OpenRegister\Lifecycle\LifecycleActionInterface;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * Create the successor draft of a renewed contract and point both records at each other.
 *
 * The successor carries the contract's parties, owner, terms and bookkeeping
 * fields forward, starts the day after the predecessor ends and runs for
 * renewalTerms.renewalTermMonths. Its contract number is the predecessor's
 * with a `-R<n>` renewal suffix; it is a draft, so the operator can change it
 * before activation. A contract that already names a successor gets no second one.
 *
 * @spec openspec/specs/contract-lifecycle-management/spec.md
 */
class RenewContractAction implements LifecycleActionInterface {

	/**
	 * The fields the successor draft takes over unchanged.
	 */
	public const CARRIED_FIELDS = [
		'title',
		'description',
		'contractType',
		'direction',
		'counterpartyReference',
		'contractOwner',
		'renewalTerms',
		'currency',
		'costCenter',
		'dimensions',
		'tags',
		'administrationId',
		'specializationReference',
	];

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService    Saves the successor.
	 * @param RegisterLocation       $registerLocation Shillinq's register.
	 * @param ITimeFactory           $time             The clock, for a contract without an end date.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly RegisterLocation $registerLocation,
		private readonly ITimeFactory $time,
	) {
	}//end __construct()

	/**
	 * Return the renewed contract, naming the successor draft it just created.
	 *
	 * @param LifecycleActionContext $context The renew transition; its objectData is the contract, now `renewed`.
	 *
	 * @return array<string, mixed> The contract to save.
	 *
	 * @spec openspec/specs/contract-lifecycle-management/spec.md
	 */
	public function execute(LifecycleActionContext $context): array {
		$contract = $context->objectData;
		if (trim((string)($contract['successorContract'] ?? '')) !== '') {
			return $contract;
		}

		$today = DateTimeImmutable::createFromInterface($this->time->getDateTime());
		$successor = self::successorOf(contract: $contract, predecessorId: self::idOf(contract: $contract), today: $today);

		$saved = $this->objectService
			->setRegister($this->registerLocation->getRegisterSlug())
			->setSchema('Contract')
			->saveObject($successor);

		$contract['successorContract'] = ObjectIdentifier::resolve(saved: $saved);

		return $contract;
	}//end execute()

	/**
	 * The successor draft of a contract.
	 *
	 * @param array<string, mixed> $contract      The contract being renewed.
	 * @param string               $predecessorId Its id.
	 * @param DateTimeImmutable    $today         Today, the start when the contract has no end date.
	 *
	 * @return array<string, mixed> The successor, not yet saved.
	 *
	 * @spec openspec/specs/contract-lifecycle-management/spec.md
	 */
	public static function successorOf(array $contract, string $predecessorId, DateTimeImmutable $today): array {
		$successor = [];
		foreach (self::CARRIED_FIELDS as $field) {
			if (array_key_exists($field, $contract) === true && $contract[$field] !== null) {
				$successor[$field] = $contract[$field];
			}
		}

		$start = $today->setTime(0, 0);
		$end = self::dateOf(value: ($contract['endDate'] ?? null));
		if ($end !== null) {
			$start = $end->modify('+1 day');
		}

		$months = (int)(($contract['renewalTerms']['renewalTermMonths'] ?? 0));
		$successor['startDate'] = $start->format('Y-m-d');
		$successor['endDate'] = null;
		if ($months > 0) {
			$successor['endDate'] = $start->modify('+'.$months.' months')->modify('-1 day')->format('Y-m-d');
		}

		$successor['contractNumber'] = self::renewalNumber(number: (string)($contract['contractNumber'] ?? ''));
		$successor['status'] = 'draft';
		$successor['predecessorContract'] = $predecessorId;

		return $successor;
	}//end successorOf()

	/**
	 * The contract number of the next term: `C-7` becomes `C-7-R1`, `C-7-R1` becomes `C-7-R2`.
	 *
	 * @param string $number The predecessor's contract number.
	 *
	 * @return string The successor's contract number.
	 *
	 * @spec openspec/specs/contract-lifecycle-management/spec.md
	 */
	public static function renewalNumber(string $number): string {
		$number = trim($number);
		if (preg_match('/^(.*)-R(\d+)$/', $number, $match) === 1) {
			return $match[1].'-R'.((int)$match[2] + 1);
		}

		return $number.'-R1';
	}//end renewalNumber()

	/**
	 * The contract's id, from the payload or its @self block.
	 *
	 * @param array<string, mixed> $contract The contract.
	 *
	 * @return string The id, or '' when the payload carries none.
	 */
	private static function idOf(array $contract): string {
		$self = $contract['@self'] ?? [];
		if (is_array($self) === false) {
			$self = [];
		}

		return (string)($contract['id'] ?? ($self['id'] ?? ($contract['uuid'] ?? '')));
	}//end idOf()

	/**
	 * A YYYY-MM-DD (or ISO date-time) value as a date at midnight, or null.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return DateTimeImmutable|null The date.
	 */
	private static function dateOf(mixed $value): ?DateTimeImmutable {
		if (is_string($value) === false || preg_match('/^\d{4}-\d{2}-\d{2}/', $value) !== 1) {
			return null;
		}

		$date = DateTimeImmutable::createFromFormat('!Y-m-d', substr($value, 0, 10));
		if ($date === false) {
			return null;
		}

		return $date;
	}//end dateOf()
}//end class
