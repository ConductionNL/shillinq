<?php

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Portal;

use OCA\Shillinq\Kernel\Contracts\PortalAssertionVerifierInterface;
use OCA\Shillinq\Portal\PortalAssertionVerifier;
use OCA\Shillinq\Portal\PortalContractRegistrar;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Shillinq\Portal\PortalContractRegistrar::class)]
class PortalContractRegistrarTest extends TestCase {

	public function testRegisterAliasesTheAssertionVerifierContract(): void {
		$context = $this->createMock(IRegistrationContext::class);
		$context->expects($this->once())
			->method('registerServiceAlias')
			->with(PortalAssertionVerifierInterface::class, PortalAssertionVerifier::class);

		(new PortalContractRegistrar())->register($context);
	}
}
