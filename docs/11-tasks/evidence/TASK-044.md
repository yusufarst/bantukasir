# TASK-044 — Evidence

| | |
| --- | --- |
| Task | [TASK-044](../tasks/TASK-044-integrated-verification.md) — Release candidate and integrated verification; review class V |
| Executor | `bk-executor-high`, Claude Opus 5.5 (`claude-opus-5-5`), effort High (EXECUTION_CONTEXT section 19) |
| Instruction | Continuous execution, D-101 (CE-01); the tick's `RUN start TASK-044`, 30 November 2026 01:21 WIB, after the merge of pull request #71 (D-154) |
| Branch and base | `task/TASK-044-integrated-verification` from `33a1b2e63cdb7859f8ef6eb9d1819464b7f78033` |
| State | In flight, stopped before the review: the Owner's answers recorded as D-155 (section 13), AC-044-02 not met under existing governance, the tag, STAGING-DEPLOY and the operator's steps still open |

## 1. The candidate (AC-044-04, scope item 1)

| Item | Value | Source |
| --- | --- | --- |
| Commit | `33a1b2e63cdb7859f8ef6eb9d1819464b7f78033`, the head of `develop` at this Task's start | `git rev-parse origin/develop` |
| Its CI | Run 46291686624, workflow `ci`, push to `develop`, 30 November 2026 00:48 to 01:20 WIB: all eight jobs `PASS` — Command contract (31 min 16 s), PostgreSQL (1/4) to (4/4), Image checks, Migration rehearsal, Restore rehearsal | `gh run view 46291686624` |
| Release notes | [`docs/10-release/release-notes/v1.0.0-rc.1.md`](../../10-release/release-notes/v1.0.0-rc.1.md): 44 Tasks closed, the `ops/` changes, 22 migrations all `additive` | This Task |
| Tag | `v1.0.0-rc.1`, a candidate tag that `scripts/release/check-tag.sh` accepts on a commit of `develop` — authorized on `33a1b2e` by the Owner, subject to REL-10 (D-155, Q-1); `NOT_RUN`: not pushed yet; the Owner pushes it himself as operator, after the publication guard; no agent has a way to push a tag (CE-01, CE-30) | RELEASE_PROCESS section 3 |
| Image digest | None yet: the release workflow reports it when the tag is pushed — `BLOCKED` on the tag | `.github/workflows/release.yml` |

## 2. Readings and technical choices

| Reading or choice | Why |
| --- | --- |
| The candidate is the base commit `33a1b2e`, not a commit that this branch makes | A candidate tag names a commit of `develop` (`check-tag.sh`), and the staging deployment that STAGING-DEPLOY authorizes must happen before this Task is `DONE`, that is before its pull request is merged. So the candidate is `develop` as it stands; this branch adds only tests and documents, none of which the image's build sees (`.dockerignore` excludes `docs` and `tests`, and the image checks refuse a test fixture in the image), so the candidate's image and the code that this branch's tests exercise are the same. `git diff --stat 33a1b2e HEAD` names only `docs/` and `tests/` (section 4) |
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

## 4. Checks

| Check | Where | Date and time (WIB) | Duration | Result |
| --- | --- | --- | --- | --- |
| The command contract and the image checks on the candidate | CI run 46291686624 on `33a1b2e` | 30 Nov 2026 00:48 | 31 min 16 s (Command contract) | `PASS` |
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

### 4.1 Findings of the fast runs

| ID | Failure, as CI reported it | Cause | Fix |
| --- | --- | --- | --- |
| F-1 | PHPStan, `TraceabilityCoverageTest.php` line 112: "Offset 3 on non-empty-list<string> on left side of ?? always exists and is not nullable" (`nullCoalesce.offset`) | After the check of the final point's cell, PHPStan knows the row's earlier cells exist | Checkpoint 2: the suites' cell read without `??` |
| F-2 | `AuditViewsTest::test_more_action_codes_…`: "audit/Activity is not a page that owner may open (Allowlists::PAGES)" | The channel check's fourth argument is a state of the page's allowlist; the test passed the action's name | Checkpoint 2: the state `changes`, as the test of "Perubahan" uses |
| F-3 | Same test: "The props of audit/Activity for owner (SEC-CH-01). Failed asserting that two arrays are identical", the paths from `events.rows.*.changes.*.columns.*` on missing | The state `changes` is the full shape of a page holding every kind of row; a page filtered to one action holds only some of those kinds. F-2's assertion had stopped the test before it | Checkpoint 3: these pages read only their rows; the channel stays proven by the test of "Perubahan" |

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
| C-01 | TASK-035 F-13 | UXI-182's hint for the Owner on UXP-303 while onboarding is ACTIVE (`catalog.product_create.zero_stock_help_onboarding`, approved in COPY_DECK) is not built: the page shows the general hint | S4; a departure from INTERACTION_INVENTORY (UX01) | Open: accepted provisionally as a known issue of the staging candidate, not for production (D-155, Q-2); its final disposition, a fix Task of change control (EXC-80, EXC-82) or a change control of the artifact by hash, is due before this Task is `DONE` (section 13) |
| C-02 | TASK-035 F-17 | The shell mounts the page again when the width crosses 600 px, which empties a draft or an open dialog held in the page's memory | S4; no approved document requires a draft to survive it (UXA-02) | Open: accepted provisionally as a known issue of the staging candidate, not for production (D-155, Q-2); its final disposition, a fix Task that keeps the page mounted or a change control of the artifacts by hash, is due before this Task is `DONE` (section 13); TASK-046's DVT-13 measures it on the devices |
| C-03 | TASK-034 R-10 | On UXP-203 a field kept only by its value unmounts when emptied, and the focus falls to the document (UXA-08) | S4; accessibility, the draft and its payload stay exact | Open: accepted provisionally as a known issue of the staging candidate, not for production (D-155, Q-2); its final disposition, a fix Task or a change control of ADAPTIVE_AND_ACCESSIBILITY by hash, is due before this Task is `DONE`, because UX02's final point is here too (AC-044-01, AC-044-02; section 13); UX02's manual part at TASK-046 |
| C-04 | TASK-020 F-5 | Three texts of UXP-305 do not explain their state; COPY_DECK has no better text | S4; copy | For the next COPY_DECK change control (EXC-51) |
| C-05 | TASK-037 F-2, OPEN_ITEMS T-48 | UXP-403 offers "Batalkan mutasi" of an OPENING while a restore hold waits, where UXI-228 says "not held"; RC-10 names no hold, and the data stay valid in both outcomes of the hold | S4; a departure from INTERACTION_INVENTORY (UX01) | Open: the Owner retains RC-10, so no new refusal (D-155, Q-3; T-48's server question closed); accepted provisionally as a known issue of the staging candidate, not for production (Q-2); the UX reconciliation, UXP-403 hiding the control during a hold by a fix Task, or UXI-228's "and not held" removed by a change control by hash, is due before this Task is `DONE` (section 13) |
| C-06 | TASK-036 F-7, review R-06 | A reconciliation mismatch inside the migration job is not proven; only its clean path is (`ReleaseMigrateTest`) | S4; staging's first migration has no data, so the job cannot meet a mismatch on it | For TASK-045 (DB01, the migration job at its final point) |
| C-07 | TASK-035 review R-06 | `onboarding.spec.ts` runs once per database: a local re-run on the same database fails at once | S4; CI starts a new environment for every run | Recorded; no change to the candidate |
| C-08 | TASK-042 V-03 | UXP-612's open expander with a reason had no L5 proof | — | Closed by TASK-051: the third test of `audit.spec.ts` opens a cost correction with its reason by Enter, at 200 % zoom and at 320 px, with the axe checks |
| C-09 | TASK-007 review R-31, F-10 | On RA-01 and RA-06 the CSRF check runs before the sign-in buckets, so a refused request is not counted | S4; the refusal stands either way | For the next change control of SECURITY_MODEL section 11 |
| C-10 | TASK-014 F-3, OPEN_ITEMS T-39 (c) | `publish.sh` has never published: a first publication that the registry answers with `denied` stops there | — | Seen at the tag's release run (section 9, step 2) |
| C-11 | TASK-051 review R-02 | AUDIT01's events written by hand for most codes | — | Closed here: four more codes through their own Actions (section 3) |

## 7. Suites at the integrated final point (TS-30)

Dataset: Toko Contoh and the browser fixtures, synthetic (TEST_STRATEGY section 3). Environment: GitHub's hosted runner, the containers of the local environment, PostgreSQL 18.7 by digest. Commands: the command contract of TEST_STRATEGY section 7. Revision: the candidate `33a1b2e`, run 46291686624 (CI, on the push to `develop` of the Owner's squash merge). Every suite below is `PASS` in CI on the candidate for the cases that its Tasks built; `FINAL_PASS` is recorded at this Task's close, once the pull request's final head passes with the cases this Task adds and the staging part of section 9 has passed.

| Suites | Levels in CI | Staging part | State now |
| --- | --- | --- | --- |
| AUTH01, AUTH03, ACC01, LINK01, SIGNIN01 | L2 to L5 as ACCEPTANCE_SUITES section 3 sets | — | `PASS` (CI, candidate) |
| AUTH02 | L4, L5 | `no-store` on authenticated answers through the proxy and the edge (section 9, S-3) | `PASS` (CI); staging `BLOCKED` |
| SEC01 | L1, L4, L5 | The content security policy and the headers of SEC-HDR-02 and SEC-HDR-03 through the proxy, and the visitor's address (RB-14 E.11) (S-3, S-4) | `PASS` (CI); staging `BLOCKED` |
| AUDIT01 | L2, L4, L5 | — | `PASS` (CI) for the cases on the candidate; the four codes of section 3 `PASS` in fast run 3 |
| SEARCH01 to SEARCH03, BARCODE01, IMPORT01, MEDIA01 | L1 to L5 | — | `PASS` (CI, candidate) |
| INV01 to INV03, OPEN01, STOCK01, FIN01 to FIN03 | L1 to L5 | — | `PASS` (CI, candidate) |
| POS01 to POS04, PAYEXT01, CMD01, RET01, RET02 | L1 to L5 | — | `PASS` (CI, candidate) |
| SESSION01 to SESSION10, CONFIG01, IDENTITY01 | L1 to L5 | — | `PASS` (CI, candidate) |
| UX01, UX02 (automated part), L10N01 | L1, L5 | — | `PASS` (CI, candidate); UX01's findings C-01, C-02 and C-05 open (section 8) |

## 8. UX01, UX02, L10N01 and AUTH01 (scope items 3 and 4)

- **UX01.** Every page of TRACEABILITY section 9.1 has its browser test (section 5), each at the widths of KEY_SCREENS section 4 and 1440 px, with its states, keyboard path and controls as its Task built them, all `PASS` on the candidate. Three departures from the approved artifacts are open: C-01, C-02 and C-05 (section 6). Nothing outside V1 looks active: the route inventory refuses any route outside V1 (`RouteInventoryTest`, AUTH01).
- **UX02, automated part.** The axe checks, the 200 % zoom, the contrast and focus-ring measurement and the keyboard paths of every browser test, `PASS` on the candidate; the manual part is TASK-046's. C-03 is open.
- **L10N01.** The translation keys check, `react/jsx-no-literals` and the COPY_DECK tests, `PASS` on the candidate.
- **AUTH01, the complete capability matrix.** `CapabilityMatrixTest` tries every route of the router for a visitor, each role and the combined account, and every gate of CAP-01 to CAP-34; `RouteInventoryTest` ties every route to its gate — `PASS` on the candidate.

## 9. The staging part (scope item 2) — prepared, `BLOCKED`

No agent takes part in any step below (EXC-13). Each step that makes, reads or types a key or credential runs with every agent session closed, this host session and its watcher among them, in a terminal outside the Claude app (D-150; ENVIRONMENTS section 17.2).

| Step | Who | What | Waits for |
| --- | --- | --- | --- |
| 1 | The Owner | Authorizes the tag `v1.0.0-rc.1` on `33a1b2e` (REL-10) | Done: D-155, Q-1, 30 November 2026 |
| 2 | The Owner, as operator | Pushes the annotated tag to GitHub; the release workflow builds the image once, runs the image checks and publishes it to the GitHub Container Registry under `v1.0.0-rc.1`; its run's summary gives the digest and the integrity report (C-10: a `denied` answer stops there) | Step 1 |
| 3 | The Owner | STAGING-DEPLOY: authorizes the deployment of exactly that tag and digest to staging by RB-20, with his own decision for staging on each high or critical finding of that digest's scan still present; the development and CI acceptances do not count (RELEASE_PROCESS section 4; D-142) | Step 2's digest and scan |
| 4 | The operator, no agent present | Staging's replacement storage key; staging's recovery key pair (BKP-20); RB-14 part F.1 | Step 3 |
| 5 | The operator | RB-20 with the digest, the migration job applying the 22 migrations; RB-14 F.2 — E.1 to E.11, E.11 being the visitor's address; RB-21 | Step 4 |
| 6 | The operator | S-3 and S-4 below, then the report | Step 5 |

**S-3 — the headers through the proxy and the edge** (SEC01, AUTH02). From the operator's machine, with the gate's password typed when asked: `curl -sS -o /dev/null -D - -u <user> https://<STAGING>/login` shows `content-security-policy` exactly as SEC-HDR-03, with `'nonce-…'` in `script-src` and `style-src` and no `unsafe-inline` or `unsafe-eval`; `strict-transport-security`, `x-content-type-options: nosniff`, `referrer-policy: strict-origin-when-cross-origin`, `permissions-policy`, `x-frame-options: DENY` and `cross-origin-opener-policy: same-origin` (SEC-HDR-02); `x-robots-tag: noindex`. After a sign-in in the browser, an authenticated page's answer carries `cache-control` with `no-store`, and Cloudflare's `cf-cache-status`, if shown, is not `HIT`.

**S-4 — the policy in a real browser** (SEC01). In a private window on staging: sign in, open the till and a product's detail; the developer tools' console shows no `Content-Security-Policy` violation, and the network tab no request to another origin.

The report: the tag, the digest, the release run's number, the Owner's decisions for staging, and the results of RB-14 E.1 to E.11, RB-21, S-3 and S-4, without any address, hostname or credential (EXC-62). This Task records it here and in the suites of section 7.

## 10. Acceptance criteria

| Criterion | State |
| --- | --- |
| AC-044-01 Every suite of the integrated final point `FINAL_PASS` on the candidate | `BLOCKED`: `PASS` in CI on the candidate; the staging part of AUTH02 and SEC01 waits for section 9, and the cases this Task adds for the fast run and the final head |
| AC-044-02 UX01: no control without behaviour, no departure, nothing outside V1 active | `BLOCKED`: C-01, C-02 and C-05 stay departures in the build, and C-03 one from UXA-08. The Owner's provisional acceptance for staging (D-155, Q-2) does not meet the criterion, and only a change of the baseline would (section 13) |
| AC-044-03 TRACEABILITY's checks hold; no open S1 or S2 | `PASS` in fast run 1 (section 5); no S1 or S2 (section 6) |
| AC-044-04 The candidate, its tag and its digest recorded | The candidate recorded; the tag authorized (D-155, Q-1), not pushed yet; the tag and the digest `BLOCKED` on step 2 of section 9 |

## 11. Definition of Done

| Dimension | State | Reason |
| --- | --- | --- |
| Business | `BLOCKED` | Section 10 |
| UI and UX | `BLOCKED` | C-01, C-02, C-03, C-05 accepted only provisionally for staging (D-155); their final disposition needs a change of the baseline (section 13) |
| Backend | `N/A` | No code: change control alone adds a fix (EXC-82) |
| Database | `N/A` | No migration; the 22 of the candidate are listed in its release notes |
| Security | `BLOCKED` | SEC01's and AUTH02's staging part; no agent reaches staging; no identity or secret in this evidence |
| Data integrity | `PASS` (CI, candidate) | The races and failure injection of the suites, run 46291686624 |
| Performance | `N/A` | PERF01 is TASK-048's |
| Operations | `BLOCKED` | The operator's steps of section 9, prepared |
| Verification | `BLOCKED` | The fast run, the review, the final head and the staging report |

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
