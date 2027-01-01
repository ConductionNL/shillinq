<?php

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Listener;

use OCA\Shillinq\Kernel\Contracts\PeppolDeliveryStatusListenerInterface;
use OCA\Shillinq\Kernel\Contracts\PosStockDecrementListenerInterface;
use OCA\Shillinq\Kernel\Contracts\TenderNedAwardDetectedListenerInterface;
use OCA\Shillinq\Listener\ListenerContractRegistrar;
use OCA\Shillinq\Listener\PeppolDeliveryStatusListener;
use OCA\Shillinq\Listener\PosStockDecrementListener;
use OCA\Shillinq\Listener\TenderNedAwardDetectedListener;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Shillinq\Listener\ListenerContractRegistrar::class)]
class ListenerContractRegistrarTest extends TestCase {

	public function testRegisterAliasesEveryContractToItsImplementation(): void {
		$calls = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->expects($this->exactly(3))
			->method('registerServiceAlias')
			->willReturnCallback(function (string $alias, string $target) use (&$calls): void {
				$calls[] = [$alias, $target];
			});

		(new ListenerContractRegistrar())->register($context);

		$this->assertSame([
			[PeppolDeliveryStatusListenerInterface::class, PeppolDeliveryStatusListener::class],
			[PosStockDecrementListenerInterface::class, PosStockDecrementListener::class],
			[TenderNedAwardDetectedListenerInterface::class, TenderNedAwardDetectedListener::class],
		], $calls);
	}
}
