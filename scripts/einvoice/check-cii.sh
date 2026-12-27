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
# Usage: scripts/einvoice/check-cii.sh [--expect-fail] <file.xml>...
#   --expect-fail  every file must FAIL (for the negative fixtures).
#
# @spec openspec/changes/einvoice-conformance-ci/specs/bookkeeping-einvoicing-ubl-peppol/spec.md
set -euo pipefail

KOSIT_VERSION="1.5.0"
KOSIT_SHA256="ac78fb3e89d6daa81770049b004bd1408cad81100b885dd1d8da2cd169bd679f"
CEN_VERSION="1.3.15"
CEN_SHA256="dd7335b711f2f492a2e1d23d81f76fae7979857fd538502465b89681263280f4"
TOOLS="${EINVOICE_TOOLS_DIR:-${TMPDIR:-/tmp}/einvoice-tools}"

expect_fail=0
if [ "${1:-}" = "--expect-fail" ]; then
	expect_fail=1
	shift
fi
if [ "$#" -eq 0 ]; then
	echo "usage: $0 [--expect-fail] <file.xml>..." >&2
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

classpath="$(ls "$TOOLS"/kosit/libs/Saxon-HE-*.jar):$(ls "$TOOLS"/kosit/libs/xmlresolver-*.jar)"
xslt="$TOOLS/cen/xslt/EN16931-CII-validation.xslt"

status=0
for file in "$@"; do
	report="$(mktemp)"
	java -cp "$classpath" net.sf.saxon.Transform -s:"$file" -xsl:"$xslt" -o:"$report" 2>/dev/null
	rules="$(grep -A1 '<svrl:failed-assert' "$report" | grep -o 'id="[^"]*"' | cut -d'"' -f2 | sort -u | tr '\n' ' ' || true)"
	fatal="$(grep -c 'flag="fatal"' "$report" || true)"
	rm -f "$report"
	if [ "$fatal" -gt 0 ]; then
		echo "FAIL $file: ${rules}"
		[ "$expect_fail" -eq 1 ] || status=1
	else
		echo "PASS $file"
		[ "$expect_fail" -eq 0 ] || { echo "  expected $file to fail" >&2; status=1; }
	fi
done
exit "$status"
