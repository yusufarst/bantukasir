# TASK-052 evidence — UX01 corrections: the four departures of TASK-044

| | |
| --- | --- |
| Task | [TASK-052](../tasks/TASK-052-ux01-corrections.md), review class A |
| Instruction | Continuous execution, D-101, as the delegation of the tick printed it (EXECUTION_CONTEXT CE-01): the selection of CE-10 at `origin/develop` `59a2174`, after the Owner's squash merge of D-156's `ops/` pull request #72; the one-time exceptions of D-156 |
| Where it ran | The separate clone of EXECUTION_CONTEXT CE-82, with that clone's own executor state, lock and log, under D-156; a second host session had the clone as its folder. The main working tree, TASK-044's branch and the main tree's executor state were not touched |
| Executor | Agent `bk-executor-high`, model `claude-opus-5-5`, effort High from the table of EXECUTION_CONTEXT section 19; review and verification by `bk-reviewer-high` |
| Branch and base | `task/TASK-052-ux01-corrections`, from `59a2174f402a6c2636cf372d6334b24d15722e7c` (origin/develop, the squash merge of pull request #72) |
| Preflight (EXC-20, EXC-21, EXC-23) | The clone's tree clean on `ops/d156-corrective-task`; no stash; no branch or pull request of TASK-052 and no open pull request; `origin/task/TASK-044-integrated-verification` present, as D-156 records, and no local branch of TASK-044; the clone's state at `BUILD` for TASK-052 with this session's lock, the merge of #72 verified; TASK-034, TASK-035 and TASK-037 `DONE`, no gate. PHP, `tsc` and ESLint are not installed natively (`npm run typecheck` answers that `tsc` is not recognized), so every check but the guard runs in CI (D-108, D-117) |

## 1. Checks

Every check runs in CI, on GitHub's hosted runner, with the local environment's containers and synthetic data, started by the executor's push, except the guard, which runs natively (EXC-61, CE-31, CE-44, CE-46). Times are Asia/Jakarta.

| Check | Where it ran | Time | Duration | Result |
| --- | --- | --- | --- | --- |
| `npm run typecheck` | Local | 30 November, 12:42 | under 1 min | `NOT_RUN`: `tsc` is not installed natively (`'tsc' is not recognized`), nor ESLint or PHP; the fast run runs them |
| Guard | Local, on `87afc6e` (checkpoint 1) | 30 November, 12:46 to 12:47 | about 1 min | `GUARD PASS`, no candidate |
| `composer validate`, `lint`, `analyse`, `test:unit`; `npm run lint`, `typecheck`, `test:unit`; the changed PostgreSQL file `ReversalPagesTest` | Fast run 1, 46361909141 on `87afc6e` (checkpoint 1) | 30 November, 12:47 to 12:55 | 8 min 4 s for the job | `PASS`: every step |
| Guard | Local, on `b13cdde` (checkpoint 2, review R-01 and R-02) | 30 November, 13:45 to 13:48 | about 3 min | `GUARD PASS`, no candidate |
| The same checks (`ReversalPagesTest` unchanged, reused); the lint and the typecheck of the two changed browser test files | Fast run 2, 46369015726 on `b13cdde` | 30 November, 13:48 to 13:54 | 5 min 51 s for the job | `PASS`: every step. Two fast runs of the ten of CE-46 |
| Fast checks of the pull request's head | Fast run 3, 46370931067 on `ac99fc9` (the record) | 30 November, 14:04 to 14:10 | 6 min 0 s | `PASS` |
| `PostgreSQL (1/4)` to `(4/4)`, `Image checks`, `Migration rehearsal`, `Restore rehearsal` | CI run 46371030502 on `ac99fc9`, pull request #73 | 30 November, 14:05 to 14:29 | 23 min 51 s, 10 min 15 s, 20 min 23 s, 13 min 47 s; 7 min 19 s; 16 min 15 s; 5 min 34 s | `PASS` |
| `Command contract`: every step before the browser suite (`composer validate`, `lint`, `analyse`, `test:unit`, `test:race`; `npm run lint`, `typecheck`, `test:unit`, `build`) | The same run | 30 November, 14:05 to 14:21 | within the job's 40 min 44 s | `PASS` |
| `Command contract`: `npm run test:e2e` | The same run | 30 November, 14:20 to 14:45 | 24.3 min for the suite | `FAIL`: 347 passed, 1 failed, 2 did not run. The new tests of `catalog.spec.ts` (UXI-182) and `reversal.spec.ts` (UXI-228) `PASS`; `refund.spec.ts:391`, the test of AC-052-02 and AC-052-03, `FAIL` at its line 504 (fix cycle 1, section 7) |
| Guard's preview, then the guard | Local, on fix cycle 1 | 30 November, 14:51 | under 1 min | `GUARD PREVIEW PASS`, no candidate; the guard on the commit before its push (section 8) |
| ESLint and the typecheck of `refund.spec.ts` | Local | — | — | `NOT_RUN`: not installed natively; the fast run of the fix cycle's push runs them |
| The command contract, the browser suite and the image checks | CI on the fix cycle's head, the pull request's final head so far | — | — | `NOT_RUN` until then (CE-44); its browser suite is the one targeted retest of fix cycle 1 (CE-42) |

## 2. What was built (contract section 4.1)

| Item | Where |
| --- | --- |
| 1. C-01, UXI-182 on UXP-303: for the Owner (CAP-15) while the onboarding state of RD-03 is ACTIVE, the hint `catalog.product_create.zero_stock_help_onboarding`; the general hint for every other role and phase, and before the first read. The key is created with exactly its name and its COPY_DECK text (EXC-51) | `resources/js/pages/catalog/ProductCreate.tsx`; `lang/id/catalog.php`; `resources/js/types/translation-keys.ts` |
| 2. C-02, the shell: one tree at every width, each part keeping its place among its siblings, so that crossing 600 px lays the frame out anew without mounting the page again | `resources/js/layouts/AppShell.tsx` (`ShellFrame`) |
| 3. C-03, UXA-08 on UXP-203: the page keeps each line field that the Owner changed until the lines are read again, and the field from which he opened the review until he opens it again | `resources/js/pages/sales/Refund.tsx`; `resources/js/lib/sales/refunds.ts` (`showsAmount`, `showsQuantity`) |
| 4. C-05, UXI-228 on UXP-403: RP-403's one read-only element `restoreHeld`, the Owner's alone (CAP-17), and the control hidden for an OPENING while it is true; ROUTE_CONTRACTS RP-403 records it | `app/Http/Controllers/Inventory/MovementsController.php`; `resources/js/pages/inventory/Movement.tsx`; `tests/Harness/Channels/Allowlists.php`; `docs/03-workflows/ROUTE_CONTRACTS.md` |

## 3. Readings and technical choices

| ID | Reading or choice |
| --- | --- |
| C-1 | **The Owner on UXP-303.** The hint is the Owner's (COPY_DECK UXI-182, "the Owner while the onboarding freeze is on"). The page names him by CAP-15, his alone, as the shell's banner of UXS-27 does for "Buka Stok awal" (`AppShell.tsx`), and reads the phase from `useUnresolved().onboarding`, RD-03 in the client, so that Catalog reads nothing of Inventory on the server (STK-13). Over a working page (NC-11) the same rule holds, since the form is UXP-303's |
| C-2 | **The shell's tree.** `ShellFrame` returned two different trees, so React mounted `main` and the page again at 600 px. It now returns one root whose children keep their places — the side navigation or rail, or an empty place; the column with the compact top bar or an empty place, the banners and `main`; the drawer or an empty place — so the DOM at each width is as before and the CSS is unchanged; only the remount is gone. UXA-02 and UXA-03 are unchanged: the layout still follows the width. `widthClass.ts` needed no change |
| C-3 | **Which fields the refund page keeps.** R-10's paths are of two kinds. A field kept only by its value goes when the Owner empties it: the page now keeps a field that he changed — marked in the change's own event, so in the same render that empties it — until the lines are read again, when its bound is decided afresh (the contract's "until the lines are read again"). A field kept only by its reason goes in the render that opens the review, which ends the refusal: the page now keeps the field that holds the focus when the review opens, until the review opens again, so that the dialog returns the focus to it (UXA-08). An emptied, kept field sends nothing: the draft and the payload are computed as before (`draftLines`, `draftTotal`) |
| C-4 | **RP-403's element.** No read that UXP-403 has carries the hold: `postingFrozen` is the state alone, and RD-03 gives the phase. So RP-403 gains `restoreHeld`, read with the state by `OnboardingState::status()`, without a lock, for the Owner alone (CAP-17), beside `postingFrozen`. It is a boolean and names no backup, run or note. The control is hidden, not disabled, for an OPENING while it is true (UXI-228, "while the onboarding freeze is on and not held"; D-072). UXP-411 and RC-10 are unchanged (D-155, Q-3): reached by its address, RP-411 opens and RC-10 commits, as built |
| C-5 | **The tests that went with a departure.** `tests/Unit/Sales/refunds.test.ts` asserted, in its words, that an emptied field "goes as soon as it is empty" once reviewed again (R-10): corrected — the helpers take whether the page keeps the field, and the emptied field is shown while kept, and goes only with nothing keeping it. The comment of `draftFitsNarrow()` in `tests/Browser/inventory/onboarding.spec.ts` said that the shell mounts the page again at the compact width: corrected; its test is unchanged. No other test asserted a departure |
| C-6 | **The onboarding state in the browser tests.** The database's onboarding state changes for good once onboarding is started or released (G-26; TASK-035 review R-06, C-07), so UXP-303's test gives each state to the shell's read of RD-03 instead, which is exactly what the page reads (STK-13), and UXP-403's test gives the page's first answer for a receipt as RP-403 gives it for an OPENING during the freeze, with the hold or without it, which the L4 test proves the server sends. The refund test answers the refund commands itself, so that nothing is written, and gives the lines read again after each refusal with nothing left on them — as after a refund made meanwhile in another tab — and, on the first read again, a second line with money left, so that a refusal can name one line and not the other |

## 4. Acceptance criteria

| Criterion | Proof | Status |
| --- | --- | --- |
| AC-052-01 | `catalog.spec.ts`, "the hint of UXP-303 …": the Owner with ACTIVE, NOT_STARTED and RELEASED, and an Operations admin with each | `PASS` in CI run 46371030502 on `ac99fc9`; the fix cycle changes nothing it covers (CE-45), and the final head runs it again |
| AC-052-02 | `refund.spec.ts`, "the focus never falls to the document …": a draft and an open review across 1440 → 390 → 1440 px, the layout following the width | The width crossings passed in run 46371030502 (lines 475 to 497), and the test then `FAIL`ed at line 504; `NOT_RUN` on the fix cycle's head until its CI |
| AC-052-03 | The same test, each path of R-10 with the focus asserted, and each payload sent; `refunds.test.ts` | `refunds.test.ts` `PASS` (fast runs and run 46371030502); the browser test `FAIL` on `ac99fc9` before its first R-10 path, `NOT_RUN` on the fix cycle's head until its CI |
| AC-052-04 | `ReversalPagesTest::test_while_a_restore_hold_waits_rp_403_tells_the_owner_alone_and_rp_411_and_rc_10_still_reverse_an_opening` (L4); `reversal.spec.ts`, "UXP-403 offers the Owner no "Batalkan mutasi" of an OPENING while a restore hold waits …" (L5, review R-01) | L4 `PASS` in fast run 1 (`87afc6e`) and in run 46371030502; L5 `PASS` in run 46371030502 |
| AC-052-05 | Every existing test, in the fast run and on the final head; the tests corrected are named in C-5 | Every existing test `PASS` in run 46371030502 (the one failure is this Task's new test); `NOT_RUN` on the fix cycle's head until its CI |

## 5. Tests (contract section 7)

| Test | Where |
| --- | --- |
| L5, scope item 1: the Owner with onboarding ACTIVE and not, and an Operations admin; the axe checks and the measurements at the ACTIVE case | `tests/Browser/catalog/catalog.spec.ts` |
| L5, scope item 2: a draft and an open dialog across 600 px both ways | `tests/Browser/sales/refund.spec.ts`, the new third test |
| L5, scope item 3: R-10's paths — Ctrl+Enter from a field kept only by its reason (emptied while the lines are read again, so that only its reason keeps it when they arrive; review R-02); a line over both bounds with the money refused first; a valid "Tinjau" and "Kembali ubah"; the Sale's own bound, which names no line; a line that the refusal does not name — each with the focus asserted, and the four payloads; the axe checks after the first refusal | The same test |
| Widths and 200 % zoom of what changes (review R-04) | The hint of UXP-303 is the same `p.bk-hint` that the first test of `catalog.spec.ts` measures at 1440 px, the 200 % zoom and 320 px; a kept refund field is the same `Field` that the first test of `refund.spec.ts` measures at every width of KEY_SCREENS section 4; the shell's frame at every width is `frame.spec.ts`'s, unchanged. The new tests run at 1440 px, crossing to 390 px for C-02 |
| L1, scope item 3: the helpers with a field kept | `tests/Unit/Sales/refunds.test.ts` |
| L4, scope item 4: RP-403's payload per role during a hold, against the channel allowlist; RP-411 opened and RC-10 committing the reversal of an OPENING during the hold, as built; reconciled, the element false | `tests/Feature/Inventory/ReversalPagesTest.php`, a new test |
| L5, scope item 4: UXP-403 of an OPENING while onboarding is ACTIVE, without a hold (the control, to UXP-411), with one (no control; the axe checks and the measurements), and without one again. The page's first answer is given as RP-403 gives it for an OPENING during the freeze, since the database's onboarding state changes for good (C-6) | `tests/Browser/inventory/reversal.spec.ts`, a new test (review R-01) |
| OPEN01's tests of RC-10, unchanged | `ConfirmReversalTest`, `OnboardingFreezeTest`, `OnboardingCommandsTest`, `AfterRestoreTest`: no change |
| The standing obligations of section 10 for what changes: the widths, the keyboard path, the 200 % zoom and the axe checks | The existing browser tests of UXP-303, UXP-203, UXP-403 and the shell, at their widths, unchanged; the new tests above |

## 6. Definition of Done

| Dimension | Status |
| --- | --- |
| Business | `NOT_RUN` — section 4 |
| UI and UX | `NOT_RUN` — UXI-182, UXI-228 and UXA-08 as approved, and C-02 as the Owner ordered it; the final points of UX01 and UX02 are TASK-044's |
| Backend | `PASS` at L4 in fast run 1 (`ReversalPagesTest`) — RP-403's one element; no command or refusal; RC-10 commits as built |
| Database | N/A — no migration, no table |
| Security | `PASS` at L4 in fast run 1 — the element through the channel allowlist, the Owner's alone (`ReversalPagesTest`); `StockPagesTest`'s channel check `NOT_RUN` until the final head |
| Data integrity | N/A — writes no fact; RET02's payload unchanged (the refund test's payloads) |
| Performance | N/A |
| Operations | N/A |
| Verification | `NOT_RUN` — the fast runs `PASS` and the review `PASS` after its verification (section 7); the command contract, the browser suite and the image checks on the pull request's final head |

## 7. Review (EXECUTION_CONTEXT CE-40)

Self-review before the review: each item against the contract and its rule — UXI-182's hint and its key letter for letter against COPY_DECK, the Owner by CAP-15, the phase from RD-03 alone; the shell's one tree against the DOM of each width; the refund page's kept fields against R-10's five paths, the draft and the payload untouched; RP-403's element read without a lock, the Owner's alone, naming no backup, run or note, and RC-10, RP-411 and every refusal unchanged; no copy, command, refusal or migration added; no test weakened.

Round 1, the independent adversarial review of class A, once:

| | |
| --- | --- |
| Agent | `bk-reviewer-high`, model `claude-opus-5-5`, effort High, tools Read, Grep and Glob |
| Package | `.git/bantukasir-executor/review/TASK-052/r1`, base `59a2174`, HEAD `87afc6e`, tree `7b92a43`; `--check` after the review: `UNCHANGED` |
| Verdict | `FAIL`: 1 MUST-FIX, 1 SHOULD-FIX, 4 NOTE; no test run asked for |

| ID | Class | Finding | Outcome |
| --- | --- | --- | --- |
| R-01 | MUST-FIX | AC-052-04 and contract section 7: no test rendered UXP-403 with `restoreHeld` true; the L4 test proved the prop, not that the page hides the control | Fixed (checkpoint 2, `b13cdde`): the L5 test of `reversal.spec.ts` (section 5), without a hold, with one and without one again, with the axe checks in the held state |
| R-02 | SHOULD-FIX, AC-052-03 and refunds (D-133) | The Ctrl+Enter case was kept by the field's change too, so the page's keeping of the review's opener was never what kept it | Fixed (checkpoint 2): the first read again of the lines waits until the Owner has emptied the named amount, so that only its reason keeps it when the lines arrive; Ctrl+Enter, Escape, the focus back on it |
| R-03 | NOTE | Fast run 1 not in the checks table | Fixed: section 1 |
| R-04 | NOTE | The hint and a kept refund field measured only at 1440 px | Recorded in section 5: the existing tests that measure the same elements at the narrow widths and the zoom |
| R-05 | NOTE | The review's opener stays past a read again, as it must for the focus | Accepted as read (C-3) |
| R-06 | NOTE | TASK_PLAN, CURRENT_HANDOFF and TASK-044's row due at the record | Done in this record (CE-50) |

Round 2, the targeted check of R-01's fix and its test, once (CE-40):

| | |
| --- | --- |
| Agent | `bk-reviewer-high`, model `claude-opus-5-5`, effort High, mode verify |
| Package | `.git/bantukasir-executor/review/TASK-052/r2`, HEAD `b13cdde`, previous r1; `--check` after it: `UNCHANGED` |
| Verdict | `PASS`: R-01 and R-02 FIXED; no new finding |

Outside its scope it pointed at a race of the refund test, in a line that the fixes did not touch: after the third refusal the test could empty the second amount before the lines of the third read again had arrived, which would fail the test now and then, never pass it falsely. Fixed in the record's commit, test only, since a test that fails sometimes is a defect (TS-08): each read again gives the second line a code of its own (`BKC-1` to `BKC-4`), and the test waits for that read's code before it acts. Its retest is the browser suite on the final head.

Fix cycle 1 (CE-42), on CI run 46371030502 of `ac99fc9`, failure 1 of 3:

| Failure | Cause | Fix | Retest |
| --- | --- | --- | --- |
| `refund.spec.ts:391`, line 504: `expect(locator).toBeVisible() failed`, locator `getByRole('main').getByRole('alert').filter({ hasText: 'Melebihi batas pengembalian' })`, `element(s) not found` after 15000 ms | The test's defect, not the page's: RC-05 asks for the recent authentication (`DRAWER_REFUND_COMMAND`, `recentAuth: true`), so the first "Konfirmasi pengembalian" of the sign-in session opens "Konfirmasi kata sandi" before anything is sent (UXS-11, `useCommand`); the test never confirmed it, so its answered refusal was never asked for. The two other tests of the file confirm it (`confirmPassword`) | Test only: the test confirms the password after its first "Konfirmasi pengembalian", as the file's other tests do; the later confirmations fall within RA-04's 15 minutes (`auth.password_timeout`) and ask nothing. No production code changes, so no targeted verification is due (CE-42) | The browser suite on the fix cycle's head, its one targeted retest |

## 8. Guard's candidates (CE-31; D-076, D-097, D-098)

| Candidate | Where | Judgment |
| --- | --- | --- |
| — | Checkpoints 1 (`87afc6e`) and 2 (`b13cdde`) | No candidate: `GUARD PASS` (12:47, 13:48) |
| — | `guard.sh --preview` of the record against `origin/develop` (30 November, 13:58) | No candidate: `GUARD PREVIEW PASS` |
| — | `guard.sh --preview` of fix cycle 1 against `origin/develop` (30 November, 14:51) | No candidate: `GUARD PREVIEW PASS` |

## 9. For later Tasks and the record

- The merge of D-156's `ops/` pull request (CE-50): pull request #72, head `20775afbb752023af53d5a078776f2caf637f29d`, CI run 46339248588 passed; squash-merged by the Owner as `59a2174f402a6c2636cf372d6334b24d15722e7c` on `develop`; CI on `develop` run 46347112537 passed; verified by the clone's tick (CE-61) on 30 November at 12:24 WIB.
- TASK-044's row is set `READY` by this record (D-156, step 4); TASK-052's own row `DONE`; the totals recounted (TASK_PLAN section 4). OPEN_ITEMS T-48 is resolved, its interface part by this Task.
- After this Task's merge the clone's tick selects TASK-044 and stops with `BRANCH_EXISTS`, which ends the clone's loop (D-156, step 5). TASK-044 resumes in the main working tree on the Owner's instruction, at effort High (`bk-executor-high`); his note carries the facts of this merge, and TASK-044 records them as the final section "Merge" of this file (CE-50). It merges `develop` into its branch (EXC-36) and runs UX01, UX02, RET02, OPEN01 and the rest of its suites on the corrected candidate (TS-32).
- UXP-411, reached by its address while a hold waits, still opens and RC-10 still commits (D-155, Q-3); this Task changes only UXP-403, as its contract says.

## 10. Merge

Recorded by TASK-044 at its resume in the main working tree (CE-50; D-156, step 7), from the Owner's note and checked read-only with `gh`.

| Item | Value |
| --- | --- |
| Pull request | #73, into `develop`, head `bda4b99a65e02dd5333ec8b6aa517833e298e3a3` |
| CI on the head | Run 46377991477 (`ci`, `pull_request`), 30 November 2026 14:59 to 15:29 WIB: `success`, all eight jobs |
| Merge | Squash commit `d8c10ac316b09f23151686e130ad9f7ace7efbb9` on `develop`, 30 November 2026 15:31 WIB, through the Owner's GitHub account (`mergedBy`, his account); the automated review's status at the merge is not in the Owner's note |
| CI on `develop` at the merge | Run 46382397058 (`ci`, `push`, head `d8c10ac`), 15:31 to 16:01 WIB: `success`, all eight jobs; the browser suite 350 passed |
| Verification | The clone's tick verified the merge (CE-61), `MERGE_VERIFIED` 30 November 2026 16:02:45 WIB, then selected TASK-044 and stopped with `BRANCH_EXISTS`, which ended the clone's loop (D-156, step 5) |
