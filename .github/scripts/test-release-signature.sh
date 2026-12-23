#!/usr/bin/env bash
# Manipulation fixtures for release-asset verification (#51 AK-BL2-1, DoD-BL2).
# A throwaway key pair is generated per run (never stored, no secret involved);
# a dummy ZIP is signed with it exactly as the release signs the real one
# (Sigstore bundle), and verify-release-asset.sh must accept the genuine file
# and refuse every manipulation. Needs cosign ($COSIGN or on PATH): without it
# this exits 2 - a missing verifier is never a pass.
set -uo pipefail
here=$(cd "$(dirname "$0")" && pwd)
cosign=${COSIGN:-cosign}
command -v "$cosign" > /dev/null 2>&1 || [ -x "$cosign" ] || { echo "cosign not found (set COSIGN)"; exit 2; }
export COSIGN="$cosign"
work=$(mktemp -d); trap 'rm -rf "$work"' EXIT
cd "$work" || exit 2
fail=0

COSIGN_PASSWORD='' "$cosign" generate-key-pair > /dev/null 2>&1 || { echo "cannot generate a key pair"; exit 2; }
mkdir other && (cd other && COSIGN_PASSWORD='' "$cosign" generate-key-pair > /dev/null 2>&1) || exit 2
sign() { COSIGN_PASSWORD='' "$cosign" sign-blob --yes --key cosign.key --use-signing-config=false --tlog-upload=false --bundle "$2" "$1" > /dev/null 2>&1; }

mkdir -p pkg/elang && printf '<?php // dummy\n' > pkg/elang/version.php
(cd pkg && zip -qX ../plugin.zip elang/version.php)
sign plugin.zip plugin.zip.sigstore.json || { echo "signing the fixture failed"; exit 2; }
sha=$(sha256sum plugin.zip | cut -d' ' -f1)
cp plugin.zip other.zip && printf 'x' >> other.zip && sign other.zip other.zip.sigstore.json || exit 2

expect() { # expect WANT DESCRIPTION ARGS...
  local want=$1 what=$2 code=0; shift 2
  bash "$here/verify-release-asset.sh" "$@" > out 2>&1 || code=$?
  if [ "$code" = "$want" ]; then echo "ok   - $what (exit $code)"; else echo "FAIL - $what: want $want, got $code"; sed 's/^/       /' out; fail=1; fi
}
expect 0 "genuine ZIP, its bundle, the recorded SHA-256" key plugin.zip plugin.zip.sigstore.json "$sha" cosign.pub

cp plugin.zip tampered.zip && printf '\0' | dd of=tampered.zip bs=1 seek=40 conv=notrunc status=none
expect 1 "one byte changed in the ZIP (SHA-256 recorded by the build)" key tampered.zip plugin.zip.sigstore.json "$sha" cosign.pub
expect 1 "one byte changed and its new SHA-256 supplied (signature must still fail)" \
  key tampered.zip plugin.zip.sigstore.json "$(sha256sum tampered.zip | cut -d' ' -f1)" cosign.pub
expect 1 "another validly signed ZIP swapped in under the recorded SHA-256" key other.zip other.zip.sigstore.json "$sha" cosign.pub
expect 1 "genuine ZIP with the bundle of another file" key plugin.zip other.zip.sigstore.json "$sha" cosign.pub
expect 1 "genuine ZIP verified against a different key" key plugin.zip plugin.zip.sigstore.json "$sha" other/cosign.pub
expect 1 "signature bundle missing" key plugin.zip missing.sigstore.json "$sha" cosign.pub
: > empty.json
expect 1 "signature bundle empty" key plugin.zip empty.json "$sha" cosign.pub
head -c 200 plugin.zip.sigstore.json > truncated.json
expect 1 "signature bundle truncated" key plugin.zip truncated.json "$sha" cosign.pub
python3 - plugin.zip.sigstore.json forged.json <<'PY'
import json, sys, base64
bundle = json.load(open(sys.argv[1]))
sig = bytearray(base64.b64decode(bundle["messageSignature"]["signature"]))
sig[-1] ^= 0x01
bundle["messageSignature"]["signature"] = base64.b64encode(bytes(sig)).decode()
json.dump(bundle, open(sys.argv[2], "w"))
PY
expect 1 "signature bytes flipped in the bundle" key plugin.zip forged.json "$sha" cosign.pub
expect 1 "ZIP missing" key gone.zip plugin.zip.sigstore.json "$sha" cosign.pub
expect 2 "malformed expected SHA-256 is unusable, not a pass" key plugin.zip plugin.zip.sigstore.json "${sha:0:12}" cosign.pub
expect 2 "unknown mode is unusable" sha-only plugin.zip plugin.zip.sigstore.json "$sha"
expect 2 "keyless mode without identity/issuer is unusable" keyless plugin.zip plugin.zip.sigstore.json "$sha"
exit $fail
