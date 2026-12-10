# mod_elang — external interface reference

This document lists every interface through which something outside mod_elang
talks to it: Moodle web services (also used by the plugin's own JavaScript and
by the Moodle app), the pages and their URL parameters, served files, exports,
command-line scripts, the Moodle core APIs the plugin implements, and the
third-party video providers it embeds. It is derived from the code of release
2.1.0 (build 2026120701) and updated for build 2026120804 (`expectedrevision`
on `publish_version` and `set_draft_media`, #43) and build 2026120805 (negative
revision tokens refused on every authoring service; the media page's token
includes the published version, #43); the web-service tables are
generated from the functions' own `execute_parameters()` / `execute_returns()`
definitions, and `tests/documentation_contract_test.php` checks that every
top-level parameter and return field is listed here.

It is a reference, not a design document. Who may do what is explained in
[capabilities.md](capabilities.md); the privacy behaviour of third-party
embeds in [provider-embeds.md](provider-embeds.md).

**Published release vs. development.** This reference describes the
unreleased development line 2.1.0 (branch `development`). The latest published
release is 2.0.0 (tag `v2.0.0`, build 2026092700); which tag, commit and
version belong together is recorded in [release-tags.md](release-tags.md).
This file does not exist at `v2.0.0` (it was written for #56, after that
release); differences of 2.0.0 are listed in `CHANGELOG.md` under the 2.1.0
sections. The interfaces of the CI
and release pipeline itself (workflows, their triggers, permissions and
inputs) are inventoried in [workflow-inventory.md](workflow-inventory.md).

## Conventions that apply everywhere

- **No separate REST API.** mod_elang offers no endpoint of its own beyond
  Moodle's. Web services run through Moodle's external API framework
  (`/webservice/rest/server.php`, `/lib/ajax/service.php`); authentication is
  Moodle's (session + `sesskey` for AJAX, web-service token otherwise).
- **Authorisation** happens on the server before any data is read or written:
  every web service calls `validate_context()` on the activity's module
  context and `require_capability()`; every page calls `require_login()` with
  the course module and a capability check. Object-level checks (whose
  attempt, which version, which group) follow on top, as described per entry.
- **Errors** are Moodle exceptions. Clients receive the `errorcode` and a
  localised message; web-service callers get them in Moodle's standard error
  structure (`exception`, `errorcode`, `message`). Typical codes:
  `nopermissions`, `invalidrecord`, `requireloginerror`, `invalidparameter`,
  `invalidsesskey`, and plugin codes such as `error_noaccesstoattempt`,
  `error_attemptnotinprogress`, `error_solutionnotavailable`,
  `error_postrequired` (a state-changing page action reached by anything but
  a POST), `error_contentlimit` and the other content errors listed in
  [content-limits.md](content-limits.md).
- **Input validation** is Moodle's `PARAM_*` cleaning for the declared type,
  followed by the plugin's own validation of meaning in the domain layer: one
  content validator for every write path (keys, times, offsets, enums, hint
  levels, penalties, sizes, UTF-8, regular expressions and their cost — see
  [content-limits.md](content-limits.md)) and one media policy
  ([media-policy.md](media-policy.md)). A refused write changes nothing.
- **Revision tokens (#43).** Every write to a draft — `save_draft_cues`,
  `save_draft_version`, `set_draft_media` — and `publish_version` take the
  draft's `expectedrevision`: the `revision` the caller last received from
  the server (`get_version_content` or the previous write). Revisions start at
  1 and only grow, so a real token is never negative. Since build 2026120805
  a negative token is refused with `invalidparameter` before anything is read
  or written; it is neither clamped to 0 nor used as "save unconditionally"
  (that skip exists only for trusted internal callers of the version manager,
  such as the V1 migration). A token that no longer matches is refused with
  `error_draftrevisionmismatch`, a version that is no longer a draft with
  `error_versionnotadraft`; the client reloads. The `versionid` names the
  draft itself, so a draft that was published or replaced in the meantime
  cannot be written through a web service; creating a draft from the
  published version happens only on the media page (section 2), whose token
  therefore also carries the published version.
- Identifiers in examples are illustrative; no real data is shown.

## 1. Web services

Fourteen functions, registered in `db/services.php`. The seven learner
functions are also part of the Moodle app's service
(`MOODLE_OFFICIAL_MOBILE_SERVICE`); the seven authoring functions are used by
the editor only. All are callable through AJAX.

| Function | Type | Capability | Moodle app |
|---|---|---|---|
| [`mod_elang_get_attempt_exercise`](#mod_elang_get_attempt_exercise) | read | `mod/elang:attempt` | yes |
| [`mod_elang_get_attempt_cues`](#mod_elang_get_attempt_cues) | read | `mod/elang:attempt` | yes |
| [`mod_elang_get_attempt_state`](#mod_elang_get_attempt_state) | read | `mod/elang:attempt` | yes |
| [`mod_elang_start_attempt`](#mod_elang_start_attempt) | write | `mod/elang:attempt` | yes |
| [`mod_elang_submit_response`](#mod_elang_submit_response) | write | `mod/elang:attempt` | yes |
| [`mod_elang_request_hint`](#mod_elang_request_hint) | write | `mod/elang:attempt` | yes |
| [`mod_elang_finish_attempt`](#mod_elang_finish_attempt) | write | `mod/elang:attempt` | yes |
| [`mod_elang_save_draft_cues`](#mod_elang_save_draft_cues) | write | `mod/elang:manage` | no |
| [`mod_elang_save_draft_version`](#mod_elang_save_draft_version) | write | `mod/elang:manage` | no |
| [`mod_elang_publish_version`](#mod_elang_publish_version) | write | `mod/elang:manage` | no |
| [`mod_elang_get_version_content`](#mod_elang_get_version_content) | read | `mod/elang:manage` | no |
| [`mod_elang_preview_import`](#mod_elang_preview_import) | read | `mod/elang:manage` | no |
| [`mod_elang_generate_rule_gaps`](#mod_elang_generate_rule_gaps) | read | `mod/elang:manage` | no |
| [`mod_elang_set_draft_media`](#mod_elang_set_draft_media) | write | `mod/elang:manage` | no |

Object-level rules that the tables below cannot show:

- **Learner functions** act only on the caller's own attempt, pinned to a
  non-draft version of the attempt's own activity (`error_noaccesstoattempt`
  otherwise) and, for writes, only on an attempt in progress. Cues are returned from the version the attempt is pinned to, with
  the solutions masked out of the transcript; a solution is never part of a
  learner response unless a hint level reveals it deliberately.
- **Authoring functions** act only on versions of the activity named by the
  call. `save_draft_version` and `save_draft_cues` write to the activity's
  draft and carry an expected revision; a stale revision is rejected rather
  than overwritten. Saving a regular-expression answer through either of them
  additionally requires `mod/elang:useregex`. Both check the content against
  the storable rules before anything is removed; `save_draft_cues` also checks
  the resulting cue and gap counts of the whole draft. `set_draft_media` and
  `publish_version` act on the draft named in the call and, since 2026120804,
  **require** the draft revision the caller saw (#43): every change — cues,
  gaps, medium — bumps that one revision, so a medium never changes under an
  editor and a publish confirms exactly the content and medium the publisher
  saw; a stale revision is refused (`error_draftrevisionmismatch`), a negative
  one cannot skip the check. Publishing always validates (storable,
  publishable, media) and has no way to skip that.
  The authorization of every function, row by row, is
  [authorization-matrix.md](authorization-matrix.md).
- **Concurrency.** Every learner write takes one lock per learner and activity
  ([concurrency.md](concurrency.md)); a different answer sent with a stale
  `expectedtries` is refused with `error_staleattemptstate` rather than given
  another answer's stored outcome.

### `mod_elang_get_attempt_exercise`

Return the attempt version shape: counts and identifiers, no content or solutions.

- Class: `\mod_elang\external\get_attempt_exercise`
- Type: read · AJAX: yes · Moodle app (mobile service): yes
- Capability checked: `mod/elang:attempt` in the activity's module context (`validate_context()` + `require_capability()`)

**Parameters**

| Field | Type | Presence | Meaning |
|---|---|---|---|
| `attemptid` | int | required | Id of the in-progress attempt to read |

**Returns**

| Field | Type | Presence | Meaning |
|---|---|---|---|
| `attemptid` | int | required | Attempt id |
| `elangid` | int | required | Activity instance id |
| `versionid` | int | required | Id of the version this attempt is pinned to |
| `language` | string (raw) | required | The activity's language/script code |
| `totalcues` | int | required | Total number of cues in the attempted version |
| `totalgaps` | int | required | Total number of gaps in the attempted version |
| `contenthash` | string (raw) | required | Content hash of the attempted version, usable as a client-side cache key |
| `media` | object | required |  |
| `media.kind` | string (letters) | required | Media kind: file, url, provider, or empty if none |
| `media.provider` | string (a-z0-9_-) | required | Provider name when kind=provider, else empty |
| `media.providerref` | string (raw) | required | Provider video reference when kind=provider, else empty |
| `media.requiresconsent` | bool | required | Whether the player must obtain the learner's agreement before embedding the provider frame |
| `media.url` | string (raw) | required | Direct media URL when kind=url, else empty |
| `media.mimetype` | string (raw) | required | MIME type hint for the medium, or empty if unknown |
| `media.duration` | int | required | Media duration in seconds, or 0 if unknown |
| `media.files` | list | required | Media files when kind=file (several encodings possible), otherwise empty |
| `media.files[]` | object | required |  |
| `media.files[].url` | string (raw) | required | pluginfile URL of a media file |
| `media.files[].filename` | string (raw) | required | File name |
| `media.files[].mimetype` | string (raw) | required | File MIME type |
| `media.posterurl` | string (raw) | required | pluginfile URL of the poster image, or empty |
| `playback` | object | required |  |
| `playback.subtitleposition` | string (letters) | required | Subtitle position the activity is set to: below, overlaybottom or overlaytop |
| `playback.cuepausemode` | string (letters) | required | Cue boundary behaviour the activity is set to: auto, stop or nostop |
| `playback.effectivesubtitleposition` | string (letters) | required | Subtitle position to render, after degrading what this medium cannot honour |
| `playback.effectivecuepausemode` | string (letters) | required | Cue boundary behaviour to apply, after degrading what this medium cannot honour |
| `outdated` | bool | optional, default `false` | Whether the exercise has a newer published version than this attempt is pinned to |
| `specialcharacters` | list | optional, default `[]` | Special characters for the exercise language, for the answer input bar |
| `specialcharacters[]` | string (raw) | required | A special character the answer bar offers |

### `mod_elang_get_attempt_cues`

Return a page of cues and gaps for the attempt's pinned version, transcript solution-masked.

- Class: `\mod_elang\external\get_attempt_cues`
- Type: read · AJAX: yes · Moodle app (mobile service): yes
- Capability checked: `mod/elang:attempt` in the activity's module context (`validate_context()` + `require_capability()`)

**Parameters**

| Field | Type | Presence | Meaning |
|---|---|---|---|
| `attemptid` | int | required | Id of the in-progress attempt to read |
| `offset` | int | optional, default `0` | Number of cues to skip, ordered by sortorder |
| `limit` | int | optional, default `50` | Maximum number of cues to return (capped at 200) |

**Returns**

| Field | Type | Presence | Meaning |
|---|---|---|---|
| `cues` | list | required |  |
| `cues[]` | object | required |  |
| `cues[].id` | int | required | Cue id |
| `cues[].cuekey` | string (raw) | required | Version-stable cue key |
| `cues[].sortorder` | int | required | Sort order within the version |
| `cues[].starttime` | int | required | Start time in milliseconds |
| `cues[].endtime` | int | required | End time in milliseconds |
| `cues[].transcript` | string (raw) | required | Transcript with every gap range replaced by a {{gap:<gapkey>}} token — never contains solution text |
| `cues[].transcriptformat` | int | required | Moodle text format constant for the transcript |
| `cues[].gaps` | list | required |  |
| `cues[].gaps[]` | object | required |  |
| `cues[].gaps[].id` | int | required | Gap id |
| `cues[].gaps[].gapkey` | string (raw) | required | Version-stable gap key, matches the transcript token |
| `cues[].gaps[].sortorder` | int | required | Sort order within the cue |
| `cues[].gaps[].gradingalgorithm` | string (letters) | required | exact or wordrecognized |
| `cues[].gaps[].maxlength` | int | required | Per-gap response length override, or 0 if unset |
| `cues[].gaps[].linkurl` | string (URL) | required | Optional http(s) link URL associated with the gap, or empty if unset or unsafe |
| `totalcues` | int | required | Total number of cues in the version, independent of pagination |
| `offset` | int | required | The offset that was applied |
| `limit` | int | required | The limit that was applied |

### `mod_elang_get_attempt_state`

Return an attempt's aggregate counters and per-gap response state.

- Class: `\mod_elang\external\get_attempt_state`
- Type: read · AJAX: yes · Moodle app (mobile service): yes
- Capability checked: `mod/elang:attempt` in the activity's module context (`validate_context()` + `require_capability()`)

**Parameters**

| Field | Type | Presence | Meaning |
|---|---|---|---|
| `attemptid` | int | required | Attempt id |

**Returns**

| Field | Type | Presence | Meaning |
|---|---|---|---|
| `attemptid` | int | required | Attempt id |
| `state` | string (letters) | required | Attempt state: inprogress, finished or abandoned |
| `totalgaps` | int | required | Total number of gaps in the attempted version |
| `answeredgaps` | int | required | Number of gaps answered so far |
| `exactgaps` | int | required | Number of gaps answered exactly |
| `correctgaps` | int | required | Number of gaps accepted as correct |
| `hintedgaps` | int | required | Number of gaps for which a hint was used |
| `score` | float | required | Current attempt score as a fraction of total gaps |
| `responses` | list | required |  |
| `responses[]` | object | required |  |
| `responses[].gapid` | int | required | Gap id |
| `responses[].responsetext` | string (raw) | required | The learner's own previously submitted text for this gap |
| `responses[].resultstate` | string (letters) | required | exact, wordrecognized, incorrect or empty |
| `responses[].accepted` | bool | required | Whether the response was accepted as correct |
| `responses[].tries` | int | required | How many times this gap has been answered |
| `responses[].hintlevel` | int | required | Current hint level used for this gap |

### `mod_elang_start_attempt`

Start or resume the current user's in-progress attempt at a language exercise.

- Class: `\mod_elang\external\start_attempt`
- Type: write · AJAX: yes · Moodle app (mobile service): yes
- Capability checked: `mod/elang:attempt` in the activity's module context (`validate_context()` + `require_capability()`)

**Parameters**

| Field | Type | Presence | Meaning |
|---|---|---|---|
| `cmid` | int | required | Course module id of the elang activity |

**Returns**

| Field | Type | Presence | Meaning |
|---|---|---|---|
| `attemptid` | int | required | Attempt id |
| `versionid` | int | required | Id of the exercise version being attempted |
| `state` | string (letters) | required | Attempt state: inprogress, finished or abandoned |
| `attemptnumber` | int | required | Sequential attempt number for this user and activity |
| `totalgaps` | int | required | Total number of gaps in the attempted version |
| `answeredgaps` | int | required | Number of gaps answered so far |

**Errors**: `error_nopublishedversion`; `error_attemptlimitreached` when the activity's *Attempts allowed* are used up and no attempt is in progress (resuming an open attempt is always possible).

### `mod_elang_submit_response`

Submit a response to one gap within an in-progress attempt.

- Class: `\mod_elang\external\submit_response`
- Type: write · AJAX: yes · Moodle app (mobile service): yes
- Capability checked: `mod/elang:attempt` in the activity's module context (`validate_context()` + `require_capability()`)

**Parameters**

| Field | Type | Presence | Meaning |
|---|---|---|---|
| `attemptid` | int | required | Attempt id |
| `gapid` | int | required | Gap id being answered |
| `responsetext` | string (raw) | required | The learner's raw response |
| `expectedtries` | int | optional, default `-1` | The tries count the caller last saw for this gap, for idempotent retries; -1 (default) submits unconditionally |

**Returns**

| Field | Type | Presence | Meaning |
|---|---|---|---|
| `resultstate` | string (letters) | required | exact, wordrecognized, incorrect or empty |
| `accepted` | bool | required | Whether the response counts as correct for this gap |
| `answeredgaps` | int | required | Updated count of answered gaps in this attempt |
| `correctgaps` | int | required | Updated count of accepted-correct gaps in this attempt |
| `exactgaps` | int | required | Updated count of exactly-solved gaps in this attempt |
| `score` | float | required | Updated attempt score as a fraction of total gaps |

### `mod_elang_request_hint`

Reveal the next hint level for a gap within an in-progress attempt.

- Class: `\mod_elang\external\request_hint`
- Type: write · AJAX: yes · Moodle app (mobile service): yes
- Capability checked: `mod/elang:attempt` in the activity's module context (`validate_context()` + `require_capability()`)

**Parameters**

| Field | Type | Presence | Meaning |
|---|---|---|---|
| `attemptid` | int | required | Attempt id |
| `gapid` | int | required | Gap id to request a hint for |
| `expectedlevel` | int | optional, default `-1` | The hint level the caller last saw revealed for this gap, for idempotent retries; -1 (default) reveals unconditionally |

**Returns**

| Field | Type | Presence | Meaning |
|---|---|---|---|
| `level` | int | required | The hint level just revealed |
| `hinttype` | string (letters) | required | text, firstletter, wordlength, partial, solution or translation |
| `hinttext` | string (raw) | required | The hint content for this level |
| `penalty` | float | required | Fraction of this gap's point value given up by having revealed hints up to this level |
| `hintedgaps` | int | required | Updated count of gaps for which a hint has been used in this attempt |
| `score` | float | required | Updated attempt score, reflecting this and any other hint penalty |

### `mod_elang_finish_attempt`

Finish an in-progress attempt.

- Class: `\mod_elang\external\finish_attempt`
- Type: write · AJAX: yes · Moodle app (mobile service): yes
- Capability checked: `mod/elang:attempt` in the activity's module context (`validate_context()` + `require_capability()`)

**Parameters**

| Field | Type | Presence | Meaning |
|---|---|---|---|
| `attemptid` | int | required | Attempt id |

**Returns**

| Field | Type | Presence | Meaning |
|---|---|---|---|
| `attemptid` | int | required | Attempt id |
| `state` | string (letters) | required | Attempt state after finishing |
| `correctgaps` | int | required | Number of gaps accepted as correct |
| `totalgaps` | int | required | Total number of gaps in the attempted version |
| `score` | float | required | Final attempt score as a fraction of total gaps |
| `timefinish` | int | required | Unix timestamp the attempt was finished |

### `mod_elang_save_draft_cues`

Save some of a draft version's cues and leave the rest untouched.

- Class: `\mod_elang\external\save_draft_cues`
- Type: write · AJAX: yes · Moodle app (mobile service): no
- Capability checked: `mod/elang:manage` in the activity's module context (`validate_context()` + `require_capability()`)

**Parameters**

| Field | Type | Presence | Meaning |
|---|---|---|---|
| `versionid` | int | required | Id of the draft version to write to |
| `expectedrevision` | int | required | The revision the caller last saw for this draft (0 or more, as returned by the server), for optimistic concurrency; refused with error_draftrevisionmismatch if it has moved on |
| `cues` | list | required | The cues to insert or replace. Cues not listed here are left untouched |
| `cues[]` | object | required |  |
| `cues[].cuekey` | string (a-z0-9_-) | required | Version-stable cue key |
| `cues[].sortorder` | int | required | Sort order within the version |
| `cues[].starttime` | int | required | Start time in milliseconds |
| `cues[].endtime` | int | required | End time in milliseconds |
| `cues[].transcript` | string (raw) | required | Transcript text for the cue |
| `cues[].transcriptformat` | int | required | Moodle text format constant for the transcript |
| `cues[].gaps` | list | optional, default `[]` | Gaps within the cue |
| `cues[].gaps[]` | object | required |  |
| `cues[].gaps[].gapkey` | string (a-z0-9_-) | required | Version-stable gap key |
| `cues[].gaps[].sortorder` | int | required | Sort order within the cue |
| `cues[].gaps[].charstart` | int | required | Character offset of the gap within the transcript |
| `cues[].gaps[].charlength` | int | required | Character length of the gap |
| `cues[].gaps[].solution` | string (raw) | required | Primary model answer |
| `cues[].gaps[].gradingalgorithm` | string (letters) | required | exact or wordrecognized |
| `cues[].gaps[].maxlength` | int | optional, default `0` | Per-gap response length override, 0 for none |
| `cues[].gaps[].linkurl` | string (URL) | optional, default `""` | Optional supplementary link, empty for none |
| `cues[].gaps[].answers` | list | optional, default `[]` | Accepted answer variants |
| `cues[].gaps[].answers[]` | object | required |  |
| `cues[].gaps[].answers[].sortorder` | int | required | Sort order within the gap |
| `cues[].gaps[].answers[].answer` | string (raw) | required | Accepted answer variant |
| `cues[].gaps[].answers[].isregex` | int | required | 1 if the variant is a regular expression, otherwise 0 |
| `cues[].gaps[].hints` | list | optional, default `[]` | Graded hints |
| `cues[].gaps[].hints[]` | object | required |  |
| `cues[].gaps[].hints[].level` | int | required | Hint level, counting up from 1 |
| `cues[].gaps[].hints[].hinttype` | string (letters) | required | Hint type, e.g. text, firstletter, wordlength |
| `cues[].gaps[].hints[].hinttext` | string (raw) | optional, default `""` | Hint text shown to the learner |
| `cues[].gaps[].hints[].penalty` | float | required | Score penalty applied when this hint is revealed |
| `removedcuekeys` | list | optional, default `[]` | Cue keys to delete. Deletion is explicit here: leaving a cue out of "cues" does not remove it |
| `removedcuekeys[]` | raw_trimmed | required | A cue key to delete from the draft |

**Returns**

| Field | Type | Presence | Meaning |
|---|---|---|---|
| `versionid` | int | required | Id of the saved draft version |
| `revision` | int | required | The draft revision after this save |

### `mod_elang_save_draft_version`

Overwrite a draft version's content with the editor's current state.

- Class: `\mod_elang\external\save_draft_version`
- Type: write · AJAX: yes · Moodle app (mobile service): no
- Capability checked: `mod/elang:manage` in the activity's module context (`validate_context()` + `require_capability()`)

**Parameters**

| Field | Type | Presence | Meaning |
|---|---|---|---|
| `versionid` | int | required | Id of the draft version to overwrite |
| `expectedrevision` | int | required | The revision the caller last saw for this draft (0 or more, as returned by the server), for optimistic concurrency; refused with error_draftrevisionmismatch if it has moved on |
| `cues` | list | required | The draft's full cue list |
| `cues[]` | object | required |  |
| `cues[].cuekey` | string (a-z0-9_-) | required | Version-stable cue key |
| `cues[].sortorder` | int | required | Sort order within the version |
| `cues[].starttime` | int | required | Start time in milliseconds |
| `cues[].endtime` | int | required | End time in milliseconds |
| `cues[].transcript` | string (raw) | required | Transcript text for the cue |
| `cues[].transcriptformat` | int | required | Moodle text format constant for the transcript |
| `cues[].gaps` | list | optional, default `[]` | Gaps within the cue |
| `cues[].gaps[]` | object | required |  |
| `cues[].gaps[].gapkey` | string (a-z0-9_-) | required | Version-stable gap key |
| `cues[].gaps[].sortorder` | int | required | Sort order within the cue |
| `cues[].gaps[].charstart` | int | required | Character offset of the gap within the transcript |
| `cues[].gaps[].charlength` | int | required | Character length of the gap |
| `cues[].gaps[].solution` | string (raw) | required | Primary model answer |
| `cues[].gaps[].gradingalgorithm` | string (letters) | required | exact or wordrecognized |
| `cues[].gaps[].maxlength` | int | optional, default `0` | Per-gap response length override, 0 for none |
| `cues[].gaps[].linkurl` | string (URL) | optional, default `""` | Optional supplementary link, empty for none |
| `cues[].gaps[].answers` | list | optional, default `[]` | Accepted answer variants |
| `cues[].gaps[].answers[]` | object | required |  |
| `cues[].gaps[].answers[].sortorder` | int | required | Sort order within the gap |
| `cues[].gaps[].answers[].answer` | string (raw) | required | Accepted answer variant |
| `cues[].gaps[].answers[].isregex` | int | required | 1 if the variant is a regular expression, otherwise 0 |
| `cues[].gaps[].hints` | list | optional, default `[]` | Graded hints |
| `cues[].gaps[].hints[]` | object | required |  |
| `cues[].gaps[].hints[].level` | int | required | Hint level, counting up from 1 |
| `cues[].gaps[].hints[].hinttype` | string (letters) | required | Hint type, e.g. text, firstletter, wordlength |
| `cues[].gaps[].hints[].hinttext` | string (raw) | optional, default `""` | Hint text shown to the learner |
| `cues[].gaps[].hints[].penalty` | float | required | Score penalty applied when this hint is revealed |

**Returns**

| Field | Type | Presence | Meaning |
|---|---|---|---|
| `versionid` | int | required | Id of the saved draft version |
| `revision` | int | required | The draft revision after this save |

### `mod_elang_publish_version`

Validate and publish a draft version.

- Class: `\mod_elang\external\publish_version`
- Type: write · AJAX: yes · Moodle app (mobile service): no
- Capability checked: `mod/elang:manage` in the activity's module context (`validate_context()` + `require_capability()`)

**Parameters**

| Field | Type | Presence | Meaning |
|---|---|---|---|
| `versionid` | int | required | Id of the draft version to publish |
| `expectedrevision` | int | required | Draft revision the publisher confirms (0 or more, as returned by the server); refused with error_draftrevisionmismatch if it has moved on |

**Returns**

| Field | Type | Presence | Meaning |
|---|---|---|---|
| `versionid` | int | required | Id of the now-published version |
| `versionnumber` | int | required | Sequential version number within the activity |
| `status` | string (letters) | required | Version status, published on success |

Refusals: `error_versionnotpublishable` with the list of problems (no cues, a
gap outside its transcript, cues out of time order, hint levels with holes, …),
a content error from [content-limits.md](content-limits.md), or a media error
from [media-policy.md](media-policy.md). A refused publish leaves the draft a
draft and the activity on the version it had.

### `mod_elang_get_version_content`

Read a version's full authoring content, including solutions.

- Class: `\mod_elang\external\get_version_content`
- Type: read · AJAX: yes · Moodle app (mobile service): no
- Capability checked: `mod/elang:manage` in the activity's module context (`validate_context()` + `require_capability()`)

**Parameters**

| Field | Type | Presence | Meaning |
|---|---|---|---|
| `versionid` | int | required | Id of the version to read |

**Returns**

| Field | Type | Presence | Meaning |
|---|---|---|---|
| `versionid` | int | required | Id of the version |
| `versionnumber` | int | required | Sequential version number within the activity |
| `status` | string (letters) | required | draft, published or archived |
| `revision` | int | required | Per-version content revision counter |
| `language` | string (raw) | required | Content language/script code used for grading |
| `jarothreshold` | float | required | Jaro similarity threshold used by the wordrecognized algorithm |
| `mediakind` | string (letters) | required | file, url or provider, empty when the version has no medium |
| `mediaurl` | string (raw) | required | Direct media URL when mediakind is url, empty otherwise |
| `mediaprovider` | string (raw) | required | External provider name when mediakind is provider, empty otherwise |
| `mediaproviderref` | string (raw) | required | Provider-specific reference, empty otherwise |
| `mediamime` | string (raw) | required | Optional MIME type hint for the medium, empty if unknown |
| `mediaduration` | int | required | Optional media duration in whole seconds, 0 if unknown |
| `mediafilename` | string (raw) | required | Media file name when kind is file, empty otherwise |
| `mediafileurl` | string (raw) | required | Media file URL when kind is file, empty otherwise |
| `posterfilename` | string (raw) | required | Poster file name when present, empty otherwise |
| `posterfileurl` | string (raw) | required | Poster file URL when present, empty otherwise |
| `mediaproviders` | list | optional, default `[]` | The curated media providers the player can embed |
| `mediaproviders[]` | object | required |  |
| `mediaproviders[].key` | string (a-z0-9_-) | required | Provider key, e.g. youtube |
| `mediaproviders[].name` | string (raw) | required | Localised provider display name |
| `cues` | list | required | The version's cues, with solutions |
| `cues[]` | object | required |  |
| `cues[].cuekey` | string (a-z0-9_-) | required | Version-stable cue key |
| `cues[].sortorder` | int | required | Sort order within the version |
| `cues[].starttime` | int | required | Start time in milliseconds |
| `cues[].endtime` | int | required | End time in milliseconds |
| `cues[].transcript` | string (raw) | required | Transcript text for the cue |
| `cues[].transcriptformat` | int | required | Moodle text format constant for the transcript |
| `cues[].gaps` | list | optional, default `[]` | Gaps within the cue |
| `cues[].gaps[]` | object | required |  |
| `cues[].gaps[].gapkey` | string (a-z0-9_-) | required | Version-stable gap key |
| `cues[].gaps[].sortorder` | int | required | Sort order within the cue |
| `cues[].gaps[].charstart` | int | required | Character offset of the gap within the transcript |
| `cues[].gaps[].charlength` | int | required | Character length of the gap |
| `cues[].gaps[].solution` | string (raw) | required | Primary model answer |
| `cues[].gaps[].gradingalgorithm` | string (letters) | required | exact or wordrecognized |
| `cues[].gaps[].maxlength` | int | optional, default `0` | Per-gap response length override, 0 for none |
| `cues[].gaps[].linkurl` | string (URL) | optional, default `""` | Optional supplementary link, empty for none |
| `cues[].gaps[].answers` | list | optional, default `[]` | Accepted answer variants |
| `cues[].gaps[].answers[]` | object | required |  |
| `cues[].gaps[].answers[].sortorder` | int | required | Sort order within the gap |
| `cues[].gaps[].answers[].answer` | string (raw) | required | Accepted answer variant |
| `cues[].gaps[].answers[].isregex` | int | required | 1 if the variant is a regular expression, otherwise 0 |
| `cues[].gaps[].hints` | list | optional, default `[]` | Graded hints |
| `cues[].gaps[].hints[]` | object | required |  |
| `cues[].gaps[].hints[].level` | int | required | Hint level, counting up from 1 |
| `cues[].gaps[].hints[].hinttype` | string (letters) | required | Hint type, e.g. text, firstletter, wordlength |
| `cues[].gaps[].hints[].hinttext` | string (raw) | optional, default `""` | Hint text shown to the learner |
| `cues[].gaps[].hints[].penalty` | float | required | Score penalty applied when this hint is revealed |

### `mod_elang_preview_import`

Parse a WebVTT or SubRip subtitle file into cue segments for the editor.

- Class: `\mod_elang\external\preview_import`
- Type: read · AJAX: yes · Moodle app (mobile service): no
- Capability checked: `mod/elang:manage` in the activity's module context (`validate_context()` + `require_capability()`)

**Parameters**

| Field | Type | Presence | Meaning |
|---|---|---|---|
| `versionid` | int | required | Id of the draft version being edited, for authorisation |
| `subtitles` | string (raw) | required | Raw WebVTT or SubRip file content |
| `parsegaps` | bool | optional, default `false` | When true, mod_elang 1.x inline gap markers ([word] with help, {word} without) are stripped from each transcript and returned as gaps instead of being kept as literal text |

**Returns**

| Field | Type | Presence | Meaning |
|---|---|---|---|
| `cues` | list | required | The parsed cues, in file order |
| `cues[]` | object | required |  |
| `cues[].sortorder` | int | required | Sort order within the version |
| `cues[].starttime` | int | required | Start time in milliseconds |
| `cues[].endtime` | int | required | End time in milliseconds |
| `cues[].transcript` | string (raw) | required | Transcript text parsed from the cue |
| `cues[].transcriptformat` | int | required | Moodle text format constant, always plain text |
| `cues[].gaps` | list | optional, default `[]` | Gaps recognised from V1 inline markers; empty unless parsegaps was set |
| `cues[].gaps[]` | object | required |  |
| `cues[].gaps[].charstart` | int | required | Codepoint offset of the gap in the cleaned transcript |
| `cues[].gaps[].charlength` | int | required | Codepoint length of the gap |
| `cues[].gaps[].solution` | string (raw) | required | Solution text found inside the marker |
| `cues[].gaps[].hintsallowed` | bool | required | True for a [help-allowed] marker, false for {no-help} |
| `cuecount` | int | required | Number of cues parsed |
| `warnings` | list | optional, default `[]` | Non-fatal problems that caused a block to be skipped |
| `warnings[]` | string (raw) | required | A non-fatal parse warning |

### `mod_elang_generate_rule_gaps`

Generate gap definitions from a rule (a word list or every nth word) for the editor.

- Class: `\mod_elang\external\generate_rule_gaps`
- Type: read · AJAX: yes · Moodle app (mobile service): no
- Capability checked: `mod/elang:manage` in the activity's module context (`validate_context()` + `require_capability()`)

**Parameters**

| Field | Type | Presence | Meaning |
|---|---|---|---|
| `versionid` | int | required | Id of the draft version being edited, for authorisation |
| `transcript` | string (raw) | required | The transcript to generate gaps from |
| `rule` | object | required | The gap-generation rule |
| `rule.type` | string (letters) | required | Rule type: "words" or "everynth" |
| `rule.words` | list | optional, default `[]` | Target words for the "words" rule |
| `rule.words[]` | string (text) | required | A word to blank out |
| `rule.n` | int | optional, default `1` | Interval for the "everynth" rule |
| `rule.offset` | int | optional, default `0` | Zero-based start index for "everynth" |
| `rule.casesensitive` | bool | optional, default `false` | Whether word matching is case sensitive |

**Returns**

| Field | Type | Presence | Meaning |
|---|---|---|---|
| `gaps` | list | required | The generated gaps, in transcript order |
| `gaps[]` | object | required |  |
| `gaps[].charstart` | int | required | Codepoint offset of the gap in the transcript |
| `gaps[].charlength` | int | required | Codepoint length of the gap |
| `gaps[].solution` | string (raw) | required | The word blanked out |

### `mod_elang_set_draft_media`

Set a draft version's medium: an uploaded file, a url, a provider, or none.

- Class: `\mod_elang\external\set_draft_media`
- Type: write · AJAX: yes · Moodle app (mobile service): no
- Capability checked: `mod/elang:manage` in the activity's module context (`validate_context()` + `require_capability()`)

**Parameters**

| Field | Type | Presence | Meaning |
|---|---|---|---|
| `versionid` | int | required | Id of the draft version to set the medium on |
| `expectedrevision` | int | required | Draft revision the caller last saw (0 or more, as returned by the server); refused with error_draftrevisionmismatch if it has moved on |
| `kind` | string (letters) | required | file, url, provider, or empty for no medium |
| `url` | string (URL) | optional, default `""` | Direct media URL when kind is url |
| `provider` | string (a-z0-9_-) | optional, default `""` | Provider name when kind is provider |
| `providerref` | string (raw) | optional, default `""` | Provider-specific reference when kind is provider |
| `mime` | string (no tags) | optional, default `""` | Optional MIME type hint for the medium |
| `duration` | int | optional, default `0` | Optional media duration in whole seconds, 0 if unknown |
| `files` | object | optional, default `[]` | The prepared draft file areas when kind is file |
| `files.mediadraftitemid` | int | optional, default `0` | Draft file area id holding the uploaded media file when kind is file |
| `files.posterdraftitemid` | int | optional, default `0` | Draft file area id holding the uploaded poster image when kind is file |

**Returns**

| Field | Type | Presence | Meaning |
|---|---|---|---|
| `versionid` | int | required | Id of the draft version |
| `revision` | int | required | The draft revision after the change |
| `mediakind` | string (letters) | required | file, url, provider, or empty for no medium |
| `mediaurl` | string (raw) | required | Direct media URL, empty unless kind is url |
| `mediaprovider` | string (raw) | required | Provider name, empty unless kind is provider |
| `mediaproviderref` | string (raw) | required | Provider reference, empty unless kind is provider |
| `mediamime` | string (raw) | required | MIME type hint, empty if unset |
| `mediaduration` | int | required | Media duration in whole seconds, 0 if unknown |

Constraints ([media-policy.md](media-policy.md)): `url` must be an absolute
`http(s)` address with a host, no credentials, at most 2048 characters;
`provider` must be on the allowlist and `providerref` is stored normalised;
`mime` is a hint for `url` media only (an `audio/*` or `video/*` type) — for
file media the type is read from the uploaded bytes; `duration` 0–86 400.
`files.mediadraftitemid`/`files.posterdraftitemid` (grouped since 2026120804) are read from the caller's own draft
area only, may hold at most one file each, within the course upload limit, and
must be audio/video respectively a JPEG, PNG, GIF or WebP image. Errors:
`error_invalidmediakind`, `error_invalidsourceurl`, `error_unknownmediaprovider`,
`error_invalidproviderref`, `error_invalidmediamime`, `error_invalidmediaduration`,
`error_invalidmediafile`, `error_invalidposterfile`, `error_toomanymediafiles`,
`error_mediafiletoolarge`; nothing is stored when one is raised.

## 2. Pages

The activity pages take the course module id as `id` (`PARAM_INT`,
required) and call `require_login()` with the course and course module. Two pages differ:
`index.php` takes the **course** id and calls `require_course_login()`;
`admin_migrate_v1.php` takes no id at all and is an admin page
(`admin_externalpage_setup()`, which requires `moodle/site:config`).

| Page | Capability | Further parameters | What it does |
|---|---|---|---|
| `/mod/elang/index.php` | course access (`require_course_login`) | `id` = **course** id | Lists the course's eLang activities. Read only. |
| `/mod/elang/view.php` | `mod/elang:view` | — | Learner player. Read only; attempts are started and written through the web services above. |
| `/mod/elang/edit.php` | `mod/elang:manage` | `createdraft` (bool, POST only, with `sesskey`) | Authoring editor (React). Content is read and saved through the authoring web services. Opening the page changes nothing: without a draft it offers a *Create a new draft* button, whose POST creates the draft (a copy of the published version). A GET with `createdraft` is refused (`error_postrequired`). |
| `/mod/elang/media.php` | `mod/elang:manage` | form fields of the media form, including the hidden token of the state the form was shown for (#43): `versionid` (the draft, 0 for none) and `revision` (its revision, 0 without a draft) since 2026120804, `publishedid` (the published version, 0 for none) since 2026120805. All three must be present and plain non-negative integers (`media_form::submitted_token()`); they are compared under the activity lock by `version_manager::set_activity_media()` | Sets the draft's medium: uploaded file, direct URL, or provider reference (YouTube, Vimeo), under the media policy. Opening the page changes no activity data (it only prepares the user's own temporary file-picker area); saving — a POST with a valid `sesskey`, checked by the Moodle form — creates the draft if there is none. A form shown for another draft, an older revision or another published version — including a form shown without a draft after someone else opened, changed and published a draft in the meantime — writes nothing and takes over none of its uploads (`error_draftchanged` / `error_draftrevisionmismatch` inside); the page reloads with the message `error_mediaformstale`. A missing, negative or non-numeric token is refused the same way. |
| `/mod/elang/report.php` | `mod/elang:viewreports` | `attemptid` (int), `page` (int), `fuser` (int, person filter), `fstate` (`inprogress`, `finished` or `abandoned`; anything else is ignored), `ffrom`, `fto` (timestamps), `fattempt` (int), `tsort` (whitelisted column key), `tdir` (`ASC`/`DESC`), `dataformat` (export, see §4), `action=delete` with `attemptid`, `confirm`, `sesskey` | Attempt overview, attempt detail, export, delete. Every list, count, total, person filter, export and detail is limited to the groups the viewer may see (`report_scope`); in separate-groups mode a viewer without a group sees nobody. Export needs `mod/elang:exportreports`. Delete needs `mod/elang:deleteattempts` and a **POST** with `confirm=1` and a valid `sesskey` in the body; a GET only shows the confirmation page, and a GET carrying `confirm` is refused (`error_postrequired`). The gradebook is updated inside the learner lock. |
| `/mod/elang/transcript.php` | `mod/elang:exporttranscript` (page entry, for everyone) | `format` (`pdf`, `txt`, `docx`, `odt`; anything else shows the page), `solution` (bool) | Transcript download, see §4. |
| `/mod/elang/admin_migrate_v1.php` | site administration (`moodle/site:config` via `admin_externalpage_setup`) | `action` (`migrate`, `verify`, `approve`, `decommission`, `revokedecommission`), `elangid` (int), `digest` (the reviewed digest, with `approve`), `acceptfindings` (bool, with `approve`), `confirm` (bool), `sesskey` | Version 1.x data: start the migration, verify a migrated activity, approve exactly the reviewed state (stale or never reviewed digests are refused, differences need `acceptfindings`), approve or withdraw the removal of the legacy data. Approving the removal records a decision only; the next plugin upgrade carries it out (`docs/dev/v1-legacy-exit.md`). Every action is POST only with a valid `sesskey` in the body (`error_postrequired` otherwise); GET shows the overview and the confirmation page. Native version 2 activities are refused (`error_v1notmigrated`). |

Site settings (`settings.php`): `mod_elang/allowedlanguages` (which exercise
languages authors may choose) and `mod_elang/providerconsent` (whether the
player asks for consent before contacting a video provider).

## 3. Files

Served by `mod_elang_pluginfile()` (`lib.php`) under
`/pluginfile.php/<contextid>/mod_elang/<filearea>/<versionid>/<path>/<filename>`.

| File area | Item id | Contents |
|---|---|---|
| `media` | version id | The version's uploaded audio/video file(s) |
| `poster` | version id | The version's poster image |

Rules: module context only; `require_login` and `mod/elang:view`; the version
must belong to this activity. Learners receive only the published version's
files or those of an archived version their own attempt is pinned to; draft
files are served to managers only. Only audio and video leave the
`media` area and only JPEG, PNG, GIF or WebP images the `poster` area; anything
else (HTML, SVG, script) is never served. Any other area, version, path or type
returns "not found". Files are immutable per version and sent with a one-day
cache lifetime.

## 4. Exports

### Attempt report (`report.php?dataformat=…`)

Formats: Moodle's data formats as installed — normally `csv`, `excel`
(XLSX), `ods`, `json`, `html`, `pdf`. Streamed through
`\core\dataformat::download_data()`; one row per attempt, in the order and
with the filters of the overview.

| Column | Content |
|---|---|
| `user` | Learner's full name (the user id if the account no longer exists) |
| `attemptnumber` | Attempt number for that learner |
| `state` | `inprogress`, `finished` or `abandoned` |
| `score` | Score 0–1, five decimals |
| `answered`, `correct`, `exact`, `hinted` | Gap counters |
| `finished` | Finish date, empty while in progress |

The export obeys the same group scope as the page. A viewer without any
permitted group gets no file: the request returns to the report, which says
why.

### Transcript (`transcript.php`)

| `format` | Produced by |
|---|---|
| `pdf` | TCPDF (Moodle core) |
| `txt` | plain UTF-8 text |
| `docx` | `\mod_elang\local\export\docx_writer` |
| `odt` | `\mod_elang\local\export\odt_writer` |

`solution=0` delivers the worksheet (gaps masked), `solution=1` the solution.
The transcript is always that of the **currently published** version.

Who may download what (`transcript.php`, `lib.php`):

1. Everyone needs `mod/elang:exporttranscript` to open the page at all — staff
   included; `mod/elang:exportsolution` alone does not get past the page.
2. **Worksheet** (`elang_can_export_worksheet()`): holders of
   `mod/elang:exportsolution` always; everyone else only when the activity's
   *Allow transcript download* setting is on.
3. **Solution** (`elang_can_export_solution()`): holders of
   `mod/elang:exportsolution` always; everyone else depending on the activity's
   *Solution availability*, and only for the published version: `never` — no;
   `always` — yes; `aftersubmission` — once the user has a finished attempt at
   exactly that version, and with *Release the solution after* = the last
   allowed attempt only once every allowed attempt is used and none is in
   progress (`docs/dev/solution-policy.md`).

Refusals: `error_transcriptnotavailable` when neither product is available
or the worksheet is refused, `error_solutionnotavailable` when the solution
is refused. A format other than the four shows the export page instead.

## 5. Command line

Both scripts are Moodle CLI scripts (`CLI_SCRIPT`); they refuse to run from a
web server.

| Script | Options | Effect |
|---|---|---|
| `cli/migrate_v1.php` | `--dry-run` \| `--execute` (exactly one), `--blocksize=<n>` (activities per task run), `--yes` (no prompt), `-h` | Reports or queues the migration of version 1.x activities (adhoc task). |
| `cli/decommission_v1.php` | `--check` \| `--approve` \| `--revoke` (exactly one), `--yes` (with `--approve`), `-h` | Reports what is left and what blocks removing the version 1.x legacy data, records the approval to remove it when nothing does, or withdraws that approval. Drops nothing itself: the next plugin upgrade carries out a recorded approval. |

Exit code 0 on success, non-zero with a message otherwise.

## 6. Moodle core contracts

The plugin implements these core APIs; their contracts are Moodle's.

| API | Where | Notes |
|---|---|---|
| Activity module (`*_add_instance`, `*_update_instance`, `*_delete_instance`, `*_supports`, course module info, reset) | `lib.php` | Standard activity lifecycle and course reset. |
| Gradebook | `lib.php` (`elang_grade_item_update`, `elang_update_grades`) | Point grades and scales; best finished attempt counts. Updated inside the learner lock after a finish or delete. |
| Completion | `classes/completion/custom_completion.php` | Custom completion rules. |
| Course overview | `classes/courseformat/overview.php` | Activity overview in the course. |
| Backup and restore | `backup/moodle2/` | Activity settings and versions; attempts and responses only with user data. Restore fails closed — pointer only from mapping, content/media/regex checks, scales remapped: [restore.md](restore.md). |
| Privacy (GDPR) | `classes/privacy/provider.php` | Exports and deletes attempts and responses per user and per context; declares the third-party video providers. |
| Events | `classes/event/` | `course_module_viewed`, `course_module_instance_list_viewed`, `v1_migration_approved` (a version 1.x migration was approved; module context, `other`: `digest`, `discrepancies`), `v1_decommission_approved` (the removal of the version 1.x legacy data was approved; system context, `other`: `digest`, `orphanrows`). |
| Navigation | `lib.php` (`elang_extend_settings_navigation`) | Activity mode tabs, driven by capabilities. |

## 7. Third-party providers

`mediakind = provider` embeds a YouTube or Vimeo player
(`\mod_elang\local\media\provider_registry`). The plugin stores only the
normalised video id; the server never fetches anything from the provider. The
learner's browser contacts the provider only when the player frame is created,
and — when the site setting asks for consent — only after the learner has
agreed. Details and the privacy reasoning: [provider-embeds.md](provider-embeds.md).
