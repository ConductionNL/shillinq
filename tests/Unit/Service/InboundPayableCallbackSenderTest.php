<?php

/**
 * Unit tests for InboundPayableCallbackSender.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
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

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\InboundPayableCallbackSender;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The callback is signed, and a failed delivery is recorded on the payable.
 *
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(\OCA\Shillinq\Service\InboundPayableCallbackSender::class)]
final class InboundPayableCallbackSenderTest extends TestCase {
	/**
	 * App config holding a secret for dossiq.
	 *
	 * @return IAppConfig
	 */
	private function config(): IAppConfig {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('{"dossiq":" s3cret "}');
		return $config;
	}//end config()

	/**
	 * A payable with a callback.
	 *
	 * @return array<string,mixed>
	 */
	private function payable(): array {
		return [
			'id' => 'pay-1',
			'reference' => 'DQ-7',
			'sourceApp' => 'dossiq',
			'callbackUrl' => 'https://dossiq.example/cb',
			'state' => 'paid',
			'amount' => 12.5,
			'callbackError' => 'earlier failure',
		];
	}//end payable()

	/**
	 * A delivered callback posts the signed body and clears an earlier error.
	 *
	 * @return void
	 */
	public function testADeliveredCallbackIsSignedAndStamped(): void {
		$client = $this->createMock(IClient::class);
		$client->expects($this->once())->method('post')->with(
			'https://dossiq.example/cb',
			$this->callback(
				static function (array $options): bool {
					$body = json_decode($options['body'], true);
					return $body['payableId'] === 'pay-1'
						&& $body['status'] === 'paid'
						&& $body['currency'] === 'EUR'
						&& $options['headers'][InboundPayableCallbackSender::SIGNATURE_HEADER] === hash_hmac('sha256', $options['body'], 's3cret')
						&& $options['timeout'] === 10;
				}
			)
		);
		$clients = $this->createMock(IClientService::class);
		$clients->method('newClient')->willReturn($client);

		$result = (new InboundPayableCallbackSender($clients, $this->config(), $this->createMock(LoggerInterface::class)))->send($this->payable());

		$this->assertArrayNotHasKey('callbackError', $result);
		$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $result['callbackDeliveredAt']);
	}//end testADeliveredCallbackIsSignedAndStamped()

	/**
	 * A callback that does not arrive is logged and recorded, not stamped.
	 *
	 * @return void
	 */
	public function testAFailedCallbackIsRecordedAndLogged(): void {
		$client = $this->createMock(IClient::class);
		$client->method('post')->willThrowException(new RuntimeException('connection refused'));
		$clients = $this->createMock(IClientService::class);
		$clients->method('newClient')->willReturn($client);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Shillinq: a payable callback did not arrive',
			['reference' => 'DQ-7', 'exception' => 'connection refused']
		);

		$result = (new InboundPayableCallbackSender($clients, $this->config(), $logger))->send($this->payable());

		$this->assertSame('The callback did not arrive: connection refused', $result['callbackError']);
		$this->assertArrayNotHasKey('callbackDeliveredAt', $result);
	}//end testAFailedCallbackIsRecordedAndLogged()

	/**
	 * Without a callback URL nothing is sent and the payable is unchanged.
	 *
	 * @return void
	 */
	public function testNoCallbackUrlSendsNothing(): void {
		$clients = $this->createMock(IClientService::class);
		$clients->expects($this->never())->method('newClient');
		$payable = ['id' => 'pay-2', 'sourceApp' => 'dossiq'];

		$this->assertSame($payable, (new InboundPayableCallbackSender($clients, $this->config(), $this->createMock(LoggerInterface::class)))->send($payable));
	}//end testNoCallbackUrlSendsNothing()

	/**
	 * An unreadable secrets map means no secret: the step is not sent unsigned.
	 *
	 * @return void
	 */
	public function testAnUnreadableSecretsMapSendsNothing(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('not json');
		$clients = $this->createMock(IClientService::class);
		$clients->expects($this->never())->method('newClient');

		$result = (new InboundPayableCallbackSender($clients, $config, $this->createMock(LoggerInterface::class)))->send($this->payable());

		$this->assertSame(
			'No callback secret is set for dossiq in ' . InboundPayableCallbackSender::CONFIG_CALLBACK_SIGNING . ', so the step was not sent.',
			$result['callbackError']
		);
	}//end testAnUnreadableSecretsMapSendsNothing()
}//end class
