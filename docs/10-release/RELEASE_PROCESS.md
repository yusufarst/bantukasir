# Release process

| | |
| --- | --- |
| Status | CURRENT — written in RF-6 under D-088, 18 October 2026 (Asia/Jakarta) |
| Phase | P10 — release, migration, cutover and rollback |
| Replaces | `docs/10-release/legacy/P10-RELEASE-UAT.md` (readiness, cutover and fallback) and the release and migration section of `docs/09-operations/legacy/09-DEPLOYMENT-OPS.md` (LEGACY — SUPERSEDED, [LEGACY_INDEX](../00-governance/LEGACY_INDEX.md) section 15) |
| Decisions | D-022, D-025, D-071, D-072, D-076, D-087, D-088; [ADR-010](../adr/ADR-010-independent-backup-and-recovery-key-custody.md), [ADR-011](../adr/ADR-011-release-pipeline-environments-and-production-operation.md) |
| Related | [UAT_PILOT](UAT_PILOT.md), [TEST_STRATEGY](../08-testing/TEST_STRATEGY.md), [ACCEPTANCE_SUITES](../08-testing/ACCEPTANCE_SUITES.md), [ENVIRONMENTS](../09-operations/ENVIRONMENTS.md), [BACKUP_RECOVERY](../09-operations/BACKUP_RECOVERY.md), [OPERATIONS_RUNBOOK](../09-operations/OPERATIONS_RUNBOOK.md), [PRODUCTION_DATA_SAFETY](../00-governance/PRODUCTION_DATA_SAFETY.md), [PRODUCT_BLUEPRINT](../01-product/PRODUCT_BLUEPRINT.md) section 12 |

How a revision of BantuKasir reaches staging and production, how its migrations are made safe, how a shop is installed and its data onboarded, and how a release is undone. Rules are numbered `REL-nn`; runbooks `RB-nn` share their numbering with the P9 documents; identifiers are permanent. Nothing here authorizes a release: the Owner authorizes each one (gate RELEASE), and the operator, never an AI agent, carries it out (D-088).

## 1. Rules

| ID | Rule | Source |
| --- | --- | --- |
| REL-01 | **One exact authorization per release.** The Owner authorizes a production release by naming its target environment, its revision (tag, commit and image digest), its operation (deploy; the reviewed list of migrations; any operator procedure) and its window. A passing check, a merge, a tag or an earlier approval is not that authorization. Each staging deployment needs its own explicit authorization too, naming the tag and image digest and the operation (gate STAGING-DEPLOY, D-142). An authorization names only a digest that exists when it is given: for V1 the Owner first authorizes the release of the final candidate verified on staging (RELEASE-AUTH), and then, once the release image of `v1.0.0` is built and verified on staging, its production installation by that digest (PRODUCTION-DEPLOY). Every acceptance of the scan gate's list is for development and CI only: each authorization for staging or production carries the Owner's own decision for that environment on each high or critical finding still present (section 4). | PROJECT_RULES section 5, PDS §2 |
| REL-02 | **The operator releases.** Agents prepare the release — code, migrations, the release record draft, the rehearsals in local environments — and the operator deploys, migrates and verifies (ADR-011 item 1). | D-088 |
| REL-03 | **Staging first, same image.** Every release is deployed to staging with the same image digest and verified there before production (ENVIRONMENTS ENV-05). | ADR-011 |
| REL-04 | **Backed up and drilled.** A production release needs a successful backup less than one hour old, taken by the release runbook; a release with a migration also needs a production restore drill that passed within the last 35 days (BACKUP_RECOVERY RB-02). The first installation has neither yet: its first backup and drill follow it (RB-23 steps 7 and 9; D-145). | PDS §2, ADR-010 |
| REL-05 | **Safe migrations only.** Migrations are forward and additive, classified as section 5 says, rehearsed on a populated isolated target and applied once by the migration job of ADR-011 item 7, never by a container start. | PDS §2, SCH-50, ARC-64 |
| REL-06 | **Destructive needs its own approval.** A migration or step that deletes or rewrites retained data is destructive; it needs the Owner's approval of that exact operation, named in the release record, and the preflight refuses it otherwise. | PDS §1, SCH-54 |
| REL-07 | **Verification writes nothing.** Checking a production release creates no Sale, movement, session or other business fact; it uses reads, the health route and the reconciliation (section 7). | PDS §4 |
| REL-08 | **Rollback is a deploy, never a restore.** A release is undone only by deploying the previous image where the release record states that it is compatible with the current schema, or by a forward fix. Restoring a backup over live data is never a rollback (PDS §1). | PDS §1 |
| REL-09 | **Every release is recorded.** Each release has a release record (section 9) and a release integrity report (section 4). | T-10 |
| REL-10 | **The publication guard applies.** Nothing reaches the public repository or the public registry without the publication guard of D-076: the tag that triggers the release workflow is pushed only with its own authorization, after the guard. | D-076 |

## 2. Who does what

| Step | Agent (executor) | Reviewer (planning agent or a separate session) | Operator | Owner |
| --- | --- | --- | --- | --- |
| Code and migrations of the release | Writes, tests, rehearses locally | Reviews | — | — |
| Release candidate and integrity report | Prepares | Checks | — | — |
| Authorization (gate RELEASE) | — | — | — | Decides (REL-01) |
| Tag and push | Only with its own authorization (REL-10) | — | — | Authorizes |
| Staging deployment and rehearsal | — | — | Performs | — |
| Production deployment, migration, verification | — | — | Performs | Is told the result |
| Release record | Writes it into the repository from the operator's report, without real identities | Checks | Reports | Accepts the release |

## 3. Versions and candidates

- Versions are `vMAJOR.MINOR.PATCH`; `v1.0.0` is the first production release of V1. PATCH: fixes without a schema change; MINOR: features or additive and expand migrations; MAJOR: a release that removes a capability or contracts the schema in a way an older image cannot use.
- A release candidate is one commit on `develop` (ADR-011 item 3) whose CI checks pass and whose release notes list every change, every migration with its class and every Task it closes. The release notes of each candidate and release are `docs/10-release/release-notes/<tag>.md` (TASK-044).
- **The candidate tag** is `vMAJOR.MINOR.PATCH-rc.N`, N from 1, for example `v1.0.0-rc.1`: the version it would become, for staging (TASK-044). Its commit is on `develop` or `main`; a release tag's commit is on `main`. The release workflow refuses every other tag or commit (`scripts/release/check-tag.sh`; TASK-014).

## 4. Release candidate checks and the integrity report

The release workflow (ADR-011 item 5) builds the image and runs, on it:

1. the application starting in role `web` against an ephemeral PostgreSQL with the release's migrations applied, `/up` answering 200;
2. the start-up check refusing a missing or default setting, in both roles (SEC-SECRET-03);
3. a scan of the image's file system for secrets and of its packages for known vulnerabilities, with open-source tools chosen by the operations Task;
4. a check that no development dependency and no test fixture is in the image.

The scan of item 3 reports every finding and fails on a high or critical finding that has a fix, has an unknown fix state, is known to be exploited, or is outside the accepted list, and on a report it cannot trust (`scripts/checks/image-scan-gate.sh`, `scripts/checks/image-scan-accepted.json`; D-112, D-115). That list is a temporary acceptance for development and CI, every entry of it, D-139, D-140 and D-144 among them: passing it authorizes no deployment to staging or production, and it does not replace the review of section 12. A request for STAGING-DEPLOY, RELEASE-AUTH or PRODUCTION-DEPLOY carries the scan result of its digest, and the Owner decides for that environment on each high or critical finding still present (D-142).

The workflow publishes the image these checks passed, under its version only, never a floating tag, and refuses a version already published; its result is the digest. `.github/workflows/release-dry-run.yml` runs the same path without publishing when a file of the path changes (TASK-014).

The **release integrity report** (template `docs/10-release/templates/RELEASE_INTEGRITY_REPORT.md`, which the workflow fills with what it knows), attached to the release record, states: the version, commit, tag and image digest; the base image digests; the lockfile hashes; the CI run and its results; the suites and their status on this revision (TEST_STRATEGY section 8); the migrations, each with its class and rehearsal evidence; the scan results; the publication guard's result; the compatibility of the previous image with the new schema; known issues; and the cost inventory unchanged or its approved exceptions (COST_POLICY).

## 5. Migration safety

| Class | Examples | Rule |
| --- | --- | --- |
| Additive | A new table; a new nullable column; a new index built concurrently; a new check added `NOT VALID` and validated afterwards | Applied in one release |
| Expand | A new column filled by a backfill | Expand, then backfill in bounded batches outside the request path, then verify, then let the code depend on it — the backfill runs as a console command of the migration job, never in a request |
| Contract | Removing a column or table no longer used; tightening a constraint | Only in a later release, after the expand is in production and verified; destructive when it removes data (REL-06) |
| Destructive | Deleting or rewriting retained data (classes F, FS, M, S, L of SCHEMA section 4) | Never without the Owner's approval of that exact operation (PDS §1); none is foreseen in V1 |
| Privilege | Grants and revokes | By migration only (SCH-45), followed by the privilege test |

| ID | Rule | Source |
| --- | --- | --- |
| REL-20 | Every migration is reviewed as SQL (SCH-51) and carries its class, its expected duration and lock impact, and its verification queries: row counts, constraints valid, privileges equal to SCHEMA section 10, and a clean `reconciliation:run`. A production rollback never relies on a down migration. | SCH-51, PDS §2 |
| REL-21 | Rehearsal on a populated isolated target: with the provisional benchmark dataset in CI or locally for every migration; and, for every migration that changes or moves existing data, on a restore-drill target holding the latest production backup (BACKUP_RECOVERY section 8). An empty database is never enough. | PDS §2, TECHNICAL_RULES section 13.2 |
| REL-22 | DDL waits at most the migration role's `lock_timeout` of 5 seconds (ENVIRONMENTS ENV-31); an index on a large table is built concurrently, in its own migration step outside a transaction. | ENV-31 |
| REL-23 | **Preflight** (`release:preflight`, run by the migration job before it migrates): the operator's typed environment name equals the configuration and the database marker (ENV-04); in production a successful backup less than one hour old exists; the pending migrations are exactly the release record's list; no migration is marked destructive without the approval reference; `synchronous_commit` is on; the backup container's schedule is paused, as the operator confirms. Any failure stops the job before the first statement. The first installation has no backup yet and no table to hold one (RB-23 step 9 takes the first after the migrations), so the operator may type `--first-installation`. It is accepted only when the catalog shows the database truly empty, with nothing beyond what the setup of ENV-30 leaves: the schema `public`, plpgsql and pg_trgm with its members. Any other schema, relation in any schema, function, operator, type, extension, large object, collation, text search object, publication or other object made after the server's initialization refuses it. It waives the backup and nothing else (TASK-014, D-116). | ADR-011 item 7, D-116 |
| REL-24 | A migration that needs no write stop still runs in the authorized window; one that does runs in maintenance mode. | PDS §2 |

## 6. RB-20 — Deploying a release

**Before the window**

1. The Owner's authorization (REL-01) is recorded.
2. The release integrity report is complete; the reviewer has checked it.
3. Staging: deploy the digest, run the migration job with the preflight, run section 7's checks and the staging regression of the release (UAT_PILOT section 2 where the change touches a workflow); record. On a shared server the deployment keeps the ingress of ENVIRONMENTS section 9.1: OPERATIONS_RUNBOOK RB-14 part F's check passes after the deployment and before section 7's checks or any tester (D-146).
4. For a release with a migration: a production drill passed within 35 days (REL-04).

**In the window (production)**

5. Tell the shop when the window starts; the window lies outside opening hours unless the Owner authorized otherwise.
6. Pause the backup container's schedule; run `backup:run --reason=PRE_RELEASE`; the run must succeed. A first installation has no table for it yet: RB-23 step 7.
7. If the release has migrations: switch on maintenance mode (`php artisan down`), with a bypass only for the operator: a request for the path that the application's `APP_MAINTENANCE_BYPASS_SECRET` holds gives that browser the way past the maintenance page, and nothing more (ENVIRONMENTS section 11).
8. Run the migration job, `bantukasir-migration-job` in a one-off container of the release image (its usage is at the top of `docker/app/migration-job.sh`): preflight (REL-23), then the migrations, then the verification queries of REL-20.
9. Deploy the new digest to the application and backup resources, with `APP_RELEASE_IMAGE_DIGEST` set to it: an image cannot hold its own digest, and the manifest of a backup names it (BACKUP_RECOVERY section 5). If step 7 switched on maintenance mode, the application resource also gets `APP_START_IN_MAINTENANCE=1`: the mode is a file of the old container, and the new container, without this setting, would serve the shop at once. With it, the container switches the mode on before it serves. On a shared server, RB-14 part G step 4's check of the ingress passes before step 10 (D-146).
10. Run the checks of section 7; switch off maintenance mode (`php artisan up`, in the new container), and remove `APP_START_IN_MAINTENANCE` from the resource. Until its next start the setting does nothing more; a restart before it is removed only switches the mode on again.
11. Resume the backup schedule and run a backup at once.
12. Report the result to the Owner and for the release record (section 9).

Commands sent while maintenance mode is on are answered before any route runs, so they leave no receipt and no fact; the client treats them as uncertain and resolves them afterwards (INTERACTION_CONTRACTS section 2).

## 7. RB-21 — Checking a release

Read-only checks (REL-07), by the operator, and by the Owner or a staff member where a person must sign in:

1. `/up` answers 200 through Cloudflare; the web heartbeat is green.
2. The privilege check `db:check-privileges` — a read-only comparison of the catalogue with SCHEMA section 10 — passes.
3. `reconciliation:run` is clean.
4. The system status shows current evidence for all five items.
5. A person signs in and opens Beranda, the till page with an OPEN session, a recent receipt and a session report — reads only; no Sale, no movement, no session is created for the check.
6. The logs show no new error.

**Three forms of the check.** No business record is ever created in production to make a check possible: no Sale, receipt, movement, session or other business record, synthetic or real, outside the shop's own work (REL-07, D-145). The operational rows that the commands themselves write, such as `backup_runs`, `reconciliation_runs` and `restore_drills`, are not business records.

- **Populated staging.** On staging, which holds the synthetic data of RB-23 step 6: at least one OPEN session, one closed session with its report, and receipts of Sales. If no session is OPEN, one is prepared before the check: a staging cashier's account opens it, with synthetic data. The check itself still creates nothing. Steps 1 to 6 as written. Every digest bound for production first passes this form, on the same digest (REL-03; RB-23 step 7).
- **Empty production.** At the first installation, before the cutover (RB-23 steps 7 to 10), production holds no session, receipt or business record. Steps 1 to 3 and 6 run as written after RB-20 step 9. Steps 4 and 5 run after RB-23 step 8, when the Owner can sign in:
  - Step 4: the disk item passes, and so does reconciliation once step 3 has run. The other items may only show "Belum Terverifikasi" for evidence a first installation cannot have yet: no weekly re-verification before the first Sunday after the first weekly copy; no drill before RB-23 step 9; no usage of the store before the first backup has finished. No item shows "Gagal". RB-23 step 9 reads the status again after the drill.
  - Step 5: the Owner signs in and opens Beranda, the till page with no session and the lists of sessions and receipts, which are empty. The check reads only and creates nothing. The rendering of a receipt and a session report on that digest is proved by the populated staging form.
- **Populated production.** Every later production check (RB-20) runs steps 1 to 6 as written, on the shop's own data.

## 8. RB-22 — Rolling back

1. A failure found before the shop resumes: if the release record states that the previous image works with the new schema (additive and expand migrations), deploy the previous digest; otherwise prepare a forward fix as a new release. A migration that failed part-way on PostgreSQL rolled back in its own transaction; the database stays at the previous migration and the previous digest is deployed. Either digest keeps `APP_START_IN_MAINTENANCE=1` until RB-20 step 10, so that the shop does not resume before the checks.
2. A failure that damaged data is an S1 incident (OPERATIONS_RUNBOOK RB-03): repair by RB-04, or restore by BACKUP_RECOVERY RB-01 with the Owner's authorization — never by restoring over live data.
3. Record the rollback in the release record. On a shared server, the digest deployed by a rollback passes OPERATIONS_RUNBOOK RB-14's check after a deployment (part F for staging, part G step 4 for production) before the shop or a tester uses it (D-146).

## 9. The release record

Written into `docs/10-release/records/` from the operator's report, one file per release (`RELEASE-<version>.md`, from the template `docs/10-release/templates/RELEASE_RECORD.md`), without real identities: the version, commit, tag and digest; the Owner's authorization (date and reference); the window; the pre-release backup's identifier; the migrations applied and their verification results; the checks of section 7; the operator's role (never a name in the public repository); incidents and rollbacks; the integrity report. The folder is created with the first record.

## 10. RB-23 — First installation

For each new shop, before its pilot. Steps 1 to 5 are also the server rebuild of BACKUP_RECOVERY RB-01. The gates of D-142 order them: steps 1 to 3 and 5 for staging are gate TARGET-STAGING; step 4's store is G4-STORE; step 6 runs under STAGING-DEPLOY, and with it TASK-045 and TASK-048 complete gate TARGET; steps 2, 3 and 5 for production are TARGET-PRODUCTION, and step 4's production key pair and sealed copy are G4-SEALED, all before step 7. Step 7 runs under PRODUCTION-DEPLOY, after RELEASE-AUTH and the release image's own staging verification (TASK-050 scope items 1 and 2).

1. Gate TARGET: the server, Cloudflare, the firewall and the certificate (ENVIRONMENTS sections 5 to 9 and 17); on a shared server, the ingress of ENVIRONMENTS section 9.1 by OPERATIONS_RUNBOOK RB-14, staging's in phase A and production's in phase C (D-146).
2. Coolify: the project, the environments `staging` and `production`, and their resources (ENVIRONMENTS section 6). Record the time each step takes: it is part of the recovery-time estimate (BACKUP_RECOVERY section 12).
3. The databases, roles and markers of both environments (ENVIRONMENTS ENV-30).
4. The backup store, its buckets and keys, and both key pairs generated on the operator's machine; the production sealed copy tested and handed to the Owner (BACKUP_RECOVERY BKP-20).
5. The heartbeat checks, each alert tested once.
6. Staging, each deployment with the Owner's authorization of that candidate (STAGING-DEPLOY): deploy the release (RB-20); rehearse every operator procedure (suite OPPROC01); run gate DEVICES with the shop's real devices (DEVICE_VERIFICATION); run UAT (UAT_PILOT section 2); rehearse the cutover of RB-24 with synthetic data.
7. Production, with the Owner's authorization of the exact release image (gate PRODUCTION-DEPLOY), whose digest was deployed to staging and verified there first (REL-03): by RB-21 in its populated staging form, and by a restore drill of a staging backup that this digest made (BACKUP_RECOVERY RB-02, its populated staging form). Deploy the release, by RB-20 without its step 4, because production's first drill is step 9 (REL-04), and without its step 6's backup, whose table does not exist yet, and with `--first-installation` on the migration job (REL-23). RB-20 step 11 then starts the backup schedule and runs a backup. Those backups are taken before step 8, so they hold no Owner and serve no drill of step 9. RB-20 step 10's checks are RB-21 in its empty-production form: steps 1 to 3 and 6 now, steps 4 and 5 after step 8. If its migrations stop part-way, the database is no longer empty and has no table of backups, so the job refuses it with the option and without it. Stop there and report to the Owner: the way on is to recreate that database by ENV-30, a destructive operation that needs his approval of that exact operation (PRODUCTION_DATA_SAFETY section 1). Then run OP-01 `owner:bootstrap` with the shop's name and the Owner's email; hand the link to the Owner directly (OPERATIONS_RUNBOOK OPR-06); record the Owner recovery facts (OPERATIONS_RUNBOOK section 8).
8. **Owner:** set the password; complete the BusinessProfile; create the cash registers; create the staff accounts and hand over their links, telling each person to report a password they did not set (D-056). Then RB-21 steps 4 and 5 in their empty-production form, with the Owner.
9. A production backup taken after step 8, and the first production drill of it, both of the empty production that steps 7 and 8 leave (BACKUP_RECOVERY RB-02, its empty-production form). The backup is the latest when the drill starts (RB-02 step 1): a scheduled run, or `backup:run --reason=ON_DEMAND`. It is one that only `db/6h/` holds: an on-demand run, or a scheduled run other than a Sunday's 00.00 run or the 00.00 run on the 1st of the month, because step 12 downloads it again as the aged copy (D-149). No business record is added to production for them. Then the Owner reads the system status. The drill item shows "Berhasil" and the store's usage is shown. The backup item shows "Berhasil", or "Belum Terverifikasi" only for the weekly re-verification that has not run yet. No item shows "Gagal". The measured objectives go to the Owner for gate G4 (BACKUP_RECOVERY section 12).
10. **Owner:** accept gate G4 on step 9's measured values, recorded in DECISIONS. Gate DEVICES ran on staging in step 6 (D-142).
11. The cutover RB-24, only after step 10, then the pilot (UAT_PILOT section 3).
12. The populated production drill, within the pilot's first three trading days: a complete RB-02 of a scheduled production backup taken after the first trading day's sessions are closed, so that it holds the shop's own receipts and a closed session with its report (BACKUP_RECOVERY RB-02, its populated production form; section 12 step 4). A failure is an incident (RB-02 step 11), and the Owner's acceptance of the pilot waits until the drill passes. It is the drill of PIL-04 (UAT_PILOT section 3). Until it passes, a production release with a migration needs it first: the empty production's drill does not satisfy REL-04 for a database that holds the shop's data. In the same session, before RB-02 step 9, the operator re-verifies the aged copy: step 9's backup fetched again from `db/6h/` and compared as BACKUP_RECOVERY section 7 and RESTORE_CHECKLISTS section 2 say (D-149; PIL-03). A missing object or a difference while the copy is younger than its retention is an S1 incident. It stops the pilot's acceptance and the rest of TASK-050 until the incident is handled.

## 11. RB-24 — Cutover: master data and opening stock

Onboarding is started and released **once** for a shop's business data; after its release, stock enters only through receiving, and corrections use adjustment, reversal and cost correction (D-071, D-072, BR-INV-24). The cutover is therefore rehearsed on staging first (RB-23 step 6).

1. Prepare the product master (gate G2): the CSV import of DC-04 or entry by hand; verify the list with the Owner.
2. **Owner:** start onboarding ("Mulai masa input stok awal", RC-12). Ordinary postings and Sales are refused while it is active (G-10).
3. Count the stock. Enter it as opening stock, at most 100 rows per command, with zero counts on the checklist (RC-11); correct mistakes before the release only by withdrawing a zero count or reversing an OPENING and entering its one replacement (D-087).
4. **Owner:** review the checklist until every product is counted or zero, and the stock list matches the count. No database lock is held while people count (TR-TX-03).
5. Run `backup:run --reason=ON_DEMAND`.
6. **Owner:** release onboarding ("Akhiri masa input stok awal", RC-13). It is final.
7. Cashiers open their sessions with an explicit opening amount (Rp0 is valid); selling starts and the pilot begins.

## 12. Gate RELEASE for V1

V1 is released for a shop only when PRODUCT_BLUEPRINT section 12 holds: every requirement accepted on the release revision (every suite of ACCEPTANCE_SUITES at FINAL_PASS on it, TEST_STRATEGY section 9); gates P7-G1 to P7-G3 approved (D-082, D-086, D-087); gates G1 to G4, DEVICES and TARGET satisfied with real evidence; the independent review of every vulnerability that remains in the image, which the temporary acceptance of D-112 does not settle, with curl and libcurl reassessed again, the update of `trixie-backports` included (D-113, OPEN_ITEMS T-38); the Owner's authorization of the exact target, revision and operation; and the pilot accepted by the Owner (UAT_PILOT section 3, suite RELEASE01). The Owner's acceptance is recorded in DECISIONS.

D-142 orders the gate in three parts, each naming only what exists when it is given:
- **RELEASE-AUTH, before TASK-050.** It needs TASK-049 `DONE`, so G1 to G3, DEVICES, TARGET and G4-SEALED are already recorded. It also needs the runbooks approved; the final candidate named by its commit, candidate tag and the image digest verified on staging; the independent review of every vulnerability remaining in that image and the Owner's own decision for production on each finding still present; and the target, operation and window. It authorizes bringing that commit into `main`, the tag `v1.0.0` and the image's publication (REL-10), not a deployment. The acceptances of the scan gate's list, D-139, D-140 and D-144 among them, are for development and CI only and do not count.
- **PRODUCTION-DEPLOY, before the production installation (RB-23 step 7).** The release workflow builds the image of `v1.0.0` again, so its digest differs from the candidate's. That digest is deployed to staging under its own STAGING-DEPLOY and verified there (RB-21 in its populated staging form, a restore drill RB-02 of a staging backup that the digest made, READY01, and every suite that TS-32 invalidates); a high or critical finding of its scan that RELEASE-AUTH's review does not cover goes to the Owner for production. Then the Owner authorizes the production installation of that exact digest (REL-01, REL-03).
- **RELEASE, complete.** It adds G4, accepted before the cutover (RB-23 step 10), the populated production drill passed (RB-23 step 12), every suite `FINAL_PASS`, and the pilot accepted. It binds TASK-050's `DONE`.

## 13. Open items

| Item | Subject | Step |
| --- | --- | --- |
| N-12 | The transition from the planning branch to `develop` and `main` | Before the first implementation Task |
| Gate RELEASE | The Owner names the operator (gate OPERATOR, before TASK-044), authorizes the release of the final candidate (gate RELEASE-AUTH, before TASK-050) and the production installation of the release image's exact digest (gate PRODUCTION-DEPLOY, inside TASK-050) (D-142) | Before the first staging deployment, before TASK-050, and before the production installation |
| Implementation | The release workflow, `release:preflight`, `db:check-privileges` and the grants procedure, with their tests (DB01, READY01) | RF-7 Tasks |
