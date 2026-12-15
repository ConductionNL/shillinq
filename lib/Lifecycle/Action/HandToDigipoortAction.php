<?php

/**
 * Shillinq hand-to-Digipoort lifecycle action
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Lifecycle\Action;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Lifecycle\LifecycleActionContext;
use OCA\OpenRegister\Lifecycle\LifecycleActionInterface;
use OCA\Shillinq\Kernel\Contracts\RegisterLocationInterface;
use OCA\Shillinq\Service\External\Digipoort\DigipoortSbrAdapterInterface;
use OCA\Shillinq\Service\External\Digipoort\IntegriqSbrHandoffAdapter;
use OCA\Shillinq\Kernel\Contracts\SbrFilingFileStoreInterface;
use OCA\Shillinq\Lifecycle\FilingNotConfiguredException;
use RuntimeException;
use Throwable;

/**
 * The action of XbrlInstance `submit` (hand-to-digipoort): stores the
 * instance's XML and hands it to the Digipoort port.
 *
 * With integriq enabled the port is IntegriqSbrHandoffAdapter, which emits
 * the filing request and answers pending, and the instance waits in
 * handed-off until integriq reports the delivery. With the log-only adapter
 * bound the action refuses, so the transition fails and nothing is marked
 * submitted that never left shillinq.
 *
 * @spec openspec/changes/archive/2026-11-30-tax-digipoort-filing/specs/bookkeeping-sbr-xbrl-reporting/spec.md#requirement-submission-hands-the-instance-to-integriq-and-follows-its-reports-req-tdf-004
 */
class HandToDigipoortAction implements LifecycleActionInterface {

	/**
	 * The refusal when a tax filing has no RSIN.
	 */
	public const NO_RSIN = 'The administration has no RSIN, which Digipoort needs to file this return.';

	/**
	 * The refusal when a KvK deposit has no KvK number.
	 */
	public const NO_KVK_NUMBER = 'The administration has no KvK number, which Digipoort needs to file these accounts.';

	/**
	 * The refusal when no filing connection is configured.
	 */
	public const NOT_CONFIGURED = 'SBR filing is not configured: integriq and its Digipoort connector file with the Belastingdienst and the KvK.';

	/**
	 * Constructor.
	 *
	 * @param DigipoortSbrAdapterInterface $adapter  The Digipoort port.
	 * @param SbrFilingFileStoreInterface  $files    Stores the XML.
	 * @param RegisterLocationInterface    $location The register, for the object URI.
	 * @param ObjectServiceInterface       $objects  Reads the administration, for the filer's identity.
	 *
	 * @spec openspec/changes/archive/2026-11-30-tax-digipoort-filing/tasks.md#task-3.2
	 */
	public function __construct(
		private readonly DigipoortSbrAdapterInterface $adapter,
		private readonly SbrFilingFileStoreInterface $files,
		private readonly RegisterLocationInterface $location,
		private readonly ObjectServiceInterface $objects,
	) {
	}//end __construct()

	/**
	 * Hand the instance to Digipoort through integriq.
	 *
	 * @param LifecycleActionContext $context The transition; its objectData is the XbrlInstance as the transition leaves it.
	 *
	 * @return array<string, mixed> The instance with its file, source slug and correlation id.
	 *
	 * @throws RuntimeException When filing is not configured or the instance has no XML.
	 *
	 * @spec openspec/changes/archive/2026-11-30-tax-digipoort-filing/tasks.md#task-3.2
	 */
	public function execute(LifecycleActionContext $context): array {
		$objectData = $context->objectData;

		if ($this->adapter->isDormant() === true) {
			throw new FilingNotConfiguredException(message: self::NOT_CONFIGURED);
		}

		$xml = (string) ($objectData['instanceXml'] ?? '');
		$id  = trim((string) ($objectData['id'] ?? ($objectData['@self']['id'] ?? '')));
		if (trim($xml) === '' || $id === '') {
			throw new RuntimeException('The XBRL instance has no document to file.');
		}

		$administrationId = trim((string) ($objectData['administrationId'] ?? ''));
		$filingType       = (string) ($objectData['filingType'] ?? '');
		$identity         = $this->identity(administrationId: $administrationId, filingType: $filingType);
		$number           = trim((string) ($objectData['instanceNumber'] ?? ''));
		if ($number === '') {
			$number = $id;
		}

		$fileUri   = $this->files->store(administrationId: $administrationId, fileName: $number . '.xbrl', content: $xml);
		$objectUri = 'openregister://' . $this->location->getRegisterSlug() . '/XbrlInstance/' . $id;
		$result    = $this->adapter->submit(
			[
				'objectUri'        => $objectUri,
				'filingType'       => $filingType,
				'recipient'        => self::recipient(entryPoint: (string) ($objectData['entryPoint'] ?? '')),
				'payloadFileUri'   => $fileUri,
				'identityNumber'   => $identity['number'],
				'identityType'     => $identity['type'],
				'administrationId' => $administrationId,
				'correlationId'    => $objectUri,
				'xbrlChecksum'     => (string) ($objectData['instanceHash'] ?? hash('sha256', $xml)),
				'taxonomyVersion'  => (string) ($objectData['taxonomyVersion'] ?? ''),
			]
		);

		$objectData['payloadFileUri']      = $fileUri;
		$objectData['digipoortSourceSlug'] = IntegriqSbrHandoffAdapter::SOURCE_SLUG;
		$objectData['handOffReference']    = $result->reference;
		$objectData['rejectionReason']     = '';

		return $objectData;
	}//end execute()

	/**
	 * The filer's identity for Digipoort: the KvK number for a KvK deposit,
	 * else the administration's RSIN as fiscal number (`Fi`).
	 *
	 * @param string $administrationId The administration id, slug or code.
	 * @param string $filingType       The filing type.
	 *
	 * @return array{number: string, type: string} The identity.
	 *
	 * @throws RuntimeException When the administration has no number for this filing.
	 *
	 * @spec openspec/changes/archive/2026-11-30-tax-digipoort-filing/tasks.md#task-3.2
	 */
	private function identity(string $administrationId, string $filingType): array {
		$administration = $this->administration(administrationId: $administrationId);
		$identity       = ['number' => trim((string) ($administration['rsin'] ?? '')), 'type' => 'Fi'];
		if ($filingType === 'kvk-deponering') {
			$identity = ['number' => trim((string) ($administration['kvkNumber'] ?? '')), 'type' => 'KvK'];
		}

		if ($identity['number'] === '' && $identity['type'] === 'KvK') {
			throw new RuntimeException(self::NO_KVK_NUMBER);
		}

		if ($identity['number'] === '') {
			throw new RuntimeException(self::NO_RSIN);
		}

		return $identity;
	}//end identity()

	/**
	 * The administration record with this id, slug or code, or an empty array.
	 *
	 * @param string $administrationId The administration id, slug or code.
	 *
	 * @return array<string,mixed> The record.
	 */
	private function administration(string $administrationId): array {
		if ($administrationId === '') {
			return [];
		}

		try {
			$rows = $this->objects
				->setRegister($this->location->getRegisterSlug())
				->setSchema('Administration')
				->findAll(['filters' => []]);
		} catch (Throwable) {
			return [];
		}

		foreach ($rows as $row) {
			$record = $row;
			if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
				$record = $row->jsonSerialize();
			}

			if (is_array($record) === false) {
				continue;
			}

			$keys = [
				(string) ($record['@self']['id'] ?? ''),
				(string) ($record['@self']['slug'] ?? ''),
				(string) ($record['id'] ?? ''),
				(string) ($record['administrationCode'] ?? ''),
			];
			if (in_array($administrationId, $keys, true) === true) {
				return $record;
			}
		}

		return [];
	}//end administration()

	/**
	 * Who receives a filing on this entry point.
	 *
	 * @param string $entryPoint The entry point.
	 *
	 * @return string `kvk` for the KvK entry points, else `belastingdienst`.
	 *
	 * @spec openspec/changes/archive/2026-11-30-tax-digipoort-filing/tasks.md#task-3.2
	 */
	public static function recipient(string $entryPoint): string {
		if (str_starts_with($entryPoint, 'kvk-') === true) {
			return 'kvk';
		}

		return 'belastingdienst';
	}//end recipient()
}//end class
