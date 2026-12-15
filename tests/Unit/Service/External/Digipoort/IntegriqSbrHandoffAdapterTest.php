<?php

/**
 * Unit tests for IntegriqSbrHandoffAdapter: a filing handed to integriq.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\External\Digipoort
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-30-tax-digipoort-filing/tasks.md#task-3.1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\External\Digipoort;

use InvalidArgumentException;
use OCA\Shillinq\Service\External\Digipoort\DigipoortSubmissionResult;
use OCA\Shillinq\Service\External\Digipoort\IntegriqSbrHandoffAdapter;
use OCA\Shillinq\Service\IntegriqCloudEventPublisher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(IntegriqSbrHandoffAdapter::class)]
#[UsesClass(DigipoortSubmissionResult::class)]
final class IntegriqSbrHandoffAdapterTest extends TestCase {

	private const PAYLOAD = [
		'objectUri' => 'openregister://shillinq/XbrlInstance/xbrl-1',
		'filingType' => 'vat-return',
		'recipient' => 'belastingdienst',
		'payloadFileUri' => 'nextcloud://files/42',
		'identityNumber' => '001234567',
		'identityType' => 'Fi',
		'administrationId' => 'adm-1',
		'correlationId' => 'corr-1',
		'xbrlChecksum' => 'abc',
	];

	public function testItSavesTheRequestIntegriqReadsAndAnswersPending(): void {
		$publisher = $this->createMock(IntegriqCloudEventPublisher::class);
		$publisher->expects($this->once())->method('publish')->with(
			'nl.conduction.sbr.filing.requested',
			'shillinq',
			'openregister://shillinq/XbrlInstance/xbrl-1',
			[
				'sourceApp' => 'shillinq',
				'objectType' => 'xbrl-instance',
				'objectUri' => 'openregister://shillinq/XbrlInstance/xbrl-1',
				'filingType' => 'ob-aangifte',
				'recipient' => 'belastingdienst',
				'payloadFileUri' => 'nextcloud://files/42',
				'identityNumber' => '001234567',
				'identityType' => 'Fi',
				'administrationId' => 'adm-1',
				'sourceSlug' => 'digipoort-sbr',
			]
		)->willReturn(true);

		$result = (new IntegriqSbrHandoffAdapter($publisher))->submit(self::PAYLOAD);

		$this->assertSame('PENDING', $result->deliveryStatus);
		$this->assertSame('corr-1', $result->reference);
		$this->assertFalse($result->dormant);
		$this->assertSame(['event' => 'nl.conduction.sbr.filing.requested', 'sourceSlug' => 'digipoort-sbr'], $result->extras);
	}

	public function testAKvkDepositKeepsItsFilingType(): void {
		$publisher = $this->createMock(IntegriqCloudEventPublisher::class);
		$publisher->expects($this->once())->method('publish')
			->with($this->anything(), $this->anything(), $this->anything(), $this->callback(static fn (array $d): bool => $d['filingType'] === 'kvk-deponering'))
			->willReturn(true);

		(new IntegriqSbrHandoffAdapter($publisher))->submit(['filingType' => 'kvk-deponering', 'recipient' => 'kvk', 'identityType' => 'KvK'] + self::PAYLOAD);
	}

	public function testWithoutACorrelationIdTheObjectUriIsTheReference(): void {
		$payload = self::PAYLOAD;
		unset($payload['correlationId']);
		$publisher = $this->createMock(IntegriqCloudEventPublisher::class);
		$publisher->method('publish')->willReturn(true);

		$this->assertSame(
			'openregister://shillinq/XbrlInstance/xbrl-1',
			(new IntegriqSbrHandoffAdapter($publisher))->submit($payload)->reference
		);
	}

	public function testAnIncompleteFilingIsNotSaved(): void {
		$publisher = $this->createMock(IntegriqCloudEventPublisher::class);
		$publisher->expects($this->never())->method('publish');
		$payload = self::PAYLOAD;
		$payload['payloadFileUri'] = ' ';

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The SBR filing cannot be handed off without payloadFileUri.');

		(new IntegriqSbrHandoffAdapter($publisher))->submit($payload);
	}

	public function testAFilingWithoutTheFilersIdentityIsNotSaved(): void {
		$publisher = $this->createMock(IntegriqCloudEventPublisher::class);
		$publisher->expects($this->never())->method('publish');
		$payload = self::PAYLOAD;
		unset($payload['identityNumber']);

		$this->expectExceptionMessage('The SBR filing cannot be handed off without identityNumber.');

		(new IntegriqSbrHandoffAdapter($publisher))->submit($payload);
	}

	public function testARequestThatCouldNotBeSavedReachesTheCaller(): void {
		$publisher = $this->createMock(IntegriqCloudEventPublisher::class);
		$publisher->method('publish')->willReturn(false);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('could not be handed to integriq');

		(new IntegriqSbrHandoffAdapter($publisher))->submit(self::PAYLOAD);
	}

	public function testItIsNeverDormantAndContactsNoHostItself(): void {
		$this->assertFalse((new IntegriqSbrHandoffAdapter($this->createMock(IntegriqCloudEventPublisher::class)))->isDormant());

		$source = (string) file_get_contents(__DIR__ . '/../../../../../lib/Service/External/Digipoort/IntegriqSbrHandoffAdapter.php');
		foreach (['IClientService', 'curl_', 'digipoort.procesinfrastructuur', 'http://', 'https://'] as $forbidden) {
			$this->assertStringNotContainsString($forbidden, preg_replace('/^.*@(license|link).*$/m', '', $source));
		}
	}
}
