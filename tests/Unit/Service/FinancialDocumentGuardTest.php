<?php

/**
 * FinancialDocumentGuardTest — who may act on money documents, as a person or as a granted app.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Kernel\Exception\FinancialDocumentActionRefusedException;
use OCA\Shillinq\Service\AdministrationContextService;
use OCA\Shillinq\Service\FinancialDocumentGuard;
use OCA\Shillinq\Service\PaymentActionAppGrant;
use OCA\Shillinq\Service\PaymentActionAuthorizer;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\FinancialDocumentGuard.
 */
final class FinancialDocumentGuardTest extends TestCase {

	/**
	 * Build the guard for a signed-in caller 'handler' in group 'finance'.
	 *
	 * @param array<int, string>   $actions    Actions the finance group carries.
	 * @param array<string, mixed> $apps       Which apps carry which action.
	 * @param bool                 $member     Whether the caller may work in any administration.
	 * @param array<int, mixed>    $rows       What the register search returns.
	 *
	 * @return FinancialDocumentGuard
	 */
	private function guard(array $actions=[], array $apps=[], bool $member=true, array $rows=[]): FinancialDocumentGuard {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('handler');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn(false);
		$groups->method('isInGroup')->willReturn(true);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default='') use ($actions, $apps): string {
				if ($key === PaymentActionAuthorizer::CONFIG_ACTION_GROUPS) {
					return (string)json_encode(array_fill_keys($actions, ['finance']));
				}

				if ($key === PaymentActionAppGrant::CONFIG_ACTION_APPS) {
					return (string)json_encode($apps);
				}

				return ($key === 'register') ? 'shillinq' : $default;
			}
		);

		$administrations = $this->createMock(AdministrationContextService::class);
		$administrations->method('canAccess')->willReturn($member);
		$administrations->method('defaultAdministrationIdForUser')->willReturn('adm-default');

		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isEnabledForAnyone')->willReturn(true);

		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('setRegister')->willReturnSelf();
		$objects->method('setSchema')->willReturnSelf();
		$objects->method('findAll')->willReturn($rows);

		return new FinancialDocumentGuard(
			objectService: $objects,
			appConfig: $appConfig,
			authorizer: new PaymentActionAuthorizer(appConfig: $appConfig, userSession: $session, groupManager: $groups),
			administrations: $administrations,
			appGrant: new PaymentActionAppGrant(appConfig: $appConfig, appManager: $appManager)
		);
	}

	/**
	 * The refusal a callable raises.
	 *
	 * @param callable $call The call.
	 *
	 * @return FinancialDocumentActionRefusedException
	 */
	private function refusal(callable $call): FinancialDocumentActionRefusedException {
		try {
			$call();
		} catch (FinancialDocumentActionRefusedException $refusal) {
			return $refusal;
		}

		$this->fail('The call should have been refused.');
	}

	public function testACallerWithoutTheActionIsForbidden(): void {
		$refusal = $this->refusal(fn () => $this->guard(actions: ['refund'])->assertMay('payout'));

		$this->assertSame(403, $refusal->getStatus());
		$this->assertSame('This needs the payout action.', $refusal->getMessage());
		$this->guard(actions: ['payout'])->assertMay('payout');
	}

	public function testAnAdministrationTheCallerCannotAccessIsForbidden(): void {
		$this->assertSame(403, $this->refusal(fn () => $this->guard(member: false)->assertAdministration('adm-1'))->getStatus());
		$this->assertSame(403, $this->refusal(fn () => $this->guard()->assertAdministration(''))->getStatus());
		$this->guard()->assertAdministration('adm-1');
	}

	public function testAGivenAdministrationIsTrimmedAndABlankOneFallsBackToTheCallersDefault(): void {
		$guard = $this->guard();

		$this->assertSame('adm-2', $guard->administrationOr('  adm-2 '));
		$this->assertSame('adm-default', $guard->administrationOr('   '));
		$this->assertSame('handler', $guard->callerId());
	}

	public function testAnInvoiceIsReadableOnlyInAnAdministrationTheCallerWorksIn(): void {
		$rows = [['id' => 'inv-1', 'administrationId' => 'adm-1']];

		$this->assertSame('inv-1', $this->guard(rows: $rows)->invoiceFor('inv-1', '')['id']);
		$this->assertSame(403, $this->refusal(fn () => $this->guard(member: false, rows: $rows)->invoiceFor('inv-1', ''))->getStatus());
	}

	public function testAnInvoiceThatIsNotThereIsNotFound(): void {
		$this->assertSame(404, $this->refusal(fn () => $this->guard()->readableInvoice('inv-9'))->getStatus());
		$this->assertSame(404, $this->refusal(fn () => $this->guard()->invoiceFor('inv-9', 'posapp'))->getStatus());
	}

	public function testAnAppReadsTheInvoiceWithoutTheCallersAdministrationCheck(): void {
		$rows = [['id' => 'inv-1', 'administrationId' => 'adm-other']];

		$this->assertSame('inv-1', $this->guard(member: false, rows: $rows)->invoiceFor('inv-1', 'posapp')['id']);
	}

	public function testAnAppActsOnlyOnTheActionsItIsGranted(): void {
		$guard = $this->guard(apps: ['payout' => ['posapp']]);

		$guard->assertActorMay('payout', 'posapp');
		$refusal = $this->refusal(fn () => $guard->assertActorMay('refund', 'posapp'));
		$this->assertSame(403, $refusal->getStatus());
		$this->assertSame('This app is not granted the refund action (paymentActionApps).', $refusal->getMessage());
	}

	public function testWithoutAnAppTheCallersOwnActionsDecide(): void {
		$this->assertSame(403, $this->refusal(fn () => $this->guard(actions: [])->assertActorMay('payout', ''))->getStatus());
		$this->guard(actions: ['payout'])->assertActorMay('payout', '');
	}

	public function testAnAppMustNameTheAdministrationButAPersonDefaultsAndIsChecked(): void {
		$this->assertSame('adm-3', $this->guard()->administrationFor(' adm-3 ', 'posapp'));
		$refusal = $this->refusal(fn () => $this->guard()->administrationFor('', 'posapp'));
		$this->assertSame(400, $refusal->getStatus());

		$this->assertSame('adm-default', $this->guard()->administrationFor('', ''));
		$this->assertSame(403, $this->refusal(fn () => $this->guard(member: false)->administrationFor('adm-3', ''))->getStatus());
	}

	public function testTheActorIsThePersonOrTheApp(): void {
		$this->assertSame('handler', $this->guard()->actorId(''));
		$this->assertSame('app:posapp', $this->guard()->actorId('posapp'));
	}
}
