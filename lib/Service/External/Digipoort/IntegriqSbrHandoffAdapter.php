<?php

/**
 * Shillinq integriq SBR hand-off adapter
 *
 * @category Service
 * @package  OCA\Shillinq\Service\External\Digipoort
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

namespace OCA\Shillinq\Service\External\Digipoort;

use InvalidArgumentException;
use OCA\Shillinq\Service\IntegriqCloudEventPublisher;
use RuntimeException;

/**
 * The Digipoort port bound when integriq is installed: hands the filing to
 * integriq's Digipoort connector (source slug `digipoort-sbr`) by saving a
 * `nl.conduction.sbr.filing.requested` CloudEvent in integriq's `event`
 * register, which is what integriq's SbrFilingConsumer reads, and contacts
 * nothing itself. The request carries the filer's identity (number and
 * type) and integriq's filing type names (`ob-aangifte`, `kvk-deponering`),
 * per integriq's REQ-DPS-002.
 *
 * The answer is always pending: the filing counts as submitted only when
 * integriq reports the delivery (`nl.conduction.sbr.filing.status`, read by
 * SbrFilingStatusListener). A request that cannot be saved is thrown to the
 * caller, so nothing is marked handed off that integriq never heard of.
 *
 * @spec openspec/changes/archive/2026-11-30-tax-digipoort-filing/specs/bookkeeping-sbr-xbrl-reporting/spec.md#requirement-submission-hands-the-instance-to-integriq-and-follows-its-reports-req-tdf-004
 */
class IntegriqSbrHandoffAdapter implements DigipoortSbrAdapterInterface {

	/**
	 * The event integriq's Digipoort connector acts on.
	 */
	public const EVENT_FILING_REQUESTED = 'nl.conduction.sbr.filing.requested';

	/**
	 * The integriq source slug the filing goes through.
	 */
	public const SOURCE_SLUG = 'digipoort-sbr';

	/**
	 * The delivery status of a filing handed to integriq.
	 */
	public const PENDING = 'PENDING';

	/**
	 * Shillinq's filing types under the names integriq maps to a berichtsoort.
	 * A type not listed here is sent unchanged.
	 *
	 * @var array<string,string>
	 */
	public const INTEGRIQ_FILING_TYPES = [
		'vat-return' => 'ob-aangifte',
	];

	/**
	 * Constructor.
	 *
	 * @param IntegriqCloudEventPublisher $publisher Saves the request in integriq's event register.
	 *
	 * @spec openspec/changes/archive/2026-11-30-tax-digipoort-filing/tasks.md#task-3.1
	 */
	public function __construct(
		private readonly IntegriqCloudEventPublisher $publisher,
	) {
	}//end __construct()

	/**
	 * Save the filing request for integriq.
	 *
	 * @param array<string,mixed> $payload {objectUri, filingType, recipient, payloadFileUri, identityNumber,
	 *                                     identityType, administrationId?, correlationId?}.
	 *
	 * @return DigipoortSubmissionResult Pending, with the correlation id as reference.
	 *
	 * @throws InvalidArgumentException When the object, filing type, recipient, file or identity is missing.
	 * @throws RuntimeException         When the request could not be saved for integriq.
	 *
	 * @spec openspec/changes/archive/2026-11-30-tax-digipoort-filing/tasks.md#task-3.1
	 */
	public function submit(array $payload): DigipoortSubmissionResult {
		$filingType = trim((string) ($payload['filingType'] ?? ''));
		$data       = [
			'sourceApp'      => 'shillinq',
			'objectType'     => 'xbrl-instance',
			'objectUri'      => trim((string) ($payload['objectUri'] ?? '')),
			'filingType'     => (self::INTEGRIQ_FILING_TYPES[$filingType] ?? $filingType),
			'recipient'      => trim((string) ($payload['recipient'] ?? '')),
			'payloadFileUri' => trim((string) ($payload['payloadFileUri'] ?? '')),
			'identityNumber' => trim((string) ($payload['identityNumber'] ?? '')),
			'identityType'   => trim((string) ($payload['identityType'] ?? '')),
		];
		foreach ($data as $key => $value) {
			if ($value === '') {
				throw new InvalidArgumentException(sprintf('The SBR filing cannot be handed off without %s.', $key));
			}
		}

		$data['administrationId'] = trim((string) ($payload['administrationId'] ?? ''));
		$data['sourceSlug']       = self::SOURCE_SLUG;

		$saved = $this->publisher->publish(
			type: self::EVENT_FILING_REQUESTED,
			source: 'shillinq',
			subject: $data['objectUri'],
			data: $data
		);
		if ($saved === false) {
			throw new RuntimeException('The SBR filing could not be handed to integriq.');
		}

		$reference = trim((string) ($payload['correlationId'] ?? ''));
		if ($reference === '') {
			$reference = $data['objectUri'];
		}

		return new DigipoortSubmissionResult(
			deliveryStatus: self::PENDING,
			reference: $reference,
			dormant: false,
			extras: ['event' => self::EVENT_FILING_REQUESTED, 'sourceSlug' => self::SOURCE_SLUG]
		);
	}//end submit()

	/**
	 * Never dormant: the filing does leave shillinq, to integriq.
	 *
	 * @return bool False.
	 *
	 * @spec openspec/changes/archive/2026-11-30-tax-digipoort-filing/tasks.md#task-3.1
	 */
	public function isDormant(): bool {
		return false;
	}//end isDormant()
}//end class
