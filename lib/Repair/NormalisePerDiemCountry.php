<?php

/**
 * Normalise Per Diem Country
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A per-diem's country became a strict ISO 3166-1 alpha-2 list (REQ-EC-004).
 * Per-diems stored before that may hold a lower-case code such as `nl`, which
 * the list now refuses, so the employee is refused on a field they did not
 * change. This step writes such a code in upper case when the upper-case code
 * is on the list. A value that is not a code even in upper case, such as `Vo`,
 * is left as it is and named in the upgrade output, so somebody can correct it
 * by hand. A per-diem whose country is already on the list is not saved, so a
 * rerun writes nothing.
 *
 * Runs post-migration, after InitializeSettings imported the register.
 * Best-effort: a failure warns and never blocks the upgrade. Reads and writes
 * are unscoped, because the repair context has no user.
 *
 * @category Repair
 * @package  OCA\Shillinq\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/expense-capture-core/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Repair;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Kernel\Support\ReadsSourceRowsInBatches;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Writes stored per-diem countries in the case the ISO list accepts, and names the ones it cannot repair.
 *
 * @spec openspec/specs/expense-capture-core/spec.md
 */
class NormalisePerDiemCountry implements IRepairStep {
	use ReadsSourceRowsInBatches;

	/**
	 * The schema repaired.
	 *
	 * @var string
	 */
	private const SCHEMA = 'PerDiem';

	/**
	 * The property repaired.
	 *
	 * @var string
	 */
	private const FIELD = 'country';

	/**
	 * The shipped register that declares the accepted codes.
	 *
	 * @var string
	 */
	private const REGISTER_FILE = __DIR__ . '/../Settings/shillinq_register.json';

	/**
	 * Constructor.
	 *
	 * @param RegisterLocation       $settingsService Names shillinq's register.
	 * @param LoggerInterface        $logger          Logger.
	 * @param ObjectServiceInterface $objectService   OpenRegister's object service.
	 */
	public function __construct(
		private readonly RegisterLocation $settingsService,
		private readonly LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
	) {
	}//end __construct()

	/**
	 * The step's name in the upgrade output.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/expense-capture-core/spec.md
	 */
	public function getName(): string {
		return 'Shillinq: write stored per-diem countries as ISO 3166-1 codes';
	}//end getName()

	/**
	 * Repair every stored per-diem whose country is an accepted code in another case.
	 *
	 * @param IOutput $output The upgrade output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/expense-capture-core/spec.md
	 */
	public function run(IOutput $output): void {
		try {
			$accepted = $this->acceptedCodes();
			$registerSlug = $this->settingsService->getRegisterSlug();
			$rows = $this->readAllRows(objectService: $this->objectService, registerSlug: $registerSlug, schema: self::SCHEMA);

			$repaired = 0;
			foreach ($rows as $row) {
				$repaired += $this->repairRow(row: $row, accepted: $accepted, output: $output, registerSlug: $registerSlug);
			}

			$output->info(sprintf('Shillinq: %d per-diem country code(s) written in upper case.', $repaired));
		} catch (Throwable $e) {
			$output->warning('Shillinq: repairing per-diem countries failed: ' . $e->getMessage());
			$this->logger->warning('Shillinq: repairing per-diem countries failed', ['exception' => $e->getMessage()]);
		}//end try
	}//end run()

	/**
	 * The country codes the PerDiem schema accepts, read from the shipped register.
	 *
	 * @return array<string, true> The codes, as keys.
	 *
	 * @throws RuntimeException When the register does not declare the list.
	 */
	private function acceptedCodes(): array {
		$register = json_decode((string)file_get_contents(self::REGISTER_FILE), true);
		$codes = ($register['components']['schemas'][self::SCHEMA]['properties'][self::FIELD]['enum'] ?? null);
		if (is_array($codes) === false || $codes === []) {
			throw new RuntimeException('the register declares no country list for PerDiem');
		}

		return array_fill_keys(array_map('strval', $codes), true);
	}//end acceptedCodes()

	/**
	 * Repair one per-diem, or name it when its country cannot be repaired.
	 *
	 * @param array<string,mixed>|object $row          The stored row.
	 * @param array<string, true>        $accepted     The accepted codes.
	 * @param IOutput                    $output       The upgrade output.
	 * @param string                     $registerSlug Shillinq's register.
	 *
	 * @return int 1 when the per-diem was saved, 0 when it was left alone.
	 */
	private function repairRow(mixed $row, array $accepted, IOutput $output, string $registerSlug): int {
		$perDiem = $this->rowPayload(row: $row);
		$uuid = ObjectIdentifier::resolve(saved: $row);
		$country = ($perDiem[self::FIELD] ?? null);
		if ($uuid === '' || is_string($country) === false || isset($accepted[$country]) === true) {
			return 0;
		}

		$code = strtoupper(trim($country));
		if (isset($accepted[$code]) === false) {
			$output->info(
				sprintf(
					'Shillinq: per-diem %s has country "%s", which is not an ISO 3166-1 code; left unchanged, correct it by hand.',
					(string)($perDiem['perDiemNumber'] ?? $uuid),
					$country
				)
			);
			return 0;
		}

		$data = array_filter(
			$perDiem,
			static fn ($key): bool => $key !== 'id' && str_starts_with((string)$key, '@') === false,
			ARRAY_FILTER_USE_KEY
		);
		$data[self::FIELD] = $code;
		$this->objectService->saveObject(
			object: $data,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $registerSlug, schema: self::SCHEMA), uuid: $uuid),
			_rbac: false,
			_multitenancy: false,
		);
		return 1;
	}//end repairRow()
}//end class
