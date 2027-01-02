<?php

/**
 * Shillinq Settings Service
 *
 * Service for managing Shillinq application configuration and settings.
 *
 * @category Service
 * @package  OCA\Shillinq\Service
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Kernel\Exception\ChartTemplateRefusedException;
use OCA\Shillinq\Kernel\Exception\SettingsRefusedException;
use OCA\Shillinq\Service\Cbcr\OecdXsdFolders;
use OCA\Shillinq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Shillinq\Service\Jurisdiction\AdministrationJurisdiction;
use OCA\Shillinq\Service\Jurisdiction\LegislationPackSeeder;
use OCA\Shillinq\Service\Ledger\Booking\AdministrationVatCodeLinker;
use OCA\Shillinq\Service\ChartTemplate\ChartTemplateService;
use OCA\Shillinq\Service\Seed\SeedImport;
use OCA\Shillinq\Service\Seed\SeedImporter;
use OCA\Shillinq\Service\Seed\SeedMessages;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Service for managing Shillinq application configuration and settings.
 *
 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-25-app-administration/tasks.md
 *
 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
 * @SuppressWarnings(PHPMD.ElseExpression)
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)
 * @SuppressWarnings(PHPMD.NPathComplexity)
 * @SuppressWarnings(PHPMD.TooManyMethods)
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 * Pre-existing debt (issue #506): this service owns every app-config
 * getter/setter/seed operation the app exposes, so its size scales with
 * the app's configuration surface; splitting is out of scope for a
 * mechanical phpcs/phpmd cleanup. Deferred to a follow-up.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Settings seeds every register the app ships, so it reaches each seeder.
 */
class SettingsService implements SettingsServiceInterface {

	/**
	 * Configuration keys managed by this service.
	 *
	 * @var array<string>
	 */
	private const CONFIG_KEYS = [
		'register',
		'rgs_template',
		'administration_id',
		'legal_region',
		self::PORTAL_REDIRECT_KEY,
		OecdXsdFolders::CONFIG_KEY,
		self::SANDBOX_PAYMENTS_KEY,
		self::REMINDER_DAYS_KEY,
		PaymentTerm::CONFIG_KEY,
		self::FISCAL_YEAR_KEY,
	];

	/**
	 * The days before a tax deadline a reminder goes out ("7,1"); read by
	 * TaxNotificationService, set on the admin page's Corporate tax tab.
	 *
	 * @var string
	 *
	 * @spec openspec/changes/archive/2026-11-29-admin-settings-tabs/specs/app-administration/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
	 */
	public const REMINDER_DAYS_KEY = 'vpb_reminder_days';

	/**
	 * Where the portal checkout sends the payer back to. Read by
	 * PortalPaymentSessionService; empty falls back to the instance root
	 * (REQ-SPPI-010).
	 *
	 * @var string
	 */
	public const PORTAL_REDIRECT_KEY = 'portal_payment_redirect_url';

	/**
	 * Whether a payment on integriq's log provider is handed out as a sandbox
	 * checkout (`true`) or stays dormant (`false`, the default). Read by
	 * IntegriqPaymentAdapter (REQ-RPL-007).
	 *
	 * @var string
	 */
	public const SANDBOX_PAYMENTS_KEY = 'sandbox_payments';

	/**
	 * The year Shillinq reports on: four digits, or empty for the current
	 * calendar year. Carried to every page as `config.fiscalYear`, which the
	 * Iv3 dashboard filters read as `@config.fiscalYear`.
	 *
	 * @var string
	 *
	 * @spec openspec/changes/reporting-year-from-config/specs/iv3-export/spec.md
	 */
	public const FISCAL_YEAR_KEY = 'fiscalYear';

	/**
	 * The single-schema seed files: file, items key, deduplication key,
	 * schema and log label.
	 *
	 * @var array<string, array{0: string, 1: string, 2: string, 3: string, 4: string}>
	 */
	private const GENERIC_SEEDS = [
		'rj270' => ['rj-270-stages.json', 'stages', 'stageId', 'RJ270Stage', 'RJ-270 stages'],
		'defaultAdministration' => ['administraties/default.json', 'administrations', 'administrationCode', 'Administration', 'Default administration'],
		'btw' => ['btw-tariffs-2026.json', 'tariffs', 'code', 'VatTariff', 'BTW tariffs'],
		'taakvelden' => ['bbv-taakvelden-2024.json', 'taskFields', 'code', 'BbvTaakveld', 'BBV task_fields'],
	];

	/**
	 * Constructor for the SettingsService.
	 *
	 * @param IAppConfig $appConfig The app config interface
	 * @param RegisterLocation $registerLocation Where Shillinq's register lives
	 * @param ContainerInterface $container The container
	 * @param IGroupManager $groupManager The group manager
	 * @param IUserSession $userSession The user session
	 * @param LoggerInterface $logger The logger
	 *
	 * @return void
	 */
	public function __construct(
		private IAppConfig $appConfig,
		private RegisterLocation $registerLocation,
		private ContainerInterface $container,
		private IGroupManager $groupManager,
		private IUserSession $userSession,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Check whether OpenRegister is installed and available.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-25-app-administration/tasks.md#task-1
	 */
	public function isOpenRegisterAvailable(): bool {
		return $this->registerLocation->isOpenRegisterAvailable();
	}//end isOpenRegisterAvailable()

	/**
	 * Retrieve all current settings.
	 *
	 * Returns a flat array containing all app config values plus metadata
	 * fields (openregisters, isAdmin) consumed by the frontend.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-25-app-administration/tasks.md#task-1
	 */
	public function getSettings(): array {
		$settings = [];
		foreach (self::CONFIG_KEYS as $key) {
			$settings[$key] = $this->appConfig->getValueString(AppIdentity::APP_ID, $key, '');
		}

		$user = $this->userSession->getUser();
		$isAdmin = ($user !== null && $this->groupManager->isAdmin($user->getUID()));

		return array_merge(
			$settings,
			[
				'openregisters' => $this->isOpenRegisterAvailable(),
				'isAdmin' => $isAdmin,
			]
		);
	}//end getSettings()

	/**
	 * Update settings with the provided data.
	 *
	 * @param array<string,mixed> $data The data to update
	 *
	 * @return array<string,mixed> The updated settings
	 *
	 * @throws SettingsRefusedException When the portal return address is not an absolute https address.
	 * @throws SettingsRefusedException When the OECD schema folder is not an absolute path without "..".
	 * @throws SettingsRefusedException When the sandbox payments switch is not true or false.
	 * @throws SettingsRefusedException When the default payment term is not whole days from 0 to 365.
	 * @throws SettingsRefusedException When the reporting year is not four digits.
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-25-app-administration/tasks.md#task-1
	 * @spec openspec/changes/archive/2026-11-29-sandbox-payments-switch/tasks.md
	 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-010)
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.1
	 */
	public function updateSettings(array $data): array {
		// Checked before anything is written, so a refused save stores nothing.
		$this->assertValidValues(data: $data);

		$data = $this->normalisedValues(data: $data);

		foreach (self::CONFIG_KEYS as $key) {
			if (isset($data[$key]) === true) {
				$this->appConfig->setValueString(AppIdentity::APP_ID, $key, (string)$data[$key]);
			}
		}

		return $this->getSettings();
	}//end updateSettings()

	/**
	 * Refuse a submitted portal address, schema folder or reporting year that is not acceptable.
	 *
	 * @param array<string,mixed> $data The submitted settings.
	 *
	 * @return void
	 *
	 * @throws SettingsRefusedException When one of those values is refused.
	 */
	private function assertValidValues(array $data): void {
		if (isset($data[self::PORTAL_REDIRECT_KEY]) === true) {
			$this->assertPortalRedirect(value: (string)$data[self::PORTAL_REDIRECT_KEY]);
		}

		if (isset($data[OecdXsdFolders::CONFIG_KEY]) === true) {
			$this->assertSchemaFolder(value: (string)$data[OecdXsdFolders::CONFIG_KEY]);
		}

		if (isset($data[self::FISCAL_YEAR_KEY]) === true) {
			$this->assertReportingYear(value: (string)$data[self::FISCAL_YEAR_KEY]);
		}
	}//end assertValidValues()

	/**
	 * Refuse a reporting year that is not four digits; empty means the calendar year.
	 *
	 * @param string $value The submitted year.
	 *
	 * @return void
	 *
	 * @throws SettingsRefusedException When the value is neither empty nor four digits.
	 *
	 * @spec openspec/changes/reporting-year-from-config/specs/iv3-export/spec.md
	 */
	private function assertReportingYear(string $value): void {
		if (trim($value) !== '' && preg_match('/^\d{4}$/', trim($value)) !== 1) {
			throw new SettingsRefusedException(
				slug: 'settings-invalid-reporting-year',
				message: 'The reporting year must be four digits, such as 2026, or empty for the current year.'
			);
		}
	}//end assertReportingYear()

	/**
	 * The submitted values that are stored in a fixed form, normalised: the
	 * reminder days, the sandbox switch and the default payment term.
	 *
	 * @param array<string,mixed> $data The submitted settings.
	 *
	 * @return array<string,mixed> The settings with those values normalised.
	 *
	 * @throws SettingsRefusedException When the sandbox switch or the payment term is not acceptable.
	 */
	private function normalisedValues(array $data): array {
		if (isset($data[self::REMINDER_DAYS_KEY]) === true) {
			$data[self::REMINDER_DAYS_KEY] = (new ReminderDays())->normalise(value: (string)$data[self::REMINDER_DAYS_KEY]);
		}

		if (array_key_exists(self::SANDBOX_PAYMENTS_KEY, $data) === true) {
			$data[self::SANDBOX_PAYMENTS_KEY] = self::switchValue(value: $data[self::SANDBOX_PAYMENTS_KEY]);
		}

		if (isset($data[PaymentTerm::CONFIG_KEY]) === true) {
			$data[PaymentTerm::CONFIG_KEY] = $this->normalisePaymentTerm(value: $data[PaymentTerm::CONFIG_KEY]);
		}

		return $data;
	}//end normalisedValues()

	/**
	 * The default payment term as it is stored: whole days from 0 to 365, or
	 * empty to fall back to the product default.
	 *
	 * @param mixed $value The submitted days.
	 *
	 * @return string
	 *
	 * @throws SettingsRefusedException When the value is not whole days from 0 to 365.
	 *
	 * @spec openspec/specs/bookkeeping-accounts-receivable-core/spec.md
	 */
	private function normalisePaymentTerm(mixed $value): string {
		if (is_string($value) === true && trim($value) === '') {
			return '';
		}

		$days = (new PaymentTerm(appConfig: $this->appConfig))->validDays(value: $value);
		if ($days === null) {
			throw new SettingsRefusedException(
				slug: 'settings-invalid-payment-term',
				message: 'The default payment term must be a whole number of days from 0 to 365.'
			);
		}

		return (string)$days;
	}//end normalisePaymentTerm()

	/**
	 * A switch value as it is stored: `true` or `false`.
	 *
	 * @param mixed $value The submitted value: a boolean, `true`/`false`, `1`/`0` or empty.
	 *
	 * @return string
	 *
	 * @throws SettingsRefusedException When the value is not a switch value.
	 *
	 * @spec openspec/changes/archive/2026-11-29-sandbox-payments-switch/tasks.md
	 */
	private static function switchValue(mixed $value): string {
		$normalized = strtolower(trim(var_export($value, true), "'"));
		if (in_array($normalized, ['true', '1'], true) === true) {
			return 'true';
		}

		if (in_array($normalized, ['false', '0', '', 'null'], true) === true) {
			return 'false';
		}

		throw new SettingsRefusedException(slug: 'settings-invalid-switch', message: 'Sandbox payments must be true or false.');
	}//end switchValue()

	/**
	 * Refuse a portal return address that is neither empty nor an absolute
	 * https address, so the checkout never sends a payer to plain http, a
	 * script URL or a relative path.
	 *
	 * @param string $value The submitted address.
	 *
	 * @return void
	 *
	 * @throws SettingsRefusedException When the address is not acceptable.
	 *
	 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-010)
	 */
	private function assertPortalRedirect(string $value): void {
		$value = trim($value);
		if ($value === '') {
			return;
		}

		$scheme = strtolower((string)parse_url($value, PHP_URL_SCHEME));
		$host = (string)parse_url($value, PHP_URL_HOST);
		if (filter_var($value, FILTER_VALIDATE_URL) === false || $scheme !== 'https' || $host === '') {
			throw new SettingsRefusedException(
				slug: 'settings-return-address-not-https',
				message: 'The portal return address must be an absolute https address.'
			);
		}
	}//end assertPortalRedirect()

	/**
	 * Refuse an OECD schema folder that is neither empty nor an absolute
	 * path without `..` segments, so the setting never points outside the
	 * folder an admin meant (the same rule OecdXsdFolders reads it with).
	 *
	 * @param string $value The submitted folder.
	 *
	 * @return void
	 *
	 * @throws SettingsRefusedException When the folder is not acceptable.
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.1
	 */
	private function assertSchemaFolder(string $value): void {
		$value = trim($value);
		if ($value === '') {
			return;
		}

		if (str_starts_with($value, '/') === false
			|| str_contains($value, "\0") === true
			|| in_array('..', explode('/', $value), true) === true
		) {
			throw new SettingsRefusedException(
				slug: 'settings-invalid-schema-folder',
				message: 'The OECD schema folder must be an absolute path on the server, without "..".'
			);
		}
	}//end assertSchemaFolder()

	/**
	 * Return the configured register slug, falling back to 'shillinq' if unset.
	 *
	 * Single source of truth for the register slug — mirrors the dynamic slug
	 * resolution already used by DeepLinkRegistrationListener (L3/C3).
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-25-app-administration/tasks.md
	 */
	public function getRegisterSlug(): string {
		return $this->registerLocation->getRegisterSlug();
	}//end getRegisterSlug()

	/**
	 * Seed the chart of accounts from an RGS template file, idempotently.
	 *
	 * Reads the selected template from lib/Settings/seeds/ and imports Account
	 * records via OpenRegister's ObjectService. Already-existing records (matched
	 * by accountNumber + administrationId) are skipped, preserving operator edits.
	 *
	 * @param string $templateVariant Template to seed: 'mkb', 'zzp', 'bbv', or 'office:<id>' for an office template.
	 * @param string $administrationId The administrationId to stamp on seeded records.
	 *                                 Must be a non-empty tenant-specific identifier;
	 *                                 callers must always supply an explicit value (C2).
	 *
	 * @return array<string,mixed> Result with success flag, seeded count, skipped count.
	 *
	 * @spec openspec/changes/archive/2026-06-14-spec/tasks.md#task-11
	 */
	public function seedRgsTemplate(string $templateVariant, string $administrationId): array {
		if ($this->isOpenRegisterAvailable() === false) {
			return [
				'success' => false,
				'message' => 'OpenRegister is not installed or enabled.',
			];
		}

		// C2: reject empty administrationId — writing under '' or a hardcoded
		// "default" would contaminate real tenant data on later reconfiguration.
		if ($administrationId === '') {
			return [
				'success' => false,
				'message' => 'administrationId must not be empty.',
			];
		}

		return $this->withVatCodeLinks(
			result: $this->seedTemplateAccounts(templateVariant: $templateVariant, administrationId: $administrationId),
			administrationId: $administrationId
		);
	}//end seedRgsTemplate()

	/**
	 * Import a template's accounts into the administration: an office template, or an RGS seed file.
	 *
	 * @param string $templateVariant  'mkb', 'zzp', 'bbv', or 'office:<id>'.
	 * @param string $administrationId The administration to stamp on seeded records.
	 *
	 * @return array<string,mixed> The import result, or the loader's error.
	 */
	private function seedTemplateAccounts(string $templateVariant, string $administrationId): array {
		if (str_starts_with($templateVariant, self::OFFICE_TEMPLATE_PREFIX) === true) {
			return $this->seedOfficeTemplate(
				templateId: substr($templateVariant, strlen(self::OFFICE_TEMPLATE_PREFIX)),
				administrationId: $administrationId
			);
		}

		return $this->seedRgsAccounts(templateVariant: $templateVariant, administrationId: $administrationId);
	}//end seedTemplateAccounts()

	/**
	 * Import an RGS seed file's accounts into the administration.
	 *
	 * @param string $templateVariant  'mkb', 'zzp' or 'bbv'.
	 * @param string $administrationId The administration to stamp on seeded records.
	 *
	 * @return array<string,mixed> The import result, or the loader's error.
	 */
	private function seedRgsAccounts(string $templateVariant, string $administrationId): array {
		$accountsResult = $this->loadSeedAccounts(templateVariant: $templateVariant);
		if (isset($accountsResult['error']) === true) {
			return $accountsResult['error'];
		}

		return $this->seedImporter()->import(
			import: self::rgsImport(rows: $accountsResult['accounts'], administrationId: $administrationId),
			messages: new SeedMessages(
				seededLog: 'Shillinq: RGS template seeded',
				seededMessage: 'RGS template seeded successfully.',
				failedLog: 'Shillinq: RGS template seeding failed',
				logContext: ['variant' => $templateVariant],
			)
		);
	}//end seedRgsAccounts()

	/**
	 * The import of an RGS seed file's accounts into one administration.
	 *
	 * @param list<array<string,mixed>> $rows             The seed accounts.
	 * @param string                    $administrationId The administration to stamp on them.
	 *
	 * @return SeedImport
	 */
	private static function rgsImport(array $rows, string $administrationId): SeedImport {
		return new SeedImport(
			schema: 'Account',
			rows: $rows,
			// Deduplication key (accountNumber, administrationId): accounts seeded under an
			// earlier administrationId stay in OpenRegister and are not matched (M3).
			match: static fn ($account): array => [
				'accountNumber' => $account['accountNumber'],
				'administrationId' => $administrationId,
			],
			administrationId: $administrationId,
		);
	}//end rgsImport()

	/**
	 * Seed an administration from the legislation pack of a country: its chart
	 * of accounts and VAT rates, and the administration's jurisdiction.
	 *
	 * @param string $country          ISO 3166 alpha-2, e.g. `BE`.
	 * @param string $administrationId The administration (its administrationCode or uuid).
	 *
	 * @return array<string,mixed> Result with success flag and message.
	 *
	 * @spec openspec/changes/archive/2026-11-24-ledger-foreign-legislation/specs/bookkeeping-multi-administratie/spec.md
	 */
	public function seedLegislationPack(string $country, string $administrationId): array {
		if ($this->isOpenRegisterAvailable() === false) {
			return [
				'success' => false,
				'message' => 'OpenRegister is not installed or enabled.',
			];
		}

		$result = (new LegislationPackSeeder(importer: $this->seedImporter()))->seed(country: $country, administrationId: $administrationId);
		if (($result['success'] ?? false) === true) {
			$this->stampJurisdiction(administrationId: $administrationId, country: (string)$result['country']);
		}

		return $this->withVatCodeLinks(result: $result, administrationId: $administrationId);
	}//end seedLegislationPack()

	/**
	 * Link the seeded administration's sales and purchase VAT codes to its VAT ledger after a successful
	 * seed, so it can book VAT at once (ledger-booking-types D7a). The result gains `vatCodes`:
	 * how many were linked and each unlinked code with its reason. A failure is logged: the
	 * chart is seeded either way, and the upgrade repair step links on the next run.
	 *
	 * @param array<string,mixed> $result           The seed result.
	 * @param string              $administrationId The administration the chart was seeded for.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	private function withVatCodeLinks(array $result, string $administrationId): array {
		if (($result['success'] ?? false) !== true) {
			return $result;
		}

		try {
			$result['vatCodes'] = $this->container->get(AdministrationVatCodeLinker::class)->link(administrationId: $administrationId);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Shillinq: could not link the VAT codes after seeding the chart',
				['administrationId' => $administrationId, 'exception' => $e->getMessage()]
			);
		}

		return $result;
	}//end withVatCodeLinks()

	/**
	 * Set an administration's jurisdiction to the pack's country. A failure is
	 * logged: the chart and rates are seeded either way.
	 *
	 * @param string $administrationId The administration (its administrationCode or uuid).
	 * @param string $country          ISO 3166 alpha-2.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AdministrationJurisdiction reads the jurisdiction field; it holds no state.
	 */
	private function stampJurisdiction(string $administrationId, string $country): void {
		try {
			$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
			$registerSlug = $this->getRegisterSlug();
			$administration = ObjectIdentifier::findOne(
				scoped: $objectService->setRegister($registerSlug)->setSchema('Administration'),
				id: $administrationId,
				fallbackProperty: 'administrationCode'
			);
			$id = (string)($administration['id'] ?? ($administration['@self']['id'] ?? ''));
			if ($id === '' || AdministrationJurisdiction::normalise(value: ($administration['jurisdiction'] ?? null)) === $country) {
				return;
			}

			$objectService->patchObject(
				new ObjectPatch(
					objectId: $id,
					data: ['jurisdiction' => $country],
					target: new ObjectFindTarget(register: $registerSlug, schema: 'Administration')
				)
			);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Shillinq: could not set the administration\'s jurisdiction after seeding its legislation pack',
				['administrationId' => $administrationId, 'country' => $country, 'exception' => $e->getMessage()]
			);
		}//end try
	}//end stampJurisdiction()

	/**
	 * Load and validate accounts from a seed file for the given template variant.
	 *
	 * Returns `['accounts' => array]` on success, or `['error' => array]` with a
	 * failure result array on any validation / IO error.
	 *
	 * @param string $templateVariant Template to load: 'mkb', 'zzp', or 'bbv'.
	 *
	 * @return array{accounts: array<mixed>}|array{error: array<string,mixed>}
	 */
	private function loadSeedAccounts(string $templateVariant): array {
		$fileMap = [
			'mkb' => 'rgs-3.5-mkb.json',
			'zzp' => 'rgs-3.5-zzp.json',
			'bbv' => 'rgs-bbv.json',
		];

		if (isset($fileMap[$templateVariant]) === false) {
			return ['error' => ['success' => false, 'message' => 'Unknown RGS template variant: ' . $templateVariant]];
		}

		$seed = $this->readRgsSeed(fileName: $fileMap[$templateVariant]);
		if (isset($seed['error']) === true) {
			return $seed;
		}

		$data = $seed['data'];

		$accounts = ($data['accounts'] ?? []);
		if (empty($accounts) === true) {
			return ['error' => ['success' => false, 'message' => 'Seed file contains no accounts.']];
		}

		return ['accounts' => $accounts];
	}//end loadSeedAccounts()

	/**
	 * Read and decode one RGS seed file.
	 *
	 * @param string $fileName The seed file name under Settings/seeds/.
	 *
	 * @return array{data: mixed}|array{error: array<string,mixed>}
	 */
	private function readRgsSeed(string $fileName): array {
		$seedPath = __DIR__ . '/../Settings/seeds/' . $fileName;
		if (file_exists($seedPath) === false) {
			$this->logger->error('Shillinq: seed file not found at ' . $seedPath);
			return ['error' => ['success' => false, 'message' => 'Seed file not found: ' . $fileName]];
		}

		$content = file_get_contents($seedPath);
		if ($content === false) {
			return ['error' => ['success' => false, 'message' => 'Failed to read seed file.']];
		}

		$data = json_decode($content, true);
		if (json_last_error() !== JSON_ERROR_NONE) {
			return ['error' => ['success' => false, 'message' => 'Failed to parse seed file: ' . json_last_error_msg()]];
		}

		return ['data' => $data];
	}//end readRgsSeed()

	/**
	 * The chart templates the setup wizard's template step offers: the shipped
	 * RGS variants, then every active office template as `office:<id>`.
	 *
	 * An office template that cannot be read leaves the shipped variants, so
	 * the step is never empty.
	 *
	 * @return array<int, array<string, mixed>> Options with `value` and `label`.
	 *
	 * @spec openspec/changes/archive/2026-11-25-ledger-multi-administration/specs/bookkeeping-multi-administratie/spec.md#requirement-a-new-administration-starts-from-an-office-template-req-lma-004
	 */
	public function chartTemplateChoices(): array {
		$choices = [
			['value' => 'mkb', 'label' => 'MKB'],
			['value' => 'zzp', 'label' => 'ZZP'],
			['value' => 'bbv', 'label' => 'BBV (government)'],
			['value' => LegislationPackSeeder::TEMPLATE_PREFIX.'be', 'label' => 'Belgian minimum chart (MAR/PCMN)'],
		];
		if ($this->isOpenRegisterAvailable() === false) {
			return $choices;
		}

		try {
			$templates = $this->chartTemplates()->activeTemplates();
		} catch (\Throwable $e) {
			$this->logger->warning('Shillinq: office templates could not be listed', ['exception' => $e]);
			return $choices;
		}

		foreach ($templates as $template) {
			if ($template['id'] === '') {
				continue;
			}

			$choices[] = [
				'value' => self::OFFICE_TEMPLATE_PREFIX.$template['id'],
				'label' => $template['name'],
				'office' => true,
				'version' => $template['version'],
				'accounts' => $template['accounts'],
				'dimensions' => $template['dimensions'],
			];
		}

		return $choices;
	}//end chartTemplateChoices()

	/**
	 * Seed an administration from an office template: its accounts and
	 * dimensions the administration does not have yet.
	 *
	 * @param string $templateId       The office template.
	 * @param string $administrationId The administration to seed.
	 *
	 * @return array<string,mixed> Result with success flag, seeded count, skipped count.
	 *
	 * @spec openspec/changes/archive/2026-11-25-ledger-multi-administration/specs/bookkeeping-multi-administratie/spec.md#requirement-a-new-administration-starts-from-an-office-template-req-lma-004
	 */
	private function seedOfficeTemplate(string $templateId, string $administrationId): array {
		try {
			$report = $this->chartTemplates()->seedFromTemplate(templateId: $templateId, administrationId: $administrationId);
		} catch (ChartTemplateRefusedException $e) {
			return ['success' => false, 'message' => $e->getMessage()];
		} catch (\Throwable $e) {
			$this->logger->error('Shillinq: office template seeding failed', ['exception' => $e, 'template' => $templateId]);
			return ['success' => false, 'message' => 'Office template seeding failed.'];
		}

		return [
			'success' => true,
			'seeded' => count($report['added']),
			'skipped' => count($report['skipped']),
			'message' => 'Office template seeded successfully.',
		];
	}//end seedOfficeTemplate()

	/**
	 * The office template service, resolved when a template is listed or seeded.
	 *
	 * @return ChartTemplateService
	 */
	private function chartTemplates(): ChartTemplateService {
		return $this->container->get(ChartTemplateService::class);
	}//end chartTemplates()

	/**
	 * Seed RJ-270 stages from the rj-270-stages.json seed file, idempotently.
	 *
	 * Imports the 4 canonical percentage-of-completion stage definitions.
	 * Deduplication key is stageId. Idempotent on re-run.
	 *
	 * @return array<string,mixed> Result with success flag, seeded count, skipped count.
	 *
	 * @spec openspec/changes/archive/2026-06-14-add-shillinq-consultancy-project-accounting/tasks.md#task-14
	 */
	public function seedRj270Stages(): array {
		return $this->seedGenericFile(seed: 'rj270');

	}//end seedRj270Stages()

	/**
	 * Seed the default Administration on a fresh install, idempotently.
	 *
	 * Single-administratie installs need exactly one valid Administration record so
	 * every financial entity has a valid administrationId FK target (REQ-MA-001).
	 * The seed (lib/Settings/seeds/administraties/default.json) is matched on
	 * administrationCode, so re-runs create no duplicates and operator edits to the
	 * default administration are preserved (REQ-MA-007).
	 *
	 * The result carries `administrationCode` (read from the seed file, not
	 * guessed) alongside `success`/`seeded`/`skipped` so callers — notably
	 * SetupController's `init-administration` action — can persist the real
	 * identifier of the created/existing record as `administration_id`
	 * instead of hardcoding it.
	 *
	 * @return array<string,mixed> Result with success flag, seeded count, skipped
	 *                             count, and administrationCode.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-multi-administratie/tasks.md#task-14
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	public function seedDefaultAdministration(): array {
		$result = $this->seedGenericFile(seed: 'defaultAdministration');

		if (($result['success'] ?? false) === true) {
			$result['administrationCode'] = $this->readDefaultAdministrationCode();
			$result['membership'] = $this->grantDefaultAdministrationMembership(
				administrationCode: $result['administrationCode']
			);
		}

		return $result;
	}//end seedDefaultAdministration()

	/**
	 * Grant the operator running first-time setup a membership on an administration.
	 *
	 * WHY THIS EXISTS (shillinq#569). Seeding an Administration record is not
	 * enough to make it usable: access is granted by an AdministrationMembership
	 * (REQ-MA-003), and NOTHING in the codebase created one. So every fresh
	 * install finished setup with `completed: true` and
	 * `GET /api/administrations/context` returning `administrations: []` — for
	 * every user, on every install — leaving every administration-scoped surface
	 * unreachable with no error anywhere.
	 *
	 * Role `eigenaar` with posting and closing rights: the caller has already
	 * passed `AuthorizedAdminSetting`, and an operator who provisions the default
	 * administration is its owner. Only the CALLING user is granted — this is not
	 * a broadcast to every account.
	 *
	 * ⚠️ The membership is written against the **administrationCode**, NOT the
	 * OpenRegister uuid, even though the uuid is the more "correct" identifier.
	 * `buildContext()` echoes this value back as `activeAdministrationId`, and
	 * consumers downstream already run on the code: the `administration_id`
	 * app-config holds `ADM-001` and ~20 call sites scope on it, and
	 * `tests/e2e/ci-seed.sh` stamps its booking fixtures with
	 * `activeAdministrationId`, falling back to the literal `ADM-001` when the
	 * context is empty. Writing the uuid here would silently switch that value
	 * from a code to a uuid and strand every fixture the seed created.
	 *
	 * `findAdministration()` resolves either id space, so this is a choice about
	 * which one the rest of the system sees — and the answer is the one it
	 * already uses.
	 *
	 * Idempotent: a membership for the same (userId, administrationId) is left
	 * alone, so re-running setup never duplicates or downgrades an existing grant.
	 * Never throws — a failure here is reported in the result and logged, and must
	 * not turn a successful seed into a failed setup action.
	 *
	 * @param string $administrationCode The administrationCode of the seeded administration.
	 *
	 * @return array<string,mixed> `{ granted: bool, reason?: string, administrationId?: string }`.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-multi-administratie/tasks.md#task-14
	 */
	private function grantDefaultAdministrationMembership(string $administrationCode): array {
		if ($administrationCode === '') {
			return ['granted' => false, 'reason' => 'no administrationCode'];
		}

		$user = $this->userSession->getUser();
		if ($user === null) {
			return ['granted' => false, 'reason' => 'no authenticated user'];
		}

		$userId = $user->getUID();

		try {
			$refusal = $this->saveDefaultAdministrationMembership(userId: $userId, administrationCode: $administrationCode);
		} catch (\Throwable $e) {
			$this->logger->error(
				'SettingsService: failed to grant default administration membership',
				['userId' => $userId, 'administrationCode' => $administrationCode, 'exception' => $e->getMessage()]
			);
			return ['granted' => false, 'reason' => 'exception: ' . $e->getMessage()];
		}//end try

		if ($refusal !== null) {
			return $refusal;
		}

		$administrationId = $administrationCode;

		$this->logger->info(
			'SettingsService: granted default administration membership',
			['userId' => $userId, 'administrationId' => $administrationId]
		);

		return ['granted' => true, 'administrationId' => $administrationId];
	}//end grantDefaultAdministrationMembership()

	/**
	 * Save the owner membership of the default administration, unless it is missing or already granted.
	 *
	 * @param string $userId             The user to grant the membership to.
	 * @param string $administrationCode The administrationCode of the seeded administration.
	 *
	 * @return array<string,mixed>|null The refusal result, or null when the membership was saved.
	 *
	 * @throws \Throwable When OpenRegister lookups or saves fail.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-multi-administratie/tasks.md#task-14
	 */
	private function saveDefaultAdministrationMembership(string $userId, string $administrationCode): array|null {
		$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
		$registerSlug = $this->getRegisterSlug();

		// Confirm the administration exists before granting anything, by the
		// administrationCode — a real JSON property, and therefore filterable.
		// Filtering on `id` here would match nothing (see findAdministration()).
		$administrations = $this->findOneRecord(objectService: $objectService, query: [
			'register' => $registerSlug,
			'schema' => 'Administration',
			'filters' => ['administrationCode' => $administrationCode],
		]);

		if (empty($administrations) === true) {
			return ['granted' => false, 'reason' => 'administration not found: ' . $administrationCode];
		}

		// The code is the id space the rest of the system runs on — see the
		// docblock. Deliberately not the uuid.
		$administrationId = $administrationCode;

		$filters = ['userId' => $userId, 'administrationId' => $administrationId];
		$existing = $this->findOneRecord(objectService: $objectService, query: [
			'register' => $registerSlug,
			'schema' => 'AdministrationMembership',
			'filters' => $filters,
		]);

		if (empty($existing) === false) {
			return ['granted' => false, 'reason' => 'already a member', 'administrationId' => $administrationId];
		}

		$this->saveOwnerMembership(objectService: $objectService, grant: [
			'registerSlug' => $registerSlug,
			'userId' => $userId,
			'administrationId' => $administrationId,
		]);

		return null;
	}//end saveDefaultAdministrationMembership()

	/**
	 * Save an owner (`eigenaar`) AdministrationMembership valid from today.
	 *
	 * @param mixed                $objectService OpenRegister's ObjectService.
	 * @param array<string, mixed> $grant         Keys: registerSlug (the register to write to), userId (the member, also recorded as the granter),
	 *                                            administrationId (the administration the membership is for).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-multi-administratie/tasks.md#task-14
	 */
	private function saveOwnerMembership(mixed $objectService, array $grant): void {
		$registerSlug     = (string)$grant['registerSlug'];
		$userId           = (string)$grant['userId'];
		$administrationId = (string)$grant['administrationId'];
		$objectService->saveObject(
			object: [
				'userId' => $userId,
				'administrationId' => $administrationId,
				'role' => 'eigenaar',
				'mayPostJournalEntries' => true,
				'mayCloseFiscalYear' => true,
				'validFrom' => date('Y-m-d'),
				'validUntil' => null,
				'grantedBy' => $userId,
			],
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $registerSlug, schema: 'AdministrationMembership'))
		);
	}//end saveOwnerMembership()

	/**
	 * Read the `administrationCode` of the bundled default-administration seed.
	 *
	 * Single source of truth for the identifier `seedDefaultAdministration()`
	 * creates/finds, so callers never need to hardcode it.
	 *
	 * @return string The administrationCode, or '' if the seed file is missing/invalid.
	 */
	private function readDefaultAdministrationCode(): string {
		$seedPath = __DIR__ . '/../Settings/seeds/administraties/default.json';
		if (file_exists($seedPath) === false) {
			return '';
		}

		$content = file_get_contents($seedPath);
		if ($content === false) {
			return '';
		}

		$data = json_decode($content, true);
		if (json_last_error() !== JSON_ERROR_NONE) {
			return '';
		}

		return (string)($data['administrations'][0]['administrationCode'] ?? '');
	}//end readDefaultAdministrationCode()

	/**
	 * Seed statutory BTW tariffs from btw-tariffs-2026.json, idempotently.
	 *
	 * Imports the current Dutch VAT rates into the VatTariff schema. Deduplication
	 * key is code. Idempotent on re-run; operator-added rates are preserved.
	 *
	 * @return array<string,mixed> Result with success flag, seeded count, skipped count.
	 *
	 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
	 */
	public function seedBtwTariffs(): array {
		return $this->seedGenericFile(seed: 'btw');

	}//end seedBtwTariffs()

	/**
	 * Seed the BBV task_field catalogue from bbv-taakvelden-2024.json, idempotently.
	 *
	 * Imports the canonical Besluit BBV bijlage IV task_fields into the BbvTaakveld
	 * schema. Deduplication key is code. Idempotent on re-run.
	 *
	 * @return array<string,mixed> Result with success flag, seeded count, skipped count.
	 *
	 * @spec openspec/specs/bookkeeping-bbv-compliance/spec.md
	 */
	public function seedBbvTaakvelden(): array {
		return $this->seedGenericFile(seed: 'taakvelden');

	}//end seedBbvTaakvelden()

	/**
	 * Seed FixedAsset + DepreciationSchedule demo records, idempotently (REQ-FA-001..010).
	 *
	 * Reads `lib/Settings/seeds/fixed-assets-demo.json` and imports four
	 * realistic Dutch SMB scenarios (company vehicle, office building,
	 * computer equipment, retired asset) together with their 2026
	 * DepreciationSchedule records. Each FixedAsset carries both the
	 * canonical fields (assetCategory / usefulLifeMonths / lifecycleState)
	 * and the REQ-FA-002 operator-facing aliases (assetType / usefulLifeYears
	 * / status). Deduplication key for both schemas is `assetNumber` /
	 * `scheduleNumber` + `administrationId`; idempotent on re-run.
	 *
	 * @param string $administrationId The administrationId to stamp on seeded records.
	 *
	 * @return array<string,mixed> Result with success flag, seeded count, skipped count.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-fixed-assets-depreciation/tasks.md#task-15
	 */
	public function seedFixedAssetsDemo(string $administrationId): array {
		if ($this->isOpenRegisterAvailable() === false) {
			return ['success' => false, 'message' => 'OpenRegister is not installed or enabled.'];
		}

		if ($administrationId === '') {
			return ['success' => false, 'message' => 'administrationId must not be empty.'];
		}

		$seedResult = $this->loadFixedAssetsDemoSeed();
		if (isset($seedResult['error']) === true) {
			return $seedResult['error'];
		}

		$data = $seedResult['data'];

		$fixedAssets = ($data['fixedAssets'] ?? []);
		$depreciationSchedules = ($data['depreciationSchedules'] ?? []);

		try {
			return $this->importFixedAssetsDemo(administrationId: $administrationId, fixedAssets: $fixedAssets, schedules: $depreciationSchedules);
		} catch (\Throwable $e) {
			$this->logger->error('Shillinq: fixed-assets demo seeding failed', ['exception' => $e->getMessage()]);
			return ['success' => false, 'message' => $e->getMessage()];
		}//end try

	}//end seedFixedAssetsDemo()

	/**
	 * Read and decode `lib/Settings/seeds/fixed-assets-demo.json`.
	 *
	 * Returns `['data' => mixed]` on success, or `['error' => array]` with a
	 * failure result array when the file is missing, unreadable or invalid JSON.
	 *
	 * @return array{data: mixed}|array{error: array<string,mixed>}
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-fixed-assets-depreciation/tasks.md#task-15
	 */
	private function loadFixedAssetsDemoSeed(): array {
		$seedPath = __DIR__ . '/../Settings/seeds/fixed-assets-demo.json';
		if (file_exists($seedPath) === false) {
			return ['error' => ['success' => false, 'message' => 'Seed file not found: fixed-assets-demo.json']];
		}

		$content = file_get_contents($seedPath);
		if ($content === false) {
			return ['error' => ['success' => false, 'message' => 'Failed to read fixed-assets-demo.json']];
		}

		$data = json_decode($content, true);
		if (json_last_error() !== JSON_ERROR_NONE) {
			return [
				'error' => [
					'success' => false,
					'message' => 'Failed to parse fixed-assets-demo.json: ' . json_last_error_msg(),
				],
			];
		}

		return ['data' => $data];
	}//end loadFixedAssetsDemoSeed()

	/**
	 * Seed the demo FixedAssets and their DepreciationSchedules, then log and report the counts.
	 *
	 * @param string       $administrationId The administrationId to stamp on seeded records.
	 * @param array<mixed> $fixedAssets      FixedAsset rows from the seed file.
	 * @param array<mixed> $schedules        DepreciationSchedule rows from the seed file.
	 *
	 * @return array<string,mixed> Result with success flag and seeded/skipped counts.
	 *
	 * @throws \Throwable When OpenRegister lookups or saves fail.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-fixed-assets-depreciation/tasks.md#task-15
	 */
	private function importFixedAssetsDemo(string $administrationId, array $fixedAssets, array $schedules): array {
		$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
		$registerSlug = $this->getRegisterSlug();
		$assets = $this->seedDemoFixedAssets(
			objectService: $objectService,
			seed: ['registerSlug' => $registerSlug, 'fixedAssets' => $fixedAssets, 'administrationId' => $administrationId]
		);
		$seededSchedules = 0;
		$skippedSchedules = 0;

		foreach ($schedules as $schedule) {
			$schedule['administrationId'] = $administrationId;
			$schedule = $this->linkDemoScheduleToAsset(schedule: $schedule, assetUuidByNumber: $assets['uuids']);

			if ($this->seedDemoSchedule(objectService: $objectService, registerSlug: $registerSlug, schedule: $schedule) === false) {
				$skippedSchedules++;
				continue;
			}

			$seededSchedules++;
		}

		return $this->reportFixedAssetsDemo(
			counts: [
				'seededAssets' => $assets['seeded'],
				'skippedAssets' => $assets['skipped'],
				'seededSchedules' => $seededSchedules,
				'skippedSchedules' => $skippedSchedules,
			]
		);
	}//end importFixedAssetsDemo()

	/**
	 * Seed every demo FixedAsset and collect the asset UUIDs by assetNumber.
	 *
	 * @param mixed                $objectService OpenRegister's ObjectService.
	 * @param array<string, mixed> $seed          Keys: registerSlug (the register to write to), fixedAssets (FixedAsset rows from the seed file),
	 *                                            administrationId (the administrationId to stamp on seeded records).
	 *
	 * @return array{seeded: int, skipped: int, uuids: array<string,string>}
	 *
	 * @throws \Throwable When OpenRegister lookups or saves fail.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-fixed-assets-depreciation/tasks.md#task-15
	 */
	private function seedDemoFixedAssets(mixed $objectService, array $seed): array {
		$registerSlug     = (string)$seed['registerSlug'];
		$fixedAssets      = $seed['fixedAssets'];
		$administrationId = (string)$seed['administrationId'];
		$result           = ['seeded' => 0, 'skipped' => 0, 'uuids' => []];

		foreach ($fixedAssets as $asset) {
			$asset['administrationId'] = $administrationId;

			$outcome = $this->seedDemoFixedAsset(objectService: $objectService, registerSlug: $registerSlug, asset: $asset);
			if ($outcome['seeded'] === true) {
				$result['seeded']++;
			} else {
				$result['skipped']++;
			}

			if ($outcome['uuid'] !== '') {
				$result['uuids'][$asset['assetNumber']] = $outcome['uuid'];
			}
		}

		return $result;
	}//end seedDemoFixedAssets()

	/**
	 * Resolve a demo schedule's assetNumber to the assetRef UUID and drop the assetNumber.
	 *
	 * @param array<string,mixed>  $schedule          The schedule row.
	 * @param array<string,string> $assetUuidByNumber Asset UUIDs keyed by assetNumber.
	 *
	 * @return array<string,mixed> The schedule row with assetRef set when resolvable.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-fixed-assets-depreciation/tasks.md#task-15
	 */
	private function linkDemoScheduleToAsset(array $schedule, array $assetUuidByNumber): array {
		// Resolve assetNumber → assetRef UUID.
		$assetNumber = (string)($schedule['assetNumber'] ?? '');
		if ($assetNumber !== '' && isset($assetUuidByNumber[$assetNumber]) === true) {
			$schedule['assetRef'] = $assetUuidByNumber[$assetNumber];
		}

		unset($schedule['assetNumber']);

		return $schedule;
	}//end linkDemoScheduleToAsset()

	/**
	 * Log the fixed-assets demo counts and build the success result.
	 *
	 * @param array<string,int> $counts The seeded and skipped counts per schema.
	 *
	 * @return array<string,mixed> Result with success flag and the counts.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-fixed-assets-depreciation/tasks.md#task-15
	 */
	private function reportFixedAssetsDemo(array $counts): array {
		$this->logger->info('Shillinq: fixed-assets demo seeded', $counts);

		return array_merge(
			[
				'success' => true,
				'message' => 'FixedAsset + DepreciationSchedule demo records seeded successfully.',
			],
			$counts
		);
	}//end reportFixedAssetsDemo()

	/**
	 * Find the one record of a schema that matches the given filters.
	 *
	 * @param mixed               $objectService OpenRegister's ObjectService.
	 * @param array<string,mixed> $query         Keys: register (the register to search), schema (the schema to search), filters (the deduplication
	 *                                           filters).
	 *
	 * @return mixed The findAll result, at most one row.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-fixed-assets-depreciation/tasks.md#task-15
	 */
	private function findOneRecord(mixed $objectService, array $query): mixed {
		$registerSlug = (string)$query['register'];
		$schema       = (string)$query['schema'];
		$filters      = $query['filters'];

		return $objectService
			->setRegister($registerSlug)
			->setSchema($schema)
			->findAll(['filters' => $filters, 'limit' => 1]);
	}//end findOneRecord()

	/**
	 * Save one demo FixedAsset unless a record with its assetNumber already exists.
	 *
	 * @param mixed               $objectService OpenRegister's ObjectService.
	 * @param string              $registerSlug  The register to write to.
	 * @param array<string,mixed> $asset         The asset row, already stamped with its administrationId.
	 *
	 * @return array{seeded: bool, uuid: string} Whether it was saved, and the UUID of the saved or existing record.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-fixed-assets-depreciation/tasks.md#task-15
	 */
	private function seedDemoFixedAsset(mixed $objectService, string $registerSlug, array $asset): array {
		$filters = ['assetNumber' => $asset['assetNumber'], 'administrationId' => $asset['administrationId']];
		$existing = $this->findOneRecord(objectService: $objectService, query: [
			'register' => $registerSlug,
			'schema' => 'FixedAsset',
			'filters' => $filters,
		]);

		if (empty($existing) === false) {
			// Cache the existing UUID for schedule linking.
			$firstRow = $existing[0];
			return ['seeded' => false, 'uuid' => ObjectIdentifier::resolve(saved: $firstRow)];
		}

		$saved = $objectService->saveObject(
			object: $asset,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $registerSlug, schema: 'FixedAsset'))
		);

		return ['seeded' => true, 'uuid' => ObjectIdentifier::resolve(saved: $saved)];
	}//end seedDemoFixedAsset()

	/**
	 * Save one demo DepreciationSchedule unless a record with its scheduleNumber already exists.
	 *
	 * @param mixed               $objectService OpenRegister's ObjectService.
	 * @param string              $registerSlug  The register to write to.
	 * @param array<string,mixed> $schedule      The schedule row, already stamped with its administrationId.
	 *
	 * @return bool True when the schedule was saved, false when it already existed.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-fixed-assets-depreciation/tasks.md#task-15
	 */
	private function seedDemoSchedule(mixed $objectService, string $registerSlug, array $schedule): bool {
		$filters = ['scheduleNumber' => $schedule['scheduleNumber'], 'administrationId' => $schedule['administrationId']];
		$existing = $this->findOneRecord(objectService: $objectService, query: [
			'register' => $registerSlug,
			'schema' => 'DepreciationSchedule',
			'filters' => $filters,
		]);

		if (empty($existing) === false) {
			return false;
		}

		$objectService->saveObject(
			object: $schedule,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $registerSlug, schema: 'DepreciationSchedule'))
		);

		return true;
	}//end seedDemoSchedule()

	/**
	 * The per-administration BBV seeds, run with this service's register settings.
	 *
	 * @return BbvAdministrationSeedService
	 *
	 * @spec openspec/specs/bookkeeping-bbv-compliance/spec.md (REQ-BBV-006)
	 */
	private function bbvAdministrationSeeds(): BbvAdministrationSeedService {
		return new BbvAdministrationSeedService(
			settings: $this->registerLocation,
			importer: $this->seedImporter(),
			appConfig: $this->appConfig,
			logger: $this->logger,
		);
	}//end bbvAdministrationSeeds()

	/**
	 * Seed the default RGS → BBV account mapping for a municipal administration
	 *
	 * @param string $administrationId The administration id.
	 * @param string $administrationType The administration type.
	 *
	 * @return array<string, mixed> Result with success flag, seeded count, skipped count.
	 *
	 * @spec openspec/specs/bookkeeping-bbv-compliance/spec.md (REQ-BBV-006)
	 */
	public function seedBbvAccountMappings(string $administrationId, string $administrationType): array {
		return $this->bbvAdministrationSeeds()->seedBbvAccountMappings(administrationId: $administrationId, administrationType: $administrationType);
	}//end seedBbvAccountMappings()

	/**
	 * Seed default rate-card templates from rate-card-templates.json, idempotently.
	 *
	 * @param string $administrationId The administrationId to stamp on seeded records.
	 *
	 * @return array<string,mixed> Result with success flag, seeded count, skipped count.
	 *
	 * @spec openspec/changes/archive/2026-06-14-add-shillinq-consultancy-project-accounting/tasks.md#task-14
	 */
	public function seedRateCardTemplates(string $administrationId): array {
		return $this->templateSeeds()->seedRateCardTemplates(administrationId: $administrationId);
	}//end seedRateCardTemplates()

	/**
	 * Seed a single-schema seed file that needs no administrationId, as the system user.
	 *
	 * @param string $seed Key in GENERIC_SEEDS.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec exclude system-context adoption
	 */
	private function seedGenericFile(string $seed): array {
		[$seedFileName, $itemsKey, $dedupeKey, $schema, $logLabel] = self::GENERIC_SEEDS[$seed];
		if ($this->isOpenRegisterAvailable() === false) {
			return ['success' => false, 'message' => 'OpenRegister is not installed or enabled.'];
		}

		$importer = $this->seedImporter();
		$file = $importer->read(fileName: $seedFileName);
		if (isset($file['error']) === true) {
			return $file['error'];
		}

		$items = ($file['data'][$itemsKey] ?? []);
		if (empty($items) === true) {
			return ['success' => false, 'message' => 'Seed file ' . $seedFileName . ' contains no ' . $itemsKey . '.'];
		}

		return $importer->importAsSystem(
			import: new SeedImport(schema: $schema, rows: $items, match: static fn ($item): array => [$dedupeKey => $item[$dedupeKey]]),
			messages: new SeedMessages(
				seededLog: 'Shillinq: ' . $logLabel . ' seeded',
				seededMessage: $logLabel . ' seeded successfully.',
				failedLog: 'Shillinq: ' . $logLabel . ' seeding failed',
			)
		);
	}//end seedGenericFile()

	/**
	 * Seed retention rules from the Selectielijst Gemeenten 2020 seed file, idempotently.
	 *

	 * @return array<string,mixed> Result with success flag, seeded count, skipped count.
	 *
	 * @spec openspec/changes/archive/2026-06-14-add-shillinq-archiefwet-retention/tasks.md#task-11
	 */
	public function seedSelectielijst(): array {
		return $this->templateSeeds()->seedSelectielijst();
	}//end seedSelectielijst()

	/**
	 * Seed example allocation rules from the bundled seed files, idempotently.
	 *
	 * @param string $administrationId The administrationId to stamp on seeded records.
	 *
	 * @return array<string,mixed> Result with success flag, seeded count, skipped count.
	 *
	 * @spec openspec/changes/archive/2026-06-14-add-shillinq-cost-centers-dimensions/tasks.md#task-11
	 */
	public function seedAllocationRules(string $administrationId): array {
		return $this->templateSeeds()->seedAllocationRules(administrationId: $administrationId);
	}//end seedAllocationRules()

	/**
	 * Load configuration from shillinq_register.json via OpenRegister.
	 *
	 * Skips import when the register is already configured (idempotent).
	 * Use {@see self::loadConfigurationForced()} to bypass this guard.
	 *
	 * @return array<string,mixed> Result with success flag, message, and version.
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-25-app-administration/tasks.md#task-2
	 */
	public function loadConfiguration(): array {
		return $this->runLoadConfiguration(force: false);
	}//end loadConfiguration()

	/**
	 * Force re-import of configuration from shillinq_register.json via OpenRegister.
	 *
	 * Bypasses the already-configured guard and always re-imports.
	 * Use {@see self::loadConfiguration()} for the idempotent variant.
	 *
	 * @return array<string,mixed> Result with success flag, message, and version.
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-25-app-administration/tasks.md#task-2
	 */
	public function loadConfigurationForced(): array {
		return $this->runLoadConfiguration(force: true);
	}//end loadConfigurationForced()

	/**
	 * Load and parse the shillinq_register.json configuration file.
	 *
	 * Returns the parsed data array on success, or an error result array on
	 * failure (same shape as the public load methods so callers can return it).
	 *
	 * @return array<string,mixed> Either ['data' => array, 'version' => string]
	 *                             or ['success' => false, 'message' => string]
	 */
	private function loadRegisterConfigData(): array {
		$base = $this->readBaseRegisterConfig();
		if (isset($base['success']) === true) {
			return $base;
		}

		$merged = $this->mergeRegisterFragments(configData: $base['data']);
		$configData = $merged['data'];
		$fragmentSig = $merged['signature'];

		// Fold the fragment signature into the version so OpenRegister's
		// version-gated importFromApp re-imports whenever fragments change.
		$version = ($configData['info']['version'] ?? '0.0.0');
		if ($fragmentSig !== '') {
			$version .= '+frag.' . substr(md5($fragmentSig), 0, 8);
		}

		return [
			'data' => $configData,
			'version' => $version,
		];
	}//end loadRegisterConfigData()

	/**
	 * Read and parse the base shillinq_register.json file.
	 *
	 * @return array<string,mixed> Either ['data' => mixed] or ['success' => false, 'message' => string]
	 */
	private function readBaseRegisterConfig(): array {
		$configPath = __DIR__ . '/../Settings/shillinq_register.json';
		if (file_exists($configPath) === false) {
			$this->logger->error('Shillinq: shillinq_register.json not found at ' . $configPath);
			return [
				'success' => false,
				'message' => 'Configuration file shillinq_register.json not found.',
			];
		}

		$configContent = file_get_contents($configPath);
		if ($configContent === false) {
			$this->logger->error('Shillinq: failed to read shillinq_register.json');
			return [
				'success' => false,
				'message' => 'Failed to read configuration file.',
			];
		}

		$configData = json_decode($configContent, true);
		if (json_last_error() !== JSON_ERROR_NONE) {
			$this->logger->error('Shillinq: failed to parse shillinq_register.json: ' . json_last_error_msg());
			return [
				'success' => false,
				'message' => 'Failed to parse configuration file: ' . json_last_error_msg(),
			];
		}

		return ['data' => $configData];
	}//end readBaseRegisterConfig()

	/**
	 * Merge the register fragments from Settings/register.d/*.json over the base configuration.
	 *
	 * @param mixed $configData The parsed base configuration.
	 *
	 * @return array{data: mixed, signature: string} The merged configuration and the fragment signature.
	 */
	private function mergeRegisterFragments(mixed $configData): array {
		// ADR-037: merge modular register fragments from Settings/register.d/*.json.
		// Each OpenSpec change drops its own fragment file instead of editing this
		// monolith, so concurrent builds touch disjoint files (no merge conflicts).
		// OpenAPI `components.schemas` / `paths` are keyed objects, so disjoint
		// fragments union cleanly by key.
		$fragmentDir = __DIR__ . '/../Settings/register.d';
		$fragmentSig = '';
		if (is_dir($fragmentDir) === true) {
			$fragmentFiles = glob($fragmentDir . '/*.json');
			sort($fragmentFiles);
			foreach ($fragmentFiles as $fragmentFile) {
				$fragment = $this->readRegisterFragment(fragmentFile: $fragmentFile);
				if ($fragment === null) {
					continue;
				}

				$configData = self::deepMergeConfig(base: $configData, overlay: $fragment['data']);
				$fragmentSig .= basename($fragmentFile) . ':' . md5($fragment['content']) . ';';
			}
		}

		return ['data' => $configData, 'signature' => $fragmentSig];
	}//end mergeRegisterFragments()

	/**
	 * Read and parse one register fragment file.
	 *
	 * @param string $fragmentFile The fragment file path.
	 *
	 * @return array{data: mixed, content: string}|null The parsed fragment and its raw content, or null when unusable.
	 */
	private function readRegisterFragment(string $fragmentFile): array|null {
		$fragmentContent = file_get_contents($fragmentFile);
		if ($fragmentContent === false) {
			return null;
		}

		$fragmentData = json_decode($fragmentContent, true);
		if (json_last_error() !== JSON_ERROR_NONE) {
			$this->logger->warning(
				'Shillinq: skipping malformed register fragment ' . basename($fragmentFile)
				. ': ' . json_last_error_msg()
			);
			return null;
		}

		return ['data' => $fragmentData, 'content' => $fragmentContent];
	}//end readRegisterFragment()

	/**
	 * Deep-merge a register fragment onto the base config (ADR-037).
	 *
	 * Associative arrays (OpenAPI objects like `components.schemas`, `paths`) are
	 * merged by key union (recursing on shared keys); list arrays are concatenated;
	 * scalars in the fragment overwrite the base. Disjoint fragments never collide.
	 *
	 * @param array<mixed> $base The accumulated config.
	 * @param array<mixed> $overlay The fragment to merge in.
	 *
	 * @return array<mixed> The merged config.
	 */
	private static function deepMergeConfig(array $base, array $overlay): array {
		foreach ($overlay as $key => $value) {
			if (is_array($value) === true && isset($base[$key]) === true && is_array($base[$key]) === true) {
				$base[$key] = self::mergeShared(base: $base[$key], overlay: $value);
				continue;
			}

			$base[$key] = $value;
		}

		return $base;
	}//end deepMergeConfig()

	/**
	 * Merge two arrays found under the same key: concatenate lists, union objects.
	 *
	 * @param array<mixed> $base    The accumulated value.
	 * @param array<mixed> $overlay The fragment's value.
	 *
	 * @return array<mixed> The merged value.
	 */
	private static function mergeShared(array $base, array $overlay): array {
		if (self::isList(values: $base) === true && self::isList(values: $overlay) === true) {
			return array_merge($base, $overlay);
		}

		// A list meeting a map keyed by name (some fragments write `components.objects`
		// that way) is still one collection: append the map's values. Merging by key
		// instead overwrote positions 0..n and dropped most seed objects (shillinq#5565).
		if (self::isFilledList(values: $base) === true || self::isFilledList(values: $overlay) === true) {
			return array_merge(array_values($base), array_values($overlay));
		}

		return self::deepMergeConfig(base: $base, overlay: $overlay);
	}//end mergeShared()

	/**
	 * Whether an array is a zero-based list with at least one entry.
	 *
	 * @param array<mixed> $values The array.
	 *
	 * @return bool
	 */
	private static function isFilledList(array $values): bool {
		return ($values !== [] && self::isList(values: $values) === true);
	}//end isFilledList()

	/**
	 * Whether an array is empty or a zero-based list.
	 *
	 * @param array<mixed> $values The array.
	 *
	 * @return bool
	 */
	private static function isList(array $values): bool {
		return ($values === [] || array_keys($values) === range(0, (count($values) - 1)));
	}//end isList()

	/**
	 * Internal implementation for loadConfiguration / loadConfigurationForced.
	 *
	 * @param bool $force Force re-import even if already configured.
	 *
	 * @return array<string,mixed>
	 */
	private function runLoadConfiguration(bool $force): array {
		if ($this->isOpenRegisterAvailable() === false) {
			$this->logger->warning('Shillinq: OpenRegister not available, skipping register initialization');
			return [
				'success' => false,
				'message' => 'OpenRegister is not installed or enabled.',
			];
		}

		try {
			return $this->importRegisterConfiguration(force: $force);
		} catch (\Throwable $e) {
			$this->logger->error(
				'Shillinq: configuration import failed',
				['exception' => $e->getMessage()]
			);
			return [
				'success' => false,
				'message' => $e->getMessage(),
			];
		}//end try
	}//end runLoadConfiguration()

	/**
	 * Import the register configuration through OpenRegister and classify the outcome.
	 *
	 * @param bool $force Force re-import even if already configured.
	 *
	 * @return array<string,mixed>
	 *
	 * @throws \Throwable When loading or importing the configuration fails.
	 */
	private function importRegisterConfiguration(bool $force): array {
		$configLoad = $this->loadRegisterConfigData();
		if (isset($configLoad['success']) === true && $configLoad['success'] === false) {
			return $configLoad;
		}

		$configData = $configLoad['data'];
		$configVersion = $configLoad['version'];

		$configurationService = $this->container->get('OCA\OpenRegister\Service\ConfigurationService');
		$result = (new OpenRegisterAppImport())->run(
			importer: $configurationService,
			import: ['appId' => AppIdentity::APP_ID, 'data' => $configData, 'version' => $configVersion, 'force' => $force]
		);

		if (empty($result) === false) {
			return $this->classifyConfigurationImport(result: $result);
		}

		// C8: OR's importFromApp returns an all-empty result on the version-unchanged
		// idempotent-skip path (force=false, same version as previously imported).
		// This is not a failure — it means the register is already up-to-date.
		// Classifying it as failure caused every routine `occ upgrade` to log
		// "schema import failed, skipping account seed" even when nothing was wrong.
		$this->logger->info('Shillinq: register configuration already up-to-date (version-unchanged skip)');
		return [
			'success' => true,
			'skipped' => true,
			'message' => 'Configuration already up-to-date (version-unchanged skip).',
		];
	}//end importRegisterConfiguration()

	/**
	 * Turn a non-empty importFromApp result into the load result, logging errors, warnings and skipped seeds.
	 *
	 * @param array<string,mixed> $result The importFromApp result.
	 *
	 * @return array<string,mixed>
	 */
	private function classifyConfigurationImport(array $result): array {
		$errors = ($result['errors'] ?? []);
		$warnings = ($result['warnings'] ?? []);

		// A seed object that fails its schema's `required` list is skipped
		// ONE BY ONE by OpenRegister's ImportHandler (per-entity resilience):
		// it increments $result['skipped'] and logs a WARNING, then keeps
		// going. It does NOT raise an error, so every branch below used to
		// report `success: true` over a partially-imported register — and
		// `occ app:enable` exits 0. That is why a broken seed stayed
		// invisible until an endpoint merely LOOKED empty:
		// GET /api/v2/calendars returned 200 {"calendars":[]} and the whole
		// bookings collection failed against calendar code that was never
		// wrong. Surface the count and the names instead of discarding them.
		//
		// Deliberately NOT fatal: flipping success to false here would make
		// `occ app:enable` / `occ upgrade` fail on EXISTING installs that
		// already carry these seeds, which would brick an upgrade for a
		// data defect that is not new. The count is reported, logged at
		// error level and returned to the admin UI; the ratchet in
		// tests/validate-seeds.js is what actually stops new ones landing.
		$skipped = ($result['skipped'] ?? []);
		$skippedSeeds = (int)($skipped['objects'] ?? 0) + (int)($skipped['seedObjects'] ?? 0);

		if (empty($errors) === false) {
			return $this->configurationImportFailed(result: $result);
		}

		if (empty($warnings) === false) {
			$this->logger->warning(
				'Shillinq: register configuration imported with warnings',
				['warnings' => $warnings]
			);
		}

		if ($skippedSeeds > 0) {
			return $this->configurationImportSkippedSeeds(result: $result, skippedSeeds: $skippedSeeds);
		}

		$this->logger->info('Shillinq: register configuration imported successfully');
		return [
			'success' => true,
			'message' => 'Configuration imported successfully.',
			'skippedSeedObjects' => 0,
			'warnings' => $warnings,
			'version' => ($result['version'] ?? 'unknown'),
		];
	}//end classifyConfigurationImport()

	/**
	 * Log and report a configuration import that returned errors.
	 *
	 * @param array<string,mixed> $result The importFromApp result.
	 *
	 * @return array<string,mixed>
	 */
	private function configurationImportFailed(array $result): array {
		$errors = ($result['errors'] ?? []);
		$warnings = ($result['warnings'] ?? []);

		$this->logger->error(
			'Shillinq: register configuration imported with errors',
			['errors' => $errors]
		);
		return [
			'success' => false,
			'message' => 'Configuration import completed with errors.',
			'errors' => $errors,
			'warnings' => $warnings,
			'version' => ($result['version'] ?? 'unknown'),
		];
	}//end configurationImportFailed()

	/**
	 * Log and report a configuration import that skipped seed objects failing their schema.
	 *
	 * @param array<string,mixed> $result       The importFromApp result.
	 * @param int                 $skippedSeeds The number of seed objects that could not be imported.
	 *
	 * @return array<string,mixed>
	 */
	private function configurationImportSkippedSeeds(array $result, int $skippedSeeds): array {
		$skipped = ($result['skipped'] ?? []);
		$warnings = ($result['warnings'] ?? []);

		$this->logger->error(
			'Shillinq: register configuration imported, but ' . $skippedSeeds . ' seed object(s) could NOT be imported '
			. '— they do not satisfy their own schema\'s required list. Affected endpoints will return empty '
			. 'collections that look like a working-but-empty install. Run `node tests/validate-seeds.js` for the '
			. 'per-schema breakdown of which objects failed and which fields they are missing.',
			['skippedSeedObjects' => $skippedSeeds, 'skipped' => $skipped]
		);

		return [
			'success' => true,
			'message' => 'Configuration imported, but ' . $skippedSeeds . ' seed object(s) could not be imported.',
			'skippedSeedObjects' => $skippedSeeds,
			'skipped' => $skipped,
			'warnings' => $warnings,
			'version' => ($result['version'] ?? 'unknown'),
		];
	}//end configurationImportSkippedSeeds()

	/**
	 * The template and reference-rule seeds, run with this service's register settings.
	 *
	 * @return TemplateSeedService
	 *
	 * @spec openspec/changes/archive/2026-06-14-add-shillinq-archiefwet-retention/tasks.md#task-11
	 */
	private function templateSeeds(): TemplateSeedService {
		return new TemplateSeedService(registerLocation: $this->registerLocation, importer: $this->seedImporter(), logger: $this->logger);
	}//end templateSeeds()

	/**
	 * The inventory demo seeds, run with this service's register and administration settings.
	 *
	 * @return InventorySeedService
	 *
	 * @spec openspec/changes/archive/2026-06-14-inventory-stock-tracking/tasks.md#task-12
	 */
	private function inventorySeeds(): InventorySeedService {
		return new InventorySeedService(settings: $this, importer: $this->seedImporter(), logger: $this->logger);
	}//end inventorySeeds()

	/**
	 * The importer for seed files under lib/Settings/seeds/.
	 *
	 * @return SeedImporter
	 *
	 * @spec openspec/changes/archive/2026-06-14-inventory-stock-tracking/tasks.md#task-12
	 */
	private function seedImporter(): SeedImporter {
		return new SeedImporter(settings: $this->registerLocation, container: $this->container, logger: $this->logger);
	}//end seedImporter()

	/**
	 * Seed demo Barcode records from inventory-barcodes-demo.json, idempotently.
	 *
	 * @return array<string, mixed> Result with success flag, seeded count, skipped count, message.
	 *
	 * @spec openspec/changes/archive/2026-06-14-inventory-barcode-sku/tasks.md
	 */
	public function seedInventoryBarcodes(): array {
		return $this->inventorySeeds()->seedInventoryBarcodes();
	}//end seedInventoryBarcodes()

	/**
	 * Seed demo InventoryLot records from inventory-lots-demo.json, idempotently.
	 *
	 * @return array<string, mixed> Result with success flag, seeded count, skipped count, message.
	 *
	 * @spec openspec/changes/archive/2026-06-14-inventory-lot-batch-expiry/tasks.md
	 */
	public function seedInventoryLots(): array {
		return $this->inventorySeeds()->seedInventoryLots();
	}//end seedInventoryLots()

	/**
	 * Seed the demo InventoryValuation records, idempotently per administration.
	 *
	 * @param string $administrationId Administration scope for the seed.
	 *
	 * @return array<string, mixed> Result with success flag, seeded count, skipped count, message.
	 *
	 * @spec openspec/changes/archive/2026-06-14-inventory-valuation-fifo-avg/tasks.md#task-12
	 */
	public function seedInventoryValuationExamples(string $administrationId): array {
		return $this->inventorySeeds()->seedInventoryValuationExamples(administrationId: $administrationId);
	}//end seedInventoryValuationExamples()

	/**
	 * Seed the demo InventoryStock records, idempotently per administration.
	 *
	 * @param string $administrationId Administration scope for the seed.
	 *
	 * @return array<string, mixed> Result with success flag, seeded count, skipped count, message.
	 *
	 * @spec openspec/changes/archive/2026-06-14-inventory-stock-tracking/tasks.md#task-12
	 */
	public function seedInventoryStockExamples(string $administrationId): array {
		return $this->inventorySeeds()->seedInventoryStockExamples(administrationId: $administrationId);
	}//end seedInventoryStockExamples()

	/**
	 * Seed the default InventoryGLConfig for an administration, idempotently.
	 *
	 * @param string $administrationId Administration scope for the seed.
	 *
	 * @return array<string, mixed> Result with success flag, seeded count, skipped count, message.
	 *
	 * @spec openspec/changes/archive/2026-06-14-inventory-cogs-posting/tasks.md#task-11
	 */
	public function seedInventoryGLConfig(string $administrationId): array {
		return $this->inventorySeeds()->seedInventoryGLConfig(administrationId: $administrationId);
	}//end seedInventoryGLConfig()

	/**
	 * Seed the demo BBVProgramme records from
	 *
	 * @param string $administrationId The administration id.
	 *
	 * @return array<string, mixed> Result with success flag, seeded count, skipped count.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-waterschappen-bbv-variant-01-config-schemas-seed/tasks.md#seed-data
	 */
	public function seedBbvProgrammes(string $administrationId): array {
		return $this->bbvAdministrationSeeds()->seedBbvProgrammes(administrationId: $administrationId);
	}//end seedBbvProgrammes()

	/**
	 * Seed the demo BudgetBBVMapping records from
	 *
	 * @param string $administrationId The administration id.
	 *
	 * @return array<string, mixed> Result with success flag, seeded count, skipped count.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-waterschappen-bbv-variant-01-config-schemas-seed/tasks.md#seed-data
	 */
	public function seedBudgetBbvMappings(string $administrationId): array {
		return $this->bbvAdministrationSeeds()->seedBudgetBbvMappings(administrationId: $administrationId);
	}//end seedBudgetBbvMappings()

	/**
	 * Seed the default Archiefwet retention policies, idempotently.
	 *

	 * @return array<string,mixed> Result with success flag, seeded count, skipped count.
	 *
	 * @spec openspec/specs/bookkeeping-archiefwet-retention/spec.md (Task 13, REQ-RET-012)
	 */
	public function seedRetentionPolicies(): array {
		return $this->templateSeeds()->seedRetentionPolicies();
	}//end seedRetentionPolicies()

	/**
	 * Seed mandaat (signing-authority) templates from mandaat-templates.json, idempotently.
	 *
	 * @param string $administrationId The administrationId to stamp on seeded records.
	 *
	 * @return array<string,mixed> Result with success flag, seeded count, skipped count.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-verplichtingenadministratie/tasks.md
	 */
	public function seedMandateTemplates(string $administrationId): array {
		return $this->templateSeeds()->seedMandateTemplates(administrationId: $administrationId);
	}//end seedMandateTemplates()

	/**
	 * Import the three RJ 270 statement presentation manifests, idempotently.
	 *
	 * Reads rj270-balance-sheet.json, rj270-pl.json, and rj270-cash-flow.json from
	 * lib/Settings/statements/ and persists each into app config under a per-statement
	 * key (statement_manifest_<type>) only when the key is not already set. This makes
	 * the import idempotent and preserves operator edits across repair re-runs per
	 * REQ-FS-002: a manifest that the operator has customised is never re-overwritten.
	 *
	 * Financial-statement assembly itself is declarative (trial-balance aggregations
	 * composed against these manifests per ADR-031); this method ships only the
	 * presentation templates, no report-builder logic.
	 *
	 * @return array<string,mixed> Result with success flag, imported count, skipped count.
	 *
	 * @spec openspec/specs/bookkeeping-financial-statements/spec.md
	 */
	public function seedStatementManifests(): array {
		$files = [
			'balance-sheet' => 'rj270-balance-sheet.json',
			'profit-loss' => 'rj270-pl.json',
			'cash-flow' => 'rj270-cash-flow.json',
		];

		$imported = 0;
		$skipped = 0;

		foreach ($files as $type => $fileName) {
			$configKey = 'statement_manifest_' . $type;

			// Preserve operator edits: skip when the manifest is already persisted.
			$existing = $this->appConfig->getValueString(AppIdentity::APP_ID, $configKey, '');
			if ($existing !== '') {
				$skipped++;
				continue;
			}

			$manifest = $this->readStatementManifest(fileName: $fileName);
			if ($manifest === null) {
				continue;
			}

			$this->storeStatementManifest(configKey: $configKey, decoded: $manifest['decoded']);
			$imported++;
		}//end foreach

		return $this->reportStatementManifests(imported: $imported, skipped: $skipped);

	}//end seedStatementManifests()

	/**
	 * Read and decode one bundled statement manifest.
	 *
	 * @param string $fileName The manifest file name under Settings/statements/.
	 *
	 * @return array{decoded: mixed}|null The decoded manifest, or null when missing, unreadable or invalid JSON.
	 */
	private function readStatementManifest(string $fileName): array|null {
		$manifestPath = __DIR__ . '/../Settings/statements/' . $fileName;
		if (file_exists($manifestPath) === false) {
			$this->logger->warning('Shillinq: statement manifest not found: ' . $fileName);
			return null;
		}

		$content = file_get_contents($manifestPath);
		if ($content === false) {
			$this->logger->warning('Shillinq: failed to read statement manifest: ' . $fileName);
			return null;
		}

		$decoded = json_decode($content, true);
		if (json_last_error() !== JSON_ERROR_NONE) {
			$this->logger->warning(
				'Shillinq: failed to parse statement manifest ' . $fileName . ': ' . json_last_error_msg()
			);
			return null;
		}

		return ['decoded' => $decoded];
	}//end readStatementManifest()

	/**
	 * Stamp the import time on a statement manifest and persist it in app config.
	 *
	 * @param string $configKey The app config key to store the manifest under.
	 * @param mixed  $decoded   The decoded manifest.
	 *
	 * @return void
	 */
	private function storeStatementManifest(string $configKey, mixed $decoded): void {
		// Stamp the import timestamp so a future presentation-standard migration
		// (BBV — T3; IFRS full — T5) can tell template-sourced from operator-authored.
		if (isset($decoded['_meta']) === true && is_array($decoded['_meta']) === true) {
			$decoded['_meta']['imported'] = gmdate('Y-m-d\TH:i:s\Z');
		}

		$this->appConfig->setValueString(
			AppIdentity::APP_ID,
			$configKey,
			(string)json_encode($decoded)
		);
	}//end storeStatementManifest()

	/**
	 * Log the statement manifest counts and build the success result.
	 *
	 * @param int $imported Manifests imported.
	 * @param int $skipped  Manifests already persisted.
	 *
	 * @return array<string,mixed> Result with success flag and the counts.
	 */
	private function reportStatementManifests(int $imported, int $skipped): array {
		$this->logger->info(
			'Shillinq: statement manifests imported',
			['imported' => $imported, 'skipped' => $skipped]
		);

		return [
			'success' => true,
			'message' => 'Statement manifests imported.',
			'imported' => $imported,
			'skipped' => $skipped,
		];
	}//end reportStatementManifests()

	/**
	 * Seed the WMO (Wet Markt en Overheid) example records, idempotently per administration.
	 *
	 * Reads the four JSON files under `lib/Settings/seeds/commercial-activities/`:
	 *
	 *   - sportaccommodaties-gemeente.json      → CommercialActivity records (state=paused)
	 *   - waterschap-slibruimte.json            → CommercialActivity records (state=paused)
	 *   - abb-example-gemeente.json             → AlgemeenBelangBesluit records (status=concept)
	 *   - integral-cost-price-example-q1-2026.json → IntegralCostPrice records (status=voorlopig)
	 *
	 * Each record is stamped with the configured administrationId and deduped on its
	 * natural key (`code` for activities, `reference` for ABBs, `(commercialActivityId,period)`
	 * for IKPs) so re-runs preserve operator edits per REQ-WMO-001 / REQ-WMO-002 /
	 * REQ-WMO-005. All seeded records ship in paused / concept / voorlopig lifecycle
	 * states; operators promote them through the workflow when adopting the seed.
	 *
	 * Skipped when administrationId is empty (C2 — prevents "default" contamination
	 * of real tenant data).
	 *
	 * @param string $administrationId The administrationId to stamp on seeded records.
	 *
	 * @return array<string,mixed> Result with success flag and per-schema counts.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-market-government-separation/tasks.md
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-market-government-separation/tasks.md
	 */
	public function seedWmoCommercialActivities(string $administrationId): array {
		if ($this->isOpenRegisterAvailable() === false) {
			return [
				'success' => false,
				'message' => 'OpenRegister is not installed or enabled.',
			];
		}

		if ($administrationId === '') {
			return [
				'success' => false,
				'message' => 'administrationId must not be empty.',
			];
		}

		$seedDir = __DIR__ . '/../Settings/seeds/commercial-activities';
		if (is_dir($seedDir) === false) {
			return [
				'success' => false,
				'message' => 'WMO seed directory not found: ' . $seedDir,
			];
		}

		try {
			return $this->importWmoSeeds(seedDir: $seedDir, administrationId: $administrationId);
		} catch (\Throwable $e) {
			$this->logger->error(
				'Shillinq: WMO seeding failed',
				['exception' => $e->getMessage()]
			);
			return [
				'success' => false,
				'message' => $e->getMessage(),
			];
		}//end try

	}//end seedWmoCommercialActivities()

	/**
	 * Seed the records of every WMO seed file, then log and report the totals.
	 *
	 * @param string $seedDir          The commercial-activities seed directory.
	 * @param string $administrationId The administrationId to stamp on seeded records.
	 *
	 * @return array<string,mixed> Result with success flag and seeded/skipped totals.
	 *
	 * @throws \Throwable When OpenRegister lookups or saves fail.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-market-government-separation/tasks.md
	 */
	private function importWmoSeeds(string $seedDir, string $administrationId): array {
		$totalSeeded = 0;
		$totalSkipped = 0;
		$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
		$registerSlug = $this->getRegisterSlug();

		foreach ($this->wmoSeedFiles() as $filename => $spec) {
			$records = $this->readWmoSeedRecords(seedPath: $seedDir . '/' . $filename, filename: $filename, arrayKey: $spec[1]);
			if ($records === null) {
				continue;
			}

			foreach ($records as $record) {
				// Drop _meta-only keys that aren't schema properties.
				unset($record['_meta']);
				$record['administrationId'] = $administrationId;

				if ($this->seedWmoRecord(objectService: $objectService, seed: [
					'registerSlug' => $registerSlug,
					'spec' => $spec,
					'record' => $record,
				]) === false) {
					$totalSkipped++;
					continue;
				}

				$totalSeeded++;
			}
		}//end foreach

		return $this->reportWmoSeeds(seeded: $totalSeeded, skipped: $totalSkipped);
	}//end importWmoSeeds()

	/**
	 * The WMO seed files, each mapped to [schema, records key, dedupe key].
	 *
	 * @return array<string,array{0: string, 1: string, 2: string}>
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-market-government-separation/tasks.md
	 */
	private function wmoSeedFiles(): array {
		return [
			'sportaccommodaties-gemeente.json' => ['CommercialActivity', 'activities', 'code'],
			'waterschap-slibruimte.json' => ['CommercialActivity', 'activities', 'code'],
			'abb-example-gemeente.json' => ['AlgemeenBelangBesluit', 'besluiten', 'reference'],
			'integral-cost-price-example-q1-2026.json' => ['IntegralCostPrice', 'ikp', '__ikpKey'],
		];
	}//end wmoSeedFiles()

	/**
	 * Read one WMO seed file and return its records, or null when it cannot be used.
	 *
	 * @param string $seedPath The seed file path.
	 * @param string $filename The seed file name, for the warning log.
	 * @param string $arrayKey The key that holds the records.
	 *
	 * @return mixed The records, or null when the file is missing, unreadable or invalid JSON.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-market-government-separation/tasks.md
	 */
	private function readWmoSeedRecords(string $seedPath, string $filename, string $arrayKey): mixed {
		if (file_exists($seedPath) === false) {
			return null;
		}

		$content = file_get_contents($seedPath);
		if ($content === false) {
			return null;
		}

		$data = json_decode($content, true);
		if (json_last_error() !== JSON_ERROR_NONE) {
			$this->logger->warning(
				'Shillinq: failed to parse WMO seed file: ' . $filename,
				['error' => json_last_error_msg()]
			);
			return null;
		}

		return ($data[$arrayKey] ?? []);
	}//end readWmoSeedRecords()

	/**
	 * Save one WMO record unless a record with the same natural key already exists.
	 *
	 * @param mixed                $objectService OpenRegister's ObjectService.
	 * @param array<string, mixed> $seed          Keys: registerSlug (the register to write to), spec (the seed file's [schema, records key, dedupe
	 *                                            key]), record (the record, already stamped with its administrationId).
	 *
	 * @return bool True when the record was saved, false when it already existed.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-market-government-separation/tasks.md
	 */
	private function seedWmoRecord(mixed $objectService, array $seed): bool {
		$registerSlug = (string)$seed['registerSlug'];
		$spec         = $seed['spec'];
		$record       = $seed['record'];
		$schema       = $spec[0];
		$filter = $this->wmoDedupeFilter(record: $record, dedupeKey: $spec[2]);
		$existing = $this->findOneRecord(objectService: $objectService, query: ['register' => $registerSlug, 'schema' => $schema, 'filters' => $filter]);

		if (empty($existing) === false) {
			return false;
		}

		$objectService->saveObject(
			object: $record,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $registerSlug, schema: $schema))
		);

		return true;
	}//end seedWmoRecord()

	/**
	 * Build the dedupe filter for one WMO record.
	 *
	 * @param array<string,mixed> $record    The record, already stamped with its administrationId.
	 * @param string              $dedupeKey The natural key, or `__ikpKey` for (commercialActivityId, period).
	 *
	 * @return array<string,mixed> The findAll filters.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-market-government-separation/tasks.md
	 */
	private function wmoDedupeFilter(array $record, string $dedupeKey): array {
		$filter = ['administrationId' => $record['administrationId']];
		if ($dedupeKey === '__ikpKey') {
			$filter['commercialActivityId'] = ($record['commercialActivityId'] ?? '');
			$filter['period'] = ($record['period'] ?? '');
		} elseif (isset($record[$dedupeKey]) === true) {
			$filter[$dedupeKey] = $record[$dedupeKey];
		}

		return $filter;
	}//end wmoDedupeFilter()

	/**
	 * Log the WMO seed totals and build the success result.
	 *
	 * @param int $seeded  Records saved.
	 * @param int $skipped Records that already existed.
	 *
	 * @return array<string,mixed> Result with success flag and the totals.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-market-government-separation/tasks.md
	 */
	private function reportWmoSeeds(int $seeded, int $skipped): array {
		$this->logger->info(
			'Shillinq: WMO commercial activities seeded',
			['seeded' => $seeded, 'skipped' => $skipped]
		);

		return [
			'success' => true,
			'message' => 'WMO commercial activities seeded.',
			'seeded' => $seeded,
			'skipped' => $skipped,
		];
	}//end reportWmoSeeds()
}//end class
