# TASK-048 evidence — Performance verification

| | |
| --- | --- |
| Task | [TASK-048](../tasks/TASK-048-performance-verification.md), review class V |
| Instruction | Continuous execution, D-101, as the delegation of the tick printed it (EXECUTION_CONTEXT CE-01): `RUN start TASK-048`, 2 December 2026 01:05 WIB, the selection of CE-10 at `origin/develop` `538c1e3` after the verified merge of TASK-044's pull request #75; then `RUN resume TASK-048` (resume 1 of 3), 2 December 2026 17:52 WIB, with the Owner's decision D-159 as its note |
| Executor | Agent `bk-executor-high`, model `claude-opus-5-5`, effort High from the table of EXECUTION_CONTEXT section 19; review and verification by `bk-reviewer-high` |
| Branch and base | `task/TASK-048-performance-verification`, from `538c1e33ae2baecf8cbdbf4ab105b1a13c338579` (`origin/develop`, the squash merge of #75) |
| Preflight (EXC-20, EXC-21, EXC-23) | The tree clean but for `Claude outputs/` and `plan-p0-p11-review.patch`, which this Task leaves alone; the stash untouched; no branch or pull request of TASK-048 locally or on GitHub, and no open pull request; the executor state at `BUILD` for TASK-048 with this session's lock, the merge of #75 verified (CE-61). TASK-043 and TASK-044 `DONE`; gates OPERATOR (D-150) and TARGET-STAGING (D-153) SATISFIED; G2 OPEN, which is no gate of this Task (D-142). No MCP server. At the resume: the tree as the first stop left it (`e638626`), nothing uncommitted. PHP, ESLint and `tsc` are not installed natively, so every check but the guard runs in CI (D-108) |
| State | Stopped with `OPERATOR_STEP` for the operator's run of the runner on the intended server (section 6), its build pushed (`8f43f7e`, three fast runs of the ten of CE-46) and this record committed after it; no pull request yet. The growth check's findings G-1 and G-2 (section 2.1) wait for the Owner's change control |

## 1. Checks

| Check | Where it ran | Time | Duration | Result |
| --- | --- | --- | --- | --- |
| Guard preview of the first stop's record | Local, the uncommitted record against `origin/develop` | 2 December 2026, 01:12 WIB | 6 s | `GUARD PREVIEW PASS`, no candidate |
| Guard | Local, on `1d6ab6d` (`e638626` and checkpoint 1) | 2 December 2026, 18:18 to 18:25 WIB | about 7 min, two passes | One candidate, `http://perf-app:8080` in `docker/perf/compose.yaml`, judged no finding (section 7); accepted with the hash `36818a98…` |
| `composer validate`, `lint`, `analyse`, `test:unit` (with `PerformanceTargetTest`); `npm run lint`, `typecheck`, `test:unit`; the changed PostgreSQL files `DatasetTest` and `GrowthCheckTest` | Fast run 1, 46870978075 on `1d6ab6d` | 2 December 2026, 18:25 to 18:31 WIB | 6 min 0 s | `FAIL` (F-1): every step `PASS` — Pint, PHPStan, the unit suite with `PerformanceTargetTest`, ESLint, the typecheck, `DatasetTest` 5 of 5 — except one assertion of `GrowthCheckTest` |
| The performance image, the bundle and the runner's rehearsal | Job `Performance bundle` of run 46870978372 on `1d6ab6d` | 2 December 2026, 18:25 WIB | 7 s | `FAIL` (F-2): `build-bundle.sh` stopped before its first build |
| The growth dataset at scale 20,000 and the growth check | Job `Growth dataset` of run 46870978372 on `1d6ab6d` | 2 December 2026, 18:25 to 18:36 WIB | 10 min 48 s, the dataset about 8 min | The dataset built (12,000 Sales, 30,124 lines, 61,188 audit events) and the check ran: `UNBOUNDED` (G-1, G-2; section 2.1); the job then failed on the verdict, which C-8 makes evidence instead |
| Guard | Local, on `13cf13b` (checkpoint 2) and `29a3dfb` (checkpoint 3) | 2 December 2026, 18:34 and 18:41 WIB | about 3 min each | `GUARD PASS`, no candidate |
| The same checks, the targeted retest of F-1 (D-133) | Fast run 2, 46873727845 on `29a3dfb` | 2 December 2026, 18:41 to 18:48 WIB | 6 min 44 s | `PASS`: every step, `GrowthCheckTest` 2 of 2 and `DatasetTest` among them |
| The image, the bundle and the runner's rehearsal, the retest of F-2 and F-3 | Job `Performance bundle` of run 46873727833 on `29a3dfb` | 2 December 2026, 18:41 to 18:45 WIB | 3 min 56 s | `PASS`: both images built, the start outside `performance` refused, the archive loaded by the runner; the rehearsal `PREFLIGHT: PASS`, 23 migrations, P-1, the base dataset at scale 2,000 with a clean reconciliation, one run of 60 s with every metric sampled and a clean reconciliation before and after, P-2, P-3, `RESULT: COMPLETE`, 0 lines redacted; the teardown of CI's own target; the bundle kept (artifact 15599197846, 204,617,951 bytes). Its report showed F-4 |
| The growth dataset at scale 50,000, `ANALYZE`, the growth check | Job `Growth dataset` of run 46873727833 on `29a3dfb` | 2 December 2026, 18:41 to 19:01 WIB | 19 min 50 s, the dataset about 17 min | `PASS` for the job (C-8): the dataset built (30,000 Sales, 75,012 lines, 76,738 movements, 152,903 audit events) and the check ran; its verdict `UNBOUNDED`: the Sales list (G-2) and the stock history of every product (G-1); the activity log and a product's history `BOUNDED`; the trigram index 319,488 bytes |
| Guard | Local, on `8f43f7e` (checkpoint 4, F-4's fixes) | 2 December 2026, 19:05 to 19:08 WIB | about 3 min | `GUARD PASS`, no candidate |
| The same checks (D-133; checkpoint 4 changes the runner only) | Fast run 3, 46878139100 on `8f43f7e` | 2 December 2026, 19:08 to 19:15 WIB | 6 min 26 s | `PASS`: every step |
| The image, the bundle and the runner's rehearsal, the retest of F-4 | Job `Performance bundle` of run 46878139051 on `8f43f7e` | 2 December 2026, 19:08 to 19:12 WIB | about 4 min | `PASS`: the rehearsal `RESULT: COMPLETE`; P-2 now `pm.max_children` 8, at rest 40 MiB, at the runs' peak 66 MiB of 1,536 MiB, the largest process 52 MiB, the full pool 416 MiB; P-3 the application's 60 s only; 0 lines redacted. **The operator's bundle**: artifact `perf01-bundle-8f43f7eb596756c312b85e6b82a776cae48196ba` (15602621391, 209,936,132 bytes), image `sha256:103bfb77a7eb77005eff5fcb527f29bf187a18eedc6e4b63a58f863b8a1ede59` |
| The growth dataset and check again, unchanged code | Job `Growth dataset` of run 46878139051 on `8f43f7e` | 2 December 2026, from 19:08 WIB | — | Running at the stop: a repetition of run 46873727833's job, which checkpoint 4 did not change; its result is recorded at the resume |
| PERF01 at L7 on the intended server (contract section 7) | — | — | — | `NOT_RUN`: the operator's run (section 6) |
| The command contract, the image checks and the browser suite on the pull request's final head | — | — | — | `NOT_RUN` until the pull request (CE-44) |

## 2. Why PERF01 could not run on the server at the first stop

| ID | Fact | Where | Resolved by D-159 |
| --- | --- | --- | --- |
| B-1 | The release image that staging runs holds no harness | `.dockerignore`; `docker/app/Dockerfile`, stage `vendor` | The performance image, `docker/perf/Dockerfile`: the release stage of the same commit plus `tests/Harness` and `tests/Performance`, its own `Dockerfile.dockerignore`; the release's build unchanged |
| B-2 | The harness refused every environment but `local` and `testing`, and every marker but `test` and `local` (TASK-043 review R-11) | `tests/Performance/perf.php`; `TokoContoh::build()` | The environment and marker `performance`: `TokoContoh::ENVIRONMENTS`, `perf.php`, and `database/setup/setup.sql` and `verify.sql`, whose lists of ENV-04 gain the name, with passwords required |
| B-3 | The dataset needs an installation without products, while staging holds the Owner's bootstrap | `Datasets::build()` | The temporary environment's own empty database (`docker/perf/compose.yaml`); staging untouched |
| B-4 | No measurement of PERF01's second item, nor of the trigram index | TASK-043 review R-08 | `GrowthCheck` (`perf.php growth-check`) in CI; the trigram indexes' sizes in every record |
| B-5 | The growth dataset's build takes hours on the shared server | TASK-043 C-4 | Not built on the server: the growth check runs in CI (D-159 Q-3) |

## 2.1 Findings

| ID | Finding | Outcome |
| --- | --- | --- |
| F-1 | Fast run 1: `GrowthCheckTest` asserted that every page read rows of its tables; the deep page of the product's history at scale 100 is empty and read by an index alone (0 rows) | Fixed in checkpoint 2: only the first page must read rows; every page must fetch blocks. Fast run 2 is its one targeted retest (D-133) |
| F-2 | Run 46870978372: `build-bundle.sh` stopped at once with `IMAGE: unbound variable`: the apostrophe of `${1:?the bundle's folder}` opened a quoted word that bash closed 24 lines later; the runner's `PERF_HOST_KIND` default held the same | Fixed in checkpoint 2: no apostrophe in a parameter expansion of the scripts or the Compose file. The job of run 46873727833 is its retest |
| F-3 | Self-review before the retest: the monitor's subshell inherited `set -e` and `pipefail`, so one failed reading (a k6 container that just ended) would have ended the monitor and its memory guard; the rehearsal found the image already in the runner's store, so it never loaded the archive; the record looked for `docker/app/php-fpm.conf`, which the image does not hold | Fixed in checkpoint 2: the monitor keeps sampling; the bundle's build removes the image from the store, so the rehearsal loads the archive as the operator does; the record reads the image's copy of the pool's file |
| F-4 | The rehearsal's report (run 46873727833): P-2 read `pm.max_children` as `81`, both pools of the file joined, and so the full pool as 4,941 MiB; the application's footprint "at rest" included P-1's hashes of 128 MiB, so it exceeded the peak of the runs; P-3 listed the timing pool's `request_terminate_timeout` of 3 s beside the application's 60 s | Fixed in checkpoint 4: the first pool only, P-1 a phase of its own; the header names the build's run. The job of the next run is its retest, and its bundle is the operator's |
| G-1 | **PERF01 item 2, the stock history of every product** (`StockHistory` without a product, the page of every movement): at scale 20,000 its first page read 61,642 rows, twice its table, and every deeper page more than 10,000; at scale 50,000 after `ANALYZE` its first page read 120,051 rows of 76,738 and fetched 2,096 blocks, its deeper pages 84,122 and 80,578 rows. `stock_movements` has no index on `(recorded_at, id)`, the list's order, so each page sorts the whole table; at the ten-year volume, 1,500,000 movements, each page and its neighbour check read the table twice | A miss of PERF01's second item; its fix is an index, a migration, which D-159 leaves out of this Task: a change control for the Owner (scope item 4; EXC-82), recorded with the operator's report |
| G-2 | **PERF01 item 2, the Sales list** (RP-201): at scale 20,000 its middle page read 6,028 rows of `sales`; at scale 50,000 after `ANALYZE` (run 46873727833) its middle page read 15,028 rows and its deep page 1,528, while its first page read 29. The rows read are exactly those older than the page's position: the page's check for newer Sales (`exists` beyond the position) runs as a sequential scan, which meets the oldest rows first because the table is in the order of its inserts, although `sales` has its `(committed_at, id)` index. The cost grows with the table and the page's depth: at 600,000 Sales the second page would read about 600,000 rows. The activity log, `UNBOUNDED` at 20,000 without `ANALYZE`, is `BOUNDED` at 50,000 after it (35 to 41 blocks and 276 rows for every page): a planner's choice at a small size, no finding | A miss of PERF01's second item with G-1; its fix is in the application's query or an index, which D-159 leaves out of this Task: a change control for the Owner (scope item 4; EXC-82) |

## 3. What was built (D-159)

| Item | Where |
| --- | --- |
| The temporary performance target: its own PostgreSQL by the pinned digest, ENV-30's script with the marker `performance` and roles of its own, the performance image, k6 for each run; every container with a memory and processor limit, an OOM score of 500, the label `com.bantukasir.perf=temporary`; an internal network with no published port | `docker/perf/compose.yaml`; ENVIRONMENTS sections 2 and 17.2 |
| The performance image, starting only where `APP_ENV` and `APP_ENVIRONMENT_NAME` are both `performance`, with the release's caches and no settings check of its own (the release's accepts only drill, staging and production) | `docker/perf/Dockerfile`, `Dockerfile.dockerignore`, `entrypoint.sh` |
| The bundle and its rehearsal: built and checked in CI, never on the server, kept as the run's artifact for 14 days, never pushed to a registry or tagged (REL-10) | `tests/Performance/operator/build-bundle.sh`; `.github/workflows/performance.yml`, job `Performance bundle` |
| The one operator runner: preflight; the environment; P-1; the base dataset; the PERF01 runs; P-2; P-3; the resource monitor with its memory guard; the sanitized report; `stop` and `teardown --confirm-remove-perf-data` | `tests/Performance/operator/perf01-runner.sh` |
| P-1, Argon2id timed at the configured parameters and two stronger candidates | `tests/Performance/Argon2Timing.php`, `perf.php argon2` |
| The record of a run on the target: each budget `WITHIN`, `MISS` or `NO_SAMPLE` beside its proposal, labelled a measurement and never `FINAL_PASS`; CI's rehearsal labelled `NOT_RUN`; the trigram indexes' sizes in every record | `tests/Performance/Recorder.php` |
| The growth check of PERF01's second item, proposed for CI | `tests/Performance/GrowthCheck.php`, `Capture.php`, `perf.php growth-check`; job `Growth dataset` |
| Tests | `tests/Unit/Performance/PerformanceTargetTest.php` (L1: the environments, the setup's markers, the image, the Compose file's limits and isolation, the runner's removals, the workflow's pins and permissions); `tests/Feature/Performance/GrowthCheckTest.php` (L2: the growth check at scale 100, its verdicts); `DatasetTest` (L2: the record's verdicts on the target, the trigram indexes) |

## 4. Readings and technical choices

| ID | Reading or choice |
| --- | --- |
| C-1 | **The marker in ENV-30's script.** Route A, which the Owner approved, names "its own database made by ENV-30's script with a marker of its own"; the script refuses any marker outside its list, so `performance` joins that list in `setup.sql` and `verify.sql`. It is the one change outside the harness, CI, Compose and the documents, a name in a list of ENV-04, no business logic and no migration (D-159 item 2); recorded in D-159 |
| C-2 | **Measured at the application's port.** k6 reaches the application on the target's internal network, without Cloudflare and the shared proxy, whose configuration stays untouched (ENV-23): the budgets of section 13.1 are server times. The proxy's and Cloudflare's timeouts are P-3's, read only |
| C-3 | **The default limits.** Application 1,536 MiB and 2 processors, PostgreSQL 1,536 MiB and 1, k6 512 MiB and 0.5, the setup 128 MiB and 0.5: 3,712 MiB and 3.5 processors at most, against 14,297 MiB available in phase A (section 17.1). The preflight requires the measured available memory to hold them with 2,048 MiB to spare; the monitor stops everything below 1,024 MiB available. Each is a setting of the runner that the operator may lower, never raise beyond the headroom |
| C-4 | **Staging keeps running.** Nothing of the runner stops or reads staging, except read-only memory and limits of the containers that the operator names in `PERF_OBSERVE`, reported by alias |
| C-5 | **No removal without approval.** `run` ends by removing the target's containers and network; its volumes, image and secrets stay until `teardown --confirm-remove-perf-data`, which the operator runs only on the Owner's approval of that exact operation, and which refuses a volume of the project without the target's label |
| C-6 | **The growth check's measure.** Each page is read by the application's own query (RP-201's Sales, the activity log, the stock history overall and of the product with the most movements), timed three times, and read once more in a transaction rolled back, whose counts of PostgreSQL (`pg_stat_xact_user_tables`, `pg_stat_get_xact_blocks_fetched`) give its blocks and rows. No statement is built from a value (TR-VAL-07): no `EXPLAIN` of captured SQL |
| C-7 | **The growth scale.** 50,000 millionths by default on a push (30,000 Sales, about 75,000 lines and movements, about 150,000 audit events): the build at 20,000 took about 8 minutes, so 50,000 fits the job's 55 minutes; another scale by hand (`workflow_dispatch`, after the merge). Above 10,000 rows per large table a full scan already fails the check; the deep page's cost against the first page's is the bound. Whether this evidence meets PERF01's second item is the Owner's acceptance (D-159) |
| C-8 | **The growth check is a measurement.** Its job passes when the check ran, whatever its verdict, as the runner records a MISS without failing; the verdict and its table are in the job's summary and here. An `ANALYZE` as the local superuser precedes it, so that each page is planned on the dataset's real sizes, as autovacuum keeps them on a server |

## 5. Acceptance criteria

| Criterion | Proof | Status |
| --- | --- | --- |
| AC-048-01 | The operator's report of the runner (section 6), each budget's verdict, the reconciliation before and after each run; the growth check in CI | `NOT_RUN`: the operator's run |
| AC-048-02 | P-1 and P-2 of the operator's report; P-3 | `NOT_RUN`: the operator's run |

## 6. The operator's run (EXECUTION_CONTEXT section 16)

The operator runs it; no agent reaches the server and no agent handles a credential (ENV-03, EXC-13). The window is agreed with the other service's owner through the Owner, clear of its backup window (D-157 item 8).

| Step | Who | What |
| --- | --- | --- |
| 1 | Owner | Agrees the window with the other service's owner; staging keeps running |
| 2 | Operator | On his own machine, signed in to GitHub, downloads the artifact `perf01-bundle-8f43f7eb596756c312b85e6b82a776cae48196ba` from the summary page of the workflow `performance`'s run 46878139051 (about 200 MB; kept until 16 December 2026; after that a re-run of that run's job `Performance bundle`, or after the merge the workflow by hand, makes a new one), unzips it, and copies the folder to his account on the server |
| 3 | Operator | `bash perf01-runner.sh preflight`; on `PREFLIGHT: PASS` continues, otherwise reports `report.md` |
| 4 | Operator | `PERF_OBSERVE="<staging's application and database containers>" PERF_PROXY_CONTAINER=<the shared proxy's container> PERF_INGRESS_FILE=<BantuKasir's staging ingress file> bash perf01-runner.sh run` — each value optional, read only, never written to the report; about 45 minutes at the defaults (three runs of 300 s) |
| 5 | Operator | Sends `perf01-output/report.md` to the Owner; nothing else leaves the server |
| 6 | Owner | Approves, or not, the teardown: `bash perf01-runner.sh teardown --confirm-remove-perf-data` removes the target's own volumes, image and secrets, synthetic data only |
| 7 | Owner | Resumes TASK-048 with the report as his note (`state.sh resume`); the executor records it, the review and the pull request follow |

## 7. Guard's candidates (CE-31; D-076, D-097, D-098)

| Candidate | Where | Judgment |
| --- | --- | --- |
| — | `guard.sh --preview` of the first stop's record (2 December 2026, 01:12 WIB) | No candidate: `GUARD PREVIEW PASS` |
| `http://perf-app:8080` | `docker/perf/compose.yaml` (`APP_URL`, `PERF_BASE_URL`), the guard on `1d6ab6d` | No finding: the Compose service name of the performance target on its internal network, no host of any environment, as TASK-043's `http://bantukasir-app:8080` |
| `http://perf-app:8080`, `http://bantukasir-app:8080` | `docker/perf/compose.yaml` and this file, `guard.sh --preview` of this stop's record (2 December 2026, 19:20 WIB) | No finding: the same two Compose service names of internal networks |

## 8. Definition of Done

| Dimension | State | Reason |
| --- | --- | --- |
| Business | `BLOCKED` | AC-048-01 and AC-048-02 need the operator's run (section 6) |
| UI and UX | `N/A` | No page; PERF01 reads what the pages read |
| Backend | `N/A` | No file of `app/`, `config/`, `routes/` or `database/migrations/` changes (D-159 item 2) |
| Database | `N/A` | No migration; ENV-30's script accepts one more marker (C-1) |
| Security | `PASS` | No agent reached staging or the server; no identity or secret here; the target publishes no port and the image is never published |
| Data integrity | `BLOCKED` | The reconciliation before and after each run is the run's |
| Performance | `BLOCKED` | PERF01 `NOT_RUN` (section 6) |
| Operations | `BLOCKED` | The runner prepared and rehearsed in CI; the operator's run outstanding |
| Verification | `BLOCKED` | No suite at its final point; no review yet |
