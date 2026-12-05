<?php

/**
 * McpToolProvidersListener: the provider reaches OpenRegister's collector.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Listener;

use OCA\Shillinq\Listener\McpToolProvidersListener;
use OCA\Shillinq\Mcp\ShillinqToolProvider;
use OCA\OpenRegister\Mcp\RegisterMcpToolProvidersEvent;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;

if (interface_exists(\OCA\OpenRegister\Mcp\IMcpToolProvider::class) === false) {
	require_once __DIR__ . '/../../stubs/OpenRegister/Mcp/IMcpToolProvider.php';
}

if (class_exists(RegisterMcpToolProvidersEvent::class) === false) {
	require_once __DIR__ . '/../../stubs/OpenRegister/Mcp/RegisterMcpToolProvidersEvent.php';
}

/**
 * The listener announces the provider on the registration event and ignores any other event.
 */
class McpToolProvidersListenerTest extends TestCase {

	/**
	 * The provider lands on the event.
	 *
	 * @return void
	 */
	public function testTheProviderIsRegisteredOnTheEvent(): void {
		$provider = $this->createMock(ShillinqToolProvider::class);
		$event    = new RegisterMcpToolProvidersEvent();

		(new McpToolProvidersListener($provider))->handle($event);

		$this->assertSame([$provider], $event->getProviders());
	}//end testTheProviderIsRegisteredOnTheEvent()

	/**
	 * Another event is left alone.
	 *
	 * @return void
	 */
	public function testAnotherEventIsIgnored(): void {
		$provider = $this->createMock(ShillinqToolProvider::class);

		(new McpToolProvidersListener($provider))->handle(new Event());

		$this->addToAssertionCount(1);
	}//end testAnotherEventIsIgnored()
}//end class
