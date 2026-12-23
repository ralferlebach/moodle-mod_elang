# Governance – mod_elang

## Roles

| Role | Who | Responsibilities |
|---|---|---|
| Maintainer (owner) | Ralf Erlebach (GitHub `ralferlebach`) | Decides what is merged and released; reviews every pull request; triages issues and vulnerability reports (`SECURITY.md`); creates release tags; administers the repository, its rulesets, secrets and integrations; maintains the German language strings. |
| Contributor | anyone | Opens issues and pull requests under `CONTRIBUTING.md`. No access to sensitive resources. |
| Automation | GitHub Actions, Dependabot | Run the checks and the release workflow with the per-job permissions in `docs/dev/ci-security-policy.md`; Dependabot only proposes updates as pull requests. |

The project currently has **one** maintainer. There is no second reviewer and
none is claimed; continuity if the maintainer becomes unavailable is an open
point (below).

**Maintainer confirmation of 22 December 2026** (issue
[#55](https://github.com/ralferlebach/moodle-mod_elang/issues/55)): the
maintainer is the only person with sensitive write or admin access to the
repository and its integrations (table below). Technical identities are listed
separately under "Technical access"; they are not persons.

## Access to sensitive resources

| Resource | Who has access | Notes |
|---|---|---|
| GitHub repository: admin, write, release tags, rulesets, Actions settings | the maintainer | Account protected by 2FA (owner evidence from earlier rounds). Tag creation/updates restricted by the tag ruleset (`docs/dev/rulesets/release-tags.json`, owner action). |
| Coveralls project (enabled) | the maintainer | `coverage.yml` uploads with the workflow's read-only `GITHUB_TOKEN` through the official, SHA-pinned `coverallsapp/github-action`, only after push runs of this repository; no Coveralls repository secret is used. |
| Repository secret `ELANG_LOAD_TOKEN` | not created | The external load-test mode stays disabled until #51 is accepted. |
| Release signing | nobody holds a key | Sigstore keyless: the signing identity is the release workflow at a tag (OIDC), not a person. |
| Moodle plugins directory entry | the maintainer | Publishing a release there is a manual owner step. |
| OpenSSF Best Practices project 17713, Scorecard publication | the maintainer | Best-practices answers are the owner's self-assessment (`docs/dev/openssf-passing.md`). |

## Technical access (no person)

Identities that act on the repository without being a person. None of them
holds a long-lived secret stored in the repository; the only token is the
per-run `GITHUB_TOKEN` that GitHub issues and revokes automatically.

| Identity | Where | What it may do |
|---|---|---|
| `GITHUB_TOKEN` of every workflow run | all workflows | read-only by repository default and by each workflow's top-level `permissions`; write scopes only per job as listed below |
| `GITHUB_TOKEN` + OIDC, job `release` of `release-artefact.yml` | tag runs only | `contents: write` (create the GitHub release), `id-token: write` (Sigstore keyless signature), `attestations: write`; runs no repository code, no npm, no cache |
| `GITHUB_TOKEN`, job `offer` of `release-artefact.yml` | after the release checks | `actions: write` (delete the internal copy of the artefact) |
| `GITHUB_TOKEN` + OIDC, analysis job of `scorecard.yml` | pushes to `main` | `security-events: write` (SARIF upload), `id-token: write` (Scorecard publication) |
| Coveralls GitHub integration | `coverage.yml`, publish job | uploads with the run's read-only `GITHUB_TOKEN` through the SHA-pinned official action; repository enabled on Coveralls by the maintainer |
| Dependabot | `.github/dependabot.yml` | proposes updates as pull requests only; nothing is merged automatically |

No other repository or organisation secret is used by the workflows
(`ELANG_LOAD_TOKEN` is deliberately not created, see above). Details:
`docs/dev/ci-security-policy.md`, `docs/dev/workflow-inventory.md`.

New collaborators: GitHub's default for invited collaborators is chosen
explicitly at invitation time; the project policy is the lowest role that
suffices (Triage or Read), granted manually, and write/admin only after a
documented decision in an issue. No person other than the maintainer holds
write or admin access (maintainer confirmation of 22 December 2026, see above).

## Decisions

Technical decisions are made in issues and pull requests, in public. The
maintainer decides; reasons are recorded in the issue, the pull request or the
documentation under `docs/dev/` (for example `dependencies.md`,
`support-matrix.md`, `release-policy.md`).

## Decided (owner)

- Vulnerability reports (22 December 2026, #55): first response within
  7 calendar days; this is not a time to fix. Coordinated disclosure after a
  fixed release is available, with the date agreed with the reporter; no fixed
  maximum embargo period. Recorded in `SECURITY.md`.

## Not decided (owner, no obligation)

These points are not project requirements; they are listed so that they are
not forgotten.

- Developer Certificate of Origin (`Signed-off-by`) for every commit – adopt or not.
- Continuity: a second person with repository access in case the maintainer is
  unavailable, or a documented hand-over procedure.
