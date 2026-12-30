<?php

/**
 * Row normalisation of the BankRuleController preview read.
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

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Controller\BankRuleController;
use OCA\Shillinq\Kernel\Contracts\AdministrationContextServiceInterface;
use OCA\Shillinq\Kernel\Contracts\BankRulePreviewServiceInterface;
use OCA\Shillinq\Kernel\Contracts\BankRuleSuggestionServiceInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * A bank line whose serialisation is not an array is left out of the preview candidates.
 */
#[CoversClass(\OCA\Shillinq\Controller\BankRuleController::class)]
final class BankRuleControllerCoverageTailTest extends TestCase {

	/**
	 * An entity serialising to $serialised.
	 *
	 * @param mixed $serialised The jsonSerialize() answer.
	 *
	 * @return ObjectEntityInterface
	 */
	private function entity(mixed $serialised): ObjectEntityInterface {
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('jsonSerialize')->willReturn($serialised);
		return $entity;
	}//end entity()

	/**
	 * Preview hands only the array-serialising lines to the preview service.
	 *
	 * @return void
	 */
	public function testPreviewSkipsLinesThatDoNotSerialiseToAnArray(): void {
		$rule = ['predicates' => [['field' => 'remittanceInfo', 'operator' => 'contains', 'value' => 'huur']]];

		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, $default = null) => match ($key) {
				'rule' => $rule,
				default => $default,
			}
		);

		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('setRegister')->willReturn($objectService);
		$objectService->method('setSchema')->willReturn($objectService);
		$objectService->expects(self::once())->method('findAll')->willReturn(
			[$this->entity('opaque'), $this->entity(['id' => 'line-2']), ['id' => 'line-3']]
		);

		$preview = $this->createMock(BankRulePreviewServiceInterface::class);
		$preview->expects(self::once())->method('previewRule')
			->with(rule: $rule, candidateLines: [['id' => 'line-2'], ['id' => 'line-3']], anchorDate: null)
			->willReturn(['matched' => 2]);

		$admin = $this->createMock(AdministrationContextServiceInterface::class);
		$admin->method('buildContext')->willReturn(['activeAdministrationId' => 'adm-1']);

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($this->createMock(IUser::class));

		$controller = new BankRuleController(
			$request,
			$preview,
			$this->createMock(BankRuleSuggestionServiceInterface::class),
			$admin,
			$objectService,
			$session,
			new NullLogger(),
		);

		$response = $controller->preview();

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame(['matched' => 2], $response->getData());
	}//end testPreviewSkipsLinesThatDoNotSerialiseToAnArray()
}//end class
