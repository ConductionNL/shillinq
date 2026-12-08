<?php

/**
 * Unit tests for HandToDigipoortAction: submit hands the filing to integriq.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Lifecycle\Action
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-30-tax-digipoort-filing/tasks.md#task-3.2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Lifecycle\Action;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Lifecycle\LifecycleActionContext;
use OCA\Shillinq\Kernel\Contracts\RegisterLocationInterface;
use OCA\Shillinq\Lifecycle\Action\HandToDigipoortAction;
use OCA\Shillinq\Service\External\Digipoort\DigipoortSbrAdapterInterface;
use OCA\Shillinq\Service\External\Digipoort\DigipoortSubmissionResult;
use OCA\Shillinq\Service\Sbr\SbrFilingFileStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(HandToDigipoortAction::class)]
#[UsesClass(DigipoortSubmissionResult::class)]
final class HandToDigipoortActionTest extends TestCase {

	private const INSTANCE = [
		'id' => 'xbrl-1',
		'administrationId' => 'adm-1',
		'instanceNumber' => 'OB-BTW-2026-Q3',
		'entryPoint' => 'belastingdienst-ob',
		'filingType' => 'vat-return',
		'instanceXml' => '<xbrli:xbrl/>',
		'instanceHash' => 'hash-1',
		'taxonomyVersion' => 'NT20',
		'rejectionReason' => 'earlier failure',
		'state' => 'handed-off',
	];

	private function location(): RegisterLocationInterface {
		$location = $this->createMock(RegisterLocationInterface::class);
		$location->method('getRegisterSlug')->willReturn('shillinq');
		return $location;
	}

	/**
	 * An object service that answers the given administrations.
	 *
	 * @param list<array<string,mixed>> $administrations The records.
	 */
	private function objects(array $administrations = [['@self' => ['id' => 'adm-1'], 'rsin' => '001234567', 'kvkNumber' => '12345678']]): ObjectServiceInterface {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('setRegister')->willReturnSelf();
		$objects->method('setSchema')->willReturnSelf();
		$objects->method('findAll')->willReturn($administrations);
		return $objects;
	}

	public function testWithIntegriqTheFileIsStoredAndHandedOff(): void {
		$adapter = $this->createMock(DigipoortSbrAdapterInterface::class);
		$adapter->method('isDormant')->willReturn(false);
		$adapter->expects($this->once())->method('submit')->with([
			'objectUri' => 'openregister://shillinq/XbrlInstance/xbrl-1',
			'filingType' => 'vat-return',
			'recipient' => 'belastingdienst',
			'payloadFileUri' => 'nextcloud://files/42',
			'identityNumber' => '001234567',
			'identityType' => 'Fi',
			'administrationId' => 'adm-1',
			'correlationId' => 'openregister://shillinq/XbrlInstance/xbrl-1',
			'xbrlChecksum' => 'hash-1',
			'taxonomyVersion' => 'NT20',
		])->willReturn(new DigipoortSubmissionResult('PENDING', 'corr-1', false));
		$files = $this->createMock(SbrFilingFileStore::class);
		$files->expects($this->once())->method('store')->with('adm-1', 'OB-BTW-2026-Q3.xbrl', '<xbrli:xbrl/>')->willReturn('nextcloud://files/42');

		$result = (new HandToDigipoortAction($adapter, $files, $this->location(), $this->objects()))->execute(
			new LifecycleActionContext(
				objectData: self::INSTANCE,
				previousData: [],
				parameters: [],
				actionName: 'hand-to-digipoort'
			)
		);

		$this->assertSame('nextcloud://files/42', $result['payloadFileUri']);
		$this->assertSame('digipoort-sbr', $result['digipoortSourceSlug']);
		$this->assertSame('corr-1', $result['handOffReference']);
		$this->assertSame('', $result['rejectionReason']);
		$this->assertSame('handed-off', $result['state']);
		$this->assertArrayNotHasKey('digipoortReceiptId', $result, 'only the delivery report records the Digipoort reference');
	}

	public function testWithTheLogOnlyAdapterTheTransitionIsRefusedAndNothingIsStored(): void {
		$adapter = $this->createMock(DigipoortSbrAdapterInterface::class);
		$adapter->method('isDormant')->willReturn(true);
		$adapter->expects($this->never())->method('submit');
		$files = $this->createMock(SbrFilingFileStore::class);
		$files->expects($this->never())->method('store');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('SBR filing is not configured');

		(new HandToDigipoortAction($adapter, $files, $this->location(), $this->objects()))->execute(
			new LifecycleActionContext(
				objectData: self::INSTANCE,
				previousData: [],
				parameters: [],
				actionName: 'hand-to-digipoort'
			)
		);
	}

	public function testAnInstanceWithoutXmlIsNotHandedOff(): void {
		$adapter = $this->createMock(DigipoortSbrAdapterInterface::class);
		$adapter->method('isDormant')->willReturn(false);
		$adapter->expects($this->never())->method('submit');

		$this->expectExceptionMessage('The XBRL instance has no document to file.');

		(new HandToDigipoortAction($adapter, $this->createMock(SbrFilingFileStore::class), $this->location(), $this->objects()))
			->execute(
				new LifecycleActionContext(
					objectData: ['instanceXml' => ' '] + self::INSTANCE,
					previousData: [],
					parameters: [],
					actionName: 'hand-to-digipoort'
				)
			);
	}

	public function testAKvkFilingGoesToTheKvkAndAnUnnumberedOneIsNamedByItsId(): void {
		$adapter = $this->createMock(DigipoortSbrAdapterInterface::class);
		$adapter->method('isDormant')->willReturn(false);
		$adapter->expects($this->once())->method('submit')->with($this->callback(static fn (array $p): bool => $p['recipient'] === 'kvk' && $p['identityType'] === 'KvK' && $p['identityNumber'] === '12345678' && $p['xbrlChecksum'] === hash('sha256', '<x/>')))
			->willReturn(new DigipoortSubmissionResult('PENDING', 'r', false));
		$files = $this->createMock(SbrFilingFileStore::class);
		$files->expects($this->once())->method('store')->with('adm-1', 'xbrl-2.xbrl', '<x/>')->willReturn('nextcloud://files/7');

		(new HandToDigipoortAction($adapter, $files, $this->location(), $this->objects()))
			->execute(
				new LifecycleActionContext(
					objectData: ['id' => 'xbrl-2', 'administrationId' => 'adm-1', 'filingType' => 'kvk-deponering', 'entryPoint' => 'kvk-jaarrekening', 'instanceXml' => '<x/>'],
					previousData: [],
					parameters: [],
					actionName: 'hand-to-digipoort'
				)
			);

		$this->assertSame('belastingdienst', HandToDigipoortAction::recipient('belastingdienst-ob'));
	}

	public function testAnAdministrationWithoutRsinIsRefusedBeforeAnythingIsStored(): void {
		$adapter = $this->createMock(DigipoortSbrAdapterInterface::class);
		$adapter->method('isDormant')->willReturn(false);
		$adapter->expects($this->never())->method('submit');
		$files = $this->createMock(SbrFilingFileStore::class);
		$files->expects($this->never())->method('store');

		$this->expectExceptionMessage(HandToDigipoortAction::NO_RSIN);

		(new HandToDigipoortAction($adapter, $files, $this->location(), $this->objects([['@self' => ['id' => 'adm-1'], 'rsin' => '']])))
			->execute(
				new LifecycleActionContext(
					objectData: self::INSTANCE,
					previousData: [],
					parameters: [],
					actionName: 'hand-to-digipoort'
				)
			);
	}

	/**
	 * Run the action for an instance of this administration and filing type over these objects.
	 *
	 * @param ObjectServiceInterface $objects          The object service.
	 * @param string                 $administrationId The instance's administration.
	 * @param string                 $filingType       The filing type.
	 * @param DigipoortSbrAdapterInterface|null $adapter An adapter; one that must never submit by default.
	 */
	private function fileWith(ObjectServiceInterface $objects, string $administrationId, string $filingType = 'vat-return', ?DigipoortSbrAdapterInterface $adapter = null): array {
		if ($adapter === null) {
			$adapter = $this->createMock(DigipoortSbrAdapterInterface::class);
			$adapter->method('isDormant')->willReturn(false);
			$adapter->expects($this->never())->method('submit');
		}

		$files = $this->createMock(SbrFilingFileStore::class);
		$files->method('store')->willReturn('nextcloud://files/1');

		return (new HandToDigipoortAction($adapter, $files, $this->location(), $objects))->execute(
			new LifecycleActionContext(
				objectData: array_merge(self::INSTANCE, ['administrationId' => $administrationId, 'filingType' => $filingType]),
				previousData: [],
				parameters: [],
				actionName: 'hand-to-digipoort'
			)
		);
	}

	public function testAKvkFilingWithoutAKvkNumberIsRefused(): void {
		$this->expectExceptionMessage(HandToDigipoortAction::NO_KVK_NUMBER);

		$this->fileWith($this->objects([['@self' => ['id' => 'adm-1'], 'rsin' => '001234567', 'kvkNumber' => ' ']]), 'adm-1', 'kvk-deponering');
	}

	public function testAnInstanceWithoutAdministrationIsRefusedWithoutReadingTheStore(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->never())->method('findAll');

		$this->expectExceptionMessage(HandToDigipoortAction::NO_RSIN);

		$this->fileWith($objects, '');
	}

	public function testAStoreFailureReadsAsNoAdministration(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('setRegister')->willReturnSelf();
		$objects->method('setSchema')->willReturnSelf();
		$objects->method('findAll')->willThrowException(new RuntimeException('store down'));

		$this->expectExceptionMessage(HandToDigipoortAction::NO_RSIN);

		$this->fileWith($objects, 'adm-1');
	}

	public function testAnUnknownAdministrationIsRefused(): void {
		$this->expectExceptionMessage(HandToDigipoortAction::NO_RSIN);

		$this->fileWith($this->objects([['@self' => ['id' => 'adm-2'], 'rsin' => '001234567']]), 'adm-1');
	}

	public function testAnEntityAdministrationIsMatchedByItsCode(): void {
		$entity = new class implements \JsonSerializable {
			public function jsonSerialize(): array {
				return ['administrationCode' => 'ADM-001', 'rsin' => '009876543'];
			}
		};
		$adapter = $this->createMock(DigipoortSbrAdapterInterface::class);
		$adapter->method('isDormant')->willReturn(false);
		$adapter->expects($this->once())->method('submit')
			->with($this->callback(static fn (array $p): bool => $p['identityNumber'] === '009876543' && $p['identityType'] === 'Fi' && $p['administrationId'] === 'ADM-001'))
			->willReturn(new DigipoortSubmissionResult('PENDING', 'ref-1', false));

		$result = $this->fileWith($this->objects(['junk', $entity]), 'ADM-001', 'vat-return', $adapter);

		$this->assertSame('ref-1', $result['handOffReference']);
	}
}
