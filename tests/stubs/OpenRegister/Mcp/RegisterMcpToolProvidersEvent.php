<?php

/**
 * Stand-in for OpenRegister's RegisterMcpToolProvidersEvent in standalone unit tests.
 *
 * When the openregister app is installed the real class is loaded instead.
 *
 * @category Test
 * @package  OCA\OpenRegister\Mcp
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Mcp;

use OCP\EventDispatcher\Event;

if (class_exists(RegisterMcpToolProvidersEvent::class) === false) {
	/**
	 * Collects the MCP tool providers apps contribute.
	 */
	class RegisterMcpToolProvidersEvent extends Event {
		/**
		 * The providers contributed.
		 *
		 * @var array<int, IMcpToolProvider>
		 */
		private array $providers = [];

		/**
		 * Contribute a provider.
		 *
		 * @param IMcpToolProvider $provider The provider.
		 *
		 * @return void
		 */
		public function registerProvider(IMcpToolProvider $provider): void {
			$this->providers[] = $provider;
		}//end registerProvider()

		/**
		 * Everything contributed.
		 *
		 * @return array<int, IMcpToolProvider> The providers.
		 */
		public function getProviders(): array {
			return $this->providers;
		}//end getProviders()
	}//end class
}//end if
