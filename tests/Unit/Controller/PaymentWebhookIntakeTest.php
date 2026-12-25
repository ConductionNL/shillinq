<?php

/**
 * PaymentWebhookIntakeTest — a payment webhook is accepted only with a valid signature and JSON body.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\Shillinq\Controller\PaymentWebhookIntake;
use OCP\IAppConfig;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Controller\PaymentWebhookIntake.
 */
#[CoversClass(PaymentWebhookIntake::class)]
final class PaymentWebhookIntakeTest extends TestCase {

	/**
	 * An intake whose secret and signature header are the given values.
	 *
	 * @param string $secret The configured shared secret.
	 * @param string $header The expected signature header name.
	 * @param string $signature The signature the request carries.
	 *
	 * @return PaymentWebhookIntake
	 */
	private function intake(string $secret, string $header, string $signature): PaymentWebhookIntake {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use ($secret): string {
				if ($app === 'shillinq' && str_starts_with($key, 'deposit_webhook_secret_') === true) {
					return $secret;
				}

				return $default;
			}
		);

		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getHeader')->willReturnCallback(
			static function (string $name) use ($header, $signature): string {
				if ($name === $header) {
					return $signature;
				}

				return '';
			}
		);

		return new PaymentWebhookIntake(request: $request, appConfig: $appConfig);
	}//end intake()

	/**
	 * An empty body is refused before anything else is checked.
	 *
	 * @return void
	 */
	public function testEmptyBodyIsRefused(): void {
		$intake = $this->intake(secret: 's3cret', header: 'X-Mollie-Signature', signature: 'x');

		self::assertSame(expected: PaymentWebhookIntake::EMPTY_BODY, actual: $intake->verifiedPayload(gateway: 'mollie', rawBody: ''));
	}//end testEmptyBodyIsRefused()

	/**
	 * A matching HMAC, in any case and with whitespace, yields the decoded payload.
	 *
	 * @return void
	 */
	public function testValidHmacSignatureYieldsThePayload(): void {
		$body = '{"id":"tr_1","status":"paid"}';
		$signature = '  ' . strtoupper(hash_hmac('sha256', $body, 's3cret')) . ' ';
		$intake = $this->intake(secret: 's3cret', header: 'X-Mollie-Signature', signature: $signature);

		self::assertSame(expected: ['id' => 'tr_1', 'status' => 'paid'], actual: $intake->verifiedPayload(gateway: 'mollie', rawBody: $body));
	}//end testValidHmacSignatureYieldsThePayload()

	/**
	 * A signature made with another secret is refused.
	 *
	 * @return void
	 */
	public function testWrongHmacSignatureIsRefused(): void {
		$body = '{"id":"tr_1","status":"paid"}';
		$intake = $this->intake(secret: 's3cret', header: 'X-Mollie-Signature', signature: hash_hmac('sha256', $body, 'other'));

		self::assertSame(expected: PaymentWebhookIntake::INVALID_SIGNATURE, actual: $intake->verifiedPayload(gateway: 'mollie', rawBody: $body));
	}//end testWrongHmacSignatureIsRefused()

	/**
	 * Without a configured secret or without a signature header the webhook is refused.
	 *
	 * @return void
	 */
	public function testMissingSecretOrHeaderIsRefused(): void {
		$body = '{"id":"tr_1","status":"paid"}';
		$noSecret = $this->intake(secret: '', header: 'X-Mollie-Signature', signature: hash_hmac('sha256', $body, ''));
		$noHeader = $this->intake(secret: 's3cret', header: 'X-Other', signature: hash_hmac('sha256', $body, 's3cret'));

		self::assertSame(expected: PaymentWebhookIntake::INVALID_SIGNATURE, actual: $noSecret->verifiedPayload(gateway: 'mollie', rawBody: $body));
		self::assertSame(expected: PaymentWebhookIntake::INVALID_SIGNATURE, actual: $noHeader->verifiedPayload(gateway: 'mollie', rawBody: $body));
	}//end testMissingSecretOrHeaderIsRefused()

	/**
	 * A correctly signed body that is not a JSON object is malformed.
	 *
	 * @return void
	 */
	public function testSignedButMalformedPayloadIsRefused(): void {
		foreach (['{not json', '42'] as $body) {
			$intake = $this->intake(secret: 's3cret', header: 'X-Mollie-Signature', signature: hash_hmac('sha256', $body, 's3cret'));

			self::assertSame(expected: PaymentWebhookIntake::MALFORMED_PAYLOAD, actual: $intake->verifiedPayload(gateway: 'mollie', rawBody: $body));
		}
	}//end testSignedButMalformedPayloadIsRefused()

	/**
	 * A fresh Stripe header with one matching v1 signature among others yields the payload.
	 *
	 * @return void
	 */
	public function testValidStripeSignatureYieldsThePayload(): void {
		$body = '{"id":"tr_1","status":"paid"}';
		$timestamp = (string)time();
		$valid = hash_hmac('sha256', $timestamp . '.' . $body, 'whsec');
		$header = 't=' . $timestamp . ', v1=' . str_repeat('0', 64) . ', v1=' . strtoupper($valid) . ', v0=ignored';
		$intake = $this->intake(secret: 'whsec', header: 'Stripe-Signature', signature: $header);

		self::assertSame(expected: ['id' => 'tr_1', 'status' => 'paid'], actual: $intake->verifiedPayload(gateway: 'stripe', rawBody: $body));
	}//end testValidStripeSignatureYieldsThePayload()

	/**
	 * A Stripe signature older than the tolerance is refused even when it matches.
	 *
	 * @return void
	 */
	public function testStaleStripeSignatureIsRefused(): void {
		$body = '{"id":"tr_1","status":"paid"}';
		$timestamp = (string)(time() - PaymentWebhookIntake::STRIPE_TOLERANCE_SECONDS - 60);
		$header = 't=' . $timestamp . ',v1=' . hash_hmac('sha256', $timestamp . '.' . $body, 'whsec');
		$intake = $this->intake(secret: 'whsec', header: 'Stripe-Signature', signature: $header);

		self::assertSame(expected: PaymentWebhookIntake::INVALID_SIGNATURE, actual: $intake->verifiedPayload(gateway: 'stripe', rawBody: $body));
	}//end testStaleStripeSignatureIsRefused()

	/**
	 * A Stripe header lacking a numeric timestamp or a v1 signature is refused.
	 *
	 * @return void
	 */
	public function testStripeHeaderWithoutTimestampOrSignatureIsRefused(): void {
		$body = '{"id":"tr_1","status":"paid"}';
		$timestamp = (string)time();
		$signature = hash_hmac('sha256', $timestamp . '.' . $body, 'whsec');

		foreach (['v1=' . $signature, 't=' . $timestamp, 't=abc,v1=' . $signature, 't=' . $timestamp . ',v1='] as $header) {
			$intake = $this->intake(secret: 'whsec', header: 'Stripe-Signature', signature: $header);

			self::assertSame(expected: PaymentWebhookIntake::INVALID_SIGNATURE, actual: $intake->verifiedPayload(gateway: 'stripe', rawBody: $body));
		}
	}//end testStripeHeaderWithoutTimestampOrSignatureIsRefused()

	/**
	 * A fresh Stripe signature made with another secret is refused.
	 *
	 * @return void
	 */
	public function testStripeSignatureWithWrongSecretIsRefused(): void {
		$body = '{"id":"tr_1","status":"paid"}';
		$timestamp = (string)time();
		$header = 't=' . $timestamp . ',v1=' . hash_hmac('sha256', $timestamp . '.' . $body, 'other');
		$intake = $this->intake(secret: 'whsec', header: 'Stripe-Signature', signature: $header);

		self::assertSame(expected: PaymentWebhookIntake::INVALID_SIGNATURE, actual: $intake->verifiedPayload(gateway: 'stripe', rawBody: $body));
	}//end testStripeSignatureWithWrongSecretIsRefused()
}//end class
