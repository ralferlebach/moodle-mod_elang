# Security policy – mod_elang

This policy covers the Moodle activity module **mod_elang** (Video dictations),
repository <https://github.com/ralferlebach/moodle-mod_elang>, licensed under the
**GNU GPL v3 or later** (see `LICENSE`).

## Reporting a vulnerability – privately

**Do not open a public issue, pull request or discussion for a suspected
vulnerability.**

Report it privately through GitHub's private vulnerability reporting:

> <https://github.com/ralferlebach/moodle-mod_elang/security/advisories/new>

(Repository → *Security* → *Report a vulnerability*.) The report is visible only
to you and the maintainers. It needs a GitHub account; if you cannot use one,
open a public issue that says **only** "please contact me about a security
matter" with no technical detail, and the maintainer will arrange a private
channel.

Please include, as far as you know them:

- the affected mod_elang release or commit, Moodle version, PHP version, database;
- the role/capabilities needed (guest, learner, teacher, manager, site admin);
- steps to reproduce, ideally against a disposable test site;
- the impact you expect (data exposure, privilege escalation, XSS, CSRF, DoS …).

Please do not test against sites you do not operate, do not access other
people's data, and do not run load or denial-of-service tests against anyone's
site.

If the problem lies in **Moodle core** rather than in this plugin, report it to
the Moodle security team instead: <https://moodle.org/security>.

## Supported versions

| Version | Moodle | Security fixes |
|---|---|---|
| Latest published 2.x release (GitHub Releases / Moodle plugins directory) | 4.5 LTS – 5.3 LTS (`$plugin->supported = [405, 503]`) | **yes** |
| `development` branch (unreleased) | as above | fixed before the next release; not for production use |
| Older 2.x releases | — | no: upgrade to the latest release |
| 1.x (*elang* by Université de La Rochelle, 2013–2018) | — | **no** – a different code base; upgrade to 2.x (migration path documented in the README) |

Which published release corresponds to which tag and commit is recorded in
`docs/dev/release-tags.md` (repository only).

## What happens after you report – coordinated disclosure

| Step | What the project does |
|---|---|
| Acknowledgement | The maintainer confirms receipt in the private advisory **within 7 calendar days** of the report. This is the time to a first response, not a time to fix: how long a fix takes depends on the finding and is agreed with you in the advisory. |
| Triage | Reproduce on a test site, assess severity with CVSS v3.1/v4, decide whether it is in scope (this plugin vs. Moodle core vs. configuration). You are told the outcome. |
| Fix | Developed in a private fork of the advisory (GitHub temporary private fork), with a regression test; the full CI and the release gate run before publication. |
| Release | A patched release is published through the release workflow (signed, with SBOM and provenance attestation, see below). |
| Disclosure | The GitHub Security Advisory is published together with the release, with a CVE requested through GitHub (CNA) where applicable, affected/fixed versions, and credit to the reporter unless you ask otherwise. Fixes are listed in `CHANGELOG.md` under "Security". |
| Embargo | Coordinated disclosure: details stay private until a fixed release is available; the date of publication is then agreed with you in the advisory. The project does not commit to a fixed maximum embargo period. |

These commitments were confirmed by the maintainer on 22 December 2026
(issue [#55](https://github.com/ralferlebach/moodle-mod_elang/issues/55)).

Published advisories: <https://github.com/ralferlebach/moodle-mod_elang/security/advisories>.
History of vulnerability reports and fixes: `docs/dev/release-tags.md`
("Schwachstellen-Historie").

## Verifying a release

Every release published by `.github/workflows/release-artefact.yml` carries:

- the ZIP and its SHA-256 (`*.sha256`, `SHA256SUMS`);
- a CycloneDX 1.6 SBOM (`*.cdx.json`);
- Sigstore keyless signatures for ZIP, SBOM and report manifest
  (`*.sigstore.json`);
- GitHub build-provenance and SBOM attestations.

The release workflow verifies these signatures and attestations itself before
it publishes, and checks that a manipulated copy of the ZIP is rejected.

```sh
cosign verify-blob --bundle moodle-mod_elang-<release>-<build>.zip.sigstore.json \
  --certificate-identity https://github.com/ralferlebach/moodle-mod_elang/.github/workflows/release-artefact.yml@refs/tags/v<release> \
  --certificate-oidc-issuer https://token.actions.githubusercontent.com \
  moodle-mod_elang-<release>-<build>.zip
gh attestation verify moodle-mod_elang-<release>-<build>.zip --repo ralferlebach/moodle-mod_elang \
  --signer-workflow ralferlebach/moodle-mod_elang/.github/workflows/release-artefact.yml
```

A ZIP whose signature or attestation does not verify was not produced by the
project's release workflow. Releases published before this mechanism existed
(v2.0.0 and earlier) carry only a SHA-256 checksum.

## Scope notes

The plugin's trust boundaries, roles and data flows are documented in the
repository (`docs/dev/external-interfaces.md`, `docs/dev/capabilities.md`,
`docs/dev/write-entry-points.md`); how the project secures its own build and
release pipeline is described in `docs/dev/ci-security-policy.md`.
