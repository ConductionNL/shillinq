#!/usr/bin/env bash
# SPDX-License-Identifier: EUPL-1.2
# SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
#
# Check PDF files against PDF/A-3b with veraPDF.
#
# Downloads the veraPDF command line (1.26.2) jar by jar from Maven Central,
# checks every jar against verapdf-1.26.2.sha256 (the list leaves out the GUI
# jar: it is signed and repeats org.verapdf.apps classes, which makes the JVM
# refuse the unsigned ones), puts exactly those jars on the classpath, and validates each file with
# the PDF/A-3b profile. A file fails when veraPDF finds it not compliant; the
# broken rules are printed as clause-test (6.8-3 is a missing AFRelationship).
#
# JAVA may name the java binary to use (veraPDF 1.26 is run on Java 21 in CI).
#
# Usage: scripts/einvoice/check-pdfa3.sh [--expect-fail] <file.pdf>...
#   --expect-fail  every file must FAIL (for the negative fixtures).
#
# @spec openspec/changes/einvoice-conformance-ci/specs/bookkeeping-einvoicing-ubl-peppol/spec.md
set -euo pipefail

HERE="$(cd "$(dirname "$0")" && pwd)"
MANIFEST="$HERE/verapdf-1.26.2.sha256"
MAVEN="https://repo1.maven.org/maven2"
TOOLS="${EINVOICE_TOOLS_DIR:-${TMPDIR:-/tmp}/einvoice-tools}/verapdf-1.26.2"

expect_fail=0
if [ "${1:-}" = "--expect-fail" ]; then
	expect_fail=1
	shift
fi
if [ "$#" -eq 0 ]; then
	echo "usage: $0 [--expect-fail] <file.pdf>..." >&2
	exit 2
fi

mkdir -p "$TOOLS"
classpath=""
while read -r sum path; do
	out="$TOOLS/$(basename "$path")"
	classpath="${classpath:+$classpath:}$out"
	if [ ! -f "$out" ]; then
		curl -fsSL --retry 3 -o "$out.part" "$MAVEN/$path"
		mv "$out.part" "$out"
	fi
	echo "$sum  $out" | sha256sum --check --quiet - || {
		echo "checksum mismatch for $path" >&2
		rm -f "$out"
		exit 3
	}
done < "$MANIFEST"

status=0
for file in "$@"; do
	errors="$(mktemp)"
	report="$("${JAVA:-java}" -cp "$classpath" org.verapdf.apps.GreenfieldCliWrapper --flavour 3b --format xml "$file" 2>"$errors" || true)"
	if [ -z "$report" ]; then
		echo "veraPDF wrote no report for $file:" >&2
		tail -20 "$errors" >&2
	fi
	rm -f "$errors"
	rules="$(printf '%s' "$report" | grep -o 'clause="[^"]*" testNumber="[^"]*" status="failed"' \
		| sed -E 's/clause="([^"]*)" testNumber="([^"]*)".*/\1-\2/' | sort -u | tr '\n' ' ' || true)"
	if printf '%s' "$report" | grep -q 'isCompliant="true"'; then
		echo "PASS $file"
		[ "$expect_fail" -eq 0 ] || { echo "  expected $file to fail" >&2; status=1; }
	else
		echo "FAIL $file: ${rules:-no report}"
		[ "$expect_fail" -eq 1 ] || status=1
	fi
done
exit "$status"
