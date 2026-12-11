<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// Define that we're running PHPUnit.
define('PHPUNIT_RUN', 1);

// Include Composer's autoloader.
require_once __DIR__ . '/../vendor/autoload.php';

// Register OCP and NCU namespaces from the nextcloud/ocp stub package so the
// unit suite can mock/typehint OCP interfaces WITHOUT a full Nextcloud install
// (the ocp package ships no autoload of its own). This is what makes the
// phpunit-unit suite runnable in a bare ci-php container — the whole point of
// the "unit" config. PHPUnit's binary already required vendor/autoload.php, so
// the require above returns true (not the ClassLoader); fetch the registered
// Composer loader from the spl autoload stack instead. When run inside a
// deployed NC tree, base.php below declares the real OCP/OC and these psr4
// entries are simply shadowed.
foreach (spl_autoload_functions() as $loader) {
	if (is_array($loader) && $loader[0] instanceof \Composer\Autoload\ClassLoader) {
		$loader[0]->addPsr4('OCP\\', __DIR__ . '/../vendor/nextcloud/ocp/OCP/');
		$loader[0]->addPsr4('NCU\\', __DIR__ . '/../vendor/nextcloud/ocp/NCU/');
		// Register the minimal OpenRegister stubs (Event\*, Db\ObjectEntity)
		// that the Listener / Integration unit tests typehint and instantiate.
		// They live under tests/stubs/OpenRegister/ but composer skips them at
		// dump time because the OCA\OpenRegister\ namespace does not match the
		// tests/ psr-4 rule, so the suite must register the namespace itself.
		// When run inside a deployed NC tree with OpenRegister installed,
		// base.php below provides the real classes and this entry is shadowed.
		$loader[0]->addPsr4('OCA\\OpenRegister\\', __DIR__ . '/stubs/OpenRegister/');
		// Integriq's connection-registry event (adopt-connection-registry).
		// ConnectionReportService names it by string and sends it only when
		// the class exists; the stub mirrors integriq's real constructor.
		$loader[0]->addPsr4('OCA\\Integriq\\', __DIR__ . '/stubs/Integriq/');
		break;
	}
}

// The published OpenRegister register-slug contracts, loaded from the vendored
// hydra-gates package.
//
// This app used to keep verbatim copies of both files at
// `tests/stubs/OpenRegister/Contract/`, because ConductionNL/.github#739
// published them to the package after v1.17.0 was cut, so no tagged release
// carried them and no constraint could reach them. v1.18.0 carries both, so the
// copies are gone and the definitions come from vendor.
//
// That removes a real drift risk rather than documenting it. The copies were
// byte identical to the originals apart from seven docblock tags: openregister's
// `@spec openspec/specs/register-slug-resolution/spec.md` had to become `@link`
// here, because that spec lives in openregister and gate 46
// (`spec-anchor-existence`) resolves every `@spec` target against THIS
// repository. Loading from vendor moves the files out of the gate's scope
// entirely, so the tags need no rewriting and cannot fall behind.
//
// Gate 67 (`openregister-contract-parity`) requires the package copy and
// openregister's own `lib/Contract/` to be byte identical, so the vendored file
// is the definition openregister declares.
//
// `RegisterSlugResolution` is a CLASS and `RegisterSlugResolverInterface` an
// INTERFACE, so the guard has to ask both questions. Asking only
// `interface_exists()` would re-require a file that is already loaded, and a
// duplicate declaration is a fatal, not a no-op.
$shillinqContractDir = __DIR__ . '/../vendor/conduction/hydra-gates/hydra-gates/contracts';

foreach (['RegisterSlugResolution', 'RegisterSlugResolverInterface'] as $contract) {
	$fqcn = '\\OCA\\OpenRegister\\Contract\\' . $contract;
	if (interface_exists($fqcn) === true || class_exists($fqcn) === true) {
		continue;
	}

	$shipped = $shillinqContractDir . '/' . $contract . '.php';
	if (file_exists($shipped) === true) {
		require_once $shipped;
	}
}

// OCP\DB\QueryBuilder\IQueryBuilder declares class constants whose default
// expressions reference Doctrine\DBAL\ParameterType / ArrayParameterType. The
// bare unit env does not install doctrine/dbal, so any test that mocks
// IDBConnection / IQueryBuilder fatals with "Class Doctrine\DBAL\ParameterType
// not found" when PHPUnit reflects those types. Provide minimal constant-only
// stubs (values mirror doctrine/dbal) so the OCP interface loads. Skipped when
// the real doctrine classes are present (deployed NC tree).
if (class_exists('Doctrine\\DBAL\\ParameterType', false) === false) {
	eval(
		'namespace Doctrine\\DBAL; '
		. 'class ParameterType { '
		. 'const NULL = 0; const INTEGER = 1; const STRING = 2; '
		. 'const LARGE_OBJECT = 3; const BINARY = 4; const BOOLEAN = 5; '
		. 'const ASCII = 6; }'
	);
}

if (class_exists('Doctrine\\DBAL\\ArrayParameterType', false) === false) {
	eval(
		'namespace Doctrine\\DBAL; '
		. 'class ArrayParameterType { '
		. 'const INTEGER = 101; const STRING = 102; '
		. 'const ASCII = 103; const BINARY = 104; }'
	);
}

// IQueryBuilder's PARAM_DATE / PARAM_BOOL constants reference
// Doctrine\DBAL\Types\Types, and PHP resolves every constant of the interface
// the first time any one of them (e.g. PARAM_STR_ARRAY) is read. Same
// constant-only stub pattern; values mirror doctrine/dbal.
if (class_exists('Doctrine\\DBAL\\Types\\Types', false) === false) {
	eval(
		'namespace Doctrine\\DBAL\\Types; '
		. 'class Types { '
		. "const BOOLEAN = 'boolean'; const DATE_MUTABLE = 'date'; "
		. "const DATE_IMMUTABLE = 'date_immutable'; const DATETIME_MUTABLE = 'datetime'; "
		. "const DATETIME_IMMUTABLE = 'datetime_immutable'; const DATETIMETZ_MUTABLE = 'datetimetz'; "
		. "const DATETIMETZ_IMMUTABLE = 'datetimetz_immutable'; const TIME_MUTABLE = 'time'; }"
	);
}

// OCP\DB\QueryBuilder\IExpressionBuilder's comparison constants reference
// Doctrine\DBAL\Query\Expression\ExpressionBuilder, so mocking it (e.g. for
// a query builder's expr()) needs the same constant-only stub; values mirror
// doctrine/dbal.
if (class_exists('Doctrine\\DBAL\\Query\\Expression\\ExpressionBuilder', false) === false) {
	eval(
		'namespace Doctrine\\DBAL\\Query\\Expression; '
		. 'class ExpressionBuilder { '
		. "const EQ = '='; const NEQ = '<>'; const LT = '<'; const LTE = '<='; "
		. "const GT = '>'; const GTE = '>='; }"
	);
}

// OCP\Http\Client\IClient extends Psr\Http\Client\ClientInterface (since NC30+).
// PSR-18 is not in composer.json (the real NC ships it at system level), so
// declare a minimal stub so the OCP interface can be reflected in unit tests.
if (interface_exists('Psr\\Http\\Client\\ClientInterface', false) === false) {
	eval(
		'namespace Psr\\Http\\Client; '
		. 'interface ClientInterface { '
		. 'public function sendRequest(\\Psr\\Http\\Message\\RequestInterface $request): \\Psr\\Http\\Message\\ResponseInterface; '
		. '}'
	);
}

// Psr\Http\Message\RequestInterface and ResponseInterface are referenced as
// type hints in the ClientInterface stub above.
if (interface_exists('Psr\\Http\\Message\\MessageInterface', false) === false) {
	eval('namespace Psr\\Http\\Message; interface MessageInterface {}');
}

if (interface_exists('Psr\\Http\\Message\\RequestInterface', false) === false) {
	eval(
		'namespace Psr\\Http\\Message; '
		. 'interface RequestInterface extends MessageInterface {}'
	);
}

if (interface_exists('Psr\\Http\\Message\\ResponseInterface', false) === false) {
	eval(
		'namespace Psr\\Http\\Message; '
		. 'interface ResponseInterface extends MessageInterface {}'
	);
}

// OCP\Files\IRootFolder extends OC\Hooks\Emitter (NC internal interface). It
// is not part of the public API stubs but is needed when any test reflects or
// mocks IRootFolder. Provide a minimal no-op stub.
if (interface_exists('OC\\Hooks\\Emitter', false) === false) {
	eval('namespace OC\\Hooks; interface Emitter {}');
}

// \OC::$server is referenced from OCP\AppFramework\Http\Response::getHeaders()
// (Retry-After / request-id serialisation). Provide a minimal compatible stub
// so controller tests can serialise headers without a full Nextcloud
// environment. Skipped when the real \OC already exists (deployed NC tree).
if (class_exists('OC', false) === false) {
	/**
	 * Minimal OC class stub for unit-test header serialisation.
	 */
	final class OC {

		/**
		 * Pseudo-server container — only get() is exercised.
		 *
		 * @var object
		 */
		public static object $server;
	}//end class

	OC::$server = new class {
		/**
		 * Resolve a service interface to a minimal stub.
		 *
		 * @param string $service The service id.
		 *
		 * @return object The stub.
		 */
		public function get(string $service): object {
			if ($service === 'OCP\\IRequest') {
				return new class {
					/**
					 * Return a deterministic request id stub.
					 *
					 * @return string
					 */
					public function getId(): string {
						return 'stub-request-id';
					}//end getId()
				};
			}

			if ($service === 'OCP\\IConfig') {
				return new class {
					/**
					 * Return a system-value stub.
					 *
					 * @param string $key The config key.
					 * @param mixed $default The default.
					 *
					 * @return mixed The default.
					 */
					public function getSystemValue(string $key, mixed $default = null): mixed {
						return $default;
					}//end getSystemValue()
				};
			}

			if ($service === 'OCP\\IUserSession') {
				return new class {
					/**
					 * Return null (no user in unit test context).
					 *
					 * @return null
					 */
					public function getUser(): mixed {
						return null;
					}//end getUser()
				};
			}

			return new class {
			};
		}//end get()
	};
}//end if

// NOTE: bootstrap-unit.php intentionally does NOT load lib/base.php.
// Unit tests run against the nextcloud/ocp stubs only (pure PHP, no full NC
// environment). Integration tests that need the full Nextcloud bootstrap use
// bootstrap.php / phpunit.xml instead.

// The pass-through function shadows of the Service namespaces load before any
// test file is collected: PHP binds an unqualified call to the function it
// resolved first, so a service call that ran during collection (a data
// provider) before a test file required the shadows would never see them.
require_once __DIR__ . '/Unit/Service/Support/ServiceFunctionShadow.php';

// Pass-through function shadows for app namespaces (tests/Unit/Shadow): PHP
// caches how an unqualified call resolves the first time it runs, so they are
// declared here, before any test file or data provider can run app code.
require_once __DIR__ . '/Unit/Shadow/AppFunctionShadows.php';
