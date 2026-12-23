#!/usr/bin/env bash
# Verify a release asset before it is trusted or published (#51 AK2, AK-BL2-1,
# DoD-BL2): it must be exactly the file the build produced (SHA-256 equals the
# value the build job recorded) AND carry a valid Sigstore signature bundle.
#
#   verify-release-asset.sh keyless FILE BUNDLE SHA256 IDENTITY ISSUER
#   verify-release-asset.sh key     FILE BUNDLE SHA256 PUBLIC-KEY
#
# keyless: the release workflow's own signature (Fulcio certificate for
#          IDENTITY = https://github.com/<repo>/.github/workflows/release-artefact.yml@refs/tags/<tag>,
#          ISSUER = https://token.actions.githubusercontent.com), with the
#          Rekor transparency-log entry checked.
# key:     a signature made with a key pair - used by the fixtures
#          (test-release-signature.sh) with a throwaway key, offline, which is
#          why the transparency log is not consulted in this mode.
#
# The cosign binary is $COSIGN (default: cosign on PATH). Exit 0 verified,
# 1 refused, 2 unusable arguments.
set -euo pipefail
cosign=${COSIGN:-cosign}
mode=${1:-}; file=${2:-}; bundle=${3:-}; want=${4:-}

usage() { echo "usage: verify-release-asset.sh keyless FILE BUNDLE SHA256 IDENTITY ISSUER | key FILE BUNDLE SHA256 PUBKEY" >&2; exit 2; }
[[ $want =~ ^[0-9a-f]{64}$ ]] || { echo "expected SHA-256 '$want' is not 64 hex characters" >&2; usage; }
[ -f "$file" ] || { echo "REFUSED: $file does not exist"; exit 1; }
[ -s "$bundle" ] || { echo "REFUSED: signature bundle $bundle missing or empty"; exit 1; }

got=$(sha256sum "$file" | cut -d' ' -f1)
if [ "$got" != "$want" ]; then
  echo "REFUSED: $file has SHA-256 $got, the build recorded $want - not the artefact that was built and checked"
  exit 1
fi

case "$mode" in
  keyless)
    [ $# -eq 6 ] || usage
    if ! "$cosign" verify-blob --bundle "$bundle" --certificate-identity "$5" --certificate-oidc-issuer "$6" "$file"; then
      echo "REFUSED: no valid signature by $5 on $file"; exit 1
    fi ;;
  key)
    [ $# -eq 5 ] || usage
    if ! "$cosign" verify-blob --key "$5" --bundle "$bundle" --insecure-ignore-tlog=true "$file"; then
      echo "REFUSED: signature on $file does not verify with $5"; exit 1
    fi ;;
  *) usage ;;
esac
echo "VERIFIED: $file (sha256 $got)"
