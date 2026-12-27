<?php

/**
 * Contribution Invoice Builder
 *
 * The shape half of a school contribution raise, with no reads and no writes.
 * It checks a raise call whole before anything is written, and builds the
 * ARInvoice and the PaymentRequest one recipient becomes. Keeping it free of
 * OpenRegister lets the exact payload a guardian is billed with be tested on
 * its own, including the sentence the Wet vrijwillige ouderbijdrage asks for.
 *
 * Nothing here reads the owning app's schema. The caller passes the reference,
 * the text, the amount and the voluntary flag; shillinq stamps the reference.
 *
 * @category Service
 * @package  OCA\Shillinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/extracurricular-fee-to-shillinq/specs/school-contributions/spec.md (REQ-SCON-001)
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use DateTimeImmutable;
use OCA\Shillinq\Kernel\Exception\ContributionRefusedException;
use OCP\L10N\IFactory;

/**
 * Validates a raise call and builds the invoice and request per recipient.
 *
 * @spec openspec/changes/extracurricular-fee-to-shillinq/specs/school-contributions/spec.md (REQ-SCON-001)
 */
final class ContributionInvoiceBuilder {
	/**
	 * What a school contribution can be for.
	 *
	 * @var array<int, string>
	 */
	public const KINDS = ['parental-contribution', 'lunch-supervision', 'school-trip', 'activity', 'other'];

	/**
	 * The most recipients one call may carry. The owning app chunks above it;
	 * the raise is idempotent per child, so a retried chunk bills nobody twice.
	 *
	 * @var integer
	 */
	public const MAX_RECIPIENTS = 200;

	/**
	 * The parts of the chargeable that must be present.
	 *
	 * @var array<int, string>
	 */
	public const CHARGEABLE_PARTS = ['app', 'register', 'schema', 'id'];

	/**
	 * The request type every raised request carries.
	 *
	 * @var string
	 */
	public const REQUEST_TYPE = 'contribution';

	/**
	 * Days between the invoice date and the due date when none is given.
	 *
	 * @var integer
	 */
	private const DEFAULT_TERM_DAYS = 30;

	/**
	 * Constructor.
	 *
	 * @param IFactory $l10nFactory Nextcloud's translation factory, for the
	 *                              invoice text in the guardian's language.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IFactory $l10nFactory,
	) {
	}//end __construct()

	/**
	 * Check a raise call whole and return it normalised.
	 *
	 * A call that fails here writes nothing: a missing part of the chargeable or
	 * an amount of zero is a mistake in the caller, not in one guardian's row.
	 *
	 * @param array<string, mixed> $payload The call as the caller sent it.
	 * @param string $today Today as Y-m-d, the default invoice date.
	 *
	 * @return array<string, mixed> The normalised charge, with `recipients`.
	 *
	 * @throws ContributionRefusedException When the call cannot be raised as a whole.
	 *
	 * @spec openspec/changes/extracurricular-fee-to-shillinq/specs/school-contributions/spec.md (REQ-SCON-001)
	 * @spec openspec/changes/archive/2026-11-29-contribution-vat-rate/specs/school-contributions/spec.md (REQ-SCON-015)
	 */
	public function normaliseCharge(array $payload, string $today): array {
		$chargeable       = $this->normaliseChargeable(chargeable: ($payload['chargeable'] ?? null));
		$kind             = self::requiredKind(payload: $payload);
		$description      = self::requiredDescription(payload: $payload);
		$amount           = $this->requiredAmount(payload: $payload);
		self::assertVoluntaryFlag(payload: $payload);
		$administrationId = self::requiredAdministrationId(payload: $payload);
		$currency         = self::requiredCurrency(payload: $payload);
		$vatRate          = self::optionalVatRate(payload: $payload);

		$invoiceDate = $this->date(value: (string)($payload['invoiceDate'] ?? $today), field: 'invoiceDate');
		$dueDate     = $this->dueDate(payload: $payload, invoiceDate: $invoiceDate);

		return [
			'chargeable' => $chargeable,
			'kind' => $kind,
			'description' => $description,
			'amount' => $amount,
			'currency' => $currency,
			'vatRate' => $vatRate,
			'voluntary' => $payload['voluntary'],
			'administrationId' => $administrationId,
			'invoiceDate' => $invoiceDate,
			'dueDate' => $dueDate,
			'revenueAccount' => trim((string)($payload['revenueAccount'] ?? '')),
			'language' => $this->language(value: (string)($payload['language'] ?? 'nl')),
			'recipients' => $this->recipients(value: ($payload['recipients'] ?? null)),
		];
	}//end normaliseCharge()

	/**
	 * The charge's kind, refused when it is not a known one.
	 *
	 * @param array<string, mixed> $payload The charge request.
	 *
	 * @return string
	 *
	 * @throws ContributionRefusedException When the kind is unknown.
	 */
	private static function requiredKind(array $payload): string {
		$kind = (string)($payload['kind'] ?? '');
		if (in_array($kind, self::KINDS, true) === false) {
			throw new ContributionRefusedException(
				slug: 'contribution-unknown-kind',
				message: sprintf('Unknown kind "%s"; expected one of %s.', $kind, implode(', ', self::KINDS))
			);
		}

		return $kind;
	}//end requiredKind()

	/**
	 * The charge's description, refused when empty.
	 *
	 * @param array<string, mixed> $payload The charge request.
	 *
	 * @return string
	 *
	 * @throws ContributionRefusedException When the description is empty.
	 */
	private static function requiredDescription(array $payload): string {
		$description = trim((string)($payload['description'] ?? ''));
		if ($description === '') {
			throw new ContributionRefusedException(
				slug: 'contribution-description-missing',
				message: 'A contribution needs a description; it is the line on the invoice.'
			);
		}

		return $description;
	}//end requiredDescription()

	/**
	 * The charge's amount, refused when it is not above zero.
	 *
	 * @param array<string, mixed> $payload The charge request.
	 *
	 * @return float
	 *
	 * @throws ContributionRefusedException When there is no amount above zero.
	 */
	private function requiredAmount(array $payload): float {
		$amount = $this->money(value: ($payload['amount'] ?? null));
		if ($amount === null) {
			throw new ContributionRefusedException(slug: 'contribution-amount-not-positive', message: 'A contribution needs an amount above zero.');
		}

		return $amount;
	}//end requiredAmount()

	/**
	 * Refuse a charge that does not say whether it is voluntary.
	 *
	 * @param array<string, mixed> $payload The charge request.
	 *
	 * @return void
	 *
	 * @throws ContributionRefusedException When voluntary is not a boolean.
	 */
	private static function assertVoluntaryFlag(array $payload): void {
		if (is_bool($payload['voluntary'] ?? null) === false) {
			throw new ContributionRefusedException(
				slug: 'contribution-voluntary-missing',
				message: 'Say whether the contribution is voluntary: voluntary is true or false.'
			);
		}
	}//end assertVoluntaryFlag()

	/**
	 * The school's administration id, refused when malformed.
	 *
	 * @param array<string, mixed> $payload The charge request.
	 *
	 * @return string
	 *
	 * @throws ContributionRefusedException When the administrationId is malformed.
	 */
	private static function requiredAdministrationId(array $payload): string {
		$administrationId = trim((string)($payload['administrationId'] ?? ''));
		if (preg_match('/^[A-Za-z0-9_.\-]{1,64}$/', $administrationId) !== 1) {
			throw new ContributionRefusedException(
				slug: 'contribution-administration-missing',
				message: 'A contribution needs the administrationId of the school.'
			);
		}

		return $administrationId;
	}//end requiredAdministrationId()

	/**
	 * The ISO 4217 currency, refused when malformed.
	 *
	 * @param array<string, mixed> $payload The charge request.
	 *
	 * @return string
	 *
	 * @throws ContributionRefusedException When the currency is not a three-letter code.
	 */
	private static function requiredCurrency(array $payload): string {
		$currency = strtoupper((string)($payload['currency'] ?? 'EUR'));
		if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
			throw new ContributionRefusedException(slug: 'contribution-invalid-currency', message: 'The currency is a three-letter ISO 4217 code.');
		}

		return $currency;
	}//end requiredCurrency()

	/**
	 * The VAT rate in percent the amount is charged with, 0 when none is given.
	 *
	 * A school contribution carries no rate and stays VAT-exempt. A charge
	 * whose amount is a price excluding VAT, such as a course, names its rate.
	 *
	 * @param array<string, mixed> $payload The charge request.
	 *
	 * @return float The rate, rounded to two decimals.
	 *
	 * @throws ContributionRefusedException When the rate is not a number from 0 to 100.
	 *
	 * @spec openspec/changes/archive/2026-11-29-contribution-vat-rate/specs/school-contributions/spec.md (REQ-SCON-015)
	 */
	private static function optionalVatRate(array $payload): float {
		$value = ($payload['vatRate'] ?? null);
		if ($value === null || $value === '') {
			return 0.0;
		}

		if (is_bool($value) === true || is_numeric($value) === false
			|| (float)$value < 0.0 || (float)$value > 100.0
		) {
			throw new ContributionRefusedException(slug: 'contribution-invalid-vat-rate', message: 'The vatRate is a percentage from 0 to 100.');
		}

		return round((float)$value, 2);
	}//end optionalVatRate()

	/**
	 * The VAT on one recipient's amount, which is the price excluding VAT.
	 *
	 * @param array<string, mixed> $charge The normalised charge.
	 * @param float $net The amount for this recipient, excluding VAT.
	 *
	 * @return float The VAT, rounded to cents; 0 for a charge without a rate.
	 *
	 * @spec openspec/changes/archive/2026-11-29-contribution-vat-rate/specs/school-contributions/spec.md (REQ-SCON-015)
	 */
	public function vatFor(array $charge, float $net): float {
		$rate = (float)($charge['vatRate'] ?? 0.0);
		if ($rate <= 0.0) {
			return 0.0;
		}

		return round(($net * $rate / 100), 2);
	}//end vatFor()

	/**
	 * What one recipient pays: the amount plus the VAT on it.
	 *
	 * @param array<string, mixed> $charge The normalised charge.
	 * @param float $net The amount for this recipient, excluding VAT.
	 *
	 * @return float The amount including VAT.
	 *
	 * @spec openspec/changes/archive/2026-11-29-contribution-vat-rate/specs/school-contributions/spec.md (REQ-SCON-015)
	 */
	public function grossFor(array $charge, float $net): float {
		return round(($net + $this->vatFor(charge: $charge, net: $net)), 2);
	}//end grossFor()

	/**
	 * The amount one recipient is billed: their own when given, else the charge's.
	 *
	 * @param array<string, mixed> $charge The normalised charge.
	 * @param array<string, mixed> $recipient One recipient.
	 *
	 * @return float The amount.
	 *
	 * @throws ContributionRefusedException When the recipient's own amount is not above zero.
	 *
	 * @spec openspec/changes/extracurricular-fee-to-shillinq/specs/school-contributions/spec.md (REQ-SCON-001)
	 */
	public function amountFor(array $charge, array $recipient): float {
		if (array_key_exists('amount', $recipient) === false || $recipient['amount'] === null) {
			return (float)$charge['amount'];
		}

		$own = $this->money(value: $recipient['amount']);
		if ($own === null) {
			throw new ContributionRefusedException(
				slug: 'contribution-recipient-amount-not-positive',
				message: 'This recipient carries an amount that is not above zero.'
			);
		}

		return $own;
	}//end amountFor()

	/**
	 * Who the charge is for: the recipient's child, or the debtor's customer
	 * when the caller bills per household.
	 *
	 * @param array<string, mixed> $recipient One recipient.
	 * @param string $customerMasterId The debtor's resolved customer.
	 * @param string $registerSlug Shillinq's own register slug.
	 *
	 * @return array<string, string> The beneficiary reference.
	 *
	 * @throws ContributionRefusedException When a beneficiary is given without a type or an id.
	 *
	 * @spec openspec/changes/extracurricular-fee-to-shillinq/specs/school-contributions/spec.md (REQ-SCON-003)
	 */
	public function beneficiaryFor(array $recipient, string $customerMasterId, string $registerSlug): array {
		$given = ($recipient['beneficiary'] ?? null);
		if ($given === null || $given === []) {
			return ['type' => 'customer', 'register' => $registerSlug, 'schema' => 'CustomerMaster', 'id' => $customerMasterId];
		}

		$this->assertNamesTypeAndId(given: $given);

		return $this->trimmedParts(given: $given);
	}//end beneficiaryFor()

	/**
	 * Refuse a beneficiary that does not name at least a type and an id.
	 *
	 * @param mixed $given The beneficiary as given.
	 *
	 * @return void
	 *
	 * @throws ContributionRefusedException When the type or the id is missing.
	 */
	private function assertNamesTypeAndId(mixed $given): void {
		if (is_array($given) === false || trim((string)($given['type'] ?? '')) === '' || trim((string)($given['id'] ?? '')) === '') {
			throw new ContributionRefusedException(
				slug: 'contribution-beneficiary-incomplete',
				message: 'A beneficiary names at least a type and an id.'
			);
		}
	}//end assertNamesTypeAndId()

	/**
	 * The beneficiary's non-blank type, register, schema and id, trimmed.
	 *
	 * @param array<string,mixed> $given The beneficiary as given.
	 *
	 * @return array<string,string>
	 */
	private function trimmedParts(array $given): array {
		$beneficiary = [];
		foreach (['type', 'register', 'schema', 'id'] as $part) {
			$value = trim((string)($given[$part] ?? ''));
			if ($value !== '') {
				$beneficiary[$part] = $value;
			}
		}

		return $beneficiary;
	}//end trimmedParts()

	/**
	 * The issued invoice one recipient is billed with. No order stands behind it.
	 *
	 * @param array<string, mixed> $charge The normalised charge.
	 * @param float $amount The amount for this recipient, excluding VAT.
	 * @param array{customerMasterId: string, beneficiary: array<string, string>} $recipient The debtor's customer and who the charge is for.
	 * @param array{id: string, sequence: int} $batch The raise batch id and the recipient's number inside it, from 1.
	 *
	 * @return array<string, mixed> The ARInvoice payload.
	 *
	 * @spec openspec/changes/archive/2026-11-29-contribution-vat-rate/specs/school-contributions/spec.md (REQ-SCON-015)
	 * @spec openspec/changes/extracurricular-fee-to-shillinq/specs/school-contributions/spec.md (REQ-SCON-001)
	 * @spec openspec/changes/extracurricular-fee-to-shillinq/specs/school-contributions/spec.md (REQ-SCON-007)
	 * @spec openspec/changes/voluntary-contribution-reminder/specs/school-contributions/spec.md (REQ-SCON-011)
	 */
	public function buildInvoice(
		array $charge,
		float $amount,
		array $recipient,
		array $batch,
	): array {
		$batchId  = (string)$batch['id'];
		$vat      = $this->vatFor(charge: $charge, net: $amount);
		$rate     = (float)($charge['vatRate'] ?? 0.0);
		$category = 'E';
		if ($vat > 0.0) {
			$category = 'S';
		}

		$invoice = [
			'invoiceNumber' => $this->invoiceNumber(batchId: $batchId, sequence: (int)$batch['sequence'], invoiceDate: (string)$charge['invoiceDate']),
			'administrationId' => (string)$charge['administrationId'],
			'periodId' => substr((string)$charge['invoiceDate'], 0, 7),
			'customerId' => (string)$recipient['customerMasterId'],
			'invoiceDate' => (string)$charge['invoiceDate'],
			'dueDate' => (string)$charge['dueDate'],
			'currency' => (string)$charge['currency'],
			'netAmount' => $amount,
			'vatAmount' => $vat,
			'grossAmount' => round(($amount + $vat), 2),
			'lifecycleState' => 'issued',
			'invoiceType' => 'standard',
			// `invoiceLines` is the line property ARInvoice declares (EN 16931
			// BG-25); an undeclared `lines` would be dropped by OpenRegister in
			// silence, taking the voluntary mark with it. A school contribution
			// is exempt from VAT (category E, education); a charge with a
			// vatRate is standard rated (category S) on its amount.
			'invoiceLines' => [
				[
					'lineId' => '1',
					'quantity' => 1,
					'unitCode' => 'C62',
					'itemName' => $this->describe(charge: $charge),
					'netPrice' => $amount,
					'netAmount' => $amount,
					'vatCategory' => $category,
					'vatRate' => $rate,
				],
			],
			'contribution' => [
				'kind' => (string)$charge['kind'],
				'voluntary' => (bool)$charge['voluntary'],
				'chargeable' => $charge['chargeable'],
				'beneficiary' => $recipient['beneficiary'],
				'raiseBatchId' => $batchId,
				'revenueAccount' => (string)$charge['revenueAccount'],
				// The one voluntary reminder is sent in the language of the
				// invoice note (REQ-SCON-011).
				'language' => (string)$charge['language'],
			],
		];

		if ((bool)$charge['voluntary'] === true) {
			$invoice['invoiceNote'] = $this->voluntaryNotice(language: (string)$charge['language']);
		}

		return $invoice;
	}//end buildInvoice()

	/**
	 * The payment request that stands on the chargeable and on the invoice.
	 *
	 * @param array<string, mixed> $charge The normalised charge.
	 * @param float $amount The amount for this recipient.
	 * @param array{customerMasterId: string, beneficiary: array<string, string>} $recipient The debtor's customer and who the charge is for.
	 * @param array{invoiceId: string, batchId: string} $links The raised invoice and the raise batch.
	 *
	 * @return array<string, mixed> The PaymentRequest payload.
	 *
	 * @spec openspec/changes/extracurricular-fee-to-shillinq/specs/school-contributions/spec.md (REQ-SCON-004)
	 */
	public function buildRequest(
		array $charge,
		float $amount,
		array $recipient,
		array $links,
	): array {
		return [
			'subjectKind' => 'object',
			'subject' => $charge['chargeable'],
			'requestType' => self::REQUEST_TYPE,
			'beneficiary' => $recipient['beneficiary'],
			'invoiceReference' => $links['invoiceId'],
			'amount' => $amount,
			'currency' => (string)$charge['currency'],
			'description' => $this->describe(charge: $charge),
			'debtor' => ['customerMasterId' => $recipient['customerMasterId']],
			'dueAt' => (string)$charge['dueDate'] . 'T00:00:00Z',
			'voluntary' => (bool)$charge['voluntary'],
			'raiseBatchId' => $links['batchId'],
			'state' => 'pending',
			'paymentGateway' => 'mollie',
			'administrationId' => (string)$charge['administrationId'],
		];
	}//end buildRequest()

	/**
	 * The sentence a voluntary contribution carries on its invoice.
	 *
	 * @param string $language The guardian's language.
	 *
	 * @return string The notice, translated.
	 *
	 * @spec openspec/changes/extracurricular-fee-to-shillinq/specs/school-contributions/spec.md (REQ-SCON-007)
	 */
	public function voluntaryNotice(string $language): string {
		return $this->l10nFactory->get('shillinq', $language)
			->t('This contribution is voluntary. Your child takes part whether you pay or not.');
	}//end voluntaryNotice()

	/**
	 * A new batch id: `ctb-<yyyymmdd>-<8 hex>`.
	 *
	 * @param string $invoiceDate The invoice date as Y-m-d.
	 * @param string $random Eight hexadecimal characters.
	 *
	 * @return string The batch id.
	 *
	 * @spec openspec/changes/extracurricular-fee-to-shillinq/specs/school-contributions/spec.md (REQ-SCON-001)
	 */
	public function batchId(string $invoiceDate, string $random): string {
		return sprintf('ctb-%s-%s', str_replace('-', '', $invoiceDate), strtolower($random));
	}//end batchId()

	/**
	 * The invoice number of one recipient in a batch: `CTB-<yyyy>-<8 hex>-<nnnn>`.
	 *
	 * @param string $batchId The batch id.
	 * @param int $sequence The recipient's number inside the batch, from 1.
	 * @param string $invoiceDate The invoice date as Y-m-d.
	 *
	 * @return string The invoice number.
	 *
	 * @spec openspec/changes/extracurricular-fee-to-shillinq/specs/school-contributions/spec.md (REQ-SCON-001)
	 */
	public function invoiceNumber(string $batchId, int $sequence, string $invoiceDate): string {
		$random = substr($batchId, (strrpos($batchId, '-') + 1));

		return sprintf('CTB-%s-%s-%04d', substr($invoiceDate, 0, 4), strtoupper($random), $sequence);
	}//end invoiceNumber()

	/**
	 * The line and checkout text: the description, marked when voluntary.
	 *
	 * @param array<string, mixed> $charge The normalised charge.
	 *
	 * @return string The text.
	 */
	private function describe(array $charge): string {
		$description = (string)$charge['description'];
		if ((bool)$charge['voluntary'] === false) {
			return $description;
		}

		$suffix = $this->l10nFactory->get('shillinq', (string)$charge['language'])->t('(voluntary)');

		return $description . ' ' . $suffix;
	}//end describe()

	/**
	 * Check the chargeable reference.
	 *
	 * @param mixed $chargeable The reference as given.
	 *
	 * @return array<string, string> The reference with its type defaulted.
	 *
	 * @throws ContributionRefusedException When a part is missing.
	 */
	private function normaliseChargeable(mixed $chargeable): array {
		if (is_array($chargeable) === false) {
			self::deny(slug: 'contribution-chargeable-missing', message: 'A contribution needs the chargeable it is raised from.');
		}

		$reference = self::chargeableReference(chargeable: $chargeable);

		$type = trim((string)($chargeable['type'] ?? ''));
		if ($type === '') {
			$type = 'chargeable';
		}

		return [
			'app' => $reference['app'],
			'type' => $type,
			'register' => $reference['register'],
			'schema' => $reference['schema'],
			'id' => $reference['id'],
		];
	}//end normaliseChargeable()

	/**
	 * The chargeable's app, register, schema and id, refused when any is missing.
	 *
	 * @param array<string, mixed> $chargeable The chargeable reference.
	 *
	 * @return array<string, string>
	 *
	 * @throws ContributionRefusedException When a part is missing.
	 */
	private static function chargeableReference(array $chargeable): array {
		$missing   = [];
		$reference = [];
		foreach (self::CHARGEABLE_PARTS as $part) {
			$value = trim((string)($chargeable[$part] ?? ''));
			if ($value === '') {
				$missing[] = $part;
			}

			$reference[$part] = $value;
		}

		if ($missing !== []) {
			self::chargeableIncomplete(missing: $missing);
		}

		return $reference;
	}//end chargeableReference()

	/**
	 * Check the recipient list.
	 *
	 * @param mixed $value The list as given.
	 *
	 * @return array<int, array<string, mixed>> The recipients.
	 *
	 * @throws ContributionRefusedException When the list is empty, too long or holds a non-object.
	 */
	private function recipients(mixed $value): array {
		if (is_array($value) === false || $value === []) {
			throw new ContributionRefusedException(slug: 'contribution-no-recipients', message: 'A contribution needs at least one recipient.');
		}

		if (count($value) > self::MAX_RECIPIENTS) {
			self::tooManyRecipients();
		}

		$recipients = [];
		foreach (array_values($value) as $recipient) {
			if (is_array($recipient) === false || is_array($recipient['debtor'] ?? null) === false) {
				self::deny(slug: 'contribution-recipient-malformed', message: 'Every recipient is an object with a debtor.');
			}

			$recipients[] = $recipient;
		}

		return $recipients;
	}//end recipients()

	/**
	 * A money value above zero, rounded to cents, or null.
	 *
	 * @param mixed $value The value as given.
	 *
	 * @return float|null The amount, or null when it is missing, not a number or not above zero.
	 */
	private function money(mixed $value): ?float {
		if (is_bool($value) === true || is_numeric($value) === false) {
			return null;
		}

		$amount = round((float)$value, 2);
		if (is_finite($amount) === false || $amount <= 0.0) {
			return null;
		}

		return $amount;
	}//end money()

	/**
	 * Check an ISO date.
	 *
	 * @param string $value The date as given.
	 * @param string $field The field name, for the message.
	 *
	 * @return string The date as Y-m-d.
	 *
	 * @throws ContributionRefusedException When it is not a real Y-m-d date.
	 */
	private function date(string $value, string $field): string {
		$parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
		if ($parsed === false || $parsed->format('Y-m-d') !== $value) {
			throw new ContributionRefusedException(slug: 'contribution-invalid-date', message: sprintf('%s is a date as YYYY-MM-DD.', $field));
		}

		return $value;
	}//end date()

	/**
	 * The due date: the given one, or the invoice date plus the default term.
	 *
	 * @param array<string, mixed> $payload The call.
	 * @param string $invoiceDate The checked invoice date.
	 *
	 * @return string The due date as Y-m-d.
	 *
	 * @throws ContributionRefusedException When it is malformed or before the invoice date.
	 */
	private function dueDate(array $payload, string $invoiceDate): string {
		$given = (string)($payload['dueDate'] ?? '');
		if ($given === '') {
			return (new DateTimeImmutable($invoiceDate))
				->modify(sprintf('+%d days', self::DEFAULT_TERM_DAYS))
				->format('Y-m-d');
		}

		$dueDate = $this->date(value: $given, field: 'dueDate');
		if ($dueDate < $invoiceDate) {
			throw new ContributionRefusedException(slug: 'contribution-due-before-invoice', message: 'The due date falls before the invoice date.');
		}

		return $dueDate;
	}//end dueDate()

	/**
	 * The invoice language: a two-letter code with an optional region, else Dutch.
	 *
	 * @param string $value The language as given.
	 *
	 * @return string The language.
	 */
	private function language(string $value): string {
		if (preg_match('/^[a-z]{2}(_[A-Z]{2})?$/', $value) !== 1) {
			return 'nl';
		}

		return $value;
	}//end language()

	/**
	 * Refuse with a fixed slug and a sentence written for the caller.
	 *
	 * @param string $slug    The refusal's fixed slug.
	 * @param string $message The sentence for the caller.
	 *
	 * @return never
	 *
	 * @throws ContributionRefusedException Always.
	 */
	private static function deny(string $slug, string $message): never {
		throw new ContributionRefusedException(slug: $slug, message: $message);
	}//end deny()

	/**
	 * Refuse with the contribution-chargeable-incomplete slug.
	 *
	 * @param array $missing The chargeable fields that are missing.
	 *
	 * @return never
	 *
	 * @throws ContributionRefusedException Always.
	 */
	private static function chargeableIncomplete(array $missing): never {
		throw new ContributionRefusedException(
			slug: 'contribution-chargeable-incomplete',
			message: sprintf('The chargeable is missing %s; it names the app, the register, the schema and the id.', implode(', ', $missing))
		);
	}//end chargeableIncomplete()

	/**
	 * Refuse with the contribution-too-many-recipients slug.
	 *
	 * @return never
	 *
	 * @throws ContributionRefusedException Always.
	 */
	private static function tooManyRecipients(): never {
		throw new ContributionRefusedException(
			slug: 'contribution-too-many-recipients',
			message: sprintf('One call takes at most %d recipients; send the rest in a next call.', self::MAX_RECIPIENTS)
		);
	}//end tooManyRecipients()

}//end class
