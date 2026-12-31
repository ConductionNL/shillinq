<?php

/**
 * Prior-state shapes of the InnovatieboxAuditTrailListener update path.
 *
 * @category Test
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

use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\Shillinq\Listener\InnovatieboxAuditTrailListener;
use OCA\Shillinq\Service\InnovatieboxAuditEventLogger;
use OCA\Shillinq\Service\ListenerSchemaResolver;
use OCA\Shillinq\Service\VsoLockingValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The prior state can arrive as an array, a JsonSerializable object, or an
 * object exposing neither; each lands in the profit-update decision.
 */
#[CoversClass(\OCA\Shillinq\Listener\InnovatieboxAuditTrailListener::class)]
final class InnovatieboxAuditTrailListenerCoverageTailTest extends TestCase {

	/**
	 * Run an IBProfitAttribution update whose prior state comes from a
	 * `getPreviousObject()` accessor returning $prior; return the action names.
	 *
	 * @param mixed $prior The prior state the event exposes.
	 *
	 * @return array<int, string>
	 */
	private function runUpdate(mixed $prior): array {
		$mapper = new class extends AuditTrailMapper {
			/**
			 * @var array<int, string>
			 */
			public array $actions = [];

			/**
			 * Record the action only.
			 *
			 * @param ObjectAuditEvent $event The audit event.
			 *
			 * @return object
			 */
			public function recordObjectEvent(ObjectAuditEvent $event): object {
				$this->actions[] = $event->action;
				return new \stdClass();
			}//end recordObjectEvent()
		};

		$vso = new class extends VsoLockingValidator {
			/**
			 * Skip the parent constructor.
			 */
			public function __construct() {
			}//end __construct()

			/**
			 * Never locked by another row.
			 *
			 * @param string $administrationId Administration.
			 * @param int    $financialYear    Year.
			 *
			 * @return bool
			 */
			public function isYearLocked(string $administrationId, int $financialYear): bool {
				return false;
			}//end isYearLocked()
		};

		$resolver = $this->createMock(ListenerSchemaResolver::class);
		$resolver->method('schemaSlug')->willReturn('IBProfitAttribution');

		$listener = new InnovatieboxAuditTrailListener($mapper, $vso, $resolver, new NullLogger());

		$next = new ObjectEntity();
		$next->setSchema('4102');
		$next->setUuid('uuid-1');
		$next->setObject(['qualifying_asset_id' => 'asset-1', 'administrationId' => 'adm-x', 'financialYear' => 2026, 'vso_locked' => true]);

		$event = new class($next, $prior) extends ObjectUpdatedEvent {
			/**
			 * @param ObjectEntity $next  The new object.
			 * @param mixed        $prior The prior state.
			 */
			public function __construct(ObjectEntity $next, private mixed $prior) {
				parent::__construct($next, null);
			}//end __construct()

			/**
			 * The prior state in an older OpenRegister shape.
			 *
			 * @return mixed
			 */
			public function getPreviousObject(): mixed {
				return $this->prior;
			}//end getPreviousObject()
		};

		$listener->handle($event);
		return $mapper->actions;
	}//end runUpdate()

	/**
	 * A prior state given as a plain array is used as-is: locked prior blocks.
	 *
	 * @return void
	 */
	public function testArrayPriorStateIsUsedDirectly(): void {
		self::assertSame(
			[InnovatieboxAuditEventLogger::EVENT_PROFIT_AMENDMENT_BLOCKED],
			$this->runUpdate(['vso_locked' => true])
		);
	}//end testArrayPriorStateIsUsedDirectly()

	/**
	 * A prior object without getObject() is read through jsonSerialize().
	 *
	 * @return void
	 */
	public function testJsonSerializablePriorObjectIsSerialised(): void {
		$prior = new class implements \JsonSerializable {
			/**
			 * The serialised prior state.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['vso_locked' => true];
			}//end jsonSerialize()
		};

		self::assertSame(
			[InnovatieboxAuditEventLogger::EVENT_PROFIT_AMENDMENT_BLOCKED],
			$this->runUpdate($prior)
		);
	}//end testJsonSerializablePriorObjectIsSerialised()

	/**
	 * A prior object exposing no state reads as empty: unlocked -> locked finalises.
	 *
	 * @return void
	 */
	public function testOpaquePriorObjectReadsAsEmpty(): void {
		self::assertSame(
			[InnovatieboxAuditEventLogger::EVENT_PROFIT_FINALIZED],
			$this->runUpdate(new \stdClass())
		);
	}//end testOpaquePriorObjectReadsAsEmpty()
}//end class
