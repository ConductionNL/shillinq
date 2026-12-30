<?php

/**
 * GLReversalGuard::hasCompensatingPosting: a transaction is reversed only together with the entry that cancels it.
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
 * @spec openspec/specs/bookkeeping-general-ledger/spec.md#scenario-reversing-requires-a-compensating-posting
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Lifecycle;

use OCA\OpenRegister\Lifecycle\GuardResult;
use OCA\Shillinq\Lifecycle\GLReversalGuard;
use OCA\Shillinq\Lifecycle\LedgerPostingRegistration;
use OCA\Shillinq\Lifecycle\RegisterRequiresGuardAdapter;
use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use Psr\Log\LoggerInterface;

/**
 * The reverse transition is refused without a compensating posting and accepted with one.
 */
#[CoversClass(\OCA\Shillinq\Lifecycle\GLReversalGuard::class)]
final class GLReversalGuardCompensatingPostingTest extends TestCase {

	use ForwardsObjectService;

	/**
	 * The filters the lookup asked for.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $asked = [];

	/**
	 * A guard over an object service answering with $rows.
	 *
	 * @param mixed $rows What findAll returns.
	 *
	 * @return GLReversalGuard
	 */
	private function guard(mixed $rows): GLReversalGuard {
		$asked   = &$this->asked;
		$service = new class($rows, $asked) {
			/**
			 * @param mixed                            $rows  The answer.
			 * @param array<int, array<string, mixed>> $asked The filters log.
			 */
			public function __construct(private mixed $rows, private array &$asked) {
			}

			/**
			 * @param string $register The register.
			 *
			 * @return static
			 */
			public function setRegister(string $register): static {
				return $this;
			}

			/**
			 * @param string $schema The schema.
			 *
			 * @return static
			 */
			public function setSchema(string $schema): static {
				$this->asked[] = ['schema' => $schema];
				return $this;
			}

			/**
			 * @param array<string, mixed> $params The query.
			 *
			 * @return mixed
			 */
			public function findAll(array $params = []): mixed {
				$this->asked[] = $params;
				return $this->rows;
			}
		};

		$service = $this->forwardTo(stub: $service);
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');

		return new GLReversalGuard(objectService: $service, appConfig: $appConfig, logger: $this->createMock(originalClassName: LoggerInterface::class));
	}//end guard()

	/**
	 * A compensating transaction that refers to this one lets the reversal through, and the lookup is by reversesTransactionId.
	 *
	 * @return void
	 */
	public function testACompensatingPostingAllowsTheReversal(): void {
		$guard = $this->guard(rows: [['id' => 'gl-2', 'reversesTransactionId' => 'gl-1']]);

		$this->assertTrue(condition: $guard->hasCompensatingPosting(transactionId: ' gl-1 '));
		$this->assertSame(
			expected: [['schema' => 'GLTransaction'], ['filters' => ['reversesTransactionId' => 'gl-1'], 'limit' => 1]],
			actual: $this->asked
		);
	}//end testACompensatingPostingAllowsTheReversal()

	/**
	 * Without a compensating transaction, or without an id, the reversal is refused.
	 *
	 * @return void
	 */
	public function testNoCompensatingPostingRefusesTheReversal(): void {
		$this->assertFalse(condition: $this->guard(rows: [])->hasCompensatingPosting(transactionId: 'gl-1'));
		$this->assertFalse(condition: $this->guard(rows: [['id' => 'x']])->hasCompensatingPosting(transactionId: '  '));
	}//end testNoCompensatingPostingRefusesTheReversal()

	/**
	 * A failing lookup refuses the reversal rather than letting it through.
	 *
	 * @return void
	 */
	public function testAFailingLookupRefusesTheReversal(): void {
		$service = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$service->method('setRegister')->willReturnSelf();
		$service->method('setSchema')->willReturnSelf();
		$service->method('findAll')->willThrowException(new \RuntimeException('OpenRegister not installed'));
		$guard = new GLReversalGuard(
			objectService: $service,
			appConfig: $this->createMock(originalClassName: IAppConfig::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);

		$this->assertFalse(condition: $guard->hasCompensatingPosting(transactionId: 'gl-1'));
	}//end testAFailingLookupRefusesTheReversal()

	/**
	 * The reverse transition declares the guard, and the guard is registered under that tag.
	 *
	 * @return void
	 */
	public function testTheReverseTransitionDeclaresTheCompensatingPostingGuard(): void {
		$tag    = 'OCA\Shillinq\Lifecycle\GLReversalGuard::hasCompensatingPosting';
		$schema = RegisterSchema::schema(slug: 'GLTransaction');

		$this->assertSame(expected: $tag, actual: $schema['x-openregister-lifecycle']['transitions']['reverse']['requires']);
		$this->assertSame(
			expected: [GLReversalGuard::class, 'hasCompensatingPosting'],
			actual: array_slice(array: LedgerPostingRegistration::GUARDS[$tag], offset: 0, length: 2)
		);
	}//end testTheReverseTransitionDeclaresTheCompensatingPostingGuard()

	/**
	 * Through the adapter the transition is denied without a compensating posting, allowed with one.
	 *
	 * @return void
	 */
	public function testTheAdapterDeniesAReverseWithoutACompensatingPosting(): void {
		$logger  = $this->createMock(originalClassName: LoggerInterface::class);
		$message = LedgerPostingRegistration::GUARDS['OCA\Shillinq\Lifecycle\GLReversalGuard::hasCompensatingPosting'][2];

		$denied  = new RegisterRequiresGuardAdapter(
			guard: $this->guard(rows: []),
			method: 'hasCompensatingPosting',
			denyMessage: $message,
			logger: $logger
		);
		$allowed = new RegisterRequiresGuardAdapter(
			guard: $this->guard(rows: [['id' => 'gl-2']]),
			method: 'hasCompensatingPosting',
			denyMessage: $message,
			logger: $logger
		);

		$refusal = $denied->check(object: ['id' => 'gl-1', 'state' => 'posted'], action: 'reverse', userId: 'u1');
		$this->assertInstanceOf(expected: GuardResult::class, actual: $refusal);
		$this->assertFalse(condition: $refusal->isAllowed());
		$this->assertTrue(condition: $allowed->check(object: ['id' => 'gl-1', 'state' => 'posted'], action: 'reverse', userId: 'u1')->isAllowed());
	}//end testTheAdapterDeniesAReverseWithoutACompensatingPosting()
}//end class
