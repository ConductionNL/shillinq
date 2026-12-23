<?php

/**
 * Shillinq IntegriqPaymentBatchAdapter
 *
 * Submits a batch of credit transfers through integriq's typed payment batch
 * command (ADR-041, integriq REQ-LPP-011), which needs no Nextcloud session.
 * Shillinq holds no provider credentials and speaks no provider protocol:
 * integriq resolves the payment source and its binding. Integriq absent, the
 * command not answered, a refusal or a log-provider answer come back as a
 * refusal with its code and reason, never as a submitted batch. Only when an
 * administrator turned Sandbox payments on is a log-provider batch handed out
 * as submitted, marked `dormant` (REQ-RPL-007).
 *
 * @category Service
 * @package  OCA\Shillinq\Service\External\Integriq
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/fees-payments-and-the-contract-register/spec.md#requirement-req-fpcr-004-a-payment-run-is-submitted-to-a-provider
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\External\Integriq;

use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Service\SettingsService;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Submits payment batches through integriq's payment batch command.
 *
 * @spec openspec/specs/fees-payments-and-the-contract-register/spec.md#requirement-req-fpcr-004-a-payment-run-is-submitted-to-a-provider
 */
class IntegriqPaymentBatchAdapter {

	/**
	 * Integriq's payment batch command, named by string so shillinq loads without integriq.
	 *
	 * @var string
	 */
	public const COMMAND_EVENT = 'OCA\Integriq\Event\PaymentBatchRequestedEvent';

	/**
	 * Constructor.
	 *
	 * @param IEventDispatcher $eventDispatcher The dispatcher integriq listens on.
	 * @param LoggerInterface  $logger          Logger for the refusals.
	 * @param IAppConfig|null  $appConfig       The Sandbox payments switch; null reads as off.
	 * @param string           $commandEvent    The command class; integriq's unless a test names another.
	 */
	public function __construct(
		private readonly IEventDispatcher $eventDispatcher,
		private readonly LoggerInterface $logger,
		private readonly ?IAppConfig $appConfig = null,
		private readonly string $commandEvent = self::COMMAND_EVENT,
	) {
	}//end __construct()

	/**
	 * Ask integriq to submit a batch and translate its answer.
	 *
	 * @param array<string, mixed> $batch `batchRef`, `debtorIban`, `executionDate`, `lines[]`, optional `sourceSlug`.
	 *
	 * @return array<string, mixed> `{result: {providerBatchId, provider, dormant, lines[]}}`, or
	 *                              `{refusal: {code, reason}}` when no batch was submitted.
	 *
	 * @spec openspec/specs/fees-payments-and-the-contract-register/spec.md#requirement-req-fpcr-004-a-payment-run-is-submitted-to-a-provider
	 */
	public function submit(array $batch): array {
		if (class_exists($this->commandEvent) === false) {
			return $this->refused(code: 'integriq-absent', reason: 'Integriq is not installed or does not offer the payment batch command.');
		}

		$class = $this->commandEvent;
		try {
			$event = new $class(batch: $batch, sourceApp: AppIdentity::APP_ID);
			$this->eventDispatcher->dispatchTyped($event);
		} catch (Throwable $e) {
			return $this->refused(code: 'command-failed', reason: $e->getMessage());
		}

		return $this->answerOf(event: $event);
	}//end submit()

	/**
	 * Translate integriq's answer on the event. Read through `method_exists()`:
	 * the command is integriq's class, which shillinq only knows by name.
	 *
	 * @param object $event The dispatched command.
	 *
	 * @return array<string, mixed>
	 */
	private function answerOf(object $event): array {
		if (method_exists($event, 'isHandled') === false || $event->isHandled() !== true) {
			return $this->refused(code: 'command-not-handled', reason: 'Integriq did not answer the payment batch command.');
		}

		$refusal = $event->getRefusal();
		if (is_array($refusal) === true) {
			return $this->refused(code: (string)($refusal['code'] ?? 'refused'), reason: (string)($refusal['reason'] ?? ''));
		}

		return $this->resultAnswer(result: $event->getResult());
	}//end answerOf()

	/**
	 * The answer for the result of a handled command: the result, or the refusal for a missing or dormant one.
	 *
	 * @param mixed $result The result the command answered with.
	 *
	 * @return array<string,mixed> The result or a refusal.
	 */
	private function resultAnswer(mixed $result): array {
		if (is_array($result) === false || is_array($result['lines'] ?? null) === false) {
			return $this->refused(code: 'command-not-handled', reason: 'Integriq answered the payment batch command without a result.');
		}

		if ((bool)($result['dormant'] ?? false) === true && $this->sandboxPaymentsOn() === false) {
			return $this->refused(code: 'log-provider', reason: 'The integriq payment source uses its log provider and Sandbox payments is off.');
		}

		return ['result' => $result];
	}//end resultAnswer()

	/**
	 * Whether an administrator turned Sandbox payments on.
	 *
	 * @return bool
	 */
	private function sandboxPaymentsOn(): bool {
		return $this->appConfig?->getValueString(AppIdentity::APP_ID, SettingsService::SANDBOX_PAYMENTS_KEY, 'false') === 'true';
	}//end sandboxPaymentsOn()

	/**
	 * A refusal: no batch was submitted.
	 *
	 * @param string $code   Machine-readable reason.
	 * @param string $reason What happened.
	 *
	 * @return array{refusal: array{code: string, reason: string}}
	 */
	private function refused(string $code, string $reason): array {
		$this->logger->warning('Shillinq: no payment batch submitted through integriq', ['code' => $code, 'reason' => $reason]);

		return ['refusal' => ['code' => $code, 'reason' => $reason]];
	}//end refused()
}//end class
