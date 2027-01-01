<?php

/**
 * Unit tests for WbsoAdministrationScope.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Controller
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

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\Shillinq\Controller\WbsoAdministrationScope;
use OCA\Shillinq\Kernel\Contracts\AdministrationContextServiceInterface;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The administration a WBSO call acts on, and whether the caller may post in it.
 */
#[CoversClass(\OCA\Shillinq\Controller\WbsoAdministrationScope::class)]
final class WbsoAdministrationScopeTest extends TestCase {

	/**
	 * The scope over a request carrying the given administration_id.
	 *
	 * @param string             $param      The administration_id parameter.
	 * @param array<int, string> $accessible The administrations the caller may access.
	 * @param array<int, string> $postable   The administrations the caller may post in.
	 *
	 * @return WbsoAdministrationScope
	 */
	private function scope(string $param, array $accessible, array $postable = []): WbsoAdministrationScope {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->with('administration_id', '')->willReturn($param);

		$context = $this->createMock(AdministrationContextServiceInterface::class);
		$context->method('accessibleAdministrationIds')->willReturn($accessible);
		$context->method('canAccess')->willReturnCallback(static fn (string $administrationId): bool => in_array($administrationId, $accessible, true));
		$context->method('canPostJournalEntry')->willReturnCallback(static fn (string $administrationId): bool => in_array($administrationId, $postable, true));

		return new WbsoAdministrationScope(request: $request, administrationContext: $context);

	}//end scope()

	/**
	 * Without a parameter the first accessible administration is used, or none.
	 *
	 * @return void
	 */
	public function testWithoutAParameterTheFirstAccessibleAdministrationIsUsed(): void {
		self::assertSame('adm-1', $this->scope(param: '  ', accessible: ['adm-1', 'adm-2'])->resolve());
		self::assertNull($this->scope(param: '', accessible: [])->resolve());

	}//end testWithoutAParameterTheFirstAccessibleAdministrationIsUsed()

	/**
	 * A named administration is used only when it is well-formed and accessible.
	 *
	 * @return void
	 */
	public function testANamedAdministrationMustBeWellFormedAndAccessible(): void {
		self::assertSame('adm-2', $this->scope(param: ' adm-2 ', accessible: ['adm-1', 'adm-2'])->resolve());
		self::assertNull($this->scope(param: 'adm-3', accessible: ['adm-1', 'adm-2'])->resolve());
		self::assertNull($this->scope(param: '../adm-1', accessible: ['../adm-1'])->resolve());
		self::assertNull($this->scope(param: str_repeat('a', 65), accessible: [str_repeat('a', 65)])->resolve());

	}//end testANamedAdministrationMustBeWellFormedAndAccessible()

	/**
	 * Posting rights are the administration context's answer.
	 *
	 * @return void
	 */
	public function testCanPostAsksTheAdministrationContext(): void {
		$scope = $this->scope(param: '', accessible: ['adm-1', 'adm-2'], postable: ['adm-1']);

		self::assertTrue($scope->canPost('adm-1'));
		self::assertFalse($scope->canPost('adm-2'));

	}//end testCanPostAsksTheAdministrationContext()
}//end class
