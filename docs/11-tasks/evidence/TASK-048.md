# TASK-048 evidence — Performance verification

| | |
| --- | --- |
| Task | [TASK-048](../tasks/TASK-048-performance-verification.md), review class V |
| Instruction | Continuous execution, D-101, as the delegation of the tick printed it (EXECUTION_CONTEXT CE-01): `RUN start TASK-048`, 2 December 2026 01:05 WIB, the selection of CE-10 at `origin/develop` `538c1e3` after the verified merge of TASK-044's pull request #75; then `RUN resume TASK-048` (resume 1 of 3), 2 December 2026 17:52 WIB, with the Owner's decision D-159 as its note; then `RUN resume TASK-048` (resume 1 of 3), 2 December 2026 20:12 WIB, with the Owner's decision D-160 as its note |
| Executor | Agent `bk-executor-high`, model `claude-opus-5-5`, effort High from the table of EXECUTION_CONTEXT section 19; review and verification by `bk-reviewer-high` |
| Branch and base | `task/TASK-048-performance-verification`, from `538c1e33ae2baecf8cbdbf4ab105b1a13c338579` (`origin/develop`, the squash merge of #75) |
| Preflight (EXC-20, EXC-21, EXC-23) | The tree clean but for `Claude outputs/` and `plan-p0-p11-review.patch`, which this Task leaves alone; the stash untouched; no branch or pull request of TASK-048 locally or on GitHub, and no open pull request; the executor state at `BUILD` for TASK-048 with this session's lock, the merge of #75 verified (CE-61). TASK-043 and TASK-044 `DONE`; gates OPERATOR (D-150) and TARGET-STAGING (D-153) SATISFIED; G2 OPEN, which is no gate of this Task (D-142). No MCP server. At the resume: the tree as the first stop left it (`e638626`), nothing uncommitted. At the second resume: the tree as the second stop left it, `e36b57c` committed and unpushed, `origin` at `8f43f7e`, nothing uncommitted. PHP, ESLint and `tsc` are not installed natively, so every check but the guard runs in CI (D-108) |
| State | Stopped with `OWNER_DECISION` for the consolidated change-control proposal that D-160 asked for (section 9), with the server's run on HOLD (D-160). The build is pushed as `8f43f7e` (three fast runs of the ten of CE-46); the records `e36b57c` and this one are committed locally and unpushed, because a push of documents alone would only repeat a passed fast run (D-160: no redundant testing); no pull request yet. No application query, migration or runner changed after D-160 |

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
| The growth dataset and check again, unchanged code | Job `Growth dataset` of run 46878139051 on `8f43f7e` | 2 December 2026, 19:08 to 19:21 WIB | 12 min 52 s, the dataset 10 min 8 s | `PASS` for the job (C-8), read at the second resume: the same dataset (30,000 Sales, 75,012 lines, 76,738 movements, 152,903 audit events, reconciliation `CLEAN`); its verdict `UNBOUNDED` again. The Sales list's pages read exactly the rows of run 46873727833 (29, 15,028, 1,528); the stock history's first and middle pages read other counts (117,062 and 77,595, against 120,051 and 84,122), its deep page the same 80,578: finding F-5 |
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
| F-5 | **G-1's counts are not exact** (D-160 item 3). "Most rows read of one table" is the sum, for that table, of the page's statement and its neighbour check, so it can exceed the table's rows. At scale 20,000 the history's first page read 61,642 rows, twice its table of about 30,800 movements: both statements scanned it whole, serially, because the table (about 4 MiB) is below PostgreSQL's `min_parallel_table_scan_size` of 8 MiB. At 50,000 the table is 10,346,496 bytes, above it, and the counts lie between one and two reads of the table and differ between two runs of the same data and code (first page 120,051 and 117,062, middle 84,122 and 77,595, deep 80,578 twice). `pg_stat_xact_user_tables` counts only the reads of the session's own process; a parallel worker's reads are not in it. The probable cause is therefore parallel scans whose workers' reads the capture misses, so the counts and blocks of G-1 are lower bounds; the serial counts would be about 153,500 (first), 115,100 (middle) and 149,600 (deep). The Sales list's counts are equal in both runs: `sales` (4,071,424 bytes) is below the threshold. The verdict is unchanged: every page of the history reads far more than 10,000 rows | Not corrected: the measurement is the harness's, inside D-159, but its correction goes with the remediation in one build (section 9, R-3 (a)), whose capture is serial and names the table; two captures of one page must then be equal |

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

**HOLD (D-160).** The server's run is on HOLD: nothing of this section is done until the Owner lifts it. The bundle of run 46878139051 is superseded by the change-control proposal of section 9 and is not to be run: it holds the code that G-1 and G-2 change, so a run of it would be repeated. After the remediation is approved and built, its own bundle replaces it, and section 9.11 replaces the steps below.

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
| `http://perf-app:8080`, `http://bantukasir-app:8080` | The same two files, `guard.sh --preview` of D-160's record (2 December 2026, 20:33 WIB) | No finding: the same two Compose service names; D-160's record adds no other candidate |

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

## 9. The change-control proposal of D-160 (for the Owner's approval)

**Status: PROPOSED, not approved.** Nothing in this section is built. D-160 asked for one consolidated proposal before any application query or migration changes; the runner and the harness are also left as they are, so that the whole change is built once and checked by one cycle of CI (section 9.12). The server's run stays on HOLD.

### 9.1 The decisions asked

| Q | Decision asked | Recommendation |
| --- | --- | --- |
| Q-1 | The one-time exception to EXC-82 of section 9.2: the remediation R-1 and R-2 of G-1 and G-2 built, reviewed and merged within TASK-048, with no additional Task | Approve |
| Q-2 | The reach of R-2's neighbour check: **A** the Sales list and the stock history only (G-1, G-2); **B** A and the activity log, the largest table, whose same check was `UNBOUNDED` at scale 20,000 before `ANALYZE`; **C** every keyset list's neighbour check, nine queries (section 9.9, limitation 7) | **B**: the three lists that the growth dataset makes large and that the check measures; C touches six more suites for lists that the growth dataset does not build |
| Q-3 | The benchmark's limits of section 9.8: the target's application and PostgreSQL at 1,024 MiB each, equal to staging's reported limits, the runner reading staging's actual limits and refusing a difference that has no recorded reason; and 1,024 MiB each recorded in ENVIRONMENTS section 17.2 as the intended limits of staging and production | Approve, and confirm the production limits |
| Q-4 | The growth evidence of section 9.9: `BOUNDED` required at two scales in CI, 50,000 and 100,000 millionths, recorded as scaled evidence with its stated limitations, never as ten-year compliance and never `FINAL_PASS` by scale alone | Approve |
| Q-5 | P-3 and the completeness gate of section 9.10: every mandatory measurement resolved, or `RESULT: INCOMPLETE`; Cloudflare's origin timeout recorded as the documented fixed value of the Free plan, because no step on the server can read it | Approve |
| Q-6 | The one runner and one report of section 9.11; the teardown stays a separate command after the Owner's approval of that exact operation, because it removes volumes | Approve |

### 9.2 The exception to EXC-82 (Q-1)

Proposed wording, recorded as FD-11 in FRAMEWORK_DEVIATIONS and in DECISIONS only when approved:

> For TASK-048 alone and once, the remediation of its growth findings G-1 and G-2 — R-1 (one additive migration) and R-2 (the neighbour checks of the keyset lists that Q-2 names) — is built, reviewed and merged within TASK-048, instead of by a Task of the baseline's change control (EXC-82). The rest of EXC-82 holds: the change invalidates the `FINAL_PASS` of the suites it touches (TS-32, section 9.7), which run again in CI on the pull request's final head and on `develop`, and on the `v1.0.0` candidate in TASK-049. TASK-048's one review (CE-40) reviews R-1 and R-2 at the depth of class A, because they touch sales, stock and database integrity (D-133); a MUST-FIX gets the targeted verification. No other defect that a verification Task finds is fixed this way.

### 9.3 R-1 — the migration (G-1)

`database/migrations/<date of the build>_000001_add_stock_movements_recorded_at_id_index.php`, after `2026_11_17_000001_create_restore_drills_table`; a merged migration is never changed (EXC-41), so the index is a new migration.

- `protected $connection = 'pgsql_migration';` and `public $withinTransaction = false;`: REL-22 builds an index on a large table concurrently, in its own step outside a transaction; this is the first migration of the repository to do so.
- Its statements, in order:
  1. `select i.indisvalid from pg_catalog.pg_index i join pg_catalog.pg_class c on c.oid = i.indexrelid join pg_catalog.pg_namespace n on n.oid = c.relnamespace where n.nspname = 'public' and c.relname = 'stock_movements_recorded_at_id_index'`;
  2. only when it returns `false`, the index that an earlier concurrent build left invalid: `DROP INDEX CONCURRENTLY public.stock_movements_recorded_at_id_index` — an index of no data, never a row;
  3. unless it returns `true`: `CREATE INDEX CONCURRENTLY stock_movements_recorded_at_id_index ON stock_movements (recorded_at, id)`.
- Header (REL-20): class additive (RELEASE_PROCESS section 5, "a new index built concurrently"); no row written or moved, so REL-21's second rehearsal, on a production backup, does not apply. Lock impact: SHARE UPDATE EXCLUSIVE on `stock_movements` only, which lets every read and every command's movement insert continue; the build waits for the transactions that write the table, at most the migration role's `lock_timeout` of 5 seconds (ENV-31); beyond it the migration fails, leaves an invalid index, and the next run of the job replaces it (RB-22). Expected duration: measured by the rehearsal of REL-21 on the base dataset of 100,000 movements and recorded in the release record. Verification: the job's queries of REL-20, among them "no invalid index" (`Verification::findings`); `db:check-privileges` unchanged, an index having no grant.
- Where it runs: production is not installed, so there it runs on an empty database at the first installation; staging, which holds only the Owner's bootstrap, gets it with the `v1.0.0` digest. Cost: one more index entry per movement, about 30 bytes, within the PERF01 runs that measure the Sale commit with it.
- SCHEMA's index list of `stock_movements` gains it, with TR-PAGE-01's order as its reason.

### 9.4 R-2 — the neighbour checks (G-1, G-2; Q-2)

Each keyset list reads its page, then asks whether a row lies beyond the page's other end, to decide `previousCursor` (and `nextCursor` on a backward page). Today that question is `select exists(select * from … where <scope and filters> and (<time>, id) > (?, ?))`. PostgreSQL plans an `EXISTS` for its first match on the assumption that matching rows are spread evenly through the table, and so chooses a sequential scan; but the table is stored in the order of its inserts, which is the list's time order, so the scan for newer rows meets every older row first (G-2: exactly the rows before the page's position). The same holds for the history once R-1 gives it its index.

The change asks for the nearest such row in the list's own index order instead, limited to one row, and keeps everything else:

| Query | Today | Proposed |
| --- | --- | --- |
| `App\Queries\Sales\SaleRecords::exists()` (RP-201) | `->exists()` on `scoped($viewer, $filters)` and the position | `->orderBy('s.committed_at', $order)->orderBy('s.id', $order)->limit(1)->value('s.id') !== null`, with `$order` `asc` for `>` and `desc` for `<`: `select "s"."id" from "sales" as "s" where <scope and filters> and (s.committed_at, s.id) > (?::timestamptz, ?) order by "s"."committed_at" asc, "s"."id" asc limit 1` |
| `App\Queries\Inventory\StockHistory::exists()` (RP-402) | `->exists()` on `scoped($filters)` and the position | the list's own `order()` turned to the probe's direction, then `->limit(1)->value('m.id') !== null`: by `(m.recorded_at, m.id)`, or by `m.product_sequence` for one product |
| `App\Queries\Audit\ActivityLog::exists()` (option B) | `->exists()` | the same, by `(occurred_at, id)` |

- The answer is the same truth value under the same scope and filters: the viewer's scope (a cashier's own Sales, CAP-21; the Owner's every Sale, CAP-22), every filter and the cursor's re-reading (TR-PAGE-03) come from the same `scoped()` and `beyond()`. The probe returns one internal identifier, which is discarded: no payload, no cursor, no cost and no role's channel changes (AUTH02, BR-COST-08).
- Its cost is one descent of the list's index and a few row reads, whatever the page's depth and the table's size: `sales_committed_at_id_index`, `sales_actor_committed_at_id_index` for a cashier, R-1's index, `stock_movements_product_sequence_unique` for one product. The planner keeps that plan as tables grow, because its alternative, a whole scan and a sort, grows with the table.
- No other query, no write path, no command and no route changes.

### 9.5 R-3 — the growth check and its job (harness and CI, inside D-159)

- (a) The capture runs `SET LOCAL max_parallel_workers_per_gather = 0` in its rolled-back transaction, so that the counts are the whole plan's and repeatable (F-5); the timed reads keep the server's settings.
- (b) The record names the table of the most rows read, so that a figure such as the product history's deep page, 1,728 rows of one table at scale 50,000, is attributed and not assumed.
- (c) One more list: a cashier's own Sales (CAP-21), the cashiers' everyday view, on `sales_actor_committed_at_id_index`.
- (d) The job `Growth dataset` fails on `UNBOUNDED` (D-160: no `UNBOUNDED` result is accepted), where C-8 let it pass.
- (e) The job runs at two scales, 50,000 and 100,000 millionths, as two parallel jobs of one run on GitHub's free runners for this public repository: the build took 10 min 8 s at 50,000 in run 46878139051, so 100,000 is expected at 20 to 35 minutes, within the job's 55. Both must be `BOUNDED` (section 9.9).

### 9.6 Regression tests

| ID | File | What it proves | Where it runs |
| --- | --- | --- | --- |
| RT-1 | `tests/Feature/Inventory/LedgerTablesTest.php` | The index inventory gains `CREATE INDEX stock_movements_recorded_at_id_index ON public.stock_movements USING btree (recorded_at, id)`, valid | Fast run (a changed PostgreSQL file) |
| RT-2 | `tests/Feature/Inventory/RecordedAtIndexMigrationTest.php`, new | The migration runs outside a transaction and builds concurrently; a second run on a valid index changes nothing; a build that a held writing transaction makes fail on the migration role's `lock_timeout` leaves an invalid index, which the next run drops and builds valid (the harness's race worker and barrier) | Fast run |
| RT-3 | `tests/Feature/Sales/SalesPagesTest.php` | For the Owner and for a cashier, without and with each filter: `previousCursor` and `nextCursor` present exactly when a Sale lies beyond, at the first, a middle and the last page, forward and backward; the neighbour check's statement, read from the query log, is an ordered read limited to one row and never `exists(` | Fast run |
| RT-4 | `tests/Feature/Inventory/StockPagesTest.php` | The same for the history overall, of one product, of an adjustment's products, by type and by dates | Fast run |
| RT-5 | `tests/Feature/Audit/AuditViewsTest.php` (option B) | The same for the activity log | Fast run |
| RT-6 | `tests/Feature/Performance/GrowthCheckTest.php` | The capture is serial and repeatable (two captures of one page equal) and names its table; the cashier's list is measured | Fast run |
| RT-7 | `tests/Unit/Performance/PerformanceTargetTest.php` | The Compose defaults of 1,024 MiB; the runner's completeness gate (`RESULT: INCOMPLETE`, exit status 7); discovery and P-3 by read-only commands only; `nginx -T` and `php-fpm -tt` for the image's timeouts; the growth job at both scales and failing on `UNBOUNDED` | Fast run (unit suite) |
| RT-8 | `tests/Unit/Performance/TimeoutResolverTest.php`, new | The effective value of each timeout of section 9.10 from fixtures: an argument, an environment variable, BantuKasir's ingress file, a label of the application container, the version's default; two sources that disagree, an unknown version and an unparsed file give `MISSING`, never a guess | Fast run (unit suite) |
| — | The job `Growth dataset` at both scales | `BOUNDED` for every list: the acceptance evidence of G-1 and G-2 | The `performance` workflow on the same push |
| — | The job `Migration rehearsal` of `ci.yml` | R-1 by `release:migrate` on the populated base dataset, with REL-20's verification (REL-21) | CI on the pull request's final head (CE-44) |

### 9.7 The suites that TS-32 invalidates

| Suite | Why | Run again |
| --- | --- | --- |
| DB01 | R-1, a migration, and its rehearsal (REL-21, REL-22) | CI on the pull request's head and on `develop`; its final point, operations verification, unchanged |
| INV01 | The stock history's paging (R-1, R-2) | CI on the head and on `develop`; TASK-049 on the `v1.0.0` candidate |
| INV03 | The history filtered to an adjustment's products (R-2) | The same |
| AUTH01, SESSION10 | The Sales list's scope and the cursor's re-reading (R-2, REQ-SALE-12) | The same |
| AUTH02 | The reads whose channels it inspects (R-2; no payload changes) | The same |
| UX01 | The list pages' paging controls follow the cursors (UXP-201, UXP-402, and with option B the activity log's page) | The same |
| AUDIT01 | Option B only: the activity log's paging | The same |
| REC01, REC02 | The schema that a backup and a restore carry gains one index | Their own final point (TASK-045, TASK-050); not yet `FINAL_PASS` |
| PERF01 | Its subject | The growth job at both scales; the server's run of the remediated bundle |

The suites that TASK-044 recorded `FINAL_PASS` on `d8c10ac` are already due again on the `v1.0.0` candidate since D-158 (TS-32), so the change adds no separate run of them.

### 9.8 The benchmark's limits (D-160 item 2; Q-3)

- **What the repository holds.** ENVIRONMENTS section 17.2 says each BantuKasir container gets a memory limit in Coolify "recorded here as sizes"; no size is recorded there, nor in D-153's record of phase A. Staging's limits of 1,024 MiB for the application and 1,024 MiB for PostgreSQL are the Owner's report, not a fact that this repository or an agent can verify (ENV-03). No production limit is recorded anywhere.
- **Where 1,536 MiB came from.** C-3 is this Task's own choice of D-159's build, to give the dataset's build headroom; no requirement sets it, and it is no measurement. A benchmark at limits other than the deployment's measures another configuration, so the difference has no justification to propose.
- **Proposed.** The defaults of `docker/perf/compose.yaml` and the runner become 1,024 MiB for the application and 1,024 MiB for PostgreSQL; the processors stay 2.0 and 1.0, with k6 at 512 MiB and 0.5 and the setup at 128 MiB and 0.5 (2,688 MiB and 3.5 processors at most, against 14,297 MiB available in phase A). The runner reads staging's application and PostgreSQL limits, read only (section 9.11), records them beside the target's, and refuses to start when they differ, unless the operator gives `PERF_LIMITS_DIFFERENCE` a reason, which the report prints for the Owner's acceptance. Where staging has no processor limit, the report says so beside the target's explicit ones (D-159 Q-3).
- **What 1,024 MiB means for the measurements.** In the rehearsal the pool's eight workers took at most 52 MiB each, 416 MiB together (run 46878139051). Argon2id holds its memory cost per hash, so eight sign-ins at once at P-1's candidate "more memory" (128 MiB) would need about 8 × (52 + 128) = 1,440 MiB, beyond 1,024. P-2 therefore gains the check `pm.max_children` × (the largest worker + the candidate's memory cost) within the application's limit, and P-1 reports which candidates pass it; AC-048-02 sets the parameters only from those.

### 9.9 Growth evidence, the discrepancy and the limits of a scaled dataset (D-160 item 3; Q-4)

- **The discrepancy of G-1** is reconciled in F-5: the counts add the page and its neighbour check, and at 50,000 they miss the reads of parallel workers, so they are lower bounds that vary between runs; R-3 (a) makes them exact and repeatable. A second, smaller difference: the dataset's `heavyProductMovements` (314) counts the designated product of 10,000 movements at full scale, while the check's `productMovements` (359) is the product with the most movements, another one; both are correct.
- **Representative evidence.** The growth dataset keeps the proportions of TECHNICAL_RULES section 13.2 (at 50,000: 30,000 Sales, 75,012 lines, 76,738 movements, 152,903 audit events, 5 % of the ten-year volume). The proposal requires `BOUNDED` at 5 % and at 10 %: at each scale, no page reads more than 10,000 rows of one table and no deeper page costs more than four times the first page's blocks plus 64; between the scales the evidence records each page's blocks side by side, so that work that grows with the table shows.
- **What a scaled `BOUNDED` does not prove**, stated in every record of it:
  1. the full volume is not built: 600,000 Sales, 1,500,000 lines and movements and 3,000,000 audit events stay an extrapolation;
  2. a B-tree grows a level as the table grows, about one more block per descent: bounded, not constant;
  3. the planner may choose otherwise at full size; R-2's ordered probe on a matching index is the plan whose alternative grows with the table, which is an argument, not a measurement;
  4. CI's dataset fits in memory; blocks fetched count reads from the cache and the disk alike, so the work compares and the time does not;
  5. the data are synthetic (seed 43, spread evenly over the period); a shop's seasons and catalogue (G2 OPEN) differ;
  6. the filtered views — dates, type, number, register, several products — are not measured; only the unfiltered lists, one product's history and, with R-3 (c), a cashier's Sales are;
  7. six other keyset lists use the same neighbour check (sessions, receiving documents, manual issues, the cost worklist, unresolved requests, the security log) and the onboarding checklist a similar one; the growth dataset does not make them large, and they are not measured (option C of Q-2, or carried as an open item);
  8. GitHub's runner is not the server.
- **Therefore** a scaled `BOUNDED` is recorded as "PERF01 item 2, measured `BOUNDED` at 5 % and 10 % of the ten-year volume", never as ten-year compliance and never `FINAL_PASS` by itself. Whether it meets PERF01's second item is the Owner's acceptance at TASK-048's record, with these limits named.
- **Not proposed:** building the full volume. Through the Actions it would take several hours, beyond a CI job's 60 minutes; a bulk loader outside the Actions would be new code whose data no command produced.

### 9.10 R-4 (part 1) — P-3's effective timeouts and the completeness gate (D-160 item 4; Q-5)

Today P-3 reads the proxy's command-line arguments and greps the ingress file; it lists a source as `NOT_RUN` and still ends `RESULT: COMPLETE`. Proposed: each setting below is resolved to its **effective** value with its source, by read-only commands, in a PHP resolver of the performance image (`tests/Performance/TimeoutResolver.php`, `perf.php timeouts`), which reads the runner's inputs on its standard input and prints only these fields.

| Layer | Setting | Read from |
| --- | --- | --- |
| The image (the release stage that staging runs) | PHP-FPM `request_terminate_timeout` of the pool `www`; nginx `fastcgi_read_timeout`, `client_body_timeout`, `send_timeout`, `keepalive_timeout` | `php-fpm -tt` and `nginx -T` in the target's application container: the configuration as loaded, not the files |
| The database | The runtime role's `lock_timeout`, `idle_in_transaction_session_timeout` and statement limits | `pg_db_role_setting` of the target's database, made by ENV-30's script as staging's was |
| The shared proxy | Its version | The image's version label, or `traefik version` |
| | The entry point of BantuKasir's HTTPS routers (from the ingress file): `respondingTimeouts` read, write and idle | Traefik's API on the proxy's own loopback when it answers (it gives effective values); otherwise the arguments, the `TRAEFIK_` environment variables and a static file, each read for these keys only, then the version's documented default for a key that no source sets |
| | The servers transport of the service that BantuKasir's routers name: `forwardingTimeouts` dial, response header, idle connection | The labels of staging's application container (keys of `serverstransport` and `forwardingtimeouts` only), the ingress files, the static default transport, then the version's default |
| BantuKasir's ingress | Any timeout or transport its files set | `bantukasir-ingress-common.yaml` and `bantukasir-ingress-staging.yaml`, read through the proxy container and parsed as the JSON they are |
| Cloudflare | The origin's response timeout | **Documented**, not measured: 125 s, fixed on the Free plan (ENVIRONMENTS section 7); Q-5 |
| The client | The wait before UNCERTAIN | The repository: 65 s (ENVIRONMENTS section 7; TECHNICAL_RULES section 9) |

- A value is `RESOLVED` with its source, or `MISSING`: when no source can be read, when two sources disagree and the API does not answer, when a static file cannot be parsed (the image has no YAML or TOML parser, so such a file is `MISSING` rather than guessed), or when the proxy's version has no default in the resolver's table, which the build takes from Traefik's documentation for the versions it names.
- The relations of TECHNICAL_RULES section 9 and TR-TIME-03 are then checked and printed: every proxy and web-server timeout at least 60 seconds, or unbounded, so that the application decides the outcome; the client's wait above the application's limit; every finite timeout of the path plus the hard end of about 90 seconds within the record-check wait of 10 minutes.
- **The completeness gate.** `RESULT: COMPLETE` only when every mandatory measurement is present: the preflight; staging's limits; P-1's hashes; every run's budgets with samples and both reconciliations `CLEAN`; P-2's pool, peaks and fit; every row of P-3 `RESOLVED` or documented; the sanitizer's pass. Otherwise `RESULT: INCOMPLETE` with the list of what is missing, exit status 7. An incomplete report is never PERF01's evidence.

### 9.11 R-4 (part 2) — one runner, one report (D-160 item 5; Q-6)

`tests/Performance/operator/perf01-runner.sh` keeps its commands `preflight`, `run`, `stop` and `teardown --confirm-remove-perf-data`, and gains `status`, which reads the progress only.

- **Discovery, automatic and read only.** Staging's application container is the one running BantuKasir's release image; its PostgreSQL the PostgreSQL container on that container's own network; the shared proxy the Traefik container on it. Each is found by `docker ps` and `docker inspect`, reported by alias, never by name; when a search finds none or more than one, the runner stops at preflight and the operator names it in `PERF_OBSERVE` or `PERF_PROXY_CONTAINER`. Nothing is written to another container, the proxy, staging's database or the server's files; no `docker exec` into a container other than the target's except the read-only `cat` of BantuKasir's own ingress files and the API's `GET`, both in the proxy.
- **The report.** One file, `perf01-output/report.md`: the header (revision, CI run, image), preflight, discovery, the limits beside staging's, P-1 with the fit, the dataset, the runs, P-2, P-3, the completeness table, the result. The sanitizer also redacts the hostnames that it reads from the ingress files' rules; a report that still holds an address, a name or a path fails the sanitizer and must not be sent (exit status 6). The runner prints the report's SHA-256, which the operator sends with it.
- **The operator's steps after approval and the lift of the HOLD:** the Owner agrees the window (D-157 item 8, the other service's exclusive operation window kept); the operator downloads the new bundle, copies it to the server, runs `bash perf01-runner.sh run` (about 45 minutes) and sends `report.md` and its SHA-256; the Owner approves, or not, `teardown --confirm-remove-perf-data`.

### 9.12 R-5, and the cost of the change

R-5, the documents: SCHEMA (the index), ENVIRONMENTS sections 2 and 17.2 (the limits, the runner), TECHNICAL_RULES section 13.2 (the scaled growth evidence and its limits), FRAMEWORK_DEVIATIONS (FD-11), DECISIONS, this evidence, CURRENT_HANDOFF last.

No money, RAM, Task, server access, deployment or destructive operation. One build of R-1 to R-5 after approval, then one push: one fast run (its changed PostgreSQL files and the unit suite) and the `performance` workflow (the bundle, the growth job at both scales); fixes, if any, as one checkpoint (D-133). Then the stop for the operator's run while the HOLD stands; the operator's report; one review; the pull request, whose final head runs the command contract and the image checks once (CE-44).

### 9.13 Unchanged

Integrity, RBAC, privacy and costing: no write path, command, payload, role or cost changes; the cursor never grants access. Populated migration safety: REL-20 to REL-22, the rehearsal on the populated base dataset, the job's verification. Shared-server isolation: D-157 item 8; ENV-23, no change to the shared proxy or firewall. D-157 and D-159 in full; the executor state; FULL V1 (D-130); every gate, check and scanner; no infrastructure identifier or credential in the repository.
