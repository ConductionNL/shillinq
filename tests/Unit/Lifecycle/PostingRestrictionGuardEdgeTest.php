<?php

/**
 * Edge-path unit tests for PostingRestrictionGuard.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Lifecycle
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

namespace OCA\Shillinq\Tests\Unit\Lifecycle;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Lifecycle\PostingRefusedException;
use OCA\Shillinq\Lifecycle\PostingRestrictionGuard;
use OCP\IAppConfig;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use OCA\Shillinq\Util\ObjectRows;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Duplicate and blank lines, unfiltered retired rows, undated postings and
 * entity-shaped rows.
 *
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(\OCA\Shillinq\Lifecycle\PostingRestrictionGuard::class)]
#[UsesClass(\OCA\Shillinq\Lifecycle\PostingRefusedException::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
#[UsesClass(ObjectRows::class)]
final class PostingRestrictionGuardEdgeTest extends TestCase {

	/**
	 * findAll calls seen, as [schema, config].
	 *
	 * @var list<array{0:string,1:array<string,mixed>}>
	 */
	private array $calls = [];

	/**
	 * Build a guard whose object service returns fixed rows per schema, unfiltered.
	 *
	 * @param array<string,list<mixed>> $rows Rows keyed by schema.
	 *
	 * @return PostingRestrictionGuard
	 */
	private function guard(array $rows): PostingRestrictionGuard {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $default
		);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters)
		);

		$schema = '';
		$service = $this->createMock(ObjectServiceInterface::class);
		$service->method('setRegister')->willReturnSelf();
		$service->method('setSchema')->willReturnCallback(
			function (string|int $s) use (&$schema, $service) {
				$schema = (string)$s;
				return $service;
			}
		);
		$service->method('findAll')->willReturnCallback(
			function (array $config = []) use (&$schema, $rows): array {
				$this->calls[] = [$schema, $config];
				return ($rows[$schema] ?? []);
			}
		);

		return new PostingRestrictionGuard($appConfig, $service, $l10n);
	}//end guard()

	/**
	 * A blank or repeated account number is looked up once only.
	 *
	 * @return void
	 */
	public function testBlankAndRepeatedAccountsAreLookedUpOnce(): void {
		$guard = $this->guard(['Account' => [['accountNumber' => '4000', 'name' => 'Kosten']]]);

		$guard->assertAllowed(
			[
				['accountNumber' => ''],
				['accountNumber' => '4000'],
				['accountNumber' => ' 4000 '],
			],
			'',
			'2026-01-01'
		);

		$accountCalls = array_values(array_filter($this->calls, static fn (array $c): bool => $c[0] === 'Account'));
		self::assertCount(1, $accountCalls);
		self::assertSame(['filters' => ['accountNumber' => '4000'], 'limit' => 1], $accountCalls[0][1]);
		// No administration: restrictions are never read.
		self::assertSame([], array_filter($this->calls, static fn (array $c): bool => $c[0] === 'PostingRestriction'));
	}//end testBlankAndRepeatedAccountsAreLookedUpOnce()

	/**
	 * A row the store returns despite not being active does not block.
	 *
	 * @return void
	 */
	public function testAnInactiveRestrictionRowDoesNotBlock(): void {
		$guard = $this->guard(
			[
				'PostingRestriction' => [
					['accountPattern' => '4600', 'reason' => 'nope', 'lifecycleState' => 'retired'],
				],
			]
		);

		$guard->assertAllowed([['accountNumber' => '4600']], 'adm-1', '2026-05-01');
		self::assertSame(
			['filters' => ['administrationId' => 'adm-1', 'lifecycleState' => 'active'], 'limit' => 500],
			end($this->calls)[1]
		);
	}//end testAnInactiveRestrictionRowDoesNotBlock()

	/**
	 * An undated posting is held to every active restriction, whatever its dates;
	 * entity-shaped rows are read through jsonSerialize and non-arrays are ignored.
	 *
	 * @return void
	 */
	public function testAnUndatedPostingIsBlockedByAnEntityRow(): void {
		$entity = new class implements \JsonSerializable {
			/**
			 * The row.
			 *
			 * @return array<string,mixed>
			 */
			public function jsonSerialize(): array {
				return [
					'accountPattern' => '4600',
					'reason' => 'Gesloten rekening',
					'validFrom' => '2099-01-01',
					'validTo' => '2099-12-31',
				];
			}
		};
		$guard = $this->guard(['PostingRestriction' => ['not-a-row', $entity]]);

		try {
			$guard->assertAllowed([['accountNumber' => '4600']], 'adm-1', '');
			self::fail('Expected a refusal');
		} catch (PostingRefusedException $e) {
			self::assertSame('This combination of account, cost centre and project may not be booked: Gesloten rekening', $e->getMessage());
		}
	}//end testAnUndatedPostingIsBlockedByAnEntityRow()
}//end class
