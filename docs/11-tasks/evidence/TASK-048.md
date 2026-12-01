# TASK-048 evidence — Performance verification

| | |
| --- | --- |
| Task | [TASK-048](../tasks/TASK-048-performance-verification.md), review class V |
| Instruction | Continuous execution, D-101, as the delegation of the tick printed it (EXECUTION_CONTEXT CE-01): `RUN start TASK-048`, 2 December 2026 01:05 WIB, the selection of CE-10 at `origin/develop` `538c1e3` after the verified merge of TASK-044's pull request #75 |
| Executor | Agent `bk-executor-high`, model `claude-opus-5-5`, effort High from the table of EXECUTION_CONTEXT section 19; review and verification by `bk-reviewer-high` |
| Branch and base | `task/TASK-048-performance-verification`, from `538c1e33ae2baecf8cbdbf4ab105b1a13c338579` (`origin/develop`, the squash merge of #75) |
| Preflight (EXC-20, EXC-21, EXC-23) | The tree clean but for `Claude outputs/` and `plan-p0-p11-review.patch`, which this Task leaves alone; the stash untouched; no branch or pull request of TASK-048 locally or on GitHub, and no open pull request; the executor state at `BUILD` for TASK-048 with this session's lock, the merge of #75 verified (CE-61). TASK-043 and TASK-044 `DONE`; gates OPERATOR (D-150) and TARGET-STAGING (D-153) SATISFIED; G2 OPEN, which is no gate of this Task (D-142). No MCP server. The Task's measurements are the operator's on the server (EXC-13, section 16), so no local tool beyond the guard is needed |
| State | Stopped with `OWNER_DECISION` before any operator step (section 4), its preparation committed on the branch, nothing pushed |

## 1. Checks

| Check | Where it ran | Time | Duration | Result |
| --- | --- | --- | --- | --- |
| PERF01 at L7 on the intended server (contract section 7) | — | — | — | `NOT_RUN`: it needs the Owner's decision of section 4 first |
| Guard preview of the stop's record | Local, the uncommitted record against `origin/develop`, untracked files included | 2 December 2026, 01:12 WIB | 6 s | `GUARD PREVIEW PASS`, no candidate (section 5) |
| Fast run of CI | — | — | — | `NOT_RUN`: the stop changes documents only, none read by a test (no TASK_PLAN, DECISIONS or test file), and nothing is ready for review (CE-46) |

## 2. Why PERF01 cannot run on the server as things stand

The contract's scope item 1 has the operator run the TASK-043 harness on the intended server; ENVIRONMENTS section 17.2 places the run on staging, and section 2 allows staging or a temporary environment. The repository shows three facts that stop it:

| ID | Fact | Where |
| --- | --- | --- |
| B-1 | The release image that staging runs holds no harness: the build context excludes `tests/`, and the vendor stage installs Composer's packages with `--no-dev` | `.dockerignore`; `docker/app/Dockerfile`, stage `vendor` |
| B-2 | The harness refuses every environment but `local` and `testing` by its configured name, and every database whose ENV-04 marker is not `test` or `local`, before it reads anything. TASK-043 recorded that the performance target needs an environment and marker of its own that the harness accepts, by a change control of this Task, never a relabelled `local` (TASK-043 evidence section 10, review R-11) | `tests/Performance/perf.php`, the check before its commands; `tests/Harness/Fixtures/TokoContoh.php`, `build()` |
| B-3 | The dataset is built on an installation without products or Sales, whose Owner the fixtures create through OP-01's Action; staging already holds the Owner's own bootstrap (D-157 item 1), and OP-01 refuses once any account exists (RACE-30) | `tests/Performance/Dataset/Datasets.php`, `build()`; `TokoContoh::person()` |

Two more parts of the contract need harness code that does not exist yet:

- **B-4.** The second item of PERF01 — the ten-year growth dataset keeps paging and indexes bounded — has a generator but no measurement (TASK-043 review R-08). The scope item "measure the trigram index" has the indexes' list in each record, not their size or plan.
- **B-5.** The growth dataset's full build through the Actions takes hours (TASK-043 C-4): a heavy operation on the shared server, scheduled through the Owner clear of the other service's backup window (D-157 item 8).

Each is a change of code, CI or an operator procedure, which the contract leaves to change control (its Definition of Done, Backend: "no new code unless change control adds a Task"; EXC-80, EXC-82). None is made here.

## 3. What is prepared and holds whatever the route

These steps use only the release image already on staging, write nothing and need no harness. The operator may take them in the window of the run.

| Step | Who | What | Result to report (sizes, durations, versions; no address, hostname or credential, EXC-62) |
| --- | --- | --- | --- |
| P-1 | Operator | ADR-004 item 7: in staging's application container, `php -r` timing 20 calls of `password_hash` with `PASSWORD_ARGON2ID` at the configured `memory_cost` 65536, `time_cost` 4 and `threads` 1 (`config/hashing.php`), then the same at the candidates the Owner names, while the server runs as usual | Milliseconds per hash for each set; the container's memory limit |
| P-2 | Operator | The worker pool of `docker/app/php-fpm.conf` (`pm.max_children` 8, about 60 MiB each by its comment) against staging's memory limit of section 17.2: the application container's memory at rest and, during the run, at its peak | The limits as set in Coolify; the footprints |
| P-3 | Operator | TR-TIME-03's chain: the shared proxy's timeouts for BantuKasir's ingress (ENVIRONMENTS section 9.1) at least 60 seconds; Cloudflare's origin timeout of 125 seconds (section 7) | Each timeout's value |

**Readings this Task will apply once the run exists** (EXC-61), for the Owner to correct at his acceptance:

- Argon2id's parameters are never set below the current ones; they rise only when the measured cost of one hash leaves the sign-in within the page budget of TECHNICAL_RULES section 13.1. A change is a change of `config/hashing.php` and of the decoy hash with its test (TASK-006 F-9), proposed with its measurement.
- The worker pool and the timeouts change only when the measurements show a miss; a miss that only a smaller headroom causes goes through change control (ENVIRONMENTS section 17.2), never a change of memory.
- G2 is OPEN, so the run uses the provisional dataset of TECHNICAL_RULES section 13.2 and says so; T-09 stays open for the final one (scope item 3).
- TASK-045 is not merged, so gate TARGET stays for TASK-045 to record (scope item 5; D-142).

**Carried to this Task by earlier ones**, taken into the run's procedure at the resume (their evidence and CURRENT_HANDOFF section 1): TASK-012, the worker pool (OPEN_ITEMS T-28); TASK-018 F-2, memory per 24-megapixel upload at `pm.max_children` 8; TASK-019 F-2, the 5,000 rows' time; TASK-021's items for this Task; TASK-022 F-3, an index for RP-402's and RP-404's orders; TASK-025 F-5 and TASK-036 F-9 (TASK-043 F-2); TASK-033 R-06, one product read per line before the locks; TASK-041 R-04, the silent bound of 500 sessions; TASK-043 R-08 (B-4).

## 4. The stop for the Owner (CE-70, CE-71)

The Task stops with `OWNER_DECISION`. Its open questions, all at once:

- **Q-1, the route for PERF01 on the server** (B-1 to B-3):
  - **A (proposed).** A temporary performance environment on the VPS, which ENVIRONMENTS section 2 already names: its own database made by ENV-30's script with a marker of its own (for example `performance`), the configured environment name the same; an image built by CI from the candidate's commit that holds the harness, delivered without a build on the server (section 17.2), never a release image or tag (REL-10); the harness accepting that name and marker beside `local` and `testing`, and adding the measurements of B-4. Staging and its data stay as they are. After the run the operator removes the temporary environment, synthetic data only, by the Owner's approval of that exact operation (PRODUCTION_DATA_SAFETY section 1).
  - **B.** The run on staging itself: its database emptied of the Owner's bootstrap and its first backup's data, and the harness accepting the marker `staging`. It destroys staging's state, which TASK-045's first backup and drill and the deferred staging checks of D-157 rely on.
- **Q-2, who builds A's changes** (B-1, B-2, B-4): a limited widening of this Task, as D-158 item 3 widened #74, since TASK-043's record assigns the harness's change to it; or a corrective Task by change control (EXC-80, EXC-82), as D-156 added TASK-052. Either touches only `tests/`, CI, `compose.yaml` and documents (ENV-04's names, ENVIRONMENTS sections 2 and 17.2, the runbook of the run), never `app/` or a migration.
- **Q-3, resources and schedule** (B-5; ENVIRONMENTS section 17.2; D-157 item 8): whether the temporary environment runs beside staging within the measured headroom, or staging is stopped, never deleted, for the run; the window, clear of the other service's backup; and whether the growth dataset is built on the server, which takes hours, or the base dataset only, with the growth check of PERF01's second item reported `NOT_RUN`.

After the Owner's answer, recorded as the next free decision (D-159), the Task resumes: the agreed changes with their tests and a fast run; the operator procedure of the run, step by step; the stop for the operator's report; then its record, its one review by `bk-reviewer-high` and its pull request. Nothing here is `PASS`, and no budget is accepted: AC-048-01 and AC-048-02 are `NOT_RUN`.

## 5. Guard's candidates (CE-31; D-076, D-097, D-098)

| Candidate | Where | Judgment |
| --- | --- | --- |
| — | `guard.sh --preview` of the stop's record (2 December 2026, 01:12 WIB): this file, TASK-044's evidence section 19 and CURRENT_HANDOFF | No candidate: `GUARD PREVIEW PASS`. Nothing is pushed by the stop, so the full guard runs before the Task's first push (CE-31) |

## 6. Definition of Done

| Dimension | State | Reason |
| --- | --- | --- |
| Business | `BLOCKED` | AC-048-01 and AC-048-02 need the run (section 4) |
| UI and UX | `N/A` | No page; PERF01 reads what the pages read |
| Backend | `N/A` | No code; B-1 to B-4 go through change control |
| Database | `N/A` | No migration |
| Security | `PASS` | No agent reached staging or the server; no identity or secret here |
| Data integrity | `BLOCKED` | The reconciliation before and after each run is the run's |
| Performance | `BLOCKED` | PERF01 `NOT_RUN` (section 4) |
| Operations | `BLOCKED` | The operator procedure waits for Q-1 to Q-3; P-1 to P-3 prepared |
| Verification | `BLOCKED` | No suite run; no review yet |
