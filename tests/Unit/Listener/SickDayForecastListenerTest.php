<?php

/**
 * SickDayForecastListener tests.
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Listener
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

namespace OCA\Shillinq\Tests\Unit\Listener;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\Shillinq\Guard\UrencriteriumYearGuard;
use OCA\Shillinq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Shillinq\Listener\SickDayForecastListener;
use OCA\Shillinq\Service\HoursAlertService;
use OCA\Shillinq\Service\HoursForecastRecalculation;
use OCA\Shillinq\Service\HoursForecastService;
use OCA\Shillinq\Service\RecordStoreLog;
use OCA\Shillinq\Service\RegisterBinding;
use OCA\Shillinq\Service\SchemaRecordStore;
use OCA\Shillinq\Tests\Unit\Service\Support\ObjectEntityStub;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A saved sick day recalculates the forecast and stores the switch alert; anything else is left alone.
 */
final class SickDayForecastListenerTest extends TestCase {

	/**
	 * The schemas saved to, in order.
	 *
	 * @var list<string>
	 */
	private array $saved = [];

	/**
	 * The listener over an object service holding one tracked year on track.
	 *
	 * @return SickDayForecastListener
	 */
	private function listener(): SickDayForecastListener {
		$schema        = '';
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('setRegister')->willReturnSelf();
		$objectService->method('setSchema')->willReturnCallback(
			function (string $name) use (&$schema, $objectService) {
				$schema = $name;
				return $objectService;
			}
		);
		$objectService->method('findAll')->willReturnCallback(
			function () use (&$schema): array {
				if ($schema !== 'UrencriteriumYear') {
					return [];
				}

				return [['administrationId' => 'adm-1', 'enterpriseId' => 'ond-1', 'calendarYear' => 2026, 'purposeNorm' => 1225, 'currentHours' => 1000.0, 'thresholdStatus' => 'ON_RATE']];
			}
		);
		$objectService->method('saveObject')->willReturnCallback(
			function (array $object) use (&$schema): ObjectEntityStub {
				$this->saved[] = $schema;
				return new ObjectEntityStub($object);
			}
		);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');
		$logger   = $this->createMock(LoggerInterface::class);
		$resolver = $this->createMock(ListenerSchemaResolverInterface::class);
		$resolver->method('schemaSlug')->willReturnCallback(
			static fn (?object $entity): string => (string)(($entity?->getObject() ?? [])['_schema'] ?? '')
		);

		return new SickDayForecastListener(
			recalculation: new HoursForecastRecalculation(
				forecast: new HoursForecastService(logger: $logger),
				alerts: new HoursAlertService(logger: $logger),
				guard: new UrencriteriumYearGuard(logger: $logger),
				store: new SchemaRecordStore(
					binding: new RegisterBinding(objectService: $objectService, appConfig: $appConfig),
					log: new RecordStoreLog(logger: $logger, source: 'test')
				)
			),
			schemaResolver: $resolver,
			logger: $logger
		);

	}//end listener()

	/**
	 * An entity of a schema with some data.
	 *
	 * @param string               $schema The schema slug the resolver reports.
	 * @param array<string, mixed> $data   The object data.
	 *
	 * @return ObjectEntity
	 */
	private function entity(string $schema, array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setObject($data + ['_schema' => $schema]);
		return $entity;

	}//end entity()

	/**
	 * A sick day that takes the year from on track to at risk stores the year and the switch alert.
	 *
	 * @return void
	 */
	public function testACreatedSickDayStoresTheYearAndTheSwitchAlert(): void {
		$this->listener()->handle(
			new ObjectCreatedEvent(
				$this->entity('UrenDagregistratie', ['administrationId' => 'adm-1', 'enterpriseId' => 'ond-1', 'date' => '2026-09-14', 'category' => 'SICK', 'hours' => 8])
			)
		);

		self::assertSame(['UrencriteriumYear', 'UrenAlert'], $this->saved);

	}//end testACreatedSickDayStoresTheYearAndTheSwitchAlert()

	/**
	 * A day registration changed into a sick day recalculates too.
	 *
	 * @return void
	 */
	public function testAnUpdatedSickDayRecalculates(): void {
		$new = $this->entity('UrenDagregistratie', ['administrationId' => 'adm-1', 'enterpriseId' => 'ond-1', 'date' => '2026-09-14', 'category' => 'SICK', 'hours' => 8]);
		$this->listener()->handle(new ObjectUpdatedEvent($new, $new));

		self::assertSame(['UrencriteriumYear', 'UrenAlert'], $this->saved);

	}//end testAnUpdatedSickDayRecalculates()

	/**
	 * Hours worked, or an object of another schema, change nothing.
	 *
	 * @return void
	 */
	public function testOtherRegistrationsAndSchemasChangeNothing(): void {
		$listener = $this->listener();
		$listener->handle(new ObjectCreatedEvent($this->entity('UrenDagregistratie', ['administrationId' => 'adm-1', 'enterpriseId' => 'ond-1', 'date' => '2026-09-14', 'category' => 'ACQUISITION', 'hours' => 2])));
		$listener->handle(new ObjectCreatedEvent($this->entity('ARInvoice', ['date' => '2026-09-14', 'category' => 'SICK'])));

		self::assertSame([], $this->saved);

	}//end testOtherRegistrationsAndSchemasChangeNothing()
}//end class
