<?php

/**
 * Recurring invoicing schedules and notifies through the OpenRegister declarations,
 * not through code of its own: no job, no mailer, no notification manager in its
 * classes, and the draft notification is declared in both languages.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Docs
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/recurring-invoicing/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Docs;

use PHPUnit\Framework\TestCase;

/**
 * Reads the recurring-invoicing classes and register fragment as shipped.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class RecurringInvoicingIsDeclarativeTest extends TestCase {

	/**
	 * The classes that make up recurring invoicing.
	 *
	 * @var list<string>
	 */
	private const CLASSES = [
		'RecurringInvoiceGenerator',
		'RecurringInvoicePeriod',
		'RecurringModifierExpander',
		'RecurrenceRule',
	];

	/**
	 * The source of one recurring-invoicing class.
	 *
	 * @param string $class The class name under lib/Service.
	 *
	 * @return string The PHP source.
	 */
	private static function source(string $class): string {
		$source = file_get_contents(dirname(__DIR__, 3).'/lib/Service/'.$class.'.php');
		self::assertIsString($source, $class.' is not readable.');

		return $source;
	}//end source()

	/**
	 * No recurring-invoicing class is a job or registers one, and no job class names the generator.
	 *
	 * @spec openspec/specs/recurring-invoicing/spec.md#scenario-reviewer-confirms-no-app-local-scheduler
	 *
	 * @return void
	 */
	public function testNoAppLocalSchedulerExists(): void {
		foreach (self::CLASSES as $class) {
			self::assertSame(0, preg_match('/TimedJob|QueuedJob|IJobList|registerJob/', self::source($class)), $class.' must not schedule itself.');
		}

		$jobs = glob(dirname(__DIR__, 3).'/lib/BackgroundJob/*.php');
		self::assertIsArray($jobs);
		self::assertNotEmpty($jobs, 'The scan reads the job classes.');
		foreach ($jobs as $job) {
			self::assertStringNotContainsString('RecurringInvoiceGenerator', (string)file_get_contents($job), basename($job).' must not drive the generator.');
		}

		$application = (string)file_get_contents(dirname(__DIR__, 3).'/lib/AppInfo/Application.php');
		self::assertStringNotContainsString('RecurringInvoice', $application, 'Application must not register a recurring job.');
	}//end testNoAppLocalSchedulerExists()

	/**
	 * No recurring-invoicing class sends a notification or a mail itself.
	 *
	 * @spec openspec/specs/recurring-invoicing/spec.md#scenario-no-imperative-dispatch-code-exists
	 *
	 * @return void
	 */
	public function testNoImperativeNotificationDispatchExists(): void {
		foreach (self::CLASSES as $class) {
			self::assertSame(
				0,
				preg_match('/INotificationManager|INotification\b|IMailer|IManager\b|->notify\(|->send\(/', self::source($class)),
				$class.' must leave notifying to the register declaration.'
			);
		}
	}//end testNoImperativeNotificationDispatchExists()

	/**
	 * The draft notification is declared for the profile's owner and the bookkeeper group, in nl and en, naming the profile and the period.
	 *
	 * @spec openspec/specs/recurring-invoicing/spec.md#scenario-review-mode-draft-notifies-the-owner
	 *
	 * @return void
	 */
	public function testTheDraftNotificationIsDeclaredInBothLanguages(): void {
		$json     = file_get_contents(dirname(__DIR__, 3).'/lib/Settings/register.d/recurring-invoicing.json');
		$fragment = json_decode((string)$json, true, 512, JSON_THROW_ON_ERROR);
		$rule     = $fragment['components']['schemas']['RecurringInvoiceProfile']['x-openregister-notifications']['onDraftGenerated'];

		self::assertSame('generation.draft', $rule['trigger']);
		self::assertTrue($rule['enabled']);
		self::assertSame(['nc-notification'], $rule['channels']);
		self::assertContains(['kind' => 'object-acl', 'permission' => 'manage'], $rule['recipients'], 'The profile owner is a recipient.');
		self::assertContains(['kind' => 'groups', 'groups' => ['bookkeeper']], $rule['recipients'], 'The bookkeeper group is a recipient.');
		foreach (['nl', 'en'] as $language) {
			self::assertStringContainsString('{{name}}', $rule['subject'][$language], $language.' names the profile.');
			self::assertStringContainsString('{{lastBillingPeriod}}', $rule['subject'][$language], $language.' names the period.');
		}
	}//end testTheDraftNotificationIsDeclaredInBothLanguages()
}//end class
