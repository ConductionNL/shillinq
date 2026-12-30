<?php

/**
 * Unit tests for ProgrammaLinkGuard's fail-closed handling of unexpected errors.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Guard
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters, PEAR.Commenting.FunctionComment
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Guard;

use OCA\Shillinq\Guard\ProgrammaLinkGuard;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Tests\Support\DelegatesObjectService;
use Psr\Log\LoggerInterface;
use stdClass;

#[CoversClass(\OCA\Shillinq\Guard\ProgrammaLinkGuard::class)]
final class ProgrammaLinkGuardFailClosedTest extends TestCase {
	use DelegatesObjectService;


	public function testAnUnexpectedErrorDeniesTheSaveWithoutAWarning(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::never())->method('warning');
		$logger->expects(self::once())->method('error')->with(
			'ProgrammaLinkGuard: denying save on unexpected error (fail-closed)',
			self::callback(fn (array $context): bool => is_string($context['exception']) && $context['exception'] !== '')
		);

		$guard = new ProgrammaLinkGuard(
			objectService: $this->createMock(ObjectServiceInterface::class),
			appConfig: $this->createMock(IAppConfig::class),
			logger: $logger
		);

		self::assertFalse($guard->validateOnSave(['programmeStructure' => new stdClass()]));
	}
}
