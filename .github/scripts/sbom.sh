#!/usr/bin/env bash
# Release SBOM (#51 AK2): CycloneDX 1.6 JSON for the shipped plugin ZIP.
#
#   sbom.sh PLUGIN-DIR ZIP RELEASE VERSION COMMIT OUT
#
# The generator is @cyclonedx/cyclonedx-npm, pinned with its integrity hashes in
# .github/sbom/package-lock.json and installed with `npm ci --ignore-scripts`.
# It reads the plugin's package-lock.json without dev dependencies: React,
# ReactDOM and Scheduler (compiled into js/vendor/react/editor.bundle.js) and
# their npm closure, each with purl, licence and the SHA-512 of the registry
# tarball. The PHP side has no third-party dependency (no composer.json).
#
# The root component is then bound to the artefact: name mod_elang, the
# release and build number from version.php, the commit, and the SHA-256 of
# the ZIP itself. The result is validated strictly against the CycloneDX 1.6
# schema, and every library thirdpartylibs.xml declares must appear in it with
# the same version - two descriptions of the same bundle may not disagree.
# --output-reproducible: the same inputs give a byte-identical SBOM.
set -euo pipefail
here="$(cd "$(dirname "$0")" && pwd)"
plugin=$1; zip=$2; release=$3; version=$4; commit=$5; out=$6
tooling="$here/../sbom"

[[ $commit =~ ^[0-9a-f]{40}$ ]] || { echo "sbom.sh: '$commit' is not a full commit SHA" >&2; exit 2; }
[ -f "$zip" ] || { echo "sbom.sh: no such ZIP: $zip" >&2; exit 2; }
if [ ! -x "$tooling/node_modules/.bin/cyclonedx-npm" ]; then
  npm ci --prefix "$tooling" --ignore-scripts --no-audit --no-fund
fi

raw=$(mktemp); trap 'rm -f "$raw"' EXIT
(cd "$plugin" && "$tooling/node_modules/.bin/cyclonedx-npm" --omit dev --package-lock-only \
  --output-reproducible --validate --spec-version 1.6 --mc-type library -o "$raw" package.json)

zipsha=$(sha256sum "$zip" | cut -d' ' -f1)
jq --arg release "$release" --arg version "$version" --arg commit "$commit" --arg sha "$zipsha" \
   --arg file "$(basename "$zip")" '
  .metadata.component.name = "mod_elang"
  | .metadata.component.group = "moodle"
  | .metadata.component.version = $release
  | .metadata.component.description = "Moodle activity module mod_elang, release ZIP \($file)"
  | .metadata.component.purl = "pkg:github/ralferlebach/moodle-mod_elang@\($commit)"
  | .metadata.component.licenses = [{"license": {"id": "GPL-3.0-or-later"}}]
  | .metadata.component.hashes = [{"alg": "SHA-256", "content": $sha}]
  | .metadata.component.externalReferences = [{"type": "vcs", "url": "https://github.com/ralferlebach/moodle-mod_elang"}]
  | .metadata.component.properties = ((.metadata.component.properties // [])
      + [{"name": "moodle:plugin:version", "value": $version},
         {"name": "moodle:plugin:component", "value": "mod_elang"},
         {"name": "git:commit", "value": $commit}])
' "$raw" > "$out"

node "$tooling/validate.cjs" "$out"

python3 - "$plugin/thirdpartylibs.xml" "$out" <<'PY'
import json, sys, xml.etree.ElementTree as ET
npm = {"React": "react", "ReactDOM": "react-dom", "Scheduler": "scheduler"}
sbom = {c["name"]: c["version"] for c in json.load(open(sys.argv[2]))["components"]}
bad = 0
for lib in ET.parse(sys.argv[1]).getroot().findall("library"):
    name, version = lib.findtext("name"), lib.findtext("version")
    key = npm.get(name)
    if key is None:
        print(f"thirdpartylibs.xml: '{name}' has no npm mapping in sbom.sh"); bad = 1
    elif sbom.get(key) != version:
        print(f"thirdpartylibs.xml declares {name} {version}, the SBOM has {key} {sbom.get(key)}"); bad = 1
    else:
        print(f"ok   {name} {version} == SBOM {key} {sbom[key]}")
sys.exit(bad)
PY
echo "SBOM: $out ($(jq '.components | length' "$out") components, ZIP sha256 $zipsha)"
