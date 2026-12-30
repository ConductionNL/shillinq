<?php

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Guard;

use OCA\Shillinq\Guard\UrencriteriumYearGuard;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\Shillinq\Guard\UrencriteriumYearGuard::class)]
class UrencriteriumYearGuardTest extends TestCase {

	public function testGrotendeelsCriteriumOverEveryShape(): void {
		$guard = new UrencriteriumYearGuard(logger: $this->createMock(LoggerInterface::class));

		$this->assertSame('NON_APPLICABLE', $guard->bepaalGrotendeelsCriterium(100.0, 0.0));
		// Correcting (negative) enterprise hours can drive the total to zero or below.
		$this->assertSame('NON_APPLICABLE', $guard->bepaalGrotendeelsCriterium(-40.0, 40.0));
		$this->assertSame('NON_APPLICABLE', $guard->bepaalGrotendeelsCriterium(-50.0, 40.0));
		$this->assertSame('LARGELY_ENTERPRISE', $guard->bepaalGrotendeelsCriterium(51.0, 49.0));
		$this->assertSame('NON_LARGELY_ENTERPRISE', $guard->bepaalGrotendeelsCriterium(50.0, 50.0));
	}
}
