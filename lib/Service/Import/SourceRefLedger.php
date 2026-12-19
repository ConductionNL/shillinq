<?php

/**
 * Source Ref Ledger
 *
 * The idempotency of an import that pulls from an accounting source: every
 * record it writes carries the reference of the source record (`sourceRef`)
 * and a hash of that source record's content (`sourceHash`). Before a record
 * is written again, the ledger says whether its reference is new, already
 * booked with the same content, or booked with content that has since changed
 * at the source. A file import carries no source reference and is never
 * stamped, so its behaviour is unchanged.
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/administration-import-migration/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Import;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Util\ObjectIdentifier;

/**
 * Stamps records with their source reference and tells new, booked and changed apart.
 *
 * @spec openspec/specs/administration-import-migration/spec.md
 */
class SourceRefLedger {

	/**
	 * The property that holds the source reference.
	 */
	public const REF = 'sourceRef';

	/**
	 * The property that holds the hash of the source record's content.
	 */
	public const HASH = 'sourceHash';

	/**
	 * The reference is not booked yet.
	 */
	public const STATUS_NEW = 'new';

	/**
	 * The reference is booked with the same content.
	 */
	public const STATUS_BOOKED = 'booked';

	/**
	 * The reference is booked, but its content changed at the source.
	 */
	public const STATUS_CHANGED = 'changed';

	/**
	 * The source reference of a batch part, or null for a batch that is not an accounting-source pull.
	 *
	 * A record the accounting source already stamped (integriq's
	 * `<source>:<administration>:<kind>:<remote id>`) keeps that reference;
	 * one without builds `<connection>:<kind>:<id>`.
	 *
	 * @param array<string,mixed>                       $batch The batch.
	 * @param array{kind:string,id:string,given?:string} $part  What the record is (relation, opening), its own id
	 *                                                          at the source, and the reference the source gave it.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/administration-import-migration/spec.md
	 */
	public function reference(array $batch, array $part): ?string {
		if (($batch['sourceKind'] ?? 'file') !== 'accounting-source') {
			return null;
		}

		$given = trim((string)($part['given'] ?? ''));
		if ($given !== '') {
			return $given;
		}

		return self::built(batch: $batch, part: $part);

	}//end reference()

	/**
	 * The reference built from the batch's connection: `<connection>:<kind>:<id>`, or null when one is missing.
	 *
	 * @param array<string,mixed>          $batch The batch.
	 * @param array{kind:string,id:string} $part  What the record is and its own id at the source.
	 *
	 * @return string|null
	 */
	private static function built(array $batch, array $part): ?string {
		$connection = trim((string)($batch['sourceConnection'] ?? ''));
		$id         = trim((string)$part['id']);
		if ($connection === '' || $id === '') {
			return null;
		}

		return $connection . ':' . $part['kind'] . ':' . $id;

	}//end reference()

	/**
	 * The record with its source reference and the hash of the source content.
	 *
	 * A source record that carries its own `hash` (integriq's content hash) keeps it.
	 *
	 * @param array<string,mixed>                  $record The payload to write.
	 * @param array{reference:string,content:mixed} $origin The source reference, and the source record the payload
	 *                                                     was built from.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/specs/administration-import-migration/spec.md
	 */
	public function stamp(array $record, array $origin): array {
		$content            = $origin['content'];
		$record[self::REF]  = $origin['reference'];
		$record[self::HASH] = $this->hash(content: $content);
		if (is_array($content) === true && is_string(($content['hash'] ?? null)) === true && $content['hash'] !== '') {
			$record[self::HASH] = $content['hash'];
		}

		return $record;

	}//end stamp()

	/**
	 * Whether a stamped record is new, already booked, or changed at the source.
	 *
	 * A record without a source reference is always new.
	 *
	 * @param ObjectServiceInterface $scoped The register, scoped to the record's schema.
	 * @param array<string,mixed>    $record The stamped payload.
	 *
	 * @return array{status:string,id:string|null}
	 *
	 * @spec openspec/specs/administration-import-migration/spec.md
	 */
	public function classify(ObjectServiceInterface $scoped, array $record): array {
		$reference = (string)($record[self::REF] ?? '');
		if ($reference === '') {
			return ['status' => self::STATUS_NEW, 'id' => null];
		}

		$filters = [self::REF => $reference, 'administrationId' => (string)($record['administrationId'] ?? '')];
		foreach ($scoped->findAll(['filters' => $filters, 'limit' => 1]) as $row) {
			$booked = ObjectIdentifier::recordWithId(candidate: $row);
			if ($booked === null) {
				continue;
			}

			return ['status' => self::statusOf(booked: $booked, record: $record), 'id' => (string)$booked['id']];
		}

		return ['status' => self::STATUS_NEW, 'id' => null];

	}//end classify()

	/**
	 * Booked when the booked record's hash matches the new one, otherwise changed at the source.
	 *
	 * @param array<string,mixed> $booked The booked record.
	 * @param array<string,mixed> $record The stamped payload.
	 *
	 * @return string
	 */
	private static function statusOf(array $booked, array $record): string {
		if ((string)($booked[self::HASH] ?? '') === (string)($record[self::HASH] ?? '')) {
			return self::STATUS_BOOKED;
		}

		return self::STATUS_CHANGED;

	}//end statusOf()

	/**
	 * The hash of a source record's content, independent of key order.
	 *
	 * @param mixed $content The source record.
	 *
	 * @return string
	 */
	private function hash(mixed $content): string {
		$flags = (JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);

		return hash('sha256', (string)json_encode($this->canonical(value: $content), $flags));

	}//end hash()

	/**
	 * A value with its string-keyed maps sorted by key, recursively.
	 *
	 * @param mixed $value The value.
	 *
	 * @return mixed
	 */
	private function canonical(mixed $value): mixed {
		if (is_array($value) === false) {
			return $value;
		}

		$value = array_map(fn (mixed $item): mixed => $this->canonical(value: $item), $value);
		if (array_is_list($value) === false) {
			ksort($value);
		}

		return $value;

	}//end canonical()
}//end class
