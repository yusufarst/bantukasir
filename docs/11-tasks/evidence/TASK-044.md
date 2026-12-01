# TASK-044 — Evidence

| | |
| --- | --- |
| Task | [TASK-044](../tasks/TASK-044-integrated-verification.md) — Release candidate and integrated verification; review class V |
| Executor | `bk-executor-high`, Claude Opus 5.5 (`claude-opus-5-5`), effort High (EXECUTION_CONTEXT section 19) |
| Instruction | Continuous execution, D-101 (CE-01); the tick's `RUN start TASK-044`, 30 November 2026 01:21 WIB, after the merge of pull request #71 (D-154); resumed at 02:26 WIB with D-155 (section 13), and at 16:09 WIB under D-156 steps 6 and 7 on the Owner's explicit authorization (section 14); resumed on 1 December 2026 at 14:49 WIB with D-157 (section 15), and at 23:12 WIB with D-158 (section 17) |
| Branch and base | `task/TASK-044-integrated-verification` from `33a1b2e63cdb7859f8ef6eb9d1819464b7f78033`; `develop` at `d8c10ac` merged into it by `1835db0`, and at `a58488f` (D-158) by `ae670af` (EXC-36), every earlier commit kept |
| State | `DONE` recorded in its pull request, in effect at its squash merge with CI green on `develop` (CE-50, CE-61); resumed under D-158 (section 17), whose update of `cross-spawn` to 7.1.2 cured the npm advisory GHSA-ghv9-86vm-4v8m of the fourth stop (section 16), proven by fast run 6; its one review in section 18. D-157 recorded (section 15): the candidate `d8c10ac` tagged `v1.0.0-rc.1`, its digest deployed to staging under STAGING-DEPLOY and the operator's report recorded; the staging checks that D-157 defers are `NOT_RUN` — DEFERRED, carried to PRODUCTION-DEPLOY |

## 1. The candidate (AC-044-04, scope item 1)

| Item | Value | Source |
| --- | --- | --- |
| Commit | `d8c10ac316b09f23151686e130ad9f7ace7efbb9`, the corrected candidate of D-156: `develop` at TASK-052's squash merge (pull request #73). The first draft's `33a1b2e`, the head of `develop` at this Task's start, is superseded; its tag was deferred by D-156 and never pushed | `git rev-parse origin/develop`; `gh pr view 73` |
| Its CI | Run 46382397058, workflow `ci`, push to `develop`, 30 November 2026 15:31 to 16:01 WIB: all eight jobs `PASS` — Command contract (30 min 30 s; `composer test:unit` 1002 tests, `test:race` 144, `npm run test:unit` 675, the browser suite 350 passed in 18.5 min), PostgreSQL (1/4) to (4/4), Image checks, Migration rehearsal, Restore rehearsal | `gh run view 46382397058` |
| Release notes | [`docs/10-release/release-notes/v1.0.0-rc.1.md`](../../10-release/release-notes/v1.0.0-rc.1.md), rewritten for `d8c10ac`: 45 Tasks closed, the `ops/` changes to #72, 22 migrations all `additive`, the four departures corrected | This Task |
| Tag | `v1.0.0-rc.1`, annotated (object `45aade7263801ab600d1655202157a7186129418`) on `d8c10ac316b09f23151686e130ad9f7ace7efbb9`, authorized by the Owner (Q-5, REL-10) and pushed by him as operator; no agent pushed it (CE-01, CE-30). D-155's authorization on `33a1b2e` was never used | `git ls-remote --tags origin`, 1 December 2026 14:51 WIB; D-157 item 1 |
| Release run | 46401586377, `v1.0.0-rc.1 release`, green: "Build, check and publish the release image" in 7 min 38 s | `gh run view 46401586377` |
| Image digest | `sha256:4dd4a3965802320b95ea9e7241ee626e2c9a79edc620ce75c3ad6b5bffc9e518`, by the Owner's report as operator | D-157 item 1 |

## 2. Readings and technical choices

| Reading or choice | Why |
| --- | --- |
| The candidate is a commit of `develop` — `33a1b2e` at the start, `d8c10ac` since D-156 — not a commit that this branch makes | A candidate tag names a commit of `develop` (`check-tag.sh`), and the staging deployment that STAGING-DEPLOY authorizes must happen before this Task is `DONE`, that is before its pull request is merged. So the candidate is `develop` as it stands; this branch adds only tests and documents, none of which the image's build sees (`.dockerignore` excludes `docs` and `tests`, and the image checks refuse a test fixture in the image), so the candidate's image and the code that this branch's tests exercise are the same. From the merge of `develop` at `d8c10ac` (`1835db0`) until the merge of `a58488f` (`ae670af`), `git diff --stat d8c10ac HEAD` named only `docs/` and `tests/` (section 4). Since `ae670af` the branch also holds `develop`'s `package-lock.json` and `Dialog.tsx` of D-158, which are not in the candidate; against `origin/develop` (`a58488f`) the branch still differs only in `docs/` and `tests/` (section 4). So the candidate's image is `d8c10ac`'s, and the pull request's final head runs this branch's tests on `develop`'s code at `a58488f` |
| The suites on the corrected candidate (TS-32) | TASK-052 changed the code of UXP-203, UXP-303, UXP-403 and the shell, so every result of `33a1b2e` that covers that code is invalidated. The candidate's own run 46382397058 runs the whole command contract on `d8c10ac` — UX01, UX02's automated part and every suite TASK-052 touches (RET02, OPEN01, INV03, the shell's frame) among them — so it replaces run 46291686624 as the result of every suite of section 7 (CE-45) |
| The suites' cases | Each suite's cases were built and reviewed by its owning and contributing Tasks (TRACEABILITY section 5) and are in their evidence. This Task proves at the integrated point that every suite, race, guard, threat, requirement, workflow and page of the final point is named by tests that the command contract runs (`tests/Unit/StaticChecks/TraceabilityCoverageTest.php`), and takes the candidate's green run as their result; it did not re-read every case of ACCEPTANCE_SUITES section 4 against the code a second time |
| Staging | No agent reaches staging (EXC-13): the staging part is the operator's, after the Owner's STAGING-DEPLOY; this Task prepares it (section 9) and records the operator's report |
| A defect | Found by this verification, it is fixed by a Task of change control, never here (EXC-82); section 6 lists every carried item with its severity |

## 3. What was built

| Item | Files |
| --- | --- |
| The release notes and their location | `docs/10-release/release-notes/v1.0.0-rc.1.md`; RELEASE_PROCESS section 3, one sentence (contract section 11) |
| TRACEABILITY against the tests (scope item 5): suites, races, guards, threats, requirements, workflows and pages of the final point | `tests/Unit/StaticChecks/TraceabilityCoverageTest.php`, run by `composer test:unit` |
| AUDIT01's real events for four more codes — PRODUCT_EDIT, ADJUSTMENT_CONFIRM, CASH_SESSION_CLOSE, REVERSAL_CONFIRM — through their own Actions (TASK-051 review R-02) | `tests/Feature/Audit/AuditViewsTest.php`, one test |
| THR-11 named by its two cases, the remote URL refused for a photo and a logo (section 5) | `tests/Feature/Catalog/ProductPhotoTest.php`, `tests/Feature/Configuration/ChangeBusinessProfileTest.php`, one comment each |
| TASK-051's merge (CE-50) | `docs/11-tasks/evidence/TASK-051.md` section 15 |
| TASK-052's merge (CE-50; D-156, step 7) | `docs/11-tasks/evidence/TASK-052.md` section 10 |
| `develop` merged into the branch (EXC-36): DECISIONS and OPEN_ITEMS resolved to `develop`'s text, which D-156 records as the same D-155 and a resolved T-48 | `1835db0` |

## 4. Checks

| Check | Where | Date and time (WIB) | Duration | Result |
| --- | --- | --- | --- | --- |
| The command contract and the image checks on the first draft's candidate | CI run 46291686624 on `33a1b2e` | 30 Nov 2026 00:48 | 31 min 16 s (Command contract) | `PASS`; superseded by run 46382397058 for every suite (TS-32, section 2) |
| The command contract and the image checks on the corrected candidate: `composer validate`, `lint`, `analyse`, `test:unit` (1002), `test:race` (144); `npm run lint`, `typecheck`, `test:unit` (675), `build`, `test:e2e` (350 passed: UX01, UX02's automated part, L10N01's browser checks, RET02, OPEN01 and every other browser test); PostgreSQL (1/4) to (4/4) (394, 141, 214 and 310 tests); Image checks; Migration rehearsal; Restore rehearsal | CI run 46382397058 on `d8c10ac` | 30 Nov 2026 15:31 | 30 min 30 s (Command contract); Image checks 5 min 52 s | `PASS` |
| TASK-052's pull request's final head, the same jobs | CI run 46377991477 on `bda4b99` | 30 Nov 2026 14:59 | 29 min 54 s (the run) | `PASS` |
| Publication guard, preview of the working tree | Local, before checkpoint 1 | 30 Nov 2026 01:41 | under 1 min | `PASS`, no candidate |
| Publication guard on checkpoint 1 | Local, `fe50d05` | 30 Nov 2026 01:42 | under 1 min | `PASS`, no candidate |
| Fast run 1: `composer validate`, `lint`, `test:unit` (with `TraceabilityCoverageTest`), `npm run lint`, `typecheck`, `test:unit`, and the targeted files `ProductPhotoTest`, `ChangeBusinessProfileTest` | CI run 46296737856 on `fe50d05` | 30 Nov 2026 01:42 | 8 min 32 s | `PASS` |
| Fast run 1: `composer analyse` | Same | Same | Same | `FAIL`, F-1 |
| Fast run 1: the targeted `AuditViewsTest` | Same | Same | Same | `FAIL`, F-2: 7 of 8 passed |
| Fast run 2, the one targeted retest of F-1 and F-2: every check but the targeted `AuditViewsTest` | CI run 46297909233 on `e1a94144` | 30 Nov 2026 01:54 | 7 min 42 s | `PASS`: F-1 and F-2 cured |
| Fast run 2: the targeted `AuditViewsTest` | Same | Same | Same | `FAIL`, F-3, a new cause behind F-2: 7 of 8 passed |
| Fast run 3, the one targeted retest of F-3: every check of the fast run, the targeted `AuditViewsTest` with the four codes of section 3 among them | CI run 46299175949 on `10f3493` | 30 Nov 2026 02:08 | 11 min 12 s | `PASS`: F-3 cured |
| Locally, PHP | — | — | — | `NOT_RUN`: no PHP outside the containers on this machine (D-108) |
| The whole contract and the image checks on the pull request's final head | — | — | — | `NOT_RUN`, until the pull request (CE-44) |
| Only `docs/` and `tests/` changed against the candidate | Local, `git diff --stat 33a1b2e HEAD` on `10f3493` | 30 Nov 2026 02:20 | under 1 min | `PASS`: 8 files, 4 under `docs/`, 4 under `tests/` |
| The merge of `develop` (EXC-36): two conflicts, DECISIONS and OPEN_ITEMS, resolved to `develop`'s text; afterwards both files equal `develop`'s | Local, `git diff origin/develop` of the two files before `1835db0` | 30 Nov 2026 16:11 | under 1 min | `PASS`: no difference |
| Only `docs/` and `tests/` changed against the corrected candidate | Local, `git diff --stat origin/develop` (`d8c10ac`) on the working tree of the resume's checkpoint | 30 Nov 2026 16:18 | under 1 min | `PASS`: 10 files, 6 under `docs/`, 4 under `tests/` |
| Publication guard, preview of the working tree of the resume's checkpoint | Local | 30 Nov 2026 16:18 | under 1 min | `GUARD PREVIEW PASS`, no candidate |
| Fast run 4, on the merged head: every check of the fast run, `TraceabilityCoverageTest` against D-156's TRACEABILITY and the targeted `AuditViewsTest`, `ProductPhotoTest` and `ChangeBusinessProfileTest` with TASK-052's channel allowlists | CI run 46390564630 on `810eaf2`, the resume's checkpoint | 30 Nov 2026 16:26 | 9 min 33 s | `PASS`: every step; four fast runs of ten |
| Publication guard on the resume's checkpoint | Local, `810eaf2`, 4 commits | 30 Nov 2026 16:19 to 16:25 | about 6 min | `GUARD PASS`, no candidate |
| The tag on `origin` names the candidate | Local, `git ls-remote --tags origin` | 1 Dec 2026 14:51 | under 1 min | `PASS`: `v1.0.0-rc.1` peels to `d8c10ac` |
| The release run of the tag | GitHub, `gh run view 46401586377` (read only) | 1 Dec 2026 14:52 | under 1 min | `PASS`: the one job green in 7 min 38 s |
| The staging part: RB-14 E.1 to E.11, the migrations, staging's health, the Owner's bootstrap and sign-in, the first staging backup, RB-21 steps 2 and 3 | Staging, by the Owner as operator, the digest of section 1 | Before 1 Dec 2026 14:49 | — | `PASS` by operator report (D-157 item 1; section 9) |
| RB-21 step 4 | Staging, by the operator | Same | — | PARTIAL: three status items green, two not verified; not `PASS` (D-157 item 2) |
| S-3, S-4, RB-21 steps 5 and 6, RB-21 step 4's two unverified items, RB-02 in its populated staging form | — | — | — | `NOT_RUN` — DEFERRED (D-157 item 3), to PRODUCTION-DEPLOY |
| Publication guard, preview of the working tree of D-157's checkpoint | Local | 1 Dec 2026 14:53 | under 1 min | `GUARD PREVIEW PASS`, no candidate |
| Publication guard on D-157's checkpoint | Local, `3f381fd`, 2 commits | 1 Dec 2026 14:54 to 15:00 | about 7 min | `GUARD PASS`, no candidate |
| Fast run 5: `composer validate`, `lint`, `analyse`, `test:unit` (with `GateProgressionTest`, `MigrationReviewTest` and `TraceabilityCoverageTest` against D-157's TASK_PLAN and DECISIONS); `npm run typecheck`, `test:unit`; the targeted files of the branch | CI run 46603230549 on `3f381fd` | 1 Dec 2026 15:01 | 7 min 31 s | `PASS`; five fast runs of ten |
| Fast run 5: `npm run lint` | Same | Same | Same | `FAIL`, F-4: ESLint passed; the dependency audit refused a new critical advisory; the network tests after it did not run |
| `develop` at `a58488f` (D-158), the whole command contract and the image checks: `cross-spawn` 7.1.2 and `Dialog.tsx` | CI run 46649125098 on `a58488f` (read only) | 1 Dec 2026 22:08 | 45 min 12 s (Command contract) | `PASS`, all eight jobs |
| Publication guard on the checkpoint of D-158 (`ae670af`, `7715587`; `52c1a12`) | Local, 3 commits | 1 Dec 2026 23:15 to 23:24 | about 4 min per pass, two passes | One candidate, the public npm registry URL of `cross-spawn` 7.1.2 in `package-lock.json`, already on `develop` by #74: not a finding (D-076, D-097), accepted by its hash `12d380f2…0fc`; `GUARD ACCEPTED` |
| Fast run 6, the one targeted retest of F-4 (CE-46): `composer validate`, `lint`, `analyse`, `test:unit` (with `TraceabilityCoverageTest` and `GateProgressionTest`); `npm run lint` (ESLint and the dependency audit), `typecheck`, `test:unit`; the targeted files `AuditViewsTest`, `ProductPhotoTest`, `ChangeBusinessProfileTest` | CI run 46690754766 on `7715587`, the merged head | 1 Dec 2026 23:24 | 8 min 8 s | `PASS`: every step; F-4 cured; six fast runs of ten |
| Only `docs/` and `tests/` changed against `develop` at `a58488f` | Local, `git diff --stat origin/develop` on the working tree after the review's fixes | 1 Dec 2026 23:40 | under 1 min | `PASS`: 13 files, 9 under `docs/`, 4 under `tests/` |
| Publication guard, preview of the final working tree (the review's fixes and this record) | Local | 1 Dec 2026 23:47 | under 1 min | `GUARD PREVIEW PASS`, no candidate |
| The whole command contract and the image checks on the pull request's final head | CI, on the pull request | — | — | `NOT_RUN` until CI runs them (CE-41) |
| `scripts/checks/gate-progression.sh` against TASK_PLAN with this Task's record (TASK-044 `DONE`, TASK-048 `READY`) | Local, working tree after `7715587` | 1 Dec 2026 23:32 | under 1 min | `PASS`: 73 passed, 0 failed |

### 4.1 Findings of the fast runs

| ID | Failure, as CI reported it | Cause | Fix |
| --- | --- | --- | --- |
| F-1 | PHPStan, `TraceabilityCoverageTest.php` line 112: "Offset 3 on non-empty-list<string> on left side of ?? always exists and is not nullable" (`nullCoalesce.offset`) | After the check of the final point's cell, PHPStan knows the row's earlier cells exist | Checkpoint 2: the suites' cell read without `??` |
| F-2 | `AuditViewsTest::test_more_action_codes_…`: "audit/Activity is not a page that owner may open (Allowlists::PAGES)" | The channel check's fourth argument is a state of the page's allowlist; the test passed the action's name | Checkpoint 2: the state `changes`, as the test of "Perubahan" uses |
| F-3 | Same test: "The props of audit/Activity for owner (SEC-CH-01). Failed asserting that two arrays are identical", the paths from `events.rows.*.changes.*.columns.*` on missing | The state `changes` is the full shape of a page holding every kind of row; a page filtered to one action holds only some of those kinds. F-2's assertion had stopped the test before it | Checkpoint 3: these pages read only their rows; the channel stays proven by the test of "Perubahan" |
| F-4 | Fast run 5, `npm run lint`: "npm audit: high or critical advisories not accepted: cross-spawn: GHSA-ghv9-86vm-4v8m (critical) cross-spawn: Command injection on Windows when spawning batch files" (`scripts/checks/npm-audit.mjs`, exit 1) | A new advisory in npm's database against `cross-spawn` 7.0.6, a development dependency of ESLint (`package-lock.json`, `"dev": true`). Fast run 4 passed the same lockfile on 30 November 2026, and since then this branch changed only documents (`git diff --stat 810eaf2 3f381fd`: five files under `docs/`), so the cause is outside the Task. `develop` and every pull request meet it in `npm run lint` of the job `Command contract` | None within the Task: a fix is a dependency update of the lockfile or the Owner's acceptance of the risk in `scripts/checks/npm-audit-accepted.json` (empty today), neither in this contract (EXC-82; CE-42). The stop of section 16. Cured on `develop` by D-158: `cross-spawn` 7.1.2 in the lockfile (`ops/` pull request #74, `a58488f`), merged into this branch by `ae670af`; fast run 6 is its one targeted retest (section 17) |

## 5. TRACEABILITY against the evidence (scope item 5, AC-044-03)

The checks of `TraceabilityCoverageTest`, which read ACCEPTANCE_SUITES section 3 and TRACEABILITY sections 2, 3, 6 and 9.1 at each run, so that a later change of either is checked again; `PASS` in `composer test:unit` of fast run 1 (CI run 46296737856):

| Check | Expected | Found while building |
| --- | --- | --- |
| Suites whose final point is integrated verification, each named by a test | 45 of 45 | 45 named |
| Races, guards and threats of those suites, each named by a test | 33 races, 26 guards, 19 threats; RACE-12, RACE-34 and G-12 (REC02) and THR-16 and THR-17 (SEC02, DB01, REC01, REC02) are TASK-045's | Every race and guard named; THR-11 was named by no test, although its cases exist — the remote URL refused for a photo (`ProductPhotoTest`) and for a logo (`ChangeBusinessProfileTest`); both now name it |
| Requirements whose final point is TASK-044, each accepted by such a suite | 123 of 134; the other 11 are TASK-045's, TASK-046's or TASK-048's | 123 accepted |
| Workflows, each named by a test or proven by the tests listed | 32; WF-32 is TASK-045's | 17 named by their tests; 14 proven by the browser and HTTP tests the check lists, each of which exists: WF-01, WF-03, WF-06, WF-12 to WF-16, WF-19 to WF-21, WF-28, WF-29, WF-31 |
| Pages of TRACEABILITY section 9.1, each named by a browser test (UX01) | 61 of 61 | 61 named |

A green run of the command contract on the same revision is the passing result of every test that the check counts.

## 6. Defects and carried items (AC-044-03)

Every item that an earlier Task's evidence left for TASK-044, with its severity by OPERATIONS_RUNBOOK section 6. None is S1 or S2: none loses, corrupts or exposes data, and none stops a sale.

| ID | From | Item | Severity | Outcome |
| --- | --- | --- | --- | --- |
| C-01 | TASK-035 F-13 | UXI-182's hint for the Owner on UXP-303 while onboarding is ACTIVE (`catalog.product_create.zero_stock_help_onboarding`, approved in COPY_DECK) is not built: the page shows the general hint | S4; a departure from INTERACTION_INVENTORY (UX01) | Closed by TASK-052 (D-156), `PASS` on the corrected candidate (run 46382397058); D-155's provisional acceptance superseded |
| C-02 | TASK-035 F-17 | The shell mounts the page again when the width crosses 600 px, which empties a draft or an open dialog held in the page's memory | S4; no approved document requires a draft to survive it (UXA-02) | Closed by TASK-052 (D-156), the Owner's ordered fix, `PASS` on the corrected candidate (run 46382397058); TASK-046's DVT-13 still measures it on the devices |
| C-03 | TASK-034 R-10 | On UXP-203 a field kept only by its value unmounts when emptied, and the focus falls to the document (UXA-08) | S4; accessibility, the draft and its payload stay exact | Closed by TASK-052 (D-156), `PASS` on the corrected candidate (run 46382397058); UX02's manual part at TASK-046 |
| C-04 | TASK-020 F-5 | Three texts of UXP-305 do not explain their state; COPY_DECK has no better text | S4; copy | For the next COPY_DECK change control (EXC-51) |
| C-05 | TASK-037 F-2, OPEN_ITEMS T-48 | UXP-403 offers "Batalkan mutasi" of an OPENING while a restore hold waits, where UXI-228 says "not held"; RC-10 names no hold, and the data stay valid in both outcomes of the hold | S4; a departure from INTERACTION_INVENTORY (UX01) | Closed by TASK-052 (D-156): UXP-403 hides the control while a hold waits, as UXI-228 says, and RC-10 is retained (D-155, Q-3); OPEN_ITEMS T-48 resolved; `PASS` on the corrected candidate (`ReversalPagesTest`, `reversal.spec.ts`, run 46382397058) |
| C-06 | TASK-036 F-7, review R-06 | A reconciliation mismatch inside the migration job is not proven; only its clean path is (`ReleaseMigrateTest`) | S4; staging's first migration has no data, so the job cannot meet a mismatch on it | For TASK-045 (DB01, the migration job at its final point) |
| C-07 | TASK-035 review R-06 | `onboarding.spec.ts` runs once per database: a local re-run on the same database fails at once | S4; CI starts a new environment for every run | Recorded; no change to the candidate |
| C-08 | TASK-042 V-03 | UXP-612's open expander with a reason had no L5 proof | — | Closed by TASK-051: the third test of `audit.spec.ts` opens a cost correction with its reason by Enter, at 200 % zoom and at 320 px, with the axe checks |
| C-09 | TASK-007 review R-31, F-10 | On RA-01 and RA-06 the CSRF check runs before the sign-in buckets, so a refused request is not counted | S4; the refusal stands either way | For the next change control of SECURITY_MODEL section 11 |
| C-10 | TASK-014 F-3, OPEN_ITEMS T-39 (c) | `publish.sh` has never published: a first publication that the registry answers with `denied` stops there | — | Closed: the tag's release run 46401586377 built, checked and published the image (section 9, step 2); OPEN_ITEMS T-39 (c) RESOLVED |
| C-11 | TASK-051 review R-02 | AUDIT01's events written by hand for most codes | — | Closed here: four more codes through their own Actions (section 3) |
| C-12 | OPEN_ITEMS T-34 (c), TASK-009 review R-05 | UXP-006 is tested at three widths of KEY_SCREENS section 4, without 200 % zoom and without a keyboard pass of its "Cek status" (`requests.spec.ts`) | S4; a coverage gap of UX01 (the widths), UX02 (200 % zoom, keyboard) and CMD01, no wrong behaviour found | Reported here (scope item 5), found by the self-review of the resume under D-158; OPEN in OPEN_ITEMS, carried to the next change control of the tests (EXC-82); UX02's manual part is TASK-046's |
| C-13 | OPEN_ITEMS T-34 (e), TASK-009 review R-18 | The shell's refresh after a command (`SETTLED_EVENT`) has no browser test of its own | S4; a coverage gap of CMD01 | As C-12 |
| C-14 | OPEN_ITEMS T-36 (b), TASK-011 review | After a reload, the Owner's own RC-35 whose answer was lost is adopted on UXP-603, whose "Cek status" says to go to "Detail pengguna" without a link there | S4; a missing link on a rare path, no data lost or exposed | As C-12; a code change, so a fix Task of change control (EXC-82) |
| C-15 | OPEN_ITEMS T-36 (c), TASK-011 F-6 | AC-011-05's log inspection lacks a positive control of the listener, an injection after the link's address exists, and the 500's body | S4; a coverage gap of LINK01 | As C-12 |
| C-16 | OPEN_ITEMS T-36 (d), TASK-011 review | No browser case of a blocked action on UXP-604 with its reason and the other actions in the menu at 320 px (NC-13 (d)) | S4; a coverage gap of ACC01 | As C-12 |
| C-17 | D-158 item 3, after the candidate | Radix returns the focus to a layer's opener in a timeout after the layer leaves the page, so a field focused in that interval could lose the focus to the opener; `refund.spec.ts:542`, a test of C-03's paths, failed on both attempts of #74's first run 46607487475, while it passed on the candidate (run 46382397058) | S4; accessibility (UXA-08), timing-dependent, the draft and its payload exact | Fixed after the candidate by D-158 in `Dialog.tsx` (`a58488f`, `develop` CI run 46649125098 green), so the `v1.0.0-rc.1` image still holds the timing case; UX01 found no departure on the candidate, whose run passed, and the fix reaches the `v1.0.0` candidate, whose suites TASK-049 confirms (TS-32); listed in the release notes, section 5 |

## 7. Suites at the integrated final point (TS-30)

Dataset: Toko Contoh and the browser fixtures, synthetic (TEST_STRATEGY section 3). Environment: GitHub's hosted runner, the containers of the local environment, PostgreSQL 18.7 by digest. Commands: the command contract of TEST_STRATEGY section 7. Revision: the corrected candidate `d8c10ac`, run 46382397058 (CI, on the push to `develop` of TASK-052's squash merge), which replaces run 46291686624 on `33a1b2e` (TS-32, section 2). By D-157 item 6, every suite below is `FINAL_PASS` in CI on the candidate for the cases that its Tasks built; the cases this Task adds passed in fast runs 3, 4 and 6, and the whole command contract runs once more on the pull request's final head, which the merge requires (CE-41, TS-30). The staging part of AUTH02 and SEC01 is recorded as it stands, and neither suite is called `FINAL_PASS` for its staging part. `FINAL_PASS` here is limited to the cases that ran: the cases of the gaps C-12 to C-16 (section 6) were never built, so they are `NOT_RUN`, carried, under the suites named below; and C-17, a timing case of the candidate's image found after its run, is named under the suites of its paths. The whole command contract on the pull request's final head proves the branch on `develop`'s code at `a58488f`; it adds nothing to the candidate's `FINAL_PASS`, which rests on run 46382397058 (D-157).

| Suites | Levels in CI | Staging part | State |
| --- | --- | --- | --- |
| AUTH01, AUTH03, SIGNIN01 | L2 to L5 as ACCEPTANCE_SUITES section 3 sets | — | `FINAL_PASS` (CI, candidate) |
| ACC01, LINK01 | L2 to L5 as ACCEPTANCE_SUITES section 3 sets | — | `FINAL_PASS` (CI, candidate) for the cases run; `NOT_RUN`, carried: C-14 and C-16 (ACC01), C-15 (LINK01) |
| AUTH02 | L4, L5 | `no-store` on authenticated answers through the proxy and the edge (section 9, S-3) | `FINAL_PASS` (CI, candidate); staging: S-3 `NOT_RUN` — DEFERRED (D-157) |
| SEC01 | L1, L4, L5 | The content security policy and the headers of SEC-HDR-02 and SEC-HDR-03 through the proxy, and the visitor's address (RB-14 E.11) (S-3, S-4) | `FINAL_PASS` (CI, candidate); staging: the visitor's address (RB-14 E.11) `PASS` by operator report; S-3 and S-4 `NOT_RUN` — DEFERRED (D-157) |
| AUDIT01 | L2, L4, L5 | — | `FINAL_PASS` (CI, candidate); the four codes of section 3 `PASS` in fast runs 3 and 4 |
| SEARCH01 to SEARCH03, BARCODE01, IMPORT01, MEDIA01 | L1 to L5 | — | `FINAL_PASS` (CI, candidate) |
| INV01 to INV03, OPEN01, STOCK01, FIN01 to FIN03 | L1 to L5 | — | `FINAL_PASS` (CI, candidate) |
| POS01 to POS04, PAYEXT01, RET01 | L1 to L5 | — | `FINAL_PASS` (CI, candidate) |
| CMD01 | L1 to L5 | — | `FINAL_PASS` (CI, candidate) for the cases run; `NOT_RUN`, carried: C-12 and C-13 |
| RET02 | L1 to L5 | — | `FINAL_PASS` (CI, candidate); known gap of the candidate's image: C-17, fixed on `develop` by D-158 |
| SESSION01 to SESSION10, CONFIG01, IDENTITY01 | L1 to L5 | — | `FINAL_PASS` (CI, candidate) |
| UX01, UX02 (automated part), L10N01 | L1, L5 | — | `FINAL_PASS` (CI, corrected candidate) for the cases run; no departure found on the candidate, C-01, C-02, C-03 and C-05 closed by TASK-052 (section 8); `NOT_RUN`, carried: C-12 (UX01, UX02); known gap of the candidate's image: C-17 (UX02), fixed on `develop` by D-158; UX02's manual part is TASK-046's |

## 8. UX01, UX02, L10N01 and AUTH01 (scope items 3 and 4)

- **UX01.** Every page of TRACEABILITY section 9.1 has its browser test (section 5), with its widths, states, keyboard path and controls as its Task built them, all `PASS` on the corrected candidate (350 browser tests, run 46382397058). Every page is tested at the widths of KEY_SCREENS section 4 and 1440 px except UXP-006, which `requests.spec.ts` tests at three of those widths only (C-12, `NOT_RUN` for the others, carried). The three departures from the approved artifacts that UX01 found on `33a1b2e` — C-01, C-02 and C-05 — are removed by TASK-052, whose tests of each pass on `d8c10ac`; no control without behaviour and no other departure is recorded (section 6). Nothing outside V1 looks active: the route inventory refuses any route outside V1 (`RouteInventoryTest`, AUTH01).
- **UX02, automated part.** The axe checks, the 200 % zoom, the contrast and focus-ring measurement and the keyboard paths of every browser test, `PASS` on the corrected candidate; C-03 is removed by TASK-052; UXP-006 has no 200 % zoom and no keyboard pass of its "Cek status" (C-12, carried); the timing case C-17 on C-03's paths is in the candidate's image and fixed on `develop` by D-158; the manual part is TASK-046's.
- **L10N01.** The translation keys check, `react/jsx-no-literals` and the COPY_DECK tests, `PASS` on the corrected candidate; TASK-052's one key is COPY_DECK's approved `catalog.product_create.zero_stock_help_onboarding`.
- **AUTH01, the complete capability matrix.** `CapabilityMatrixTest` tries every route of the router for a visitor, each role and the combined account, and every gate of CAP-01 to CAP-34; `RouteInventoryTest` ties every route to its gate — `PASS` on the corrected candidate. RP-403's new element `restoreHeld` is the Owner's alone, proven against the channel allowlist (`ReversalPagesTest`).

## 9. The staging part (scope item 2) — the operator's report (D-157)

No agent took part in any step below (EXC-13). Each step that makes, reads or types a key or credential runs with every agent session closed, this host session and its watcher among them, in a terminal outside the Claude app (D-150; ENVIRONMENTS section 17.2).

| Step | Who | What | Outcome |
| --- | --- | --- | --- |
| 1 | The Owner | Authorizes the tag `v1.0.0-rc.1` on the corrected candidate `d8c10ac316b09f23151686e130ad9f7ace7efbb9` (REL-10), as a new decision (D-156). D-155's authorization on `33a1b2e` is deferred and never used | Done: Q-5 authorized (D-157 item 1) |
| 2 | The Owner, as operator | Pushes the annotated tag to GitHub; the release workflow builds the image once, runs the image checks and publishes it to the GitHub Container Registry under `v1.0.0-rc.1`; its run's summary gives the digest and the integrity report (C-10: a `denied` answer stops there) | Done: release run 46401586377 green, the digest of section 1; C-10 did not occur — the first publication succeeded |
| 3 | The Owner | STAGING-DEPLOY: authorizes the deployment of exactly that tag and digest to staging by RB-20, with his own decision for staging on each high or critical finding of that digest's scan still present; the development and CI acceptances do not count (RELEASE_PROCESS section 4; D-142) | Done: Q-4 authorized, the scan findings accepted for restricted staging only, never for production |
| 4 | The operator, no agent present | Staging's replacement storage key; staging's recovery key pair (BKP-20); RB-14 part F.1 | Not stated item by item: the report says that the first staging backup by this digest finished, which needs them, and that E.1 to E.11 passed; their record is TASK-045's (AC-045-02, phase B) |
| 5 | The operator | RB-20 with the digest, the migration job applying the 22 migrations; RB-14 F.2 — E.1 to E.11, E.11 being the visitor's address; RB-21. On the shared server the deployment keeps clear of the other service's scheduled backup window (the Owner's note of 30 November 2026; RB-14 part F) | The 22 migrations applied; staging healthy; the Owner's bootstrap and sign-in; E.1 to E.11 `PASS`; RB-21 steps 2 and 3 `PASS`, step 4 PARTIAL, steps 5 and 6 `NOT_RUN` — DEFERRED |
| 6 | The operator | S-3 and S-4 below, then the report | Report given; S-3 and S-4 `NOT_RUN` — DEFERRED (D-157) |

**S-3 — the headers through the proxy and the edge** (SEC01, AUTH02). From the operator's machine, with the gate's password typed when asked: `curl -sS -o /dev/null -D - -u <user> https://<STAGING>/login` shows `content-security-policy` exactly as SEC-HDR-03, with `'nonce-…'` in `script-src` and `style-src` and no `unsafe-inline` or `unsafe-eval`; `strict-transport-security`, `x-content-type-options: nosniff`, `referrer-policy: strict-origin-when-cross-origin`, `permissions-policy`, `x-frame-options: DENY` and `cross-origin-opener-policy: same-origin` (SEC-HDR-02); `x-robots-tag: noindex`. After a sign-in in the browser, an authenticated page's answer carries `cache-control` with `no-store`, and Cloudflare's `cf-cache-status`, if shown, is not `HIT`.

**S-4 — the policy in a real browser** (SEC01). In a private window on staging: sign in, open the till and a product's detail; the developer tools' console shows no `Content-Security-Policy` violation, and the network tab no request to another origin.

The report: the tag, the digest, the release run's number, the Owner's decisions for staging, and the results of RB-14 E.1 to E.11, RB-21, S-3 and S-4, without any address, hostname or credential (EXC-62). This Task records it here and in the suites of section 7.

**The report as received (D-157 item 1), by the Owner as operator; no agent produced or checked it (EXC-13), and no address, hostname, credential or IP is recorded:**

| Item | Result |
| --- | --- |
| Tag, release run, digest | `v1.0.0-rc.1` on `d8c10ac`; run 46401586377; the digest of section 1 |
| STAGING-DEPLOY (Q-4) | Authorized for that tag and digest; the scan findings accepted by the Owner for restricted staging only, never for production |
| Migrations | All 22 applied by the migration job |
| Staging | The web container healthy; the Owner's bootstrap (OP-01) and sign-in succeeded |
| RB-14 E.1 to E.10 | `PASS` |
| RB-14 E.11, the visitor's address (SEC01) | `PASS`, with the Owner's approved correction of the case: a forged `CF-Connecting-IP` is refused by the edge with Error 1000; a separate `X-Forwarded-For` test gave 120 answers HTTP 200 and 5 HTTP 429; the real client address matched the security log and "Riwayat Keamanan" |
| First staging backup by this digest | Finished |
| RB-21 step 2 (`db:check-privileges`), step 3 (`reconciliation:run`) | `PASS` |
| RB-21 step 4 | PARTIAL: three status items green, two not yet verified; not `PASS` |
| RB-21 steps 5 and 6; S-3; S-4; RB-02 in its populated staging form | `NOT_RUN` — DEFERRED (D-157), never `PASS`; carried to the staging verification of the `v1.0.0` digest before PRODUCTION-DEPLOY (TASK_PLAN section 3) |

The staging runner that the Owner mentions was a local aid outside the repository; it is not part of it, and it is stopped.

## 10. Acceptance criteria

| Criterion | State |
| --- | --- |
| AC-044-01 Every suite of the integrated final point `FINAL_PASS` on the candidate | Met as D-157 item 6 records it: every suite `FINAL_PASS` in CI on the candidate (run 46382397058; section 7); the staging part of AUTH02 and SEC01 recorded as SEC01's client-address case (RB-14 E.11) `PASS` by operator report, and S-3 and S-4 `NOT_RUN` — DEFERRED (D-157); neither suite is called `FINAL_PASS` for its staging part. `FINAL_PASS` is limited to the cases run: the gaps C-12 to C-16, found after D-157 by the self-review of the resume under D-158, are `NOT_RUN`, carried, under UX01, UX02, CMD01, ACC01 and LINK01, and reported to the Owner at the close (section 7) |
| AC-044-02 UX01: no control without behaviour, no departure, nothing outside V1 active | `PASS` in CI on the corrected candidate (run 46382397058, section 8): C-01, C-02, C-03 and C-05 removed by TASK-052 (D-156), and nothing outside V1 active; UX01 `FINAL_PASS` (section 7) for the cases run, C-12's widths `NOT_RUN`, carried. C-17, a timing case of the focus found after the candidate, is fixed on `develop` by D-158 and recorded in section 6 and the release notes |
| AC-044-03 TRACEABILITY's checks hold; no open S1 or S2 | `PASS` in fast run 1 (section 5), on the merged head in fast run 4 (run 46390564630, against D-156's TRACEABILITY) and on `develop` at `a58488f` merged in fast run 6 (run 46690754766); no S1 or S2 (section 6), the gaps C-12 to C-16 reported and carried |
| AC-044-04 The candidate, its tag and its digest recorded | `PASS`: candidate `d8c10ac`, tag `v1.0.0-rc.1`, digest `sha256:4dd4a3965802320b95ea9e7241ee626e2c9a79edc620ce75c3ad6b5bffc9e518`, release run 46401586377 (section 1; D-157) |

## 11. Definition of Done

| Dimension | State | Reason |
| --- | --- | --- |
| Business | `PASS` | Section 10, AC-044-01 as D-157 records it |
| UI and UX | `PASS` (CI, corrected candidate) | UX01 and UX02's automated part on `d8c10ac`, the four departures removed by TASK-052 (D-156); UX02's manual part is TASK-046's |
| Backend | `N/A` | No code: change control alone adds a fix (EXC-82) |
| Database | `N/A` | No migration; the 22 of the candidate are listed in its release notes and applied on staging (section 9) |
| Security | `PASS` (CI; staging as recorded) | SEC01 and AUTH02 `FINAL_PASS` in CI; on staging E.11 `PASS` by operator report, S-3 and S-4 `NOT_RUN` — DEFERRED to PRODUCTION-DEPLOY (D-157), which no production installation passes without; no agent reached staging; no identity or secret in this evidence |
| Data integrity | `PASS` (CI, corrected candidate) | The races and failure injection of the suites, run 46382397058 |
| Performance | `N/A` | PERF01 is TASK-048's |
| Operations | `PASS` (operator report) | Section 9: the tag, the release, STAGING-DEPLOY and the deployment reported; RB-21 step 4 PARTIAL and steps 5 and 6 `NOT_RUN` — DEFERRED, their final evidence belonging to the staging verification of the `v1.0.0` digest (D-157) |
| Verification | `PASS` (CI, candidate; the final head pending) | `FINAL_PASS` per TS-30 for the cases run (section 7), with the gaps C-12 to C-16 `NOT_RUN`, carried, and C-17 named; F-4 cured by D-158 and fast run 6 (run 46690754766); the one review in section 18. The whole command contract and the image checks on the pull request's final head are `NOT_RUN` until CI runs them, which the merge requires (CE-41, CE-61) |

## 12. The stop for the Owner and the operator

The Task stops here, before its review, with its work committed on the branch and fast run 3 green on `10f3493` (three fast runs of ten) (CE-70: a gate, an Owner decision and operator steps are needed; CE-71). Its open questions:

- **Q-1, the tag (REL-10).** Authorize `v1.0.0-rc.1` on `33a1b2e`, pushed by the Owner as operator, the publication guard having nothing new to scan: the commit is on `develop` already.
- **Q-2, UX01's departures** C-01, C-02 and C-05, and UX02's C-03: accept them as known issues of this candidate, recorded in its release notes, or require fix Tasks by change control first (EXC-80, EXC-82), which would make the candidate `v1.0.0-rc.1` a later commit.
- **Q-3, OPEN_ITEMS T-48** (C-05): whether RC-10 refuses an OPENING while a restore hold waits.
- **Q-4, STAGING-DEPLOY** (section 9, step 3), once the digest and its scan exist.
- **The operator's steps 4 to 6** of section 9, then his report.

## 13. The Owner's answers (D-155) and the second stop

The Owner answered on 30 November 2026. The tick resumed this Task with his note (`RUN resume TASK-044`, resume 1 of 3, 02:26 WIB), and his answers are recorded as D-155:

| Question | His answer | Recorded state |
| --- | --- | --- |
| Q-1, the tag | `v1.0.0-rc.1` on `33a1b2e` approved, subject to REL-10 | Authorized; not pushed. The Owner pushes it as operator (section 9, step 2) |
| Q-2, C-01, C-02, C-03, C-05 | Accepted provisionally, as known issues of the staging candidate, not as final production acceptance | Listed in the release notes, section 5; still departures in the build (section 6) |
| Q-3, T-48 | RC-10's backend behaviour retained | No new refusal (D-074 not invoked); T-48's server question closed; its UX reconciliation open (OPEN_ITEMS T-48) |
| Q-4, STAGING-DEPLOY | OPEN until the digest and its scan exist | `BLOCKED` on section 9, step 2 |

**Can AC-044-02 be met under existing governance? No.**

- The criterion asks that UX01 find no page or state that departs from the approved artifacts. The provisional acceptance leaves C-01, C-02 and C-05 in the build, and C-03 departs from UXA-08 of the approved ADAPTIVE_AND_ACCESSIBILITY.
- An acceptance is not a passing result. TEST_STRATEGY section 8 has no state for an accepted departure: a suite whose case departs is not `PASS`, so neither UX01 nor UX02 can reach `FINAL_PASS` on this candidate.
- Two routes remove a departure, and each changes the baseline:
  - a fix Task of change control (EXC-82). That is a new Task (EXC-80), which the Owner excluded ("no additional Task"), and it needs a new candidate on which UX01 and UX02 run again (TS-32);
  - a change control of the approved P7 artifacts, approved by hash. TASK-047 carries only T-20 (its section 4.3), so no Task of the baseline carries this one either.
- So the Owner's stop condition applies: the decisions cannot satisfy AC-044-02 without a change of the baseline. This Task stops with `OWNER_DECISION` (CE-70). Nothing is marked `FINAL_PASS`, and every criterion keeps the state of section 10.

**Where the final disposition of C-01, C-02, C-03 and C-05 happens.** Before this Task is `DONE`, since AC-044-02 and UX02's final point are this Task's. That is before TASK-045, TASK-046 and TASK-048 start, and before TASK-049 prepares RELEASE-AUTH. TASK-049 then confirms that every `FINAL_PASS`, UX01's and UX02's among them, still holds on the final candidate (TASK-049 scope item 1). RELEASE-AUTH stays the Owner's.

**T-48's canonical UX reconciliation, with RC-10 retained.** The approved documents disagree. INTERACTION_INVENTORY UXI-228 offers "Batalkan mutasi" only "while the onboarding freeze is on and not held" (D-087, T-17 b; D-072). INTERACTION_CONTRACTS section 9's UXI-228 and COPY_DECK's note say only "while onboarding is active", and so does RC-10. UXP-403 follows the second reading. One of two changes reconciles them, and the Owner chooses:

1. UXP-403 hides the control while a hold waits, as UXI-228 says. This changes no approved artifact, but it is a code fix, so it needs a fix Task of change control (EXC-80, EXC-82), a new candidate and UX01 again.
2. A P7 change control approved by hash removes "and not held" from INTERACTION_INVENTORY UXI-228. This leaves UXP-403, INTERACTION_CONTRACTS and COPY_DECK as they are.

**What the Owner and the operator need to decide or do.** None of these is waited for here:

- **A.** A route for AC-044-02, which is a change of the baseline that only the Owner approves:
  - for C-01, C-02, C-03 and C-05, fix Tasks or a change control of the artifacts by hash, with T-48's choice above among them;
  - or a change of the criterion itself.
- **B.** The operator's steps 2 and 4 to 6 of section 9, with Q-4 between them (step 3).

The tag can be pushed and staging deployed with the known issues, as D-155 allows. That changes nothing in A.

The stop is made with this record committed on the branch; nothing is pushed by it, and fast run 3 on `10f3493` stays the last fast run (three of ten). The documents changed here are DECISIONS, OPEN_ITEMS, this evidence, the release notes and CURRENT_HANDOFF; they touch no test, so no check of section 4 is invalidated (CE-45).

## 14. The resume under D-156 and the third stop

The Owner chose the first route of section 13 (D-156): one corrective Task, TASK-052, run from a separate clone, which removed C-01, C-02, C-03 and C-05 and was merged as `d8c10ac` with CI green on `develop`; the clone's tick verified it and stopped with `BRANCH_EXISTS`. On his explicit authorization, which carried the facts of that merge, the tick resumed this Task in the main working tree (`RUN resume TASK-044`, resume 1 of 3, 30 November 2026 16:09 WIB), at effort High. His note also asks that the deployment on the shared server keep clear of the other service's scheduled backup window (section 9, step 5), and authorizes no tag publication, deployment or server access.

| Step of D-156 | Done |
| --- | --- |
| 7: `develop` merged into the branch (EXC-36), every commit kept | `1835db0`, parents `4039841` and `d8c10ac`; the pushed `10f3493` and the local `7814a2f` and `4039841` kept |
| 7: TASK-052's merge recorded (CE-50) | TASK-052 evidence section 10 |
| 7: UX01, UX02 and every suite TASK-052 touches, on the corrected candidate (TS-32) | `PASS` in run 46382397058 on `d8c10ac` (sections 4, 7, 8); every result of `33a1b2e` superseded |
| 7: the corrected candidate and its release notes | Section 1; the release notes rewritten for `d8c10ac` |
| AC-044-02 | `PASS` in CI on the corrected candidate (section 10) |
| This branch on the merged head | Fast run 4, CI run 46390564630 on `810eaf2`: `PASS` (section 4) |

**The stop.** Every remaining step needs the Owner's authorization or the operator's evidence, which his note makes a stop condition. The Task stops with `OWNER_DECISION` before its review, with nothing marked `FINAL_PASS`. Its open questions, in order:

- **Q-5, the tag (REL-10; D-156).** Authorize `v1.0.0-rc.1` on the corrected candidate `d8c10ac316b09f23151686e130ad9f7ace7efbb9`, pushed by the Owner as operator. The publication guard has nothing new to scan, because the commit is on `develop` already. The release workflow then gives the image digest and its scan (section 9, step 2).
- **Q-4, STAGING-DEPLOY** (D-155, unchanged). The Owner decides for staging on each high or critical finding of that digest's scan still present, once the digest and its scan exist. The scan gate's acceptances count for development and CI only (RELEASE_PROCESS section 4; D-142).
- **The operator's steps 4 to 6** of section 9, with the backup window kept clear, then his report without any address, hostname or credential.

When the report is in, the Task resumes. It records the report, the tag and the digest (AC-044-04) and the staging part of AUTH02 and SEC01 (AC-044-01). Then come its one review by `bk-reviewer-high` (CE-40), its record of `DONE` (CE-50) and its pull request, whose final head runs the whole command contract and the image checks.

The stop is made with fast run 4 green on `810eaf2`, the pushed head. This record's commit changes only this evidence, is not pushed, and invalidates no check (CE-45).

## 15. The resume under D-157 and the close

The Owner approved D-157 on 1 December 2026 and resumed this Task with it as his note (`RUN resume TASK-044`, resume 1 of 3, 14:49 WIB), at effort High: `bk-executor-high`, review and verification by `bk-reviewer-high`. Its terms are in DECISIONS D-157; what this Task records from them:

| Term of D-157 | Recorded |
| --- | --- |
| 1, the operator's report | Sections 1 and 9; the tag and the release run confirmed read-only (section 4) |
| 2, RB-21 step 4 PARTIAL | Sections 4 and 9 |
| 3, the deferred checks `NOT_RUN` — DEFERRED | Sections 4, 7 and 9 |
| 4, carried to PRODUCTION-DEPLOY, S-3 and S-4 by name | TASK_PLAN section 3, PRODUCTION-DEPLOY's row |
| 5, no deadlock | TASK-048 `READY` at this Task's record (CE-50); TASK-045 waits for G4-STORE and TASK-046 for DEVICES-AVAILABLE; RELEASE-AUTH's note in TASK_PLAN section 3 |
| 6, the criteria | Section 10 |
| 7 and 8, unchanged; the shared server | Nothing changed; no agent reached the server |

STAGING-DEPLOY is SATISFIED for this candidate's digest only (TASK_PLAN section 3). Nothing passed is run again: the candidate's run 46382397058 and fast run 4 stand. The documents changed here touch no test or code, except TASK_PLAN section 3 and DECISIONS, which `GateProgressionTest` and `MigrationReviewTest` read; fast run 5 covers them (section 4). The pull request's final head runs the whole command contract once (TS-30).

## 16. The fourth stop: a new npm advisory (F-4)

Fast run 5 (run 46603230549 on `3f381fd`, the checkpoint of D-157) passed every step but `npm run lint`, whose dependency audit refused GHSA-ghv9-86vm-4v8m, critical, in `cross-spawn` 7.0.6 (section 4.1, F-4). The advisory is new: fast run 4 passed the same lockfile, and the Task changed only documents since. It is not a defect of the Task, and it is not a runner fault, so a run again cannot cure it. It fails `npm run lint` on `develop` and on every pull request too, in the job `Command contract`, so TASK-044's final head could not pass the whole contract.

Its cure is outside this contract: a dependency update changes the lockfile, which a verification Task does not do (EXC-82), and an acceptance of the risk is the Owner's (`scripts/checks/npm-audit-accepted.json`, whose header admits an entry only on his acceptance). The Task stops with `OWNER_DECISION` before its review (CE-42, CE-70), its work committed on the branch and its review not yet made.

**The Owner's decision, the only open question:** how GHSA-ghv9-86vm-4v8m is settled on `develop`, for example:
- **A.** A security update of `cross-spawn` to a release that fixes it, if one exists, by an `ops/` pull request from the separate clone, as D-143 updated six Composer packages; CI proves it there.
- **B.** His acceptance of the advisory for development and CI only, with its reason, in `scripts/checks/npm-audit-accepted.json` by the same route: `cross-spawn` is a development dependency of ESLint (`"dev": true` in `package-lock.json`), and CI runs on Linux, while the advisory concerns batch files on Windows, where the Owner's machine runs ESLint.

Either is recorded as the next free decision, D-158. After its merge with CI green on `develop`, the Task resumes (`state.sh resume`): it merges `develop` into its branch (EXC-36), takes one fast run, then its one review by `bk-reviewer-high`, its record of `DONE` (CE-50) with TASK-048 set `READY`, and its pull request. Nothing is `PASS` by this stop that was not, and D-157's records stand.

The stop's commit records this section, F-4, fast run 5 and the documents of D-157 prepared for the record; it is not pushed, so fast run 5 on `3f381fd` stays the last fast run (five of ten).

## 17. The resume under D-158

The Owner chose option A on 1 December 2026 (D-158): the advisory is fixed by an update, never accepted. His `ops/` pull request #74 (head `c614a70`, CI run 46636205838 green on all eight jobs) is squash-merged as `a58488f`, with CI green on `develop` (run 46649125098, all eight jobs); it is not adopted (CE-82). The tick resumed this Task with his note (`RUN resume TASK-044`, resume 1 of 3, 23:12 WIB), at effort High: `bk-executor-high`, review and verification by `bk-reviewer-high`.

| Step | Done |
| --- | --- |
| `develop` merged into the branch (EXC-36), every commit kept | `ae670af`, parents `52c1a12` and `a58488f`, no conflict: `package-lock.json` (`cross-spawn` 7.0.6 to 7.1.2) and `resources/js/components/ui/Dialog.tsx` (`useOpener.restore`, D-158 item 3) |
| D-158 recorded | DECISIONS, its row and its section; the next free identifier D-159 |
| F-4's one targeted retest (CE-46) | Fast run 6 (section 4) |

**The candidate is unchanged.** `v1.0.0-rc.1` stays on `d8c10ac` with its digest and release run (section 1; D-157). `a58488f` is after the candidate, so neither of its changes is in that image, and no result of section 7 is invalidated for the candidate (CE-45); the timing case that its `Dialog.tsx` change fixes is recorded as C-17 (section 6) and in the release notes. For `develop` itself, the suites that `Dialog.tsx` touches — UX01, UX02's automated part and RET02 among them — ran again in the whole command contract of run 46649125098 on `a58488f`, green on all eight jobs (TS-32); the two changes reach the `v1.0.0` candidate, whose suites TASK-049 confirms. The branch's own difference from `develop` at `a58488f` stays `docs/` and `tests/` only (section 4, `git diff --stat origin/develop`, 23:40 WIB).

## 18. Review (CE-40)

The self-review of the resume found the gaps C-12 to C-16 and the timing case C-17 (section 6), recorded before the review. The one review: `bk-reviewer-high` (Claude Opus 5.5, effort High), mode `review`, class V, package `review/TASK-044/r1` of the executor state (base `33a1b2e`, HEAD `7715587` with the working tree's document changes), 1 December 2026 23:33 to 23:39 WIB; `review-pack.sh --check` afterwards: `UNCHANGED`. Verdict FAIL, three MUST-FIX, all corrections of documents, none needing code or a new test run.

| ID | Severity | Finding | Outcome |
| --- | --- | --- | --- |
| R-01 | MUST-FIX | The Definition of Done's Verification row still `BLOCKED` on F-4, and the State row still "in flight", while TASK_PLAN records `DONE` | Fixed: both rows state the close, F-4 cured by fast run 6, and the final head's contract `NOT_RUN` until CI (sections 11 and the header) |
| R-02 | MUST-FIX | Section 8 said every page is tested at every width, while C-12 shows UXP-006 at three; section 7 called UX01, UX02, CMD01, ACC01 and LINK01 `FINAL_PASS` without naming the cases of C-12 to C-16 that never ran | Fixed: section 8 corrected; section 7 limits `FINAL_PASS` to the cases run and names per suite the `NOT_RUN` cases (C-12 under UX01, UX02 and CMD01; C-13 under CMD01; C-14 and C-16 under ACC01; C-15 under LINK01); AC-044-01 says so; C-12's impact names UX01. The gaps are reported to the Owner at the close |
| R-03 | MUST-FIX | CURRENT_HANDOFF's status counts still Todo 6 and Done 45 against TASK_PLAN's 5 and 46 | Fixed |
| R-04 | SHOULD-FIX | CURRENT_HANDOFF's TESTS line still "all NOT_RUN" | Fixed: the integrated suites as section 7 states them, the staging part as D-157 records it |
| R-05 | SHOULD-FIX | Section 2's "only `docs/` and `tests/` against `d8c10ac`" stopped holding at `ae670af`; section 17's claim had no check against `a58488f` | Fixed: section 2 restated against `origin/develop`, a local check added (section 4, 23:40 WIB), and section 7 says the final head proves the branch on `develop`'s code and adds nothing to the candidate's `FINAL_PASS` |
| R-06 | SHOULD-FIX | C-17 not named in sections 7 and 8 where UX02 and RET02 are `FINAL_PASS` | Fixed: named under UX02 and RET02 and in section 8's UX02 bullet |
| R-07 | NOTE | `TraceabilityCoverageTest` counts a name in any test-folder file, comments and harness folders included; the reviewer found no identifier named only there | Recorded, no change: carried with C-12 to C-16 to the next change control of the tests (EXC-82), which may narrow the corpus to the folders the contract runs |
| R-08 | NOTE | The new `AuditViewsTest` case is adequate for C-11 | None |
| R-09 | NOTE | The release notes listed the open S4 items only by a link | Fixed: section 5 of the release notes lists C-04, C-06, C-07, C-09 and C-12 to C-16 |
| R-10 | NOTE | TASK-052's evidence section 10 named the merging account's handle | Fixed: "his account" |

The MUST-FIX fixes take the targeted check of the verification agent (CE-40), recorded below.

**Verification, round 2:** `bk-reviewer-high`, mode `verify`, package `review/TASK-044/r2` (`fix.patch` from round 1's tree), 1 December 2026, after the package's time 23:41:11 WIB and before the round 3 package's 23:45:03 WIB (their manifests); `--check` afterwards `UNCHANGED`. R-01, R-02 and R-03 FIXED. Verdict FAIL on one finding the fixes exposed:

| ID | Severity | Finding | Outcome |
| --- | --- | --- | --- |
| R-11 | MUST-FIX | CURRENT_HANDOFF's narrative — its opening, section 1's TASK-044 block, the CURRENT TASK line, section 1.2 and section 9 — still described the fourth stop, against its corrected counts and TASK_PLAN | Fixed: the update of CURRENT_HANDOFF that CE-50 makes last, written for the close, with #74's merge, D-158, fast run 6, the review, the gaps C-12 to C-17 as the report to the Owner, and TASK-048 next at effort High |
| R-12 | NOTE | The TESTS line named TASK-045, TASK-046 and TASK-048 for the other suites, while RELEASE01's final point is TASK-050 | Fixed |
| — | Observation | AC-044-02 said UX01 `FINAL_PASS` without "for the cases run" | Fixed in section 10 |

R-11's fix takes one more targeted check of that fix alone (CE-40), recorded below.

**Verification, round 3:** `bk-reviewer-high`, mode `verify`, package `review/TASK-044/r3` (time 23:45:03 WIB, `fix.patch` from round 2's tree), of R-11's fix alone; `--check` afterwards `UNCHANGED`. R-11 FIXED; verdict PASS, no MUST-FIX open. Two findings of the fix, both on documents and fixed without a further check (CE-40 checks MUST-FIX fixes only):

| ID | Severity | Finding | Outcome |
| --- | --- | --- | --- |
| R-13 | SHOULD-FIX | Round 2's times were an estimate that its packages' manifests contradict | Fixed: the times bounded by the manifests |
| R-14 | NOTE | CURRENT_HANDOFF's review bullet omitted R-11 and its second targeted check | Fixed |

Every MUST-FIX — R-01, R-02, R-03 and R-11 — is fixed and verified FIXED by a targeted check; all are corrections of documents, so no regression test and no new check run applies (CE-45). Deferred: R-07 with C-12 to C-16 to the next change control of the tests.

## 19. Merge

Recorded by TASK-048 (EXECUTION_CONTEXT CE-50): pull request #75, head `3d32471f6102dc22f40f7d7e9574e10b63b64764`, CI run 46696260818 passed; squash-merged by the tick under D-105 as `538c1e33ae2baecf8cbdbf4ab105b1a13c338579` on `develop` (2 December 2026, 00:32 WIB), the automated review's status DONE; CI on `develop` run 46704315135 passed, all eight jobs; the merge verified by the tick (CE-61) at 01:05 WIB. TASK-044 is `DONE`.
