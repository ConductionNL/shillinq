<?php

/**
 * Object Identifier
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Resolves the OpenRegister identifier from whatever `ObjectService::saveObject()`
 * or `findAll()` handed back, in the ONE identifier space the rest of this app
 * joins on: the UUID.
 *
 * Extracted from CycleCountService so the same logic can serve every site in the
 * `method_exists` sweep (shillinq#526, #527) instead of being re-derived — and
 * re-derived wrongly — per call site.
 *
 * ## Why this is not a one-liner
 *
 * Two stacked defects, both measured live against the real loaded classes rather
 * than inferred from a docblock.
 *
 * ### 1. Which branch runs
 *
 * OpenRegister's `ObjectEntity` declares neither `getId()` nor `getUuid()`; both
 * arrive through `OCP\AppFramework\Db\Entity::__call()`, and `Entity::getter()`
 * decides with `property_exists()`. So:
 *
 *     method_exists(ObjectEntity, 'getId')         = false
 *     method_exists(ObjectEntity, 'getUuid')       = false
 *     method_exists(ObjectEntity, 'jsonSerialize') = true    <- POSITIVE CONTROL
 *     is_callable($o, 'totalNonsenseXyz')          = true    <- NEGATIVE CONTROL
 *     property_exists($o, 'uuid')                  = true
 *
 * A `method_exists()` probe is therefore permanently FALSE and the guarded branch
 * never runs. ⚠️ Swapping in `is_callable()` is not the fix — it is TRUE for any
 * name at all on a `__call()` class, which turns a never-taken branch into an
 * always-taken one and moves the failure into the accessor.
 *
 * ### 2. Which identifier space
 *
 * Probing correctly is still wrong if you then name the wrong accessor. On the
 * value production passes — a `saveObject()` return:
 *
 *     getId()             = 2  (integer)   <- the numeric bigint row id
 *     getUuid()           = 'd1185dfc-…'
 *     jsonSerialize()[id] = 'd1185dfc-…'   <- the UUID
 *
 * Every cross-reference in this app joins on the UUID: OR renders `id` as the
 * UUID, `@self.id` renders as the UUID, and a `findAll(['filters' => ['id' =>
 * $uuid]])` against the bigint column dies with `SQLSTATE[22P02] invalid input
 * syntax for type bigint` — the two spaces are not interchangeable in either
 * direction. So `property_exists($x, 'id') && $x->getId()` returns `"2"` into a
 * UUID-typed foreign key: a dangling reference that fails later and silently,
 * which is strictly worse than the dead path it replaces.
 *
 * `getId()` is therefore never called here.
 *
 * ⚠️ A fixture built from `findAll()` cannot catch defect 2 — on a *read* entity
 * `getId()` returns NULL, the fallback runs, and the wrong fix certifies itself.
 * Build fixtures from the same call the production path uses.
 *
 * @category Util
 * @package  OCA\Shillinq\Util
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/inventory-cycle-count/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Util;

use OCA\OpenRegister\Kernel\Contracts\RegisterInterface;
use OCA\OpenRegister\Kernel\Contracts\SchemaInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\Db\DoesNotExistException;
use Throwable;

/**
 * Resolves an OpenRegister object's UUID from a save or read return value.
 *
 * @spec openspec/specs/inventory-cycle-count/spec.md
 */
final class ObjectIdentifier {

	/**
	 * The OpenRegister lookup arguments findOne() passes on.
	 *
	 * @var array<string, true>
	 */
	private const SCOPE_KEYS = ['_rbac' => true];

	/**
	 * Resolve the UUID from whatever ObjectService handed back.
	 *
	 * Accepts both the array shape and the entity shape, and answers in the same
	 * identifier space for both — the array arm already returned the UUID, and
	 * the object arm now agrees with it.
	 *
	 * @param mixed $saved Whatever ObjectService::saveObject()/findAll() returned.
	 *
	 * @return string The object's UUID, or '' when not derivable.
	 *
	 * @spec openspec/specs/inventory-cycle-count/spec.md
	 */
	public static function resolve(mixed $saved): string {
		if (is_array($saved) === true) {
			return self::stringify(value: $saved['id'] ?? $saved['@self']['id'] ?? null);
		}

		if (is_object($saved) === false) {
			return '';
		}

		// `jsonSerialize()` IS concrete on ObjectEntity, so `method_exists()`
		// answers it correctly, and it renders `id` as the UUID.
		$rendered = self::rendered(entity: $saved);
		if ($rendered !== '') {
			return $rendered;
		}

		// `getUuid()` is magic, so `property_exists()` on the backing property is
		// the only correct probe — and it is exactly what `Entity::getter()`
		// itself decides on.
		if (property_exists($saved, 'uuid') === false) {
			return '';
		}

		return self::accessor(entity: $saved, getter: 'getUuid');
	}//end resolve()

	/**
	 * Read the rendered `id` from an entity's jsonSerialize(), tolerating failure.
	 *
	 * @param object $entity The OpenRegister ObjectEntity.
	 *
	 * @return string The rendered id, or '' when unavailable.
	 */
	private static function rendered(object $entity): string {
		if (method_exists($entity, 'jsonSerialize') === false) {
			return '';
		}

		try {
			$payload = $entity->jsonSerialize();
		} catch (Throwable $e) {
			return '';
		}

		if (is_array($payload) === false) {
			return '';
		}

		return self::stringify(value: $payload['id'] ?? null);
	}//end rendered()

	/**
	 * Call a magic accessor by variable name, tolerating failure.
	 *
	 * Mirrors ListenerSchemaResolver::readAccessor(). The accessor is invoked
	 * through a variable method name because `property_exists()` — unlike
	 * `method_exists()` — is not a static-analysis type guard, and because
	 * `Entity::__call()` throws BadFunctionCallException for a property the
	 * entity does not carry.
	 *
	 * @param object $entity The OpenRegister ObjectEntity.
	 * @param string $getter The accessor name, e.g. 'getUuid'.
	 *
	 * @return string The scalar value as a string, or '' when unavailable.
	 */
	private static function accessor(object $entity, string $getter): string {
		try {
			return self::stringify(value: $entity->{$getter}());
		} catch (Throwable $e) {
			return '';
		}

	}//end accessor()

	/**
	 * The object service scoped to a register and schema, or null when this
	 * instance has no such register or schema.
	 *
	 * OpenRegister's setRegister()/setSchema() throw DoesNotExistException for a
	 * slug the instance does not carry (an app that is not installed, such as a
	 * case app's register), which a route turned into a 500.
	 *
	 * @param object $objectService The object service.
	 * @param string $register      The register slug.
	 * @param string $schema        The schema slug.
	 *
	 * @return object|null The scoped service, or null.
	 *
	 * @spec openspec/changes/archive/2026-12-07-leges-at-intake/tasks.md#task-4.2
	 */
	public static function scopedTo(object $objectService, string $register, string $schema): ?object {
		try {
			return $objectService->setRegister($register)->setSchema($schema);
		} catch (DoesNotExistException) {
			return null;
		}
	}//end scopedTo()

	/**
	 * Look one object up by identifier, the way that actually works.
	 *
	 * ⚠️ DO NOT reach for `findAll(['filters' => ['id' => $id]])` instead.
	 *
	 * `filters` addresses the object's JSON PROPERTIES. The ObjectEntity's `id`
	 * is the entity's own column, merged into the serialised output afterwards
	 * — so it is not a property the filter can see, and that shape matches
	 * ZERO rows for every value, uuids included. It returns an empty array
	 * rather than raising, so the caller reads a record that plainly exists as
	 * "not found", with no exception and nothing in the log. The HTTP list API
	 * DOES answer `?id=…` (it maps that onto the entity column), so the same
	 * lookup looks healthy when probed with curl and returns nothing in PHP.
	 *
	 * `find()` is the single-object lookup and it THROWS DoesNotExistException
	 * on a miss rather than returning null — including for any identifier that
	 * is not a uuid — so it needs its own catch. Cross-references in this app
	 * join on the uuid, so `find()` answers most lookups on its own.
	 *
	 * `$fallbackProperty` covers the identifiers that are NOT uuids: an
	 * administration is addressed by its `administrationCode` ('ADM-001')
	 * throughout the app, because buildContext() echoes the code back as
	 * `activeAdministrationId` and ci-seed.sh stamps fixtures with it.
	 *
	 * @param object      $scoped           ObjectService with register + schema already set.
	 * @param string      $id               The uuid, or the fallback property's value.
	 * @param string|null $fallbackProperty JSON property to match when $id is not a uuid.
	 * @param array       $scope            Named arguments both lookups pass on, e.g.
	 *                                      `['_rbac' => false]` for a caller that authenticates by
	 *                                      key, token or signature and so holds no OpenRegister
	 *                                      group grant. Only the keys in SCOPE_KEYS pass, so a
	 *                                      caller cannot widen a lookup past the caller's
	 *                                      organisation.
	 *
	 * @return array<string,mixed>|null The record, or null when genuinely absent.
	 *
	 * @spec openspec/specs/inventory-cycle-count/spec.md
	 */
	public static function findOne(object $scoped, string $id, ?string $fallbackProperty = null, array $scope = []): ?array {
		if ($id === '') {
			return null;
		}

		$scope = array_intersect_key($scope, self::SCOPE_KEYS);

		$record = self::findById(scoped: $scoped, id: $id, scope: $scope);

		return $record ?? self::findByProperty(scoped: $scoped, property: $fallbackProperty, id: $id, scope: $scope);
	}//end findOne()

	/**
	 * The record found by id in the scoped schema, or null when there is none or find() throws.
	 *
	 * Its own try/catch, deliberately — find() throws rather than
	 * returning null, so a shared catch would swallow the fallback.
	 *
	 * @param object               $scoped The ObjectService, already scoped to register and schema.
	 * @param string               $id     The id or uuid.
	 * @param array<string, mixed> $scope  The allowed scope named arguments.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function findById(object $scoped, string $id, array $scope): array|null {
		$target = self::lookupTarget(scoped: $scoped);
		try {
			$found  = $scoped->find($id, ...self::findOptions(target: $target), ...$scope);
			$record = null;
			if (self::isInSchema(found: $found, target: $target) === true) {
				$record = self::record(candidate: $found);
			}

			return $record;
		} catch (Throwable $notAUuid) {
			// Fall through to the property lookup.
			return null;
		}
	}//end findById()

	/**
	 * The first record whose property equals the id, or null when there is no property, no match, or findAll() throws.
	 *
	 * @param object               $scoped   The ObjectService, already scoped to register and schema.
	 * @param string|null          $property The fallback property, or null for none.
	 * @param string               $id       The value to match.
	 * @param array<string, mixed> $scope    The allowed scope named arguments.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function findByProperty(object $scoped, string|null $property, string $id, array $scope): array|null {
		if ($property === null) {
			return null;
		}

		try {
			$matches = $scoped->findAll(['filters' => [$property => $id], 'limit' => 1], ...$scope);
		} catch (Throwable $e) {
			return null;
		}

		foreach ($matches as $match) {
			$record = self::record(candidate: $match);
			if ($record !== null) {
				return $record;
			}
		}

		return null;
	}//end findByProperty()

	/**
	 * The record with this uuid in the service's register and schema, for a
	 * caller that must not read a failed lookup as "absent".
	 *
	 * A miss (DoesNotExistException) and an object of another schema answer
	 * null; any other failure of OpenRegister is thrown, so a guard that
	 * passes on "absent" can refuse instead.
	 *
	 * @param object $scoped ObjectService with register + schema already set.
	 * @param string $id     The uuid.
	 *
	 * @return array<string,mixed>|null
	 *
	 * @spec openspec/specs/inventory-cycle-count/spec.md
	 */
	public static function findOneStrict(object $scoped, string $id): ?array {
		if ($id === '') {
			return null;
		}

		try {
			return self::record(candidate: self::findScoped(scoped: $scoped, id: $id));
		} catch (DoesNotExistException $miss) {
			return null;
		}
	}//end findOneStrict()

	/**
	 * findScoped()'s answer, with find()'s own miss (DoesNotExistException)
	 * read as null: for a caller that answers 404 on an absent object.
	 * OpenRegister's find() throws on an id no magic table holds, so a made-up
	 * id otherwise surfaces as a 500.
	 *
	 * @param object               $scoped ObjectService with register + schema already set.
	 * @param string               $id     The uuid, slug or id.
	 * @param array<string, mixed> $named  Further find() arguments.
	 *
	 * @return mixed The entity, or null when absent or of another schema.
	 *
	 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
	 */
	public static function findScopedOrNull(object $scoped, string $id, array $named = []): mixed {
		try {
			return self::findScoped(scoped: $scoped, id: $id, named: $named);
		} catch (DoesNotExistException $miss) {
			return null;
		}
	}//end findScopedOrNull()

	/**
	 * find()'s answer for this id in the service's register and schema, or
	 * null when it is an object of another schema. A service that does not
	 * report its scope gets find()'s answer unchanged.
	 *
	 * For callers that need the entity rather than its payload. find()'s own
	 * miss (DoesNotExistException) is not caught, so callers keep their miss
	 * handling. `$named` passes on to find() as given, e.g. `_rbac: false`.
	 *
	 * @param object               $scoped ObjectService with register + schema already set.
	 * @param string               $id     The uuid, slug or id.
	 * @param array<string, mixed> $named  Further find() arguments.
	 *
	 * @return mixed
	 *
	 * @spec openspec/specs/inventory-cycle-count/spec.md
	 */
	public static function findScoped(object $scoped, string $id, array $named = []): mixed {
		$target = self::lookupTarget(scoped: $scoped);
		$found  = $scoped->find($id, ...self::findOptions(target: $target), ...$named);
		if (self::isInSchema(found: $found, target: $target) === false) {
			return null;
		}

		return $found;
	}//end findScoped()

	/**
	 * find()'s answer in the service's register and schema, where an object of
	 * another schema counts as a miss: DoesNotExistException, as find() throws for
	 * one. For a guard that denies on a failed lookup but passes on null.
	 *
	 * @param object $scoped ObjectService with register + schema already set.
	 * @param string $id     The uuid, slug or id.
	 *
	 * @return mixed
	 *
	 * @throws DoesNotExistException When the answer is an object of another schema.
	 *
	 * @spec openspec/specs/inventory-cycle-count/spec.md
	 */
	public static function findScopedOrThrow(object $scoped, string $id): mixed {
		$target = self::lookupTarget(scoped: $scoped);
		$found  = $scoped->find($id, ...self::findOptions(target: $target));
		if ($found !== null && self::isInSchema(found: $found, target: $target) === false) {
			throw new DoesNotExistException('No object with this id in the schema asked for.');
		}

		return $found;
	}//end findScopedOrThrow()

	/**
	 * The register and schema the service is scoped to, as find() arguments.
	 *
	 * OpenRegister's find() does not use the register and schema set on the
	 * service: without them as arguments it searches every schema by id, uuid,
	 * slug or uri. A service that does not report its scope gets no arguments.
	 *
	 * @param object $scoped ObjectService with register + schema already set.
	 *
	 * @return array{register?: object, schema?: object}
	 */
	private static function lookupTarget(object $scoped): array {
		if (method_exists($scoped, 'getCurrentRegisterEntity') === false || method_exists($scoped, 'getCurrentSchemaEntity') === false) {
			return [];
		}

		$register = $scoped->getCurrentRegisterEntity();
		$schema   = $scoped->getCurrentSchemaEntity();
		if ($register === null || $schema === null) {
			return [];
		}

		return ['register' => $register, 'schema' => $schema];
	}//end lookupTarget()

	/**
	 * The find() options argument for a lookup target: the register and schema, or nothing.
	 *
	 * @param array<string, mixed> $target The register and schema, or empty.
	 *
	 * @return array<string, ObjectFindOptions> The named options argument, or none.
	 *
	 * @spec openspec/specs/inventory-cycle-count/spec.md
	 */
	private static function findOptions(array $target): array {
		if ($target === []) {
			return [];
		}

		// Only OpenRegister's own register/schema rows travel in the options; the
		// scoped service already carries its register and schema either way.
		$register = $target['register'];
		$schema   = $target['schema'];
		if (($register instanceof RegisterInterface) === false || ($schema instanceof SchemaInterface) === false) {
			return [];
		}

		return ['options' => new ObjectFindOptions(register: $register, schema: $schema)];
	}//end findOptions()

	/**
	 * Whether find()'s answer is an object of the schema asked for.
	 *
	 * OpenRegister's find() retries a uuid miss without the schema, so the
	 * answer is checked against the schema's id, uuid and slug, read through
	 * accessor() because OpenRegister's entities serve them through __call. An
	 * answer that carries no schema cannot be checked and does not count. With no schema
	 * asked for there is nothing to check.
	 *
	 * @param mixed                $found  What find() answered.
	 * @param array<string, mixed> $target The find() scope from lookupTarget().
	 *
	 * @return bool
	 */
	private static function isInSchema(mixed $found, array $target): bool {
		if (isset($target['schema']) === false) {
			return true;
		}

		if (is_object($found) === false) {
			return false;
		}

		$schema = $target['schema'];
		$names  = array_diff(
			[
				self::accessor(entity: $schema, getter: 'getId'),
				self::accessor(entity: $schema, getter: 'getUuid'),
				self::accessor(entity: $schema, getter: 'getSlug'),
			],
			['']
		);

		return in_array(self::accessor(entity: $found, getter: 'getSchema'), $names, true);
	}//end isInSchema()

	/**
	 * Normalise a result entry to a record that keeps its uuid as `id`.
	 *
	 * `findOne()` hands back the entity's payload, which on an entity row does
	 * not carry the uuid. A caller that reports or links the row by id needs it,
	 * so this answers the payload with `id` filled from resolve() when absent.
	 *
	 * @param mixed $candidate Result entry or single object.
	 *
	 * @return array<string,mixed>|null The record, or null when not usable.
	 *
	 * @spec openspec/changes/extracurricular-fee-to-shillinq/specs/school-contributions/spec.md (REQ-SCON-003)
	 */
	public static function recordWithId(mixed $candidate): ?array {
		$record = self::record(candidate: $candidate);
		if ($record === null) {
			return null;
		}

		if ((string)($record['id'] ?? '') === '') {
			$uuid = self::resolve(saved: $candidate);
			if ($uuid !== '') {
				$record['id'] = $uuid;
			}
		}

		return $record;
	}//end recordWithId()

	/**
	 * Normalise an ObjectService result entry to a plain record array.
	 *
	 * Results arrive as either plain arrays or ObjectEntity instances
	 * depending on the call shape.
	 *
	 * @param mixed $candidate Result entry or single object.
	 *
	 * @return array<string,mixed>|null The record, or null when not usable.
	 */
	private static function record(mixed $candidate): ?array {
		if (is_array($candidate) === true) {
			if ($candidate === []) {
				return null;
			}

			return $candidate;
		}

		if (is_object($candidate) === true && method_exists($candidate, 'getObject') === true) {
			$payload = $candidate->getObject();
			if (is_array($payload) === true && $payload !== []) {
				return $payload;
			}
		}

		return null;
	}//end record()

	/**
	 * Render a scalar identifier as a non-empty string.
	 *
	 * @param mixed $value The candidate identifier.
	 *
	 * @return string The value as a string, or '' when absent or non-scalar.
	 */
	private static function stringify(mixed $value): string {
		if (is_scalar($value) === false) {
			return '';
		}

		return (string)$value;
	}//end stringify()
}//end class
