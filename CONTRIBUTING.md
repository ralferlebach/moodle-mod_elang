# Contributing to mod_elang

Thank you for wanting to improve mod_elang. This file says how a change gets
from an idea into a release, and what a contribution has to meet to be
accepted. Roles and decision rules are in `GOVERNANCE.md`; security reports
follow `SECURITY.md` and **never** go into a public issue.

## Where things happen

| What | Where |
|---|---|
| Bug reports, feature proposals, questions about usage | GitHub issues: <https://github.com/ralferlebach/moodle-mod_elang/issues> |
| Discussion of a proposed change | the issue, then the pull request |
| Code changes | pull requests against **`development`**: <https://github.com/ralferlebach/moodle-mod_elang/pulls> |
| Vulnerabilities | private report, see `SECURITY.md` |
| Translations other than English | AMOS: <https://lang.moodle.org> (not pull requests, see README) |

`main` only receives tested merges from `development`; releases are tagged on
`main` (see `docs/dev/release-policy.md`).

A good bug report names the mod_elang release (or commit), Moodle and PHP
version, database, the role used, the steps, what happened and what was
expected. A minimal backup of an affected course on a test site helps more than
a screenshot.

## Requirements for an acceptable contribution

A pull request is merged when **all** of these hold:

1. **It solves one thing** described in an issue or in the pull request, and its
   description says what changed and why.
2. **Licence:** the contribution is your own work or compatible with
   GPL-3.0-or-later, and you agree to license it under GPL-3.0-or-later. New PHP
   files carry the Moodle GPL header and `@copyright`.
   *Developer Certificate of Origin (Signed-off-by on every commit): adoption is
   an open owner decision (`GOVERNANCE.md`, "Offene Entscheidungen") – until it
   is decided, it is not required.*
3. **Tests:** new behaviour comes with tests at the right level (PHPUnit for
   server logic, Jest for the editor, Behat or Playwright for user flows); a bug
   fix comes with a test that fails without it. `docs/dev/ci-gates.md` lists the
   suites.
4. **Coding style and static checks:** Moodle coding style
   (`phpcs --standard=moodle`, no warnings), PHPDoc, PHPMD without new baseline
   entries, ESLint/Stylelint via Moodle's Grunt, `tsc --noEmit`, actionlint for
   workflows. Committed build outputs (`amd/build/`, `js/vendor/react/editor.bundle.js`)
   are rebuilt from their sources in the same commit (`docs/dev/generated-assets.md`).
5. **All required checks are green** on the pull request (the list is
   `.github/release-gate-required.tsv`; the same list is enforced by the
   repository ruleset). A red or skipped check is never merged "because it is
   unrelated".
6. **Strings:** user-visible text goes through the Language API; new strings are
   added to `lang/en/elang.php` only (German is maintained by the maintainer,
   everything else via AMOS).
7. **Dependencies:** a new or upgraded dependency is justified in the pull
   request; lockfiles are committed; the SCA job must stay green, and an
   exception needs a reasoned, expiring entry in `.github/osv-scanner.toml`
   (`docs/dev/dependencies.md`).
8. **Workflows:** changes under `.github/workflows/` follow
   `docs/dev/ci-security-policy.md` (actions pinned to commit SHAs, least
   privilege, no untrusted data in `run:`); the workflow security check enforces it.
9. **No secrets, no personal data** in code, tests, fixtures or logs. The secret
   scan runs over the full history on every push.

## Review

Every pull request – including Dependabot's – is reviewed by the maintainer
before it is merged (`.github/CODEOWNERS`). The project currently has a single
maintainer; there is no second reviewer, and none is claimed. The maintainer
answers issues and pull requests on GitHub; there is no guaranteed response
time for ordinary reports.

## Local development

How to build and test locally is in `docs/dev/moodle-test-environment-setup.md`
and `docs/dev/dependencies.md` (build of the editor bundle, `npm ci`, the AMD
build with Moodle's Grunt).
