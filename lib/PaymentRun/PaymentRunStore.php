<?php

/**
 * Payment-run store
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Reads one payment run by id and writes one back, through OpenRegister's
 * object service, so the lifecycle engine and the run's guards see the write.
 *
 * @category PaymentRun
 * @package  OCA\Shillinq\PaymentRun
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/fees-payments-and-the-contract-register/specs/fees-payments-and-the-contract-register/spec.md#requirement-req-fpcr-004-a-payment-run-is-submitted-to-a-provider
 */

declare(strict_types=1);

namespace OCA\Shillinq\PaymentRun;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Util\ObjectIdentifier;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Finds and saves payment runs.
 *
 * @spec openspec/changes/fees-payments-and-the-contract-register/specs/fees-payments-and-the-contract-register/spec.md#requirement-req-fpcr-004-a-payment-run-is-submitted-to-a-provider
 */
class PaymentRunStore {

	/**
	 * The register shillinq's objects live in.
	 *
	 * @var string
	 */
	private const REGISTER = 'shillinq';

	/**
	 * The payment run schema.
	 *
	 * @var string
	 */
	private const SCHEMA = 'PaymentRun';

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object service.
	 * @param LoggerInterface        $logger        Logs a failed write.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The run with this id, or null when there is none.
	 *
	 * @param string $id The run's id or UUID.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/fees-payments-and-the-contract-register/specs/fees-payments-and-the-contract-register/spec.md#requirement-req-fpcr-004-a-payment-run-is-submitted-to-a-provider
	 */
	public function find(string $id): ?array {
		if (trim($id) === '') {
			return null;
		}

		$run = ObjectIdentifier::findScoped(scoped: $this->scoped(), id: $id);
		if ($run === null) {
			return null;
		}

		return (array)$run->jsonSerialize();
	}//end find()

	/**
	 * Save the run; the lifecycle engine applies a requested transition and its guard.
	 *
	 * @param array<string, mixed> $run The run as it should be stored.
	 *
	 * @return array{run?: array<string, mixed>, error?: string, reason?: string} The stored run, or why not.
	 *
	 * @spec openspec/changes/fees-payments-and-the-contract-register/specs/fees-payments-and-the-contract-register/spec.md#requirement-req-fpcr-004-a-payment-run-is-submitted-to-a-provider
	 */
	public function save(array $run): array {
		try {
			$saved = $this->scoped()->saveObject(object: $run);
		} catch (Throwable $e) {
			$this->logger->error(
				'Shillinq: a payment run could not be saved',
				['runNumber' => ($run['runNumber'] ?? ''), 'exception' => $e->getMessage()]
			);
			return ['error' => 'save-failed', 'reason' => $e->getMessage()];
		}

		return ['run' => (array)$saved->jsonSerialize()];
	}//end save()

	/**
	 * The object service scoped to the payment run schema.
	 *
	 * @return ObjectServiceInterface
	 */
	private function scoped(): ObjectServiceInterface {
		return $this->objectService->setRegister(self::REGISTER)->setSchema(self::SCHEMA);
	}//end scoped()
}//end class
