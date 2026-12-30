<?php

/**
 * Unit tests for HeldPeriodController.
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
 * @spec openspec/changes/bounded-catch-up-holds-older-periods/proposal.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\Shillinq\Controller\HeldPeriodController;
use OCA\Shillinq\Kernel\Contracts\AdministrationContextServiceInterface;
use OCA\Shillinq\Kernel\Contracts\RecurringInvoiceGeneratorInterface;
use OCA\Shillinq\Service\HeldPeriodDecision;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Covers the held-period decision: anonymous 401, a bad decision or key 400, a foreign or missing profile 404,
 * a period that is not held 400, an unexpected failure 500 without its message, and issue and skip 200.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(\OCA\Shillinq\Controller\HeldPeriodController::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectIdentifier::class)]
#[UsesClass(\OCA\Shillinq\Service\HeldPeriodDecision::class)]
final class HeldPeriodControllerTest extends TestCase {
	/**
	 * The controller over one profile that holds the period 2027-01.
	 *
	 * @param array<string,string>             $params    The request parameters.
	 * @param RecurringInvoiceGeneratorInterface $generator The generator.
	 * @param bool                             $loggedIn  Whether a user is logged in.
	 * @param bool                             $mayAccess Whether the caller may use the profile's administration.
	 *
	 * @return HeldPeriodController
	 */
	private function controller(
		array $params,
		RecurringInvoiceGeneratorInterface $generator,
		bool $loggedIn = true,
		bool $mayAccess = true
	): HeldPeriodController {
		$profile = ['id' => 'prof-1', 'administrationId' => 'adm-1', 'heldPeriods' => [['billingPeriod' => '2027-01']]];
		$store = new InMemoryObjectServiceStub(data: ['RecurringInvoiceProfile' => [$profile]]);

		$request = $this->createStub(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default));

		$session = $this->createStub(IUserSession::class);
		$user = null;
		if ($loggedIn === true) {
			$user = $this->createStub(IUser::class);
		}

		$session->method('getUser')->willReturn($user);

		$administration = $this->createStub(AdministrationContextServiceInterface::class);
		$administration->method('canAccess')->willReturn($mayAccess);

		return new HeldPeriodController(
			request: $request,
			generator: $generator,
			objectService: $store,
			administration: $administration,
			userSession: $session,
			logger: new NullLogger()
		);

	}//end controller()

	/**
	 * A generator that must not be called.
	 *
	 * @return RecurringInvoiceGeneratorInterface
	 */
	private function untouched(): RecurringInvoiceGeneratorInterface {
		$generator = $this->createMock(RecurringInvoiceGeneratorInterface::class);
		$generator->expects(self::never())->method('decideHeldPeriod');

		return $generator;

	}//end untouched()

	/**
	 * Anonymous callers are refused.
	 *
	 * @return void
	 */
	public function testAnonymousIs401(): void {
		$response = $this->controller(['decision' => 'issue'], $this->untouched(), loggedIn: false)->decide('prof-1', '2027-01');

		self::assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());

	}//end testAnonymousIs401()

	/**
	 * A decision that is neither issue nor skip, and a malformed key, are refused.
	 *
	 * @return void
	 */
	public function testABadDecisionOrPeriodKeyIs400(): void {
		$merge = $this->controller(['decision' => 'merge'], $this->untouched());
		$word = $this->controller(['decision' => 'issue'], $this->untouched());

		self::assertSame(Http::STATUS_BAD_REQUEST, $merge->decide('prof-1', '2027-01')->getStatus());
		self::assertSame(Http::STATUS_BAD_REQUEST, $word->decide('prof-1', 'January')->getStatus());

	}//end testABadDecisionOrPeriodKeyIs400()

	/**
	 * A profile of another administration answers like a missing one.
	 *
	 * @return void
	 */
	public function testAForeignOrMissingProfileIs404(): void {
		$foreign = $this->controller(['decision' => 'issue'], $this->untouched(), mayAccess: false);
		$missing = $this->controller(['decision' => 'issue'], $this->untouched());

		self::assertSame(Http::STATUS_NOT_FOUND, $foreign->decide('prof-1', '2027-01')->getStatus());
		self::assertSame(Http::STATUS_NOT_FOUND, $missing->decide('prof-9', '2027-01')->getStatus());

	}//end testAForeignOrMissingProfileIs404()

	/**
	 * A period the profile does not hold is refused before anything is issued.
	 *
	 * @return void
	 */
	public function testAPeriodThatIsNotHeldIs400(): void {
		$unheld = $this->controller(['decision' => 'issue'], $this->untouched());
		$response = $unheld->decide('prof-1', '2027-02');

		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());

	}//end testAPeriodThatIsNotHeldIs400()

	/**
	 * Issue and skip reach the generator with the matching flag and answer its result.
	 *
	 * @return void
	 */
	public function testIssueAndSkipReachTheGenerator(): void {
		$result = ['invoice' => null, 'profile' => ['id' => 'prof-1'], 'billingPeriod' => '2027-01'];
		$generator = $this->createMock(RecurringInvoiceGeneratorInterface::class);
		$flags = [];
		$generator->method('decideHeldPeriod')->willReturnCallback(
			static function (array $profile, HeldPeriodDecision $decision) use (&$flags, $result): array {
				$flags[] = [$decision->billingPeriod, $decision->issue];
				return $result;
			}
		);

		$issued = $this->controller(['decision' => 'issue'], $generator)->decide('prof-1', '2027-01');
		$skipped = $this->controller(['decision' => 'skip'], $generator)->decide('prof-1', '2027-01');

		self::assertSame(Http::STATUS_OK, $issued->getStatus());
		self::assertSame($result, $skipped->getData());
		self::assertSame([['2027-01', true], ['2027-01', false]], $flags);

	}//end testIssueAndSkipReachTheGenerator()

	/**
	 * The form action names the period in the body.
	 *
	 * @return void
	 */
	public function testThePeriodMayComeFromTheBody(): void {
		$generator = $this->createMock(RecurringInvoiceGeneratorInterface::class);
		$isSkipOf2027 = static fn (HeldPeriodDecision $made): bool => ($made->billingPeriod === '2027-01' && $made->issue === false);
		$expectation = $generator->expects(self::once())->method('decideHeldPeriod');
		$expectation->with(self::anything(), self::callback($isSkipOf2027))->willReturn(['invoice' => null]);

		$named = $this->controller(['decision' => 'skip', 'billingPeriod' => '2027-01'], $generator);
		$response = $named->decideNamed('prof-1');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		$noPeriod = $this->controller(['decision' => 'skip'], $this->untouched());
		self::assertSame(Http::STATUS_BAD_REQUEST, $noPeriod->decideNamed('prof-1')->getStatus());

	}//end testThePeriodMayComeFromTheBody()

	/**
	 * An unexpected failure answers 500 without its message.
	 *
	 * @return void
	 */
	public function testAnUnexpectedFailureIs500WithoutItsMessage(): void {
		$generator = $this->createStub(RecurringInvoiceGeneratorInterface::class);
		$generator->method('decideHeldPeriod')->willThrowException(new \RuntimeException('secret detail'));

		$response = $this->controller(['decision' => 'issue'], $generator)->decide('prof-1', '2027-01');

		self::assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		self::assertStringNotContainsString('secret detail', (string)json_encode($response->getData()));

	}//end testAnUnexpectedFailureIs500WithoutItsMessage()
}
