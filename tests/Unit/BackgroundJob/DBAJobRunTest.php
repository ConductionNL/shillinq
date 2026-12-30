<?php

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\BackgroundJob;

use OCA\Shillinq\BackgroundJob\DBAJobRun;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Shillinq\BackgroundJob\DBAJobRun::class)]
class DBAJobRunTest extends TestCase {

	private function jobRun(string $register = 'shillinq', ?object $objects = null): DBAJobRun {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->with('shillinq', 'register', 'shillinq')->willReturn($register);

		return new DBAJobRun($objects ?? new \stdClass(), $appConfig);
	}

	public function testRecordReadsArraysAndEntityPayloads(): void {
		$run = $this->jobRun();
		$entity = new class {
			public function getObject(): array {
				return ['id' => 'e-1'];
			}
		};
		$broken = new class {
			public function getObject(): ?array {
				return null;
			}
		};

		$this->assertSame(['id' => 'a-1'], $run->record(['id' => 'a-1']));
		$this->assertSame(['id' => 'e-1'], $run->record($entity));
		$this->assertNull($run->record($broken));
		$this->assertNull($run->record(new \stdClass()));
		$this->assertNull($run->record('row'));
	}

	public function testScopedUsesTheConfiguredRegisterOrTheDefault(): void {
		$objects = new class {
			public array $calls = [];

			public function setRegister(string $register): static {
				$this->calls[] = ['register', $register];
				return $this;
			}

			public function setSchema(string $schema): static {
				$this->calls[] = ['schema', $schema];
				return $this;
			}
		};

		$this->assertSame($objects, $this->jobRun('books', $objects)->scoped('Supplier'));
		$this->jobRun('', $objects)->scoped('Contract');

		$this->assertSame([['register', 'books'], ['schema', 'Supplier'], ['register', 'shillinq'], ['schema', 'Contract']], $objects->calls);
	}
}
