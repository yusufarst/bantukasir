# Backup and recovery

| | |
| --- | --- |
| Status | CURRENT — written in RF-6 under D-088, 18 October 2026 (Asia/Jakarta); corrected under D-089, 18 October 2026: every decryption off the VPS, also in drills (BKP-07, BKP-08, sections 8 and 9, RB-01 steps 8 to 11, RB-02), the close of a restored session after its receipts are settled (section 11), and the open items T-21 and T-22 (finding B-1 and two nonblocking findings of the RF-6 review); amended by TASK-013, 31 October 2026: sections 4, 6 and 14 and BKP-22, resolving T-21 and T-22 |
| Phase | P9 — backup, restore, restore drills, the reconciliation of a restore, recovery-key custody and the recovery objectives |
| Replaces | The backup, retention, restore and missing-interval sections of `docs/09-operations/legacy/09-DEPLOYMENT-OPS.md` (LEGACY — SUPERSEDED, [LEGACY_INDEX](../00-governance/LEGACY_INDEX.md) section 15) |
| Decisions | D-005, D-044, D-054, D-062, D-072, D-073, D-088, D-089; [ADR-007](../adr/ADR-007-command-identity-and-idempotency.md), [ADR-009](../adr/ADR-009-command-receipts-and-reconciled-outcomes.md), [ADR-010](../adr/ADR-010-independent-backup-and-recovery-key-custody.md), [ADR-011](../adr/ADR-011-release-pipeline-environments-and-production-operation.md) |
| Related | [ENVIRONMENTS](ENVIRONMENTS.md), [OPERATIONS_RUNBOOK](OPERATIONS_RUNBOOK.md), [SECURITY_MODEL](../05-security/SECURITY_MODEL.md) section 14, [SCHEMA](../04-architecture/SCHEMA.md) sections 5.3, 5.12, 6 and 10, [PRODUCTION_DATA_SAFETY](../00-governance/PRODUCTION_DATA_SAFETY.md) |

How BantuKasir's data are copied out of the server, how a copy is proven, and how a shop is recovered from one. Rules are numbered `BKP-nn` and runbooks `RB-nn` (the runbook numbers are shared with OPERATIONS_RUNBOOK and RELEASE_PROCESS); identifiers are permanent. The operator — never an AI agent — performs every step on production and on a drill target (D-088, question 20). This document names no real account, bucket, key or location (SECURITY_MODEL SEC-SECRET-05).

## 1. Rules

| ID | Rule | Source |
| --- | --- | --- |
| BKP-01 | **Independent and encrypted.** Every production backup is encrypted on the server to the environment's recipient and stored outside the server and its provider (ADR-010). A copy on the server, or a dump made by the hosting platform alone, is not a backup. | ADR-002 item 7, ADR-010 |
| BKP-02 | **Proven, not assumed.** A backup counts only when its manifest is stored (section 4). A green job is not a restore: the restore is proven by a drill (RB-02) at least once a month, after any change of the schema, the backup tooling or the store, and before the pilot. Anything not proven is "Belum Terverifikasi" on the Owner's system status. | REQ-OPS-01, REQ-OPS-04, L-09 |
| BKP-03 | **Never over the live data.** A backup is restored only into a new, isolated target. Restoring over the live database is a destructive operation that needs the Owner's approval of that exact operation, and the runbook never asks for it. | PRODUCTION_DATA_SAFETY section 1 |
| BKP-04 | **Missing is not proof.** A result missing from restored data is not proof that a command never committed. Nothing after the backup point is replayed, re-created or edited into the database; the gap is reviewed from evidence (section 11). | BR-CMD-06, REQ-CMD-03, D-073 |
| BKP-05 | **The old world is fenced before anyone works.** After a restore, OP-04 sets a new recovery epoch and revokes every sign-in session, and both number sequences are advanced, before any user other than the Owner reaches the restored data (RB-01 phase D). | SEC-OP-04, SCH-28, D-073 |
| BKP-06 | **The Owner decides, the operator records.** Every decision about a request from before a restore and about an onboarding restore hold is the Owner's; the operator records it with OP-05. The Owner's own user-management requests are reconciled before the security changes of SEC-OP-04 are re-applied. | D-072, D-073, SEC-OP-05 |
| BKP-07 | **A decrypted copy lives only as long as its drill or restore.** A decrypted copy of a backup exists only on the operator's own machine and on the drill target of section 8, only during the drill or the restore, and is destroyed at its end. On a server it exists only as the restored data of a real restore's target (RB-01). | ENVIRONMENTS ENV-01 |
| BKP-08 | **The recovery key never enters the VPS.** Every decryption — in a restore, a drill or a check of the sealed copy — runs only on the operator's own machine or on an isolated drill target off the production and staging server (section 8). The recovery key is never copied to the VPS, to any of its containers, volumes or settings, to the hosting platform, to CI or to the repository. Decrypted data reach another machine only through an SSH tunnel from the machine that decrypted them (RB-01 steps 8 to 10). | ADR-010 item 2, D-089 |

## 2. What a backup holds

A backup is the set of ADR-010 item 1: the database dump, every stored file that `stored_files` names, and the manifest. The dump excludes the data — not the definitions — of `sessions`, `password_reset_tokens`, `cache` and `cache_locks`, so no sign-in session or one-time link comes back from a restore. It keeps `command_request_receipts`, `stale_intent_reports`, `intent_reconciliations`, the onboarding tables, `security_log_entries` and every retained table, because the restore reconciliation needs them. Outside every backup: the temporary CSV area (D-054), unreferenced files (TR-TX-05), secrets, the platform configuration, the image and logs.

## 3. Schedule

| Run | When | Started by |
| --- | --- | --- |
| Scheduled | 00.00, 05.00, 10.00, 15.00 and 20.00 Asia/Jakarta (SC-03, ENVIRONMENTS section 13; D-145) | The backup container's scheduler |
| Weekly copy and re-verification | The Sunday 00.00 run | The same run |
| Monthly copy | The 00.00 run on the 1st of the month | The same run |
| On demand | Before every production migration or release (RELEASE_PROCESS RB-20), before an operator procedure that changes data in bulk, and whenever the operator needs a fresh copy | The operator: `backup:run --reason=<code>` in the backup container |

The five daily runs serve the proposed recovery point of 6 hours (REQ-NFR-05; D-145). The recovery point counts the interval between two successful snapshots plus the run's duration (section 12), and a run may last up to its time limit of 30 minutes (section 4). The longest scheduled interval is 5 hours, so a schedule kept without a miss gives at most 5 hours 30 minutes. Four runs 6 hours apart could never give 6 hours or less. A missed or failed scheduled run makes the interval 9 or 10 hours, 9 hours 30 minutes to 10 hours 30 minutes with the run's duration, which is a breach (section 12 step 5). A shorter interval is a configuration change if the Owner wants a smaller recovery point at gate G4, within the store's free allowance. The prefix `db/6h/` keeps its name: it names the scheduled tier, not its interval.

## 4. One backup run

`backup:run` (SC-03), in the backup container. Every external program is started through the framework's process API with an argument list, never a shell string; arguments come from configuration only (THR-10). The run holds no lock that the application needs.

1. **Start.** Take the scheduler's no-overlap lock; create the backup identifier (`YYYYMMDDTHHMMSSZ-` and 8 random characters); check that the environment name equals the database marker (ENV-04) and that the private temporary area has at least twice the last dump's size free, else fail with `NO_SPACE`.
2. **Dump.** Run `pg_dump` with the backup role into the temporary area, custom format, without ownership and privilege statements, excluding the data of the four tables of section 2. Check the archive with `pg_restore --list`; an unreadable archive fails the run with `DUMP_INVALID`.
3. **Encrypt.** Hash the plaintext dump (SHA-256); encrypt it with age to the recipient; hash the encrypted file; remove the plaintext at once.
4. **Files.** After the dump has finished, read every row of `stored_files`; because the table only grows, this is a superset of the rows the dump holds. List the store's `files/` prefix. For each row whose object is missing: read the file from the read-only volume, hash it and compare with `stored_files.sha256` — a difference fails the run with `FILE_CORRUPT`, an absent file with `FILE_MISSING`, both incidents of class S1 (OPERATIONS_RUNBOOK RB-09) — then encrypt it and upload it as `files/<storage_key>.age` with the recipient's identifier in its metadata. Confirm the sizes from one listing. Existing objects encrypted to another recipient are step 7a's. A read of one object is a capped transaction and a listing is one per thousand objects, so a run reads no single object's metadata. In a new, empty bucket the run first writes the object `state/files-recipient` with its recipient, so that a first run cut short leaves nothing to encrypt again.
5. **Upload.** Upload the encrypted dump to `db/6h/`, with the store's integrity check and an Object Lock retention of 7 days; on the weekly and monthly runs upload it again to `db/weekly/` (35 days) and `db/monthly/` (93 days). Confirm each object's size from a listing of its name. A refusal by the store fails the run with `STORE_REFUSED` (for example `cap_exceeded`), an authentication failure with `STORE_AUTH`.
6. **Manifest.** Build the manifest of section 5, encrypt it, and upload it beside the dump in every tier written, with the same retention. The backup exists from this moment.
7. **Re-verify (Sunday run).** Download the encrypted dump and manifest of the newest weekly copy that the store should still hold, younger than the tier's retention, and compare their SHA-256 with the values recorded when they were uploaded; a difference or a missing object fails the run with `REMOTE_MISMATCH`, an S1 incident. This run's own copy is already stored, and its row holds its hashes although the run failed, so the next Sunday judges that copy and the failure does not last. A copy older than its retention proves nothing about the store and is not judged.
7a. **Rotation.** After a change of recipient (BKP-22), encrypt up to 1,000 existing files again, each checked as in step 4, in the order of `stored_files`, with the backup already stored. The object `state/files-recipient` holds the place of this pass, `ROTATING <recipient> <last id done> <last id to do>`, and the recipient alone once every current file is encrypted to it. A pass that is cut short goes on from its place, reads no object and holds up no backup, and it stops for that run when 5 minutes of the time limit remain. A failure here fails the run with its code, with its copy stored and its hashes in its row.
8. **Record.** Write one `backup_runs` row (SCHEMA section 5.12): outcome `SUCCEEDED`, the identifier, the sizes, the number of files uploaded, the SHA-256 of the encrypted dump and manifest objects, the store usage read after the upload; then ping the backup check of the heartbeat monitor.
9. **On any failure.** Write a `backup_runs` row with outcome `FAILED` and its failure code — never a path, a key or a message from the store that could hold one — remove the temporary files, ping nothing and exit with an error. The earlier copies are untouched.

Every step after step 1 is bounded: the whole run stops with `TIMEOUT` after 30 minutes (ENVIRONMENTS ENV-31). Each database statement of the run is limited to what remains, so that a read waiting behind another session's lock ends there too; the row of a failed run has one minute of its own after that.

The counts of the manifest and the dump come from one exported snapshot (`pg_dump --snapshot`), so that a restore compares like with like while the shop works. The dump runs with `--enable-row-security`, under which the backup role reads every entry of `security_log_entries` (OPEN_ITEMS T-23). A store's answer is read with fixed patterns, never with an XML parser, and every request goes through PHP's HTTP wrapper, never libcurl (OPEN_ITEMS T-38). A failed run's lines, a word and its code, are in `storage/logs/backup-run.log` of the backup container when the scheduler started it (RB-09). A run whose settings are not those of a backup, or whose database's marker differs (ENV-04), writes no row: it says `BACKUP_REFUSED` and exits with an error, and the backup check goes unpinged.

## 5. The manifest

A JSON document, encrypted like the dump. It holds no secret, no hostname and no personal data beyond what the counts reveal.

| Field | Content |
| --- | --- |
| `format` | `1` |
| `backupId`, `environment` | The identifier of section 4 and the environment's name |
| `startedAt`, `snapshotAt` | UTC times: the start of the run and the moment the dump's snapshot was taken |
| `release` | The application version, the commit and the image digest that wrote the data |
| `migration` | The name of the latest applied migration |
| `postgres` | The server's version |
| `dump` | Object key; encrypted size and SHA-256; plaintext SHA-256; the tables whose data were excluded |
| `files` | Count and total size, and for each file: `storageKey`, `purpose`, size, plaintext SHA-256 (as in `stored_files`) and object key |
| `counts` | The row count of every table of classes F, FS, M and S, which the restore compares |
| `recipient` | The identifier of the age recipient the dump and manifest are encrypted to, and every file unless a rotation is under way (step 7a), when a file's object names its own in its metadata |

## 6. The store

Configured by the operator when the store account is opened (gate G4); one bucket per environment.

| Item | Setting |
| --- | --- |
| Bucket | Private; Object Lock enabled; default retention in governance mode of 7 days |
| Lifecycle rules | `db/6h/`: hidden 7 days after upload, deleted one day after hiding. `db/weekly/`: 35 and 1. `db/monthly/`: 93 and 1. `files/` and `state/`: no rule — a current file is never hidden or deleted by the store; during a key rotation only, a rule on `files/` for its **superseded versions** (below). Unfinished large uploads cancelled after one day |
| Per-object retention | Set by the run at upload: 7, 35 or 93 days for the dump and manifest of each tier; files take the default |
| Caps | Rp0 for storage, downloads and every capped transaction class, so the store refuses instead of billing (D-088) |
| Alerts | The store's own cap alerts at 75 % and 100 %, to the operator |
| Keys | The server's key of ADR-010 item 7 only; the account owner's key stays with the operator and in the sealed copy |

**The superseded versions of `files/` (OPEN_ITEMS T-21).** A stored file's content never changes, so a second version of a `files/` object is the same file encrypted to a later recipient (BKP-22), and a superseded version is a copy of unchanged content. The account owner sets a rule for the rotation's window only, and removes it when the rotation has finished: on the prefix `files/`, `daysFromHidingToDeleting` of 100 without `daysFromUploadingToHiding`, which deletes a version 100 days after a newer one was uploaded and which a current version never meets. The 100 days are longer than the longest tier's 93 days and the one day of hiding, so that every dump and manifest written while the old version was current has gone first. Outside a rotation `files/` has no rule, so a hidden or superseded file stays. **The trade-off, within the window:** the server's key can upload, so a compromised server could supersede a good file with bad bytes, and the rule would delete the good version after 100 days. The window is why the rule is not permanent; a suspected leak is an incident anyway (RB-05). Versions of `state/` are a few bytes each and no rule touches them.

**Tiers per environment and profile.** The operator sets the same values in the lifecycle rules and, through `BACKUP_RETENTION`, in the run; staging always uses its own.

| Profile | Environment | `db/6h/` | `db/weekly/` | `db/monthly/` | Dumps at any time, about |
| --- | --- | --- | --- | --- | --- |
| Full | Production | 7 days | 35 days | 93 days | 43 to 50 |
| Reduced | Production, once applied | 3 days | 21 days | 62 days | 20 to 27 |
| Staging | Staging, always | 3 days | 14 days | 31 days | 18 to 25 |

**Capacity (OPEN_ITEMS T-22).** The free 10 GB belong to the store account, which holds one bucket per environment, and a run can read only its own bucket's usage. So the allowance is divided in advance:

- **Staging's share is at most 1 GB.** Staging holds synthetic data with few or no files. The run says `BACKUP_STORE_ABOVE_THRESHOLD` when its `store_bytes` passes 1 GB: its data have grown beyond its purpose, and the operator reduces them or its tiers first, because staging's copies have no value that production's lack.
- **Production's bucket** holds about 43 to 50 dumps with their manifests, plus the files; with a 50 MB dump that is about 2.5 GB plus the files.
- **The threshold for the reduced retention is 6 GB in production's bucket**, its `store_bytes`, which with staging's share is 70 % of the allowance. The run says `BACKUP_STORE_ABOVE_THRESHOLD` in its log from then on, and the operator reads the newest `store_bytes` of each environment at each restore drill (OPERATIONS_RUNBOOK section 4) and applies the reduced retention by changing the lifecycle rules and `BACKUP_RETENTION` together. The Owner's status item still turns failed at 80 % of the allowance (OPERATIONS_RUNBOOK section 5): by then the reduced retention must already be in force.

**Why 6 GB: the lock periods.** The reduced retention removes nothing at once, because a copy stays until its own lock ends. For the first 4 days after it is applied, each new `db/6h/` copy replaces one that ages out, and the usage does not fall; it falls by about 20 dumps by day 8, by about 2 more by day 36, and by the last by day 94. Meanwhile a run may add a weekly and a monthly copy at once, and the data grow. The 4 GB left above the threshold, of which staging's share is 1 GB, leave 3 GB for this: at the largest dump production can reach at the threshold, about 120 MB (6 GB over 50), three copies are under 0.5 GB, which leaves about 2.5 GB for 94 days' growth of the files and of each kept dump, so that under that growth the store does not refuse while older copies age out. Should it refuse a backup at its cap all the same, applying the reduced retention frees nothing for days: the Owner then decides on a paid exception, or the operator shrinks staging's share first.

**A rotation and the allowance.** A key rotation adds the size of the files again for 100 days (BKP-22), which costs nothing while it fits. The operator checks the room before starting. A rotation that does not fit, an urgent one included, is refused by the cap: step 7a fails the run with `STORE_REFUSED` after the backup is stored, and the rotation stops there until the Owner decides under COST_POLICY whether to pay for the room or to reduce what is kept. If the reduced retention does not fit either, the Owner decides on a paid exception (ADR-010 item 11; COST_POLICY).

## 7. Verification

| Check | Proves | When |
| --- | --- | --- |
| Archive check, hashes and the store's integrity check (section 4 steps 2 to 6) | The dump is readable and every object arrived intact | Every run |
| File check against `stored_files.sha256` | No stored file is missing or corrupt on the server | Every run, for every file not yet in the store |
| Remote re-verification (step 7) | The store still returns the bytes it received, in the weekly tier, through the server's own download path | Every Sunday run |
| Remote re-verification by the drills (RB-02 steps 3 and 10) | The backup downloaded from the store matches the manifest, and the manifest matches the SHA-256 recorded at the upload: OP-08 records a drill as passed only with that SHA-256 | Every drill |
| The aged copy (D-149) | The store still holds, and returns unchanged, a `db/6h/` copy received earlier, its age measured and recorded. RELEASE_PROCESS RB-23 step 9's backup is held only in `db/6h/`. `fetch-backup.sh` runs on it again on the drill's machine, and the manifest SHA-256 it prints must equal the one that the first drill recorded through OP-08 (RESTORE_CHECKLISTS section 2). A missing object or a difference while the copy is younger than its tier's retention (section 6) is an S1 incident (OPERATIONS_RUNBOOK RB-09), as in step 7. A copy past its retention makes the check impossible, and PIL-03 then follows the first Sunday re-verification | Once, in the session of the populated production drill (section 13) |
| Restore drill (RB-02) | The backup decrypts with the recovery key, restores, reconciles and starts the application | At least monthly; after any change of the schema, the backup tooling or the store; before the pilot, on the empty production, and within the pilot's first three trading days, on the shop's own data (section 13) |
| Full recovery estimate (section 12) | The recovery time of a lost server | At the first installation and yearly |

## 8. The restore-drill target and copies of production data

- The drill target is the operator's own machine, or another isolated machine under the operator's control that is physically or logically separate from the VPS, for example a virtual machine on the operator's computer. It is never the VPS: never the production or staging server, a Coolify environment on it, or one of their resources (ENVIRONMENTS section 2; BKP-08). While the recovery key is in use there or decrypted data are present, no AI agent runs on it (ENVIRONMENTS ENV-01, ENV-03). The same holds for the operator's machine that decrypts, and for the creation and test decryption of a key pair (BKP-20). From the moment the key is taken from its custody until every decrypted file is destroyed, no agent session, scheduled agent task or agent background process runs on such a machine, and no agent performs, watches or screenshots a step (ENVIRONMENTS section 17.2, D-142). Before each drill, the target passes the disk, memory and no-agent check of ENVIRONMENTS section 17.2. A machine that would cost money needs the Owner's approval first (COST_POLICY).
- The backup is decrypted on the operator's own machine or on the drill target itself. The decrypted dump and files exist only there; when the decrypting machine and the target differ, the decrypted data pass between them only through an SSH tunnel. At the end of the drill the operator destroys the target's database, volume and every decrypted file on every machine that held one, and the drill record says so. Destroying a drill copy is not a destructive production operation; keeping one "for later" is not allowed (BKP-07).
- The same target, with the latest production backup, is the representative data of a migration rehearsal (RELEASE_PROCESS section 5).

## 9. Recovery key and storage access

| ID | Rule | Source |
| --- | --- | --- |
| BKP-20 | **Creation.** The operator generates each environment's key pair with `age-keygen` on the operator's own machine, never on the server. The recipient goes into the backup container's settings; the private key into the operator's password manager. For production, the operator prints the private key and the storage account access, writes both to an offline USB drive, decrypts a test object with that copy on the operator's own machine (BKP-08) together with the shop's Owner, with no AI agent running on that machine from the key's generation until the copy is sealed (section 8; ENVIRONMENTS section 17.2), then seals it and hands it to the shop's Owner (ADR-010 item 3). The operator never keeps the sealed copy. Where the shop's Owner and the operator are one person, that is a stop for the Owner's decision (D-150). | D-088 (Q18b), D-150 |
| BKP-21 | **Yearly check.** Once a year, at the full recovery estimate, the Owner confirms that the sealed copy is still sealed and stored apart from the shop's devices, and the operator confirms that the password manager still holds the key. | D-088 (Q18b) |
| BKP-22 | **Rotation.** When a holder changes or a leak is suspected: generate a new key pair as BKP-20 says and, for production, **make, test and hand over the new sealed copy at once**, before setting the new recipient, because every new backup is then encrypted to the new key, and recovery never depends on one person (ADR-010 item 3). The account owner sets the rule of section 6 for superseded versions; then set the new recipient. Every new dump uses it from the next run, and each run encrypts up to 1,000 existing files again (section 4 step 7a). The rotation **finishes** when the object `state/files-recipient` names the new recipient alone and 101 days have passed since then: by that day the rule has removed every superseded version of `files/` (100 days) and the tiers have removed every dump and manifest encrypted to the old recipient (at most 93 days and one day of hiding), so that no object encrypted to it is still in the store. The operator confirms this by listing the bucket's versions; the account owner removes the rule; and only then the old private key is retired: until then it stays in the same custody, with the old sealed copy, because a restore may need it. Afterwards the operator removes it from the password manager and the Owner destroys the old sealed copy. During those 101 days the files count twice in the store's usage (section 6). A suspected leak of a private key is also an incident (RB-05): every copy encrypted to it may be readable by someone else. | SEC-SECRET-04, D-088 |
| BKP-23 | **Loss.** If the operator's copy is lost, the sealed copy restores it, and the key is rotated. If both copies are lost, every backup is unreadable: generate a new key pair at once, take a new backup, record the incident and inform the Owner; the live data are unaffected. | ADR-010 |
| BKP-24 | **Storage access.** The account owner's password, recovery codes and key follow the same custody; rotating them updates the sealed copy. The server's key is rotated as ENVIRONMENTS section 16 says. | ADR-010 item 7 |

## 10. RB-01 — Restore after loss or corruption

Used only when the live data are lost, corrupted or untrustworthy and no forward repair is possible (OPERATIONS_RUNBOOK RB-04 prefers repair). Every step is the operator's; the Owner's decisions are marked **Owner**.

**A. Decide**

1. Declare an incident of class S1 (RB-03) and inform the Owner at once.
2. **Owner:** authorize the restore as a production operation: the target, the backup to restore (the latest backup with a stored manifest from before the incident) and the conditions for reopening.
3. Stop writes: put production into maintenance mode, or stop its application container; pause the backup container's schedule.
4. Preserve the original: the old database volume and file volume stay untouched and are neither reused nor deleted; their disposal after the incident is a destructive operation that needs the Owner's approval of that exact operation (BKP-03).

**B. Prepare the target**

5. The target is a new database — after the loss of the server, a new server prepared as RELEASE_PROCESS RB-23 steps 1 to 5 describe. Never the old database.
6. Deploy the release image that the manifest names; a later release is used only if it is compatible with the manifest's migration, and its migrations are then applied afterwards as an ordinary release (RELEASE_PROCESS).
7. Create the roles and the environment marker (ENVIRONMENTS ENV-30), with new passwords.

**C. Restore**

8. Download the manifest, the dump and the files with the operator's storage access to the operator's own machine, and decrypt them there with the recovery key — never on the target or anywhere else on the VPS (BKP-08), and with no AI agent running on that machine until step 11's deletion, the executor's host session and watcher included (section 8; ENVIRONMENTS section 17.2); compare every SHA-256 with the manifest. On a difference, take the next older backup.
9. Restore the dump into the empty database with `pg_restore` run on the operator's machine through an SSH tunnel to the target database, whose port stays unpublished (ENVIRONMENTS section 9), as the migration role, without owners or privileges; then apply the grants of SCHEMA section 10 with the release image's grants procedure, and run the privilege test against the target (DB01). A difference stops the restore.
10. Copy the decrypted files from the operator's machine over SSH into the new file volume under their storage keys; check each against `stored_files.sha256`.
11. Compare the row counts with the manifest's `counts`; run `reconciliation:run` against the target. A mismatch blocks the products concerned, which RB-04 handles before they reopen. Then delete every decrypted file from the operator's machine (BKP-07); a later need downloads and decrypts again.

**D. Fence the old world, before any user**

12. Run OP-04 `restore:after` (SEC-OP-04): a recovery epoch never issued before, every sign-in session revoked, and an onboarding restore hold when the restored onboarding state is not `RELEASED` (D-072).
13. Advance `sale_number_seq` and `cash_session_number_seq` with the migration role to at least 100,000 above the restored value and above every higher number found in the gap review (section 11), so that no number already in a customer's hands is issued again (SCH-28).
14. Check that `synchronous_commit` is on (ENVIRONMENTS ENV-32).

**E. Reconcile with the Owner, with traffic closed to everyone else**

15. Open the application to the Owner only (maintenance mode with a bypass for the Owner's devices). **Owner:** sign in again on each device used before the incident. Each held request of the Owner is checked automatically: one whose identity is in the restored data answers COMMITTED; any other answers `EPOCH_STALE` and leaves a stale-intent report (ADR-009 section 3).
16. **Owner:** decide each of the Owner's own **user-management** requests first, from the surviving evidence — the standard-output copies of the security log and the platform's logs that survived, and the Owner's own knowledge; the operator records each decision with OP-05 (not committed in the restored data, with a fence).
17. Re-apply the security-relevant account changes made after the backup point that step 16 and the evidence show — deactivations, role removals, link revocations, password resets, an Owner replacement — through the product's own commands and procedures; where there is doubt, require new passwords through links (OP-02 for the Owner, the Owner's links for staff) (SEC-OP-04).
18. **Owner:** decide the onboarding restore hold, if one was set: released before the restore, or never released (D-072); the operator records it with OP-05.
19. **Owner:** decide the Owner's remaining reported requests; the operator records each with OP-05.

**F. Review the gap and reopen**

20. Review the gap as section 11 says, and record the incident's findings.
21. **Owner:** approve reopening. Remove maintenance mode. Staff sign in again; a held request of a staff member answers COMMITTED or `EPOCH_STALE` with a report, which the Owner decides and the operator records with OP-05 when it appears; until then that family stays blocked for that user (D-073).
22. Resume the backup schedule; run a backup at once; check the system status.
23. Record the measured recovery point (from the backup's snapshot to the incident) and recovery time (from step 2 to step 21) in the incident record; they are evidence for gate G4.
24. Close the incident. **Owner:** decide the disposal of the preserved volumes (step 4).

## 11. The gap after a restore

The restored data end at the backup's snapshot. What happened afterwards is lost from the database even though it happened. The review uses only existing, append-only means (BKP-04):

| Subject | Evidence | What is done |
| --- | --- | --- |
| Sales after the backup point | Receipts in customers' hands or on paper, bank transfer statements, the cashiers' account | Not re-created. The incident record lists what the evidence shows — numbers, times, totals, methods — so that the shop's own books can include them; BantuKasir's reports for the gap do not, and the record says so. The highest number seen sets the sequence advance of step 13 |
| Stock | A physical count of the affected products | The Owner adjusts each product to its count with a reason that names the incident (BR-INV-31) |
| Cash sessions | The drawers' cash; the restored sessions | A session restored as OPEN is counted and closed by its user or the Owner once the responsible user's checkout receipts are settled (SCHEMA G-27; ADR-009 section 1); its variance, which includes the lost interval, is explained by an Owner review note that names the incident (BR-CASH-19). A session opened after the backup point does not exist in the data; its cash is part of the count above |
| Receiving, issues, corrections | Paper documents, the Owner's knowledge | Entered again only as new, ordinary commands at the time they are entered, if the Owner wants them recorded; never with an earlier date (BR-INV-05) |
| Anything that cannot be settled | — | Recorded as unresolved in the incident record; the affected postings may stay blocked until the Owner decides (BR-INV-46) |

## 12. Recovery objectives (gate G4)

| Objective | Proposed | Measured as |
| --- | --- | --- |
| Recovery point | ≤ 6 hours | The longest interval between two successful snapshots over the last 30 days, from `backup_runs`, plus the run's duration |
| Recovery time | ≤ 4 hours | The restore time of the latest production drill, or before the cutover the larger of the two drills of the method below (download, decryption, restore, verification, fence and reconciliation run), plus the installation time of a new server measured at the first installation (RELEASE_PROCESS RB-23), plus the Owner's reconciliation time measured in a staging rehearsal of RB-01 phase E |

The proposals become accepted only when the Owner accepts the measured values, recorded in DECISIONS (gate G4, REQ-NFR-05). The full recovery estimate is repeated yearly with the latest measurements.

**Gate G4 precedes the cutover** (D-142; RELEASE_PROCESS RB-23 step 10). Production has no 30 days of runs before the cutover, so the method below changes how the recovery point is measured, not its objective. **The method itself needs the Owner's explicit acceptance** (OPEN_ITEMS question 40). Until he accepts it, G4 cannot be APPROVED on it, and the cutover waits.

| Step | When | What is measured |
| --- | --- | --- |
| 1. Recovery time | Before the cutover | The restore time of a drill (RB-02), plus the installation time of RB-23 steps 1 to 5, plus the Owner's reconciliation time from the staging rehearsal of RB-01 phase E (TASK-045). The restore time is the larger of two drills, because production's first backup holds almost no data: the populated staging drill of the release image, and the first production drill of the empty production (section 13). |
| 2. Recovery point before the cutover | Before the cutover, with no calendar wait (D-149) | A **provisional** value from two series, each measured on its own: (a) staging's `backup_runs` on the production schedule (section 3), over the last 7 days before staging is stopped, or since that schedule began if that is shorter, holding at least six consecutive scheduled runs, which measure each of the day's five intervals, the one from 20.00 to 00.00 included; (b) every production run from its first scheduled run until the acceptance, with at least two consecutive scheduled runs that succeeded (RELEASE_PROCESS RB-23 step 7 starts the schedule, so they exist at most about 10 hours after the deployment, plus the second run's duration, when both succeed). In each series: the longest interval between two successful snapshots, plus that series' longest run duration. The value is the largest of the two series' values and the schedule's bound of 5 hours 30 minutes (section 3), because a short series need not contain the schedule's longest interval. Within a series, a missed or failed scheduled run counts in the interval and nothing is left out. The gap between staging's last run and production's first is no interval of either series. |
| 3. Acceptance | Before the cutover | The Owner accepts steps 1 and 2 against the objectives, recorded in DECISIONS: gate G4. |
| 4. Production's own 30 days | Within the 30 days after the cutover | The recovery point measured as the table above defines it, on production's `backup_runs` alone, recorded in DECISIONS. The recovery time measured again with the restore time of the populated production drill (section 13; RELEASE_PROCESS RB-23 step 12), within the pilot's first three trading days, recorded in DECISIONS. |
| 5. A breach | Any day of those 30 | A value above the accepted one is an incident (OPERATIONS_RUNBOOK RB-05) and is reported to the Owner at once; the objective is reviewed with him. G4 then stays APPROVED only if he confirms it again. |

The method does not weaken the objectives or the 30-day definition. It orders the evidence so that the cutover does not wait 30 days for production's own runs, and step 4 completes the 30-day measurement afterwards.

**Provisional and demonstrated values.** Step 2's value is provisional. It shows that the schedule fires in production and that its runs succeed, and it is never below what the schedule permits without a miss. It does not show that the schedule holds over 30 days: missed night runs, refusals by the store as the data grow and the cap are first shown by step 4. Only step 4's value is demonstrated compliance with REQ-NFR-05. The Owner's answer A or B to OPEN_ITEMS question 40 accepts residual risk R-BKP-01 (D-149) until step 4 is recorded, and he confirms it when he accepts G4; the heartbeat's alert on a missed run, the backup item of the system status, the operator's daily check during the pilot and step 5's incident watch it meanwhile.

## 13. RB-02 — Restore drill

1. Choose the latest production backup with a stored manifest.
2. Prepare the drill target off the VPS (section 8): run the check of ENVIRONMENTS section 17.2 (disk, memory, no AI agent running) and stop on a failure; deploy the manifest's release image; create roles and the marker `drill`.
3. Download the backup to the operator's own machine, or to the drill target itself, and decrypt it there with the recovery key — never on the VPS (BKP-08); compare every SHA-256 with the manifest. When the target is another machine than the one that decrypted, the decrypted dump and files reach it only through an SSH tunnel.
4. Restore the database, apply the grants and run the privilege test; restore the files and check them against `stored_files.sha256`.
5. Compare the row counts with the manifest; run `reconciliation:run` on the target: it must be clean, because the backup came from reconciled data.
6. Rehearse the fence: run OP-04 and the sequence advance on the target.
7. Start the application on the target without traffic and check that `/up` answers 200; reach it locally or through an SSH tunnel and render one recent receipt and one session report through an Owner recovery link issued in the drill copy (OP-02 on the target).
8. Measure the time of each step, and the peak memory and disk the drill used on the target (ENVIRONMENTS section 17.2).
9. Destroy the target and every decrypted file on every machine that held one (section 8).
10. Record the drill in production with OP-08 `restore:record-drill`: kind `ROUTINE`, the backup identifier, the manifest's SHA-256, the result, the measured durations and a note; the system status then shows "Uji pemulihan terakhir" (OPERATIONS_RUNBOOK section 5).
11. A failed drill is an incident of class S3 at least (RB-03), fixed and repeated.

The same runbook on staging's backups rehearses the procedure with synthetic data, with its decryption off the VPS as well (BKP-08); a staging drill is recorded in staging only and never counts for production as a drill (REL-04, gate G4). It serves production only as the feasibility measurement of its target (ENVIRONMENTS section 17.2) and as the populated staging form below.

**Three forms of the drill at the first installation.** No business record is ever added to production to make a drill possible: no Sale, receipt, movement, session or other business record, synthetic or real, outside the shop's own work (RELEASE_PROCESS REL-07 and RB-21; D-145). The rows of `backup_runs` and `restore_drills` that the commands write are not business records.

| Form | When | What differs | What it proves | Counts as |
| --- | --- | --- | --- | --- |
| Populated staging | After the release image's digest is deployed to staging, before PRODUCTION-DEPLOY (RELEASE_PROCESS RB-23 step 7) | A staging backup that this digest made, holding staging's synthetic sessions, receipts and session reports (RELEASE_PROCESS RB-21, its populated staging form); staging's own key; recorded in staging. Steps 1 to 11 otherwise as written | That a backup made by the release image, with receipts and sessions, decrypts, restores, reconciles and renders a receipt and a session report on that image | Staging only: never a production drill. Its restore time is one value of section 12 step 1 |
| Empty production | RELEASE_PROCESS RB-23 step 9, before gate G4 and the cutover | Step 1 takes the latest production backup taken after RB-23 step 8; for the aged copy of section 7 (D-149) it is one that only `db/6h/` holds, an on-demand run or a scheduled run other than a Sunday's or the 1st's 00.00 run. That backup holds the Owner, the staff accounts, the BusinessProfile and the cash registers, and no session or receipt; the backups of RB-23 step 7 hold no Owner and do not serve. Step 7 renders the BusinessProfile, the cash registers and the staff list through the recovery link instead, and they must match production's | The decryption with production's own recovery key, the restore, the privileges, the reconciliation, the fence and the start, on production's backup and image | Production's first drill: gate G4 and the system status, and REL-04 only until the shop's data exist (RELEASE_PROCESS RB-23 step 12). It does not prove the restore of receipts and sessions |
| Populated production | RELEASE_PROCESS RB-23 step 12, within the pilot's first three trading days | Steps 1 to 11 as written, on a scheduled production backup that holds the shop's own receipts and a closed session. In the same session, before step 9, the aged copy of section 7 (D-149) | Everything step 7 asks, on the shop's own data; and, by the aged copy, that the store still returns unchanged a copy received earlier, of the age recorded | A production drill (`ROUTINE`); its restore time is checked against the accepted recovery time (section 12 step 4) |

## 14. Open items

| Item | Subject | Step |
| --- | --- | --- |
| Gate G4 | The store account, buckets and keys; the sealed copy; the first production backup and drill; the measured objectives accepted by the Owner | Before the pilot |
| Implementation | `backup:run` is TASK-013's, with REC01 up to its final point at TASK-045; the grants procedure is TASK-004's; OP-04 to OP-08 and the drill tooling, with REC02 and OPPROC01, are TASK-037's | RF-7 Tasks |
| T-21 | RESOLVED by TASK-013: the lifecycle rule of section 6 for superseded versions during a rotation, section 4 step 7a, and BKP-22 says when a rotation finishes | — |
| T-22 | RESOLVED by TASK-013: section 6 counts both environments, states staging's tiers and sets the threshold with the lock periods | — |
