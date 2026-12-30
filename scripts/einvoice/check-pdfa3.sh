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
# Usage: scripts/einvoice/check-pdfa3.sh [--expect-fail] [--expect-rule <clause-test>] <file.pdf>...
#   --expect-fail                every file must FAIL (for the negative fixtures).
#   --expect-rule <clause-test>  every file must FAIL on this rule (for example
#                                6.8-3); implies --expect-fail.
#
# A validator that writes no report (veraPDF crashes, a jar is missing) is an
# error, never a FAIL: the script prints veraPDF's output and exits 4, in either
# mode, so a broken validator cannot pass the negative fixtures.
#
# @spec openspec/changes/einvoice-conformance-ci/specs/bookkeeping-einvoicing-ubl-peppol/spec.md
set -euo pipefail

HERE="$(cd "$(dirname "$0")" && pwd)"
MANIFEST="$HERE/verapdf-1.26.2.sha256"
MAVEN="https://repo1.maven.org/maven2"
TOOLS="${EINVOICE_TOOLS_DIR:-${TMPDIR:-/tmp}/einvoice-tools}/verapdf-1.26.2"

expect_fail=0
expect_rule=""
while [ "$#" -gt 0 ]; do
	case "$1" in
	--expect-fail)
		expect_fail=1
		shift
		;;
	--expect-rule)
		[ -n "${2:-}" ] || { echo "--expect-rule needs a rule id" >&2; exit 2; }
		expect_fail=1
		expect_rule="$2"
		shift 2
		;;
	*)
		break
		;;
	esac
done
if [ "$#" -eq 0 ]; then
	echo "usage: $0 [--expect-fail] [--expect-rule <clause-test>] <file.pdf>..." >&2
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
	if ! printf '%s' "$report" | grep -q 'isCompliant="'; then
		echo "ERROR $file: veraPDF wrote no report:" >&2
		tail -20 "$errors" >&2
		rm -f "$errors"
		exit 4
	fi
	rm -f "$errors"
	rules="$(printf '%s' "$report" | grep -o 'clause="[^"]*" testNumber="[^"]*" status="failed"' \
		| sed -E 's/clause="([^"]*)" testNumber="([^"]*)".*/\1-\2/' | sort -u | tr '\n' ' ' || true)"
	if printf '%s' "$report" | grep -q 'isCompliant="true"'; then
		echo "PASS $file"
		[ "$expect_fail" -eq 0 ] || { echo "  expected $file to fail" >&2; status=1; }
	else
		echo "FAIL $file: ${rules}"
		[ "$expect_fail" -eq 1 ] || status=1
		if [ -n "$expect_rule" ] && [[ " $rules " != *" $expect_rule "* ]]; then
			echo "  expected $file to fail on $expect_rule, it failed on: ${rules:-no rule}" >&2
			status=1
		fi
	fi
done
exit "$status"
