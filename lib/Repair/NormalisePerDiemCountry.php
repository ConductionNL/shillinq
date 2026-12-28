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
	 * The accepted country codes, as keys, read at the start of a run.
	 *
	 * @var array<string, true>
	 */
	private array $accepted = [];

	/**
	 * Shillinq's register slug, read at the start of a run.
	 *
	 * @var string
	 */
	private string $registerSlug = '';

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
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService    Reads and saves the per-diems.
	 * @param LoggerInterface        $logger           Records a failed run.
	 * @param RegisterLocation       $registerLocation Names the register the per-diems live in.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly LoggerInterface $logger,
		private readonly RegisterLocation $registerLocation,
	) {
	}//end __construct()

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
			$this->accepted     = $this->acceptedCodes();
			$this->registerSlug = $this->registerLocation->getRegisterSlug();

			$repaired = 0;
			$rows = $this->readAllRows(objectService: $this->objectService, registerSlug: $this->registerSlug, schema: self::SCHEMA);
			foreach ($rows as $row) {
				$repaired += $this->repairRow(row: $row, output: $output);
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
	 * @param array<string,mixed>|object $row    The stored row.
	 * @param IOutput                    $output The upgrade output.
	 *
	 * @return int 1 when the per-diem was saved, 0 when it was left alone.
	 */
	private function repairRow(mixed $row, IOutput $output): int {
		$perDiem = $this->rowPayload(row: $row);
		$uuid    = ObjectIdentifier::resolve(saved: $row);
		if ($uuid === '' || $this->needsRepair(country: ($perDiem[self::FIELD] ?? null)) === false) {
			return 0;
		}

		$code = strtoupper(trim((string)$perDiem[self::FIELD]));
		if (isset($this->accepted[$code]) === false) {
			$output->info($this->unrepairableLine(perDiem: $perDiem, uuid: $uuid));
			return 0;
		}

		$perDiem[self::FIELD] = $code;
		$this->store(perDiem: $perDiem, uuid: $uuid);
		return 1;
	}//end repairRow()

	/**
	 * The upgrade output line that names a per-diem whose country is no code in any case.
	 *
	 * @param array<string,mixed> $perDiem The per-diem.
	 * @param string              $uuid    Its uuid, named when it has no number.
	 *
	 * @return string The line.
	 */
	private function unrepairableLine(array $perDiem, string $uuid): string {
		return sprintf(
			'Shillinq: per-diem %s has country "%s", which is not an ISO 3166-1 code; left unchanged, correct it by hand.',
			(string)($perDiem['perDiemNumber'] ?? $uuid),
			(string)$perDiem[self::FIELD]
		);
	}//end unrepairableLine()

	/**
	 * Whether a stored country is a string that is not already an accepted code.
	 *
	 * @param mixed $country The stored value.
	 *
	 * @return bool True when the row needs a look.
	 */
	private function needsRepair(mixed $country): bool {
		return is_string($country) === true && isset($this->accepted[$country]) === false;
	}//end needsRepair()

	/**
	 * Save a repaired per-diem under its own uuid, without its id and @-metadata, unscoped.
	 *
	 * @param array<string,mixed> $perDiem The per-diem with its repaired country.
	 * @param string              $uuid    Its uuid.
	 *
	 * @return void
	 */
	private function store(array $perDiem, string $uuid): void {
		unset($perDiem['id']);
		foreach (array_keys($perDiem) as $key) {
			if (str_starts_with((string)$key, '@') === true) {
				unset($perDiem[$key]);
			}
		}

		$target = new ObjectFindTarget(register: $this->registerSlug, schema: self::SCHEMA);
		$this->objectService->saveObject(
			object: $perDiem,
			options: new ObjectSaveOptions(target: $target, uuid: $uuid),
			_rbac: false,
			_multitenancy: false
		);
	}//end store()
}//end class
