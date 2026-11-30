# TASK-052 — UX01 corrections: the four departures of TASK-044

| | |
| --- | --- |
| Status | `READY`; the status of record is [TASK_PLAN](../TASK_PLAN.md) section 4 |
| Phase and lane | 9 Verification, as its corrective Task · lane P, platform trunk, because the shell's change of scope item 2 is the platform's |
| Size and review | M · review class A — two of its pages lead to a refund (UXP-203) and to the reversal of a stock entry (UXP-403) ([EXECUTION_CONTEXT](../EXECUTION_CONTEXT.md) EXC-71) |
| Depends on | [TASK-034](TASK-034-drawer-refunds.md), [TASK-035](TASK-035-onboarding.md), [TASK-037](TASK-037-restore-tooling.md) |
| Gates | — |
| Branch | `task/TASK-052-ux01-corrections` from `develop` (EXC-22) |
| Where it runs | From the separate clone of EXECUTION_CONTEXT CE-82, with that clone's own executor state, lock and log, under the one-time exception of D-156. A second host session has the clone as its folder and runs its tick, watcher and agents. TASK-044 stays stopped in flight in the main working tree, and this Task never touches that tree, its state or its branch. |
| Executor | The executor agent of EXECUTION_CONTEXT section 19 at effort High (`bk-executor-high`; review and verification by `bk-reviewer-high`), under continuous execution (D-101) |
| MCP | None required. |
| Modules | Catalog (UXP-303), the shell, Sales (UXP-203), Inventory (UXP-403) |
| Baseline | Added by D-156, 30 November 2026: the Owner's one corrective Task for TASK-044's AC-044-02 (EXC-80, EXC-82) |

## 1. Goal

Correct the four items that TASK-044's UX01 and UX02 found on the candidate `33a1b2e`, its C-01, C-02, C-03 and C-05 (D-155, D-156). C-01 and C-05 depart from INTERACTION_INVENTORY, and C-03 from ADAPTIVE_AND_ACCESSIBILITY UXA-08. C-02 departs from no approved document (TASK-035 F-17); the Owner ordered its fix (D-156). With them gone, TASK-044 can meet AC-044-02 unchanged on the corrected candidate.

The Owner limited this Task to those four items (D-156). It adds no copy, no command, no refusal, no migration and no other change.

## 2. Prerequisites

- Every Task under "Depends on" is `DONE` (EXC-21).
- D-156's `ops/` pull request is merged, and the clone's tick selected this Task (CE-10).
- The checks of EXECUTION_CONTEXT section 5 pass in the clone.

## 3. Read first

After AGENTS.md, CURRENT_HANDOFF, EXECUTION_CONTEXT and TASK_PLAN sections 1 to 4 (EXC-01):

- DECISIONS D-155 and D-156, which describe C-01, C-02, C-03 and C-05; OPEN_ITEMS T-48
- TASK-035's evidence, F-13 and F-17; TASK-034's evidence, review R-10; TASK-037's evidence, section 4, F-2
- TASK-044's evidence is on its branch, not on `develop`: sections 6 and 8 at `10f3493` (`git show 10f3493:docs/11-tasks/evidence/TASK-044.md`), read only
- INTERACTION_INVENTORY UXI-182 and UXI-228; INTERACTION_CONTRACTS RC-10 and section 9's UXI-228; COPY_DECK `catalog.product_create.zero_stock_help_onboarding`
- ADAPTIVE_AND_ACCESSIBILITY UXA-02 and UXA-08; KEY_SCREENS section 4, the widths

## 4. Scope

### 4.1 In scope

1. **C-01, UXI-182 on UXP-303.** While onboarding is ACTIVE, UXP-303 "Tambah produk" shows the Owner the approved hint `catalog.product_create.zero_stock_help_onboarding`, instead of `catalog.product_create.zero_stock_help`. The page reads the onboarding phase in the client, from RD-03 (`useUnresolved().onboarding`), so Catalog reads nothing of Inventory on the server (STK-13). Every other role and phase keeps the general hint.
2. **C-02, the shell, by the Owner's order (D-156).** The shell of TASK-007 keeps the page mounted when the viewport crosses 600 px, between the compact width and the others. No approved document requires this (TASK-035 F-17). The layout still follows the width, and UXA-02 is unchanged. A draft or an open dialog held in the page's memory survives a turned phone, a narrowed window or a zoom to 400 %.
3. **C-03, UXA-08 on UXP-203.** The focus never falls to the document on the paths of TASK-034's review R-10:
   - A field kept only by its value stays mounted when the Owner empties it, until the lines are read again, so its focus stays.
   - Ctrl+Enter from a field kept only by its reason opens the review so that the dialog can return the focus to that field.
   - The draft and its payload stay exact, as RET02 requires.
4. **C-05, UXI-228 on UXP-403.** UXP-403 offers "Batalkan mutasi" of an OPENING only while the onboarding freeze is on and not held, as INTERACTION_INVENTORY UXI-228 says. It hides the control while a restore hold that OP-04 set waits for OP-05.
   - RC-10, RP-411, RP-413 and every refusal of the server stay as built (D-155, Q-3).
   - If no read that the page already has carries the hold, RP-403's payload gains one read-only element: whether a restore hold waits. It goes only to a user that the page may offer the control. It names no backup, run or note.
   - ROUTE_CONTRACTS records that element.

### 4.2 Owned by this Task

| Kind | Items |
| --- | --- |
| Tables | — |
| Keys completed (EXC-44) | — |
| Routes | — |
| Route elements added | RP-403: whether a restore hold waits, only if scope item 4 needs it |
| Pages | — (UXP-303 is TASK-017's, UXP-203 TASK-034's, UXP-403 TASK-022's) |
| Controls | — (UXI-182 and UXI-228 are corrected, not added) |
| Document contracts | — |

### 4.3 Out of scope

- Anything beyond the four items of section 4.1 (D-156).
- Any copy outside COPY_DECK's approved keys (EXC-51); any change to an approved P7 artifact.
- Any command, refusal or server rule. RC-10 stays as built, and so does every other contract of section 9 of INTERACTION_CONTRACTS.
- Any migration.
- TASK-044's other carried items: C-04, C-06, C-07, C-09 and C-10.
- TASK-044's branch, its working tree and its executor state; the candidate tag; any deployment or server access.

## 5. Traceability

| Subject | Owned or carried here | Contributed to |
| --- | --- | --- |
| Requirements | — | — |
| Workflows | — | — |
| User tasks | — | — |
| Acceptance suites | — | UX01, UX02, RET02, OPEN01 (final: TASK-044) |
| Races | — | — |
| Guards | — | — (G-26 and every guard of the server unchanged) |
| Threats | — | — |
| Open items | T-48, interface part — closed by this Task | — |
| Pages and controls | — | UXP-303 and UXI-182; UXP-203; UXP-403 and UXI-228; the shell (UXA-02) |

## 6. Acceptance criteria

- **AC-052-01** For the Owner, while onboarding is ACTIVE, UXP-303 shows `catalog.product_create.zero_stock_help_onboarding`. In every other case it shows the general hint.
- **AC-052-02** Crossing 600 px in either direction keeps the page mounted: a draft and an open dialog survive, and the layout follows the width.
- **AC-052-03** On every path of TASK-034's review R-10, the focus stays on a field or returns to it, never to the document. The draft and its payload are unchanged.
- **AC-052-04** While a restore hold waits, UXP-403 offers no "Batalkan mutasi" of an OPENING. Without a hold, while onboarding is ACTIVE, it offers the control as before. RC-10's behaviour on the server is unchanged.
- **AC-052-05** Nothing else changes. Every existing test passes, and none is weakened. A test that asserted a departure is corrected, and the evidence names it.

## 7. Tests

- L5, scope item 1: UXP-303's browser test, for the Owner with onboarding ACTIVE and not, and for one other role.
- L5, scope item 2: a draft and an open dialog across a resize over 600 px both ways, in an existing page's browser test.
- L5, scope item 3: RET02's browser test of UXP-203, for each path of review R-10, with the focus asserted.
- L4 and L5, scope item 4:
  - UXP-403 with a hold waiting and without one;
  - RP-403's payload per role, if it gains the element;
  - OPEN01's existing tests of RC-10, unchanged;
  - an L4 test, new or existing and named in the evidence, that RC-10 still commits the reversal of an OPENING while a hold waits, and that RP-411 is reached as built (D-155, Q-3).
- The standing obligations of EXECUTION_CONTEXT section 10 for what this Task changes: the widths, the keyboard path, the 200 % zoom and the automated accessibility checks.
- UX01, UX02, RET02 and OPEN01 run in CI on the pull request. Their final point stays TASK-044, on the corrected candidate (TS-32).

## 8. Evidence

`docs/11-tasks/evidence/TASK-052.md` (EXC-60 to EXC-63). It also records:
- that the Task ran from the separate clone of D-156, without its local path;
- the merge of D-156's `ops/` pull request (CE-50);
- TASK-044's row set `READY`.

## 9. Definition of Done

| Dimension | This Task |
| --- | --- |
| Business | Applies — the criteria of section 6 |
| UI and UX | Applies — UXI-182, UXI-228 and UXA-08 as approved, and C-02 as the Owner ordered it |
| Backend | Applies only if scope item 4 adds RP-403's element; no command or refusal |
| Database | N/A — no migration |
| Security | Applies — the element of scope item 4, if added, through the channel allowlist |
| Data integrity | N/A — writes no fact; RET02's payload unchanged |
| Performance | N/A |
| Operations | N/A |
| Verification | Applies — section 7; the final points of UX01, UX02, RET02 and OPEN01 are TASK-044's |

## 10. Stop conditions

- Every stop condition of EXECUTION_CONTEXT section 14.
- A fix that needs new copy, a new command or refusal, a migration, or a change of an approved P7 artifact: a stop for the Owner (D-156).
- Any step that would touch the main working tree, TASK-044's branch or the main tree's executor state: a stop.

## 11. Documents this Task updates

- ROUTE_CONTRACTS RP-403, only if scope item 4 adds its element
- OPEN_ITEMS T-48, closed for its interface part
- TASK_PLAN section 4: its own row `DONE`, and TASK-044's row from `BLOCKED` to `READY` (D-156), with the totals and the paragraph under them
- Its evidence file, and CURRENT_HANDOFF last

## 12. For later Tasks

- TASK-044 resumes in the main working tree on the Owner's instruction (D-156). His note carries the facts of this Task's merge that the clone's tick verified, and TASK-044 records them as the final section "Merge" of this Task's evidence (CE-50). It merges `develop` into its branch (EXC-36), and runs UX01, UX02, RET02, OPEN01 and the rest of its suites on the corrected candidate (TS-32). Then it prepares that candidate and its tag, which the Owner authorizes (REL-10).
- After this Task's merge, the clone's tick selects TASK-044 and stops with `BRANCH_EXISTS`, which ends the clone's loop (D-156).
- No Task depends on this one. TASK-044 waits for it by the order of D-156.

## 13. Expected files

- `resources/js/pages/catalog/ProductCreate.tsx`
- `resources/js/layouts/AppShell.tsx` and `resources/js/layouts/widthClass.ts`
- `resources/js/pages/sales/Refund.tsx` and `resources/js/lib/sales/refunds.ts`
- `resources/js/pages/inventory/Movement.tsx`; for scope item 4, if needed, the Query of RP-403 and `docs/03-workflows/ROUTE_CONTRACTS.md`
- Their tests
