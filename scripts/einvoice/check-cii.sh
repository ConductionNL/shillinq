#!/usr/bin/env bash
# SPDX-License-Identifier: EUPL-1.2
# SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
#
# Check CII (Factur-X EN 16931) XML against the EN 16931 business rules.
#
# Downloads pinned releases, checks their SHA-256, and runs the CEN EN 16931
# CII validation XSLT with the Saxon that ships in the KoSIT validator. A file
# fails when the rules report a fatal assertion; the rule ids are printed.
#
# Usage: scripts/einvoice/check-cii.sh [--expect-fail] [--expect-rule <id>] <file.xml>...
#   --expect-fail       every file must FAIL (for the negative fixtures).
#   --expect-rule <id>  every file must FAIL on this rule (for example BR-CO-16);
#                       implies --expect-fail.
#
# A validator that writes no report (Saxon crashes, a jar is missing) is an
# error, never a FAIL: the script prints Saxon's output and exits 4, in either
# mode, so a broken validator cannot pass the negative fixtures.
#
# @spec openspec/changes/einvoice-conformance-ci/specs/bookkeeping-einvoicing-ubl-peppol/spec.md
set -euo pipefail

KOSIT_VERSION="1.5.0"
KOSIT_SHA256="ac78fb3e89d6daa81770049b004bd1408cad81100b885dd1d8da2cd169bd679f"
CEN_VERSION="1.3.15"
CEN_SHA256="dd7335b711f2f492a2e1d23d81f76fae7979857fd538502465b89681263280f4"
TOOLS="${EINVOICE_TOOLS_DIR:-${TMPDIR:-/tmp}/einvoice-tools}"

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
	echo "usage: $0 [--expect-fail] [--expect-rule <id>] <file.xml>..." >&2
	exit 2
fi

fetch() {
	local url="$1" sum="$2" out="$3"
	if [ ! -f "$out" ]; then
		curl -fsSL --retry 3 -o "$out.part" "$url"
		mv "$out.part" "$out"
	fi
	echo "$sum  $out" | sha256sum --check --quiet - || {
		echo "checksum mismatch for $url" >&2
		rm -f "$out"
		exit 3
	}
}

mkdir -p "$TOOLS"
fetch "https://github.com/itplr-kosit/validator/releases/download/v${KOSIT_VERSION}/validator-${KOSIT_VERSION}-distribution.zip" \
	"$KOSIT_SHA256" "$TOOLS/kosit-${KOSIT_VERSION}.zip"
fetch "https://github.com/ConnectingEurope/eInvoicing-EN16931/releases/download/validation-${CEN_VERSION}/en16931-cii-${CEN_VERSION}.zip" \
	"$CEN_SHA256" "$TOOLS/en16931-cii-${CEN_VERSION}.zip"
[ -d "$TOOLS/kosit" ] || unzip -q "$TOOLS/kosit-${KOSIT_VERSION}.zip" -d "$TOOLS/kosit"
[ -d "$TOOLS/cen" ] || unzip -q "$TOOLS/en16931-cii-${CEN_VERSION}.zip" -d "$TOOLS/cen"

saxon="$(ls "$TOOLS"/kosit/libs/Saxon-HE-*.jar 2>/dev/null | head -1 || true)"
resolver="$(ls "$TOOLS"/kosit/libs/xmlresolver-*.jar 2>/dev/null | head -1 || true)"
xslt="$TOOLS/cen/xslt/EN16931-CII-validation.xslt"
if [ -z "$saxon" ] || [ -z "$resolver" ] || [ ! -f "$xslt" ]; then
	echo "ERROR: the validator is incomplete (Saxon jar, xmlresolver jar or EN 16931 XSLT missing under $TOOLS)" >&2
	exit 4
fi
classpath="$saxon:$resolver"

status=0
for file in "$@"; do
	report="$(mktemp)"
	errors="$(mktemp)"
	java -cp "$classpath" net.sf.saxon.Transform -s:"$file" -xsl:"$xslt" -o:"$report" 2>"$errors" || true
	if ! grep -q 'schematron-output' "$report"; then
		echo "ERROR $file: Saxon wrote no report:" >&2
		tail -20 "$errors" >&2
		rm -f "$report" "$errors"
		exit 4
	fi
	rules="$(grep -A1 '<svrl:failed-assert' "$report" | grep -o 'id="[^"]*"' | cut -d'"' -f2 | sort -u | tr '\n' ' ' || true)"
	fatal="$(grep -c 'flag="fatal"' "$report" || true)"
	rm -f "$report" "$errors"
	if [ "$fatal" -gt 0 ]; then
		echo "FAIL $file: ${rules}"
		[ "$expect_fail" -eq 1 ] || status=1
		if [ -n "$expect_rule" ] && [[ " $rules " != *" $expect_rule "* ]]; then
			echo "  expected $file to fail on $expect_rule, it failed on: ${rules}" >&2
			status=1
		fi
	else
		echo "PASS $file"
		[ "$expect_fail" -eq 0 ] || { echo "  expected $file to fail" >&2; status=1; }
	fi
done
exit "$status"
