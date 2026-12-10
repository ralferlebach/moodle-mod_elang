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

## Access to sensitive resources

| Resource | Who has access | Notes |
|---|---|---|
| GitHub repository: admin, write, release tags, rulesets, Actions settings | the maintainer | Account protected by 2FA (owner evidence from earlier rounds). Tag creation/updates restricted by the tag ruleset (`docs/dev/rulesets/release-tags.json`, owner action). |
| Coveralls project (enabled) | the maintainer | `coverage.yml` uploads with the workflow's read-only `GITHUB_TOKEN` through the official, SHA-pinned `coverallsapp/github-action`, only after push runs of this repository; no Coveralls repository secret is used. |
| Repository secret `ELANG_LOAD_TOKEN` | not created | The external load-test mode stays disabled until #51 is accepted. |
| Release signing | nobody holds a key | Sigstore keyless: the signing identity is the release workflow at a tag (OIDC), not a person. |
| Moodle plugins directory entry | the maintainer | Publishing a release there is a manual owner step. |
| OpenSSF Best Practices project 17713, Scorecard publication | the maintainer | Best-practices answers are the owner's self-assessment (`docs/dev/openssf-passing.md`). |

New collaborators: GitHub's default for invited collaborators is chosen
explicitly at invitation time; the project policy is the lowest role that
suffices (Triage or Read), granted manually, and write/admin only after a
documented decision in an issue. No collaborator other than the maintainer
currently exists. *(Owner-Bestätigung ausstehend: list of collaborators/teams
as configured on GitHub.)*

## Decisions

Technical decisions are made in issues and pull requests, in public. The
maintainer decides; reasons are recorded in the issue, the pull request or the
documentation under `docs/dev/` (for example `dependencies.md`,
`support-matrix.md`, `release-policy.md`).

## Open decisions (owner)

- Developer Certificate of Origin (`Signed-off-by`) for every commit – adopt or not.
- Response time for vulnerability reports and maximum embargo (`SECURITY.md`).
- Continuity: a second person with repository access in case the maintainer is
  unavailable, or a documented hand-over procedure.
