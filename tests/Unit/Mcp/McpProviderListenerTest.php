<?php

/**
 * Tests for McpProviderListener.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Mcp
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/changes/mcp-action-tool-surface/specs/shillinq-mcp-tool-surface/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Mcp;

use OCA\OpenRegister\Mcp\RegisterMcpToolProvidersEvent;
use OCA\Shillinq\Mcp\McpProviderListener;
use OCA\Shillinq\Mcp\ShillinqToolProvider;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;

/**
 * Shillinq announces its action-tool provider on OpenRegister's registration event.
 */
class McpProviderListenerTest extends TestCase {

	/**
	 * The listener puts Shillinq's provider on the collector.
	 *
	 * @return void
	 */
	public function testTheProviderIsRegisteredOnTheEvent(): void {
		$provider = $this->createMock(originalClassName: ShillinqToolProvider::class);
		$event    = new RegisterMcpToolProvidersEvent();

		(new McpProviderListener(provider: $provider))->handle($event);

		$this->assertSame(expected: [$provider], actual: $event->getProviders());
	}//end testTheProviderIsRegisteredOnTheEvent()

	/**
	 * Another event is ignored.
	 *
	 * @return void
	 */
	public function testAnotherEventIsIgnored(): void {
		$provider = $this->createMock(originalClassName: ShillinqToolProvider::class);

		(new McpProviderListener(provider: $provider))->handle(new Event());

		$this->addToAssertionCount(count: 1);
	}//end testAnotherEventIsIgnored()
}//end class
