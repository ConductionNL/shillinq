<?php

/**
 * Tests for PostMatchPaymentAction: a confirmed invoice match posts its payment when declared.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Lifecycle\Action
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Lifecycle\Action;

use DomainException;
use OCA\OpenRegister\Lifecycle\LifecycleActionContext;
use OCA\Shillinq\Lifecycle\Action\PostMatchPaymentAction;
use OCA\Shillinq\Service\Bank\MatchPaymentPosting;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Nothing without the declaration; the entry or the finding on the match with it.
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */
final class PostMatchPaymentActionTest extends TestCase {

	/**
	 * Without `booking: journal` the match is returned as it is and nothing posts.
	 *
	 * @return void
	 */
	public function testWithoutTheDeclarationNothingPosts(): void {
		$posting = $this->createMock(MatchPaymentPosting::class);
		$posting->expects($this->never())->method('post');
		$match = ['id' => 'm-1', 'targetType' => 'ar-invoice'];

		$this->assertSame($match, $this->action(posting: $posting)->execute(self::context(match: $match, parameters: [])));
	}

	/**
	 * With it, the entry is stamped on the match, the control accounts from the settings or their defaults.
	 *
	 * @return void
	 */
	public function testTheEntryIsStampedOnTheMatch(): void {
		$posting = $this->createMock(MatchPaymentPosting::class);
		$posting->expects($this->once())->method('post')
			->with(['id' => 'm-1', 'targetType' => 'ar-invoice', 'paymentPostingFinding' => 'old'], ['ar-invoice' => '1300', 'ap-invoice' => '2000'])
			->willReturn('je-9');

		$result = $this->action(posting: $posting, settings: ['ledger_ar_control_account' => '1300'])->execute(
			self::context(match: ['id' => 'm-1', 'targetType' => 'ar-invoice', 'paymentPostingFinding' => 'old'], parameters: ['booking' => 'journal'])
		);

		$this->assertSame('je-9', $result['paymentJournalEntryId']);
		$this->assertArrayNotHasKey('paymentPostingFinding', $result);
	}

	/**
	 * A refusal is recorded on the match and never fails the confirm.
	 *
	 * @return void
	 */
	public function testARefusalIsRecordedOnTheMatch(): void {
		$posting = $this->createMock(MatchPaymentPosting::class);
		$posting->method('post')->willThrowException(new DomainException('No account carries number 1300.'));

		$result = $this->action(posting: $posting)->execute(self::context(match: ['id' => 'm-1'], parameters: ['booking' => 'journal']));

		$this->assertSame('No account carries number 1300.', $result['paymentPostingFinding']);
		$this->assertArrayNotHasKey('paymentJournalEntryId', $result);
	}

	/**
	 * A match that posts nothing (another type, already posted) is returned without a stamp.
	 *
	 * @return void
	 */
	public function testAMatchThatPostsNothingGetsNoStamp(): void {
		$posting = $this->createMock(MatchPaymentPosting::class);
		$posting->method('post')->willReturn(null);

		$result = $this->action(posting: $posting)->execute(self::context(match: ['id' => 'm-1'], parameters: ['booking' => 'journal']));

		$this->assertSame(['id' => 'm-1'], $result);
	}

	/**
	 * The action over a posting and settings.
	 *
	 * @param MatchPaymentPosting  $posting  The posting.
	 * @param array<string,string> $settings The configured keys.
	 *
	 * @return PostMatchPaymentAction
	 */
	private function action(MatchPaymentPosting $posting, array $settings = []): PostMatchPaymentAction {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(static fn (string $app, string $key, string $default = ''): string => ($settings[$key] ?? $default));

		return new PostMatchPaymentAction(posting: $posting, appConfig: $config, logger: $this->createMock(LoggerInterface::class));
	}

	/**
	 * A transition context.
	 *
	 * @param array<string,mixed> $match      The match.
	 * @param array<string,mixed> $parameters The declared parameters.
	 *
	 * @return LifecycleActionContext
	 */
	private static function context(array $match, array $parameters): LifecycleActionContext {
		return new LifecycleActionContext(objectData: $match, previousData: [], parameters: $parameters, actionName: 'post-match-payment');
	}
}
