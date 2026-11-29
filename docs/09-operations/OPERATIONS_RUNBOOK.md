# Operations runbook

| | |
| --- | --- |
| Status | CURRENT — written in RF-6 under D-088, 18 October 2026 (Asia/Jakarta); corrected under D-089, 18 October 2026: OPR-04, because no restore drill runs on the VPS (finding B-1 of the RF-6 review); amended by TASK-002, 19 October 2026: section 5, the backup store's usage as a fifth item of the system status, by the Owner's answer (COPY_DECK section 22); amended under D-146, 29 November 2026: RB-13's Cloudflare ranges, the new RB-14, and section 9; amended under D-147, 29 November 2026: RB-14's phase A in one session, A.2, E.11, F.1 and G.4, and section 9 |
| Phase | P9 — operator procedures, scheduled commands, the evidence of the system status, monitoring, incident response and maintenance |
| Replaces | The maintenance, reconciliation, monitoring and incident paragraphs of `docs/09-operations/legacy/09-DEPLOYMENT-OPS.md` and `docs/09-operations/legacy/P9-OPERATIONS.md` (LEGACY — SUPERSEDED, [LEGACY_INDEX](../00-governance/LEGACY_INDEX.md) section 15) |
| Decisions | D-034, D-048, D-049, D-063, D-068, D-072, D-073, D-087, D-088, D-089, D-146, D-147; [ADR-010](../adr/ADR-010-independent-backup-and-recovery-key-custody.md), [ADR-011](../adr/ADR-011-release-pipeline-environments-and-production-operation.md) |
| Related | [ENVIRONMENTS](ENVIRONMENTS.md), [BACKUP_RECOVERY](BACKUP_RECOVERY.md), [SECURITY_MODEL](../05-security/SECURITY_MODEL.md) section 14, [ROUTE_CONTRACTS](../03-workflows/ROUTE_CONTRACTS.md) section 7, [PRODUCTION_DATA_SAFETY](../00-governance/PRODUCTION_DATA_SAFETY.md) |

How the operator runs and watches an installation, and what is done when something goes wrong. Rules are numbered `OPR-nn`; runbooks `RB-nn` share their numbering with BACKUP_RECOVERY and RELEASE_PROCESS; identifiers are permanent. Every operation here is the operator's, a person with technical access to the server; no AI agent performs any of them (D-088, question 20). The runbooks name no real address, account or credential (SECURITY_MODEL SEC-SECRET-05).

## 1. Rules

| ID | Rule | Source |
| --- | --- | --- |
| OPR-01 | **Authorized operations only.** A production operation needs the Owner's authorization of its exact target, revision and operation (gate RELEASE), except the routine operations of section 9 that this runbook, once approved by the Owner, covers as a standing instruction. A destructive operation needs the Owner's approval of that exact operation (PRODUCTION_DATA_SAFETY section 1); a general request to "fix" or "restore" is never that approval. | PDS §1, §5; D-088 |
| OPR-02 | **Positive identification.** Before any procedure, the operator confirms the environment from its configuration and its database marker (ENVIRONMENTS ENV-04); every procedure asks the operator to type the environment's name and refuses on a difference. | PDS §2, SECURITY_MODEL section 14 |
| OPR-03 | **Operations record.** The operator keeps a private operations record, outside the repository, of every operation on staging and production: date and time, environment, procedure or command, the Owner's authorization where needed, the result and any incident. Operator procedures also write their audit event and security log entry (SECURITY_MODEL section 14). | PROJECT_RULES section 5 |
| OPR-04 | **Heavy work outside opening hours.** A cost recovery, a projection rebuild, a migration and an update that restarts a container run outside the shop's opening hours unless an incident requires otherwise. | TECHNICAL_RULES section 9 |
| OPR-05 | **Never by hand.** No business fact, balance, projection, sequence or file is changed with SQL or a file tool. Repairs use only the procedures of this document and the product's commands; the one exception is the sequence advance of a restore (SCH-28), done with the migration role as BACKUP_RECOVERY RB-01 step 13 says. | BR-INV-46, PDS §1, SCH-46 |
| OPR-06 | **Links reach their owner only.** A one-time link that a procedure prints goes from the operator's terminal to the person it is for, directly; the operator never uses it, never stores it and never sends it through a channel the person has not confirmed. | SECURITY_MODEL SEC-ACC-05, section 14 |

## 2. Operator procedures

Console commands of the application, run by the operator inside the target environment's application container with the runtime role (SCHEMA SCH-46). Their effects are SECURITY_MODEL section 14; their commands are ROUTE_CONTRACTS section 7. Each is rehearsed on staging before the pilot and after every change to it (suite OPPROC01).

| ID | Command | Used | Runbook |
| --- | --- | --- | --- |
| OP-01 | `owner:bootstrap` | Once, at installation | RELEASE_PROCESS RB-23 |
| OP-02 | `owner:recover` | When the Owner has lost access | RB-10 |
| OP-03 | `owner:replace` | When another person becomes the Owner | RB-11 |
| OP-04 | `restore:after` | After every restore, and in every drill | BACKUP_RECOVERY RB-01, RB-02 |
| OP-05 | `restore:reconcile` | For each Owner decision after a restore | BACKUP_RECOVERY RB-01 |
| OP-06 | `costing:recover` | To resolve a cost-incomplete mark that the replay budget refused | RB-12 |
| OP-07 | `projection:rebuild` | To repair a projection after a reconciliation incident | RB-04 |
| OP-08 | `restore:record-drill` | After every production restore drill | BACKUP_RECOVERY RB-02 |

### RB-10 — Owner recovery (OP-02)

1. The Owner asks the operator for recovery in person, or by a call that the operator makes to the telephone number recorded for the Owner at installation, and states the recovery phrase that the Owner chose at installation and that only the Owner and the operator's private record hold.
2. The operator confirms that the account is the one active Owner account and runs OP-02. The procedure issues a RESET link, replacing any earlier link, and revokes every sign-in session of the Owner account.
3. The operator hands the link to the Owner directly (OPR-06). The Owner sets a new password within 60 minutes.
4. If identity cannot be verified this way, the operator does not run the procedure and the Owner proves identity in person.

### RB-11 — Owner replacement (OP-03)

1. Authorization evidence, kept in the operator's private record:
   - a written, dated and signed request of the outgoing Owner naming the new Owner and the new Owner's email; or
   - when the outgoing Owner cannot sign, written evidence that the new person now runs the business, together with the written confirmation of the client that funds the installation.
2. The operator verifies the new Owner's identity in person and runs OP-03 with the outgoing account's internal identifier. The outgoing account is deactivated, never deleted; an OPEN cash session of the outgoing Owner stays OPEN and unchanged (D-087).
3. The operator hands the new FIRST_PASSWORD link directly to the new Owner.
4. The new Owner closes any OPEN session of the outgoing Owner with "Tutup sesi oleh Pemilik" and a physical count (WF-09), and may later anonymize the former account (D-043).
5. The sealed copy of the recovery key and storage access is reviewed: if the outgoing Owner held it, the key is rotated and a new copy handed to the new Owner (BACKUP_RECOVERY BKP-22).

## 3. Scheduled commands

SC-01 to SC-04 are ENVIRONMENTS section 13. The operator does not run them by hand except: `reconciliation:run` after a restore, a rebuild or an incident (RB-04, RB-01); `backup:run --reason=<code>` before a release (RELEASE_PROCESS RB-20). A scheduled command that fails writes its failure (sections 4 and 5); none retries forever.

## 4. Monitoring and alerts

| Signal | Means | First action | Runbook |
| --- | --- | --- | --- |
| Web check missed (heartbeat) | The public `/up` failed through Cloudflare, or the server, the application container or its scheduler is down | Check the server over SSH, the containers in Coolify and Cloudflare's status | RB-06 |
| Backup check missed | No successful backup for more than 7 hours | Read the latest `backup_runs` rows and the backup container's log | RB-09 |
| Reconciliation check missed | The daily reconciliation did not complete | Run it again by hand and read its log | RB-04 |
| Store cap alert at 75 % or 100 % | The backup store is near or at its free allowance | Apply the reduced retention | BACKUP_RECOVERY section 6 |
| `store_bytes` at each restore drill, or `BACKUP_STORE_ABOVE_THRESHOLD` in `storage/logs/backup-run.log` of the backup container | A bucket has passed its threshold: 6 GB in production, 1 GB in staging | Read the newest `backup_runs` row of each environment; apply the reduced retention in production, reduce staging's data or tiers | BACKUP_RECOVERY section 6 |
| The Owner reports "Status sistem perlu dicek" | A status item failed or is "Belum Terverifikasi" | Open the item of section 5 | Section 5 |
| Certificate expiry within 60 days | From the operator's calendar | Renew | RB-07 |

The heartbeat monitor alerts the operator by email; the operator may add the Owner as a second recipient. The application itself sends no email (D-049).

`monitor:heartbeat` (SC-04) pings the web check only after the public `/up` answered 200. `/up` answers in maintenance mode too, and SC-04 alone of the scheduled commands runs in it, so a release's window (RELEASE_PROCESS RB-20) raises no web alert while the application and its database answer (TASK-039; OPEN_ITEMS T-39 (b)). The other scheduled commands do not run during a window: one that covers 03.00 skips that night's reconciliation, whose check then alerts, and the operator runs it by hand after the window (RB-04).

## 5. Evidence behind the system status (UXP-611)

COPY_DECK section 11.11 names the five items and their values; this section fixes the evidence behind each (COPY_DECK section 21.2). The page reads all five in one request; a failed read is UXS-22, never a passing look. An item that is failed or "Belum Terverifikasi" also raises the attention item "Status sistem perlu dicek" on Beranda (UXI-064).

| Item | Evidence | "Berhasil :waktu" and ":durasi yang lalu" | "Gagal :waktu" | "Belum Terverifikasi" |
| --- | --- | --- | --- | --- |
| Cadangan data terakhir (`config.system_status.backup`) | The newest `backup_runs` rows of the environment | The newest run succeeded, at most 7 hours ago | The newest run failed | No run has ever succeeded; or the newest success is older than 7 hours (shown with its age); or the Sunday re-verification failed or has not run for 8 days — so a new installation shows it until the Sunday after its first weekly copy |
| Uji pemulihan terakhir (`config.system_status.restore`) | The newest `restore_drills` row | The newest drill passed, at most 35 days ago | The newest drill failed | No drill has been recorded; or the newest pass is older than 35 days |
| Ruang penyimpanan (`config.system_status.disk`) | Free and total space of the file system that holds the file volume, measured when the page is read | "Tersisa :ukuran dari :total", with at least 20 % free | "Tersisa :ukuran dari :total" shown in the failed state when less than 20 % is free | The measurement could not be made |
| Rekonsiliasi harian (`config.system_status.reconciliation`) | The newest `reconciliation_runs` row of every product (scope `ALL`), and every row of either scope after it | The newest run of every product completed with no mismatch, at most 26 hours ago, and no run since failed or found a mismatch | The newest run of every product, or a run of one product (RB-04) since, failed or found a mismatch; "Insiden rekonsiliasi" links to UXP-414 while an incident is open (UXI-375) | No run of every product has been recorded; or the newest is older than 26 hours (shown with its age). A run of one product never stands for the daily run |
| Penyimpanan cadangan (`config.system_status.backup_store`) | `store_bytes` of the newest successful `backup_runs` row, against the store's free allowance of 10 GB (ADR-010 items 4 and 11; BACKUP_RECOVERY section 6) | "Terpakai :ukuran dari :total", below 80 % of the allowance | "Terpakai :ukuran dari :total" shown in the failed state at 80 % of the allowance or more, when the operator applies the reduced retention (BACKUP_RECOVERY section 6) | No successful run has recorded the usage |

Each threshold is judged by the application's clock when the page is read (`App\Queries\Operations\SystemStatus`, TASK-039); a row dated more than five minutes after that clock, beyond the drift of two synchronized clocks, proves nothing and is "Belum Terverifikasi". An age is shown in minutes, the largest unit of COPY_DECK section 1.3 (OPEN_ITEMS T-25).

The backup store's usage against its allowance is the fifth item, as ADR-010 item 11 says, by the Owner's answer of 19 October 2026 to the question of TASK-002 ("A — Tampilkan"); the operator also acts on the store's cap alerts (section 4).

## 6. RB-03 — Incident response

| Class | Examples | Response |
| --- | --- | --- |
| S1 — integrity, security or data loss | A reconciliation mismatch; a stored file missing or corrupt; a suspected compromise or leaked secret; lost or corrupted data; a restore needed | At once; the Owner is told at once |
| S2 — the shop cannot sell | The server, the application or the database is unavailable during opening hours | At once during opening hours |
| S3 — protection degraded | Backups failing or overdue; a drill failing or overdue; a certificate expiring within 30 days; less than 20 % disk free | Within one day |
| S4 — minor | A single non-critical function or a cosmetic fault | The next release |

Steps for every incident:

1. **Classify** and open an entry in the operations record (OPR-03).
2. **Tell the Owner** at once for S1 and S2; for S3 the same day.
3. **Contain.** Stop the affected writes — a reconciliation block already does this for one product; maintenance mode for wider damage; revoke sessions and rotate secrets for a security incident (RB-05).
4. **Preserve evidence.** Keep logs, the database and the volumes as they are; delete nothing.
5. **Recover** with the runbook of the incident; a restore only by BACKUP_RECOVERY RB-01, with the Owner's authorization.
6. **Verify.** Reconciliation clean, system status current, heartbeat checks green.
7. **Record** what happened, the times, the actions and the evidence. A summary without real identities may be added to the repository by an agent from the operator's report.
8. **Review** the cause; a fix is an ordinary change through change control (PROJECT_RULES section 6), with a test that would have caught it.

## 7. Runbooks for specific incidents

### RB-04 — Reconciliation incident (BR-INV-45, BR-INV-46)

1. SC-01 found a mismatch and blocked the product's postings, or reported a difference in a running total or an active barcode mapping; the Owner sees it on "Insiden rekonsiliasi" (UXP-414, UXP-415). Postings of that product are refused `POSTING_BLOCKED`; other products continue.
2. Nothing is reopened and nothing is edited (OPR-05).
3. The operator and the Owner read the detail code and the product's stock and cost history, and find the cause: an application defect that wrote a wrong projection, or a fact that should not exist. A fact that should not exist is an S1 security incident (RB-05), because the runtime role cannot write one.
4. If the defect can happen again, it is fixed first by a release (RELEASE_PROCESS).
5. **Owner:** request the rebuild. The operator runs OP-07 `projection:rebuild` for the product (or for the Sale whose running totals differ, or for the token whose active mapping differs). The procedure recomputes the projection from immutable facts under the same guards as the commands that write it, writes the corrected projection and an audit event, and never changes a fact (SEC-OP-07). If the facts themselves fail validation, it refuses and changes nothing; the incident stays open for the Owner to decide, and a restore (RB-01) is considered only with the Owner's authorization.
6. Run `reconciliation:run` for the product again; it must be clean.
7. **Owner:** reopen the product's postings with "Buka kembali mutasi" (UXI-304, RC-16, recent authentication).
8. A clean run for one product does not stand for the daily run, so "Rekonsiliasi harian" on UXP-611 stays failed, and Beranda's "Status sistem perlu dicek" stays, until a run of every product is clean: the next 03.00 run, or the operator's `reconciliation:run` of every product after step 7 (section 5).

### RB-05 — Security incident or leaked secret (SEC-SECRET-04)

1. Class S1; tell the Owner.
2. Contain: put production into maintenance mode if a compromise of the server or the application is suspected; keep the logs.
3. Rotate every secret that may be exposed (ENVIRONMENTS section 16). Rotating the application key without keeping the old one as a previous key ends every sign-in session at once.
4. A staff account used by someone else: the Owner deactivates it and issues a new link (CAP-28, CAP-26). The Owner account: OP-02 (RB-10).
5. A leaked recovery key: BACKUP_RECOVERY BKP-22; every backup encrypted to it may be readable.
6. A compromised server: restore to a new server from a backup made before the compromise (RB-01), rotate every secret, and keep the old server off the network until the Owner decides on it.
7. Record and review.

### RB-06 — Server or application unavailable

1. Find where the failure is: Cloudflare's status, the domain, the origin over SSH, the containers in Coolify, the database container, the disk (RB-08).
2. Restart the failed container; check `/up`, the heartbeat and the system status.
3. A server that is gone or cannot be repaired is an S1 incident: BACKUP_RECOVERY RB-01 on a new server.
4. BantuKasir has no offline mode and queues nothing (BR-CAT-34). How the shop trades during an outage is its own procedure; anything entered afterwards is an ordinary command at the time it is entered (BR-NUM-05).

### RB-07 — Certificate

1. Create a new Origin CA certificate for the same hostnames in Cloudflare.
2. Place the certificate and key in the proxy's certificate directory (ENVIRONMENTS ENV-10), update the dynamic configuration, and check that the proxy uses the new certificate.
3. Check Full (strict) from a browser and the web heartbeat; revoke the old certificate; record the new expiry date.

### RB-08 — Disk space

1. Less than 20 % free is S3; less than 10 % free is S2.
2. Check the Docker log rotation (ENVIRONMENTS section 14) and the temporary areas; remove unused images of older releases, always keeping the current one and the one before it.
3. Never remove a volume, a database file, a stored file or a backup to free space (PRODUCTION_DATA_SAFETY section 1).
4. If the data have outgrown the disk, the client decides on a larger server; that is the client-funded server, not an additional recurring cost (COST_POLICY section 1).

### RB-09 — Backup failure

| Failure code | Action |
| --- | --- |
| `NO_SPACE` | RB-08, then run the backup again |
| `DUMP_INVALID`, `TIMEOUT` | Read the log (`storage/logs/backup-run.log` of the backup container), check the database, run again; repeated failure is S2 |
| `STORE_REFUSED` | Usually the cap, also of a key rotation (BACKUP_RECOVERY section 4 step 7a): apply the reduced retention, which frees space only as older locks end, so the Owner decides if a backup must be stored sooner (BACKUP_RECOVERY section 6); otherwise check the store's status. A transient failure was already tried again |
| `STORE_AUTH` | The server's key was revoked or rotated: set the right key (ENVIRONMENTS section 16) |
| `FILE_MISSING`, `FILE_CORRUPT` | S1. Find the newest backup that holds the file with its recorded SHA-256. **Owner:** authorize putting that file back under its own storage key; the operator restores the exact bytes, which must match `stored_files.sha256`. A file that no backup holds is recorded as lost |
| `REMOTE_MISMATCH` | S1. Take a new backup at once; check the other copies; contact the store's support. That Sunday's own copy was stored, and the next Sunday judges it, so the code clears when the store is sound; the row's `reverified_backup_id` then shows it. **Not an incident** on the first Sunday after the operator moved the store to a new bucket (ENVIRONMENTS section 15), whose earlier copy is rightly not there: record the move, and tell the Owner beforehand to expect "Belum Terverifikasi" on "Cadangan data terakhir" for up to a week, and a missed backup check that day |

A backup that keeps failing for more than a day is reported to the Owner.

### RB-12 — Cost recovery (OP-06)

1. The Owner sees a product marked "Data biaya belum lengkap" on "Biaya perlu dilengkapi" (UXP-503) and wants it resolved.
2. If the mark's reason is an unsafe history (`UNSAFE_HISTORY`), the history is corrected first with the ordinary commands that fit — a reversal or an adjustment — and the Owner then repeats the correction (RC-15); its success clears the mark (SCHEMA section 5.8). OP-06 is never used to force an unsafe history.
3. If the reason is the movement cap or the time budget (`MOVEMENT_CAP`, `TIME_BUDGET`): **Owner:** authorize the recovery in writing, naming the mark, the cost source, the corrected amount and the reason. The operator runs OP-06 `costing:recover` outside opening hours (OPR-04) with those values.
4. OP-06 runs the same validation and replay as the correction command, with a larger bound set for the run — at most ten times the movement cap and 10 minutes — under the product guard; it publishes the correction atomically, as a correction fact whose actor is the Owner, clears the product's marks of that cost source with the clearing kind `RECOVERY_PROCEDURE`, and writes its audit event; or it refuses and changes nothing (SEC-OP-06).
5. Check that the reports show the product's figures as complete and that the reconciliation is clean.

### RB-13 — Maintenance and updates

| Item | Rule |
| --- | --- |
| Operating system | Security updates install automatically; a reboot they need happens outside opening hours, followed by a check of the heartbeat and the system status |
| Coolify | The operator reads the release notes, takes a backup and updates outside opening hours |
| PostgreSQL minor version | Through a release that changes the pinned image, or the platform's update of the database resource, after a backup |
| PostgreSQL major version | Treated like a migration: rehearsed on a drill target with the latest production backup, applied in an authorized window with a write stop, by dump and restore into the new version (RELEASE_PROCESS) |
| Collation library | After an operating-system or library update that changes how PostgreSQL compares text, the text indexes that depend on it — the case-insensitive unique indexes and the trigram index — are rebuilt with the migration role outside opening hours (SCHEMA SCH-14); a rebuild that finds a duplicate is an S1 incident |
| Dependencies | CI checks advisories on every build; the operator and the planning agent review them monthly and before every release (THR-14); a fix is an ordinary release |
| Cloudflare ranges | Re-read at every release and quarterly, for the firewall and the allow-list of the ingress (ENVIRONMENTS ENV-21, ENV-23); a change of the allow-list is followed by RB-14 part E |

### RB-14 — The BantuKasir ingress on a shared proxy (D-146, D-147)

ENVIRONMENTS ENV-23, ENV-24 and section 9.1. The operator runs it; no agent reaches the server, Cloudflare or a credential (ENV-03). The gate credential and the origin-pull key are made and handled where no AI agent session watches the terminal or the screen.

**When the Owner is the operator (D-150)**, on the machine where the agent sessions run, these rules hold. None of them costs money or memory.
- Every step that makes, reads or types a credential or a key runs with every agent session closed. Those steps are step 1's key handling, B.1, B.2 to C.2, and each sign-in to Coolify, Cloudflare, the backup store or the heartbeat monitor. The sessions to close are the executor's host session and its watcher, any other session of the Claude app, and any browser extension through which an agent acts.
- Those commands run in a terminal outside the Claude app, and the dashboards in a browser profile with no agent extension.
- A new private key gets a passphrase and is kept outside the project's folders.

Only the sanitized results go to the Owner: status codes, yes or no, dates. Hostnames, the server's address, the hash, the key and the service's name stay on the server and in the operator's private record.

Placeholders below: `<STAGING>` and `<PRODUCTION>` are the hostnames, `<ORIGIN>` the server's address, `<DYNAMIC>` the folder of the proxy's dynamic files (the one that holds `bantukasir-tls.yaml`), and `<PROXY_CERT_DIR>` the certificate folder as that file names it inside the proxy. With the mount the operator recorded, `/data/coolify/proxy` on the host is `/traefik` in the proxy, so `<DYNAMIC>` is a folder under `/data/coolify/proxy` and `<PROXY_CERT_DIR>` a path under `/traefik`.

**Phase A in one session (gate TARGET-STAGING; D-147).** The operator closes phase A of ENVIRONMENTS section 17 in this order, in one session, and sends the Owner one sanitized report. It reuses every result already recorded in ENVIRONMENTS section 17.1 and repeats none of them.

1. Before anything is installed, record in the private record, with only the sanitized result reported:
   - **R-TGT-01:** the exposed key's kind, and whether it still works anywhere. A key still in use is replaced as ENVIRONMENTS section 16 says for its kind, and only that key. Then the old key is recorded as no longer working. If it is the origin certificate's key, RB-07 replaces the certificate before step 3, and its new expiry is recorded. The evidence is the operator's own, by fingerprints that stay in the private record; no key is shown, copied or sent (D-150):
     - **No copy of the exposed key at hand:** the key of that kind that the private record names as exposed is replaced as section 16 says, and the old one is recorded as no longer working. That replaces one named key; it is not a blind rotation.
     - **An SSH key**, including Coolify's own key to the server:
       - On the operator's machine, read the exposed key's fingerprint: `ssh-keygen -lf <exposed key file>`.
       - On the server, read what can accept a key: `sudo sshd -T | grep -iE '^(authorizedkeysfile|authorizedkeyscommand|trustedusercakeys|hostkey) '`. An `authorizedkeyscommand` or `trustedusercakeys` other than `none` is a stop for the Owner, because it can accept a key that no file lists.
       - Then read the fingerprints in every account's files: `sudo sh -c 'getent passwd | cut -d: -f6 | sort -u | while read -r h; do for f in "$h/.ssh/authorized_keys" "$h/.ssh/authorized_keys2"; do [ -f "$f" ] && ssh-keygen -lf "$f" | sed "s|^|$f |"; done; done'`. Those are OpenSSH's default names; add every other path that the line `authorizedkeysfile` names. Then read the host keys: `for f in /etc/ssh/ssh_host_*_key.pub; do ssh-keygen -lf "$f"; done`.
       - A match in an account of the other service is a stop, for coordination with its owner (ENVIRONMENTS section 17.1, item 1).
       - A match in an authorized-keys file means the key still works:
         1. Make a new pair on the operator's machine (`ssh-keygen -t ed25519`, with a passphrase) and add its public key.
         2. Sign in with it in a second session, keeping the first open. Only then remove the old line.
         3. Coolify's own key may serve the other service's deployments too. For it, tell that service's owner first, set the new key in Coolify's setting for the server, and run its "Validate" before the old line goes.
       - Prove the old key refused, from the operator's machine: `ssh -v -i <exposed key file> -o IdentitiesOnly=yes <user>@<ORIGIN> true 2>&1 | grep -E 'Offering public key|Server accepts key|Permission denied'`, where `<user>` is the account whose file held the match.
         - It must show `Offering public key` with the exposed key's fingerprint, then `Permission denied`, and never `Server accepts key`.
         - Then the server's scan above must show no match.
       - A host key that matches:
         1. Tell the other service's owner first: every SSH client of the server, that service's included, will see a changed host key.
         2. Keep the current session open. Move the old pair to a root-only folder outside `/etc/ssh`, then run `sudo ssh-keygen -A` and `sudo systemctl reload ssh`.
         3. On the operator's machine, run `ssh-keygen -R <ORIGIN>`. Open a second session, and compare the fingerprint it shows with the new one read on the server.
         4. Delete the old pair.
       - No match anywhere: the key no longer works on this server. The other places it was registered, in the private record, are checked the same way.
     - **The origin certificate's key**, compared as DER, because Git Bash's OpenSSL writes PEM with Windows line endings: `openssl pkey -in <exposed key file> -pubout -outform DER | openssl sha256` on the operator's machine, and `sudo openssl x509 -in <origin certificate> -noout -pubkey | openssl pkey -pubin -outform DER | openssl sha256` on the server.
       - Equal: RB-07.
         - The new certificate and key replace the old ones under the same file names that `bantukasir-tls.yaml` already uses, each by `install` to `<name>.tmp`, then `mv`. The content of `bantukasir-tls.yaml` never changes (part H.6; ENVIRONMENTS section 9.1).
         - If the proxy must be made to reload, rewrite that file with byte-identical content. Copy it to `/root/bantukasir-ingress/`, check it with `cmp` against the original, then `install` it to `<DYNAMIC>/bantukasir-tls.yaml.tmp` and `mv` it into place.
         - Check that the proxy serves the new certificate, then E.9 and A.4.
         - Revoke the old certificate at Cloudflare, and record the new expiry.
       - Different: the exposed key is not the one served. Its certificate is still revoked at Cloudflare if it is listed there as active.
     - **An access key or token of a provider** (Cloudflare, Coolify, the backup store, the heartbeat monitor, the code host): the provider's own list shows it as active or not, by its name or identifier, never its secret. If it is active, it is revoked there and replaced as section 16 says, and the list then shows it revoked.
     - **Another kind:** a stop for the Owner.
     - **Report:** the kind; "still worked, yes or no"; "replaced, and the old one refused or revoked, yes or no".
   - **Item 2:** Coolify's version, from its dashboard; the operating system's release (`cat /etc/os-release`), a long-term-support release that Coolify supports; that the upgrade timer installs security updates (`systemctl cat apt-daily-upgrade.timer` and the unattended-upgrades origins, or the distribution's equivalent); and the personal account with `sudo` that the operator signs in with. Also whether `python3` and `htpasswd` are on the server (`command -v python3 htpasswd`), for parts B.1 and B.5.
   - **Item 1:** that the available memory of 14,279 MiB was read with the other services running as usual (`free -m` again, if unsure); the region and the provider.
   - **Item 3:** that the origin certificate names exactly the two hostnames: `openssl x509 -in <origin certificate> -noout -ext subjectAltName`.
   - **Item 9:** the free-tier record of ENVIRONMENTS section 15, read again against the providers' current terms.
   - **Item 5 for staging:** that staging's database, roles and marker were created by the reviewed script of ENV-30, `database/setup/setup.sql`, with the role names and passwords given at run time. If they were created another way, it is a stop for the Owner: recreating staging's empty database by that script is a destructive operation that needs his approval of that exact operation. The privilege test of DB01 on the target is TASK-045's (its scope item 2).
   - **Item 5, staging's minor update to 18.7** (question 39 answered B; ENVIRONMENTS section 17.1, TD-TGT-01; D-150), once the pull request of D-150 has passed CI on its final head:
     - **Timing.** Until that pull request is merged, staging runs ahead of `develop`'s pin. That gap is allowed because staging receives no deployment before TASK-044, which starts only after the merge.
     - **Precondition.** In Coolify, record the current image of staging's PostgreSQL resource in the private record. It must be `postgres:18.6-trixie`, the same Debian trixie family with glibc 2.41. Any other image is a stop for the Owner, because a change of family is not a minor update.
     - **Backup.** RB-13 updates PostgreSQL after a backup. Staging holds only the roles and the marker that `database/setup/setup.sql` made, and no backup of it exists before TASK-045, so the recorded image is its rollback instead.
     - **Update.** Set the image to `postgres:18.7-trixie@sha256:64c8b0d31e4ab6ea665e8426ea406a94bf52de3c05b3a4a8bf713704eefa9328`, exactly as `compose.yaml` pins it, and restart that resource. Its persistent volume stays.
     - **Check**, with `<superuser>` the resource's superuser and `<database>` staging's database:
       - `sudo docker inspect --format '{{.Config.Image}}' <container>` shows the pinned reference.
       - In the container, `psql -U <superuser> -d <database> -X -At -c 'show server_version_num'` prints `180007`.
       - In the same database, `select datcollversion, pg_database_collation_actual_version(oid) from pg_database where datname = current_database()` prints `2.41|2.41`.
       - Then read the marker of ENV-04, `\dx` showing `pg_trgm`, and `show timezone` showing `UTC`, as before the update.
     - **No dump and restore** is needed within 18 (PostgreSQL 18.7's release notes, https://www.postgresql.org/docs/release/18.7/). Their advice to reindex concerns existing indexes, and staging holds no application table.
     - **Rollback:** the recorded image again, and a restart. The data directory's format is the same within 18.
     - **Production** is phase C's. There the operator checks that it runs this pinned image itself. If it runs another image, a switch to the pinned one is not a minor update, because the cluster is already initialized. It is a stop for the Owner: re-initializing the empty cluster needs his approval of that exact operation (PRODUCTION_DATA_SAFETY section 1).
2. Part A below; A.1 and A.2 are already recorded and are not repeated.
3. Parts B to E, for staging.
4. **Item 4, staging's separation (ENV-02)**, as far as it exists before the first deployment:
   - staging's database is not production's;
   - staging's bucket is not production's;
   - staging's hostname is not production's.

   Staging's file volume, application key, secrets and recovery key pair are made at its first deployment (TASK-044, RB-14 part F, BKP-20), and AC-045-02 proves them by fingerprint (ENVIRONMENTS section 17, phase A, D-147).
5. Report to the Owner, with nothing that identifies the server:
   - the results of step 1;
   - E.1 to E.9;
   - "R-TGT-01 closed, yes or no";
   - "separation as far as it exists, yes or no".

   Gate TARGET-STAGING is recorded from that report by an `ops/` pull request that the Owner merges. Recording it does not end the HOLD of D-141.

**A. Before, read only (once)**

1. The proxy is Traefik v3: recorded on 29 November 2026 as v3.7. Another major version later is a stop for the Owner, because the templates are written for v3.
2. Recorded on 29 November 2026: the entry points `http` (`:80`) and `https` (`:443`), and no `forwardedHeaders` in the proxy's arguments, environment or static files. This is not a stop: the application restores the visitor's address from Cloudflare (ENVIRONMENTS section 10, D-147). At part F, record the proxy's own address on the network that it shares with the staging application, for `APP_TRUSTED_PROXIES`: `docker inspect --format '{{range $n, $v := .NetworkSettings.Networks}}{{$n}} {{$v.IPAddress}}{{"\n"}}{{end}}' coolify-proxy`, compared with the same command on the application's container. Record also whether the static configuration sets a redirection on an entry point (E.7).
3. No file yet uses the ingress's names: `grep -rlwE 'bantukasir-(aop|cf-allowlist|https-redirect|noindex|no-store|staging-(auth|gate|health|up|main|closed|http)|production-(main|closed|http))' <DYNAMIC>` prints nothing.
4. The baseline: `curl -sS -o /dev/null -w '%{http_code}\n' https://<host>/` for `<STAGING>`, `<PRODUCTION>` and one hostname of the other service. Record the three codes.
5. In the Cloudflare account's dashboard: SSL/TLS, Origin Server, Authenticated Origin Pulls, the per-hostname kind, offers "Upload certificate" with no charge. If it does not, stop for the Owner: the other way is Cloudflare's API with a token, which is a new access key that needs his approval. Nothing at the zone level or the global level is changed, now or later.

**B. The materials, on the operator's machine**

1. The gate credential: a random password of at least 24 characters in the password manager; its hash by `htpasswd -nB -C 12 <user>`, which asks for the password and keeps it out of the shell's history. Where only the server has `htpasswd` (step 1, item 2), the operator runs this command there. Where neither has it, the operator runs it on the server in a one-shot container without a network, pinned by digest like every image of the project (D-150):
   - `sudo docker image inspect httpd:2.4-alpine@sha256:32bd0639bcc4917ef1fd9363a1d9dd2dd9c498565118b062a10d51e43a5c3a24 > /dev/null 2>&1 && echo present`, recorded first;
   - then `sudo docker run --rm -it --network none httpd:2.4-alpine@sha256:32bd0639bcc4917ef1fd9363a1d9dd2dd9c498565118b062a10d51e43a5c3a24 htpasswd -nB -C 12 <user>`;
   - then `sudo docker image rm` of that reference, only if it was not present before.

   The password typed there reaches only that container, and the proxy receives it at every sign-in anyway.
2. The origin-pull certificate. Cloudflare takes a client leaf certificate and refuses a root CA. A self-signed certificate made by `openssl req -x509` is a CA (`CA:TRUE`), so it is never used.
   - Run `bash scripts/operations/ingress/origin-pull-certificate.sh make <new empty folder>`, with OpenSSL 3, from a copy of the repository on the operator's machine. Git Bash on Windows, with its OpenSSL 3.5, serves: on 29 November 2026 the host session ran `make` and `check` there on disposable synthetic material, and both ended `ORIGIN PULL CERTIFICATE OK` (recorded in D-150). It writes the following, then deletes the CA's private key:
     - `ca.pem`, a dedicated trust CA: `CA:TRUE` with path length 0, key usage `keyCertSign` and `cRLSign`, 760 days;
     - `leaf.pem`, the client leaf: `CA:FALSE`, key usage `digitalSignature`, extended key usage `clientAuth`, issued by `ca.pem`, 730 days;
     - `leaf.key`, the leaf's key.
   - It ends with `ORIGIN PULL CERTIFICATE OK` and both expiry dates only when every property holds: both basic constraints, the key usages, the client purpose, the chain from the leaf to the CA (`openssl verify -purpose sslclient`), a leaf that is not self-signed, the key matching the leaf, and no CA key left. Otherwise it prints `FAIL <reason>`, and nothing is uploaded or installed.
   - `bash scripts/operations/ingress/origin-pull-certificate.sh check <folder>` repeats the proof at any time on `ca.pem`, `leaf.pem` and `leaf.key`.
   - Record the leaf's expiry date (ENVIRONMENTS section 16).
3. Cloudflare's ranges, from `https://www.cloudflare.com/ips-v4` and `https://www.cloudflare.com/ips-v6`, as one JSON list of strings (ENV-21).
4. Copies of the three templates of `scripts/operations/ingress/`, filled:
   - common: `<PROXY_CERT_DIR>`, and the ranges in place of the whole list `["<CLOUDFLARE_PUBLISHED_RANGES>"]`, brackets included, so that `sourceRange` is one flat list of strings;
   - staging: `<STAGING_HOSTNAME>`, `<STAGING_GATE_USER>:<STAGING_GATE_BCRYPT_HASH>`, and `<COOLIFY_STAGING_HTTPS_SERVICE>`: the name of staging's HTTPS service in the application's labels in Coolify, or `bantukasir-staging-pending` while the application has no labels yet;
   - production, only in part G.
5. Each filled copy passes three checks. A file that the proxy cannot read stops its whole file provider at the proxy's next restart, the other service's files and `bantukasir-tls.yaml` included, so no file is moved in without them. Where the operator's machine has no `python3`, the checks run on the server with `sudo`, before D.3, on the copies of D.2 in `/root/bantukasir-ingress/` (D-150). A later edit of a file (F.1, G.2, I.2) is put there as `<f>.new` and checked; only then is it renamed over the kept copy. Where neither machine has `python3`, it is a stop for the Owner, and no check is skipped:
   - `python3 -m json.tool <file> > /dev/null` succeeds;
   - `grep -c '<' <file>` prints `0`: no placeholder is left;
   - every list is a non-empty list of strings, as in the template. This prints `structure ok`:

     ```bash
     python3 -c 'import json, sys; f = lambda v: all(f(x) for x in v.values()) if isinstance(v, dict) else ((bool(v) and all(isinstance(x, str) for x in v)) if isinstance(v, list) else True); print("structure ok") if f(json.load(open(sys.argv[1]))) else sys.exit("a list that is not a flat list of strings")' <file>
     ```

**C. Cloudflare first**

1. In the dashboard (A.5), upload `leaf.pem` and `leaf.key` as a per-hostname certificate, the leaf only, never `ca.pem`. Then associate it with `<STAGING>` alone, which enables it for that hostname. Record the certificate's identifier in the private record. Cloudflare now presents the leaf; the proxy does not ask for it yet, so nothing changes.
2. Once the upload shows as active: delete `leaf.key`. On a solid-state or journaling drive a deletion is not a secure erasure; the pair can be replaced at any time (ENVIRONMENTS section 16). `leaf.pem` and `ca.pem` are public.
3. Repeat A.4: the three codes are unchanged.

**D. Install**

1. Put `ca.pem`, named `bantukasir-aop-ca.pem`, in the host folder that the proxy sees as `<PROXY_CERT_DIR>`, beside the origin certificate. The proxy trusts this CA, never the leaf itself. `leaf.key` never reaches the server.
2. Put the two filled files in `/root/bantukasir-ingress/`, a folder of mode `700` on the same filesystem as `<DYNAMIC>`, each file owner root and mode `600`. Keep a copy of each there.
3. Install the common file first, then the staging file. For each file `<f>`: `install -m 600 -o root -g root /root/bantukasir-ingress/<f> <DYNAMIC>/<f>.tmp`, then `mv <DYNAMIC>/<f>.tmp <DYNAMIC>/<f>`. The proxy reads only names ending `.yaml`, `.yml` or `.toml`, so it sees each file whole. The common file alone defines no router and changes no answer. The proxy reloads them; nothing restarts.

**E. The check, at phase A and after every change of the ingress**

Through Cloudflare, from the operator's machine:

1. `curl -sS -o /dev/null -D - https://<STAGING>/` answers `401`, with `www-authenticate: Basic` and `x-robots-tag: noindex`.
2. `curl -sS -o /dev/null -D - -u <user> https://<STAGING>/`, with the password typed when asked: before the first deployment, `418` from `noop@internal`, no application, with `x-robots-tag: noindex`; after it, the application's own answer, with `x-robots-tag: noindex`.
3. `/up`: before the first deployment, `401` (its router has no application yet, and the fallback answers). After it: `GET` and `HEAD` (`curl -I`) answer `200`, with `x-robots-tag: noindex` and `cache-control: no-store`; `curl -X POST`, `/up/` and `/UP` answer `401`.

Direct to the server, from the same machine, which is not Cloudflare:

4. The proxy asks for BantuKasir's client certificate: `openssl s_client -connect <ORIGIN>:443 -servername <STAGING> < /dev/null 2>&1 | grep -A2 'Acceptable client certificate CA names'` names the CA, `bantukasir-origin-pull-ca`.
5. And refuses without it: `curl -skS -o /dev/null -w '%{http_code}\n' --resolve <STAGING>:443:<ORIGIN> https://<STAGING>/` prints `000`, with curl's error for a refused handshake or a required certificate. An HTTP code means the client certificate is not enforced.
6. A mismatched name: `curl -skS -o /dev/null -w '%{http_code}\n' -H 'Host: <STAGING>' https://<ORIGIN>/` answers `421`. A `403` means the hostname's TLS option fell back to the default, which E.4 then shows too.
7. Port 80: `curl -sS -o /dev/null -w '%{http_code}\n' --resolve <STAGING>:80:<ORIGIN> http://<STAGING>/` answers `403`, or, only where A.2 recorded a redirection on the entry point, a redirect to `https://<STAGING>/` with no body of BantuKasir.

On the server:

8. A.4's codes are unchanged for `<PRODUCTION>` and the other service.
9. `docker logs --since 10m coolify-proxy 2>&1 | grep -iE 'error|bantukasir'` shows nothing beyond, while staging has no application, that the service of `bantukasir-staging-main` and `bantukasir-staging-up` does not exist.
10. Once a BantuKasir application exists: `docker inspect --format '{{json .Config.Labels}}' <container>` shows, on every `traefik.http.routers.*` key of its hostname, the middlewares of F.1 with `@file`, `tls.options=bantukasir-aop@file` on each HTTPS router, and no `certresolver`.
11. Once a BantuKasir application exists, the visitor's address (D-147), from the operator's machine through Cloudflare, where `<host>` is the environment's hostname:
    - wait 60 seconds after any other request from this machine to `<host>`, so that the bucket before sign-in starts empty;
    - read the machine's own public address as Cloudflare sees it on that hostname, which Cloudflare's edge answers itself: `curl -s https://<host>/cdn-cgi/trace | grep '^ip='`;
    - send 125 requests of `/up` with forged headers, timed: `time (for i in $(seq 125); do curl -s -o /dev/null -w '%{http_code}\n' -H 'CF-Connecting-IP: 192.0.2.1' -H 'X-Forwarded-For: 192.0.2.2' https://<host>/up; done | sort | uniq -c)`. At least one answer is `429`;
    - the environment's Owner reads the newest "THROTTLED" entry on Riwayat keamanan. Its time is within this run. Its address is the address read above, never `192.0.2.1`, `192.0.2.2`, a Cloudflare address, a private address or the proxy's;
    - no `429` in a loop that took longer than 60 seconds means one repeat. No `429` in a loop of 60 seconds or less, or no `429` at the repeat, is part H and a stop for the Owner: the buckets split, which is the sign of an edge's address. Another address is part H and a stop for the Owner too. On a proxy whose address changed after a restart, the address is the proxy's: set the new one in `APP_TRUSTED_PROXIES` by F.1, restart the application and repeat E.11.

    Cloudflare's Pseudo IPv4 must not be set to "Overwrite Headers", because it would replace the visitor's address. Repeat E.11 after every restart of the proxy, which `docker inspect --format '{{.State.StartedAt}}' coolify-proxy` shows. On production, the Owner signs in before the requests, or a minute after them.

Report the results of 1 to 8 (codes, and for E.4 whether the CA name was shown), "log clean, yes or no" and, after a deployment, "labels as F.1, yes or no" and "E.11 address is the machine's own, yes or no". Any other result is part H, then a stop for the Owner.

**F. At every deployment and rollback of staging** (RELEASE_PROCESS RB-20 step 3, RB-22)

1. Before the first deployment, in Coolify's settings of the staging application:
   - "Readonly labels" off, so that Coolify keeps the labels below and does not generate them again at a deployment;
   - exactly one domain, `<STAGING>`; no published port; no preview deployments;
   - its HTTPS router: `middlewares=bantukasir-staging-gate@file`, `tls.options=bantukasir-aop@file`, and no `tls.certresolver`;
   - its HTTP router: `middlewares=bantukasir-cf-allowlist@file,bantukasir-https-redirect@file`.

   Put the HTTPS service's name from those labels into the staging file for `bantukasir-staging-main` and `bantukasir-staging-up`, by B.5 and D.3.

   In the application's settings, `APP_TRUSTED_PROXIES` is the proxy's own address of A.2 and Cloudflare's published ranges, comma-separated, never a network's range and never a wildcard (ENVIRONMENTS sections 10 and 11). At the first deployment the proxy's address is provisional. After the deployment, compare it by A.2's command on the proxy and on the application's container. If it differs, set the address of the network they share, restart the application, and then run E.11. A difference at the first deployment is not a stop.
2. After each deployment or rollback: E.1 to E.11, with the application's answers.
3. A check that fails while the application runs: stop the staging application in Coolify, which leaves the fallback answering with the gate; report to the Owner. Never remove the labels' references to reach the application without the gate.
4. A change of the application's domain, or Coolify's "reset to defaults" of its labels, makes Coolify write its labels again: repeat F.1 and E.10 before anyone uses staging.

**G. Production, in phase C and at PRODUCTION-DEPLOY**

1. Associate the same per-hostname certificate with `<PRODUCTION>` in the dashboard (C.1, C.3). Its key is not needed again, and the CA file is already on the proxy.
2. Fill the production template with `<PRODUCTION_HOSTNAME>` and `<COOLIFY_PRODUCTION_HTTPS_SERVICE>`, or `bantukasir-production-pending`; B.5; install it as in D.3.
3. Check as E, on `<PRODUCTION>`: through Cloudflare before the installation, `418` with no gate; E.4 to E.9.
4. At PRODUCTION-DEPLOY, in Coolify's settings of the production application, as F.1 without the gate: "Readonly labels" off; one domain; no published port; no preview deployments; its HTTPS router `middlewares=bantukasir-cf-allowlist@file`, `tls.options=bantukasir-aop@file`, no `tls.certresolver`; its HTTP router as in F.1; `APP_TRUSTED_PROXIES` as in F.1; the service's name into the production file. After the deployment: the shop's own answer through Cloudflare, and E.4 to E.11. E.11's requests run before the shop opens, and the address is read by the Owner on Riwayat keamanan.

**H. Rollback of the ingress, per environment**

1. Rolled-back files go to a new folder, `/root/bantukasir-ingress/rolled-back-<date>/`, mode `700`, so the kept copies are not overwritten.
2. Staging, before its application is deployed: move `<DYNAMIC>/bantukasir-ingress-staging.yaml` there. Staging's hostname returns to Coolify's catchall. Then disable the per-hostname certificate for `<STAGING>` in the dashboard, and repeat A.4.
3. Staging with its application deployed: only after E.10 has passed, the same move closes the hostname, because Coolify's routers of staging name the file's middlewares and are then not served. Without E.10's proof, stop the staging application in Coolify first. Put a corrected file back by B.5 and D.3, or leave it closed and report to the Owner.
4. Production the same way with its own file. The common file goes only when neither environment's file stays, because both use it.
5. Triggers: any change of A.4's codes for the other service or production, an error in E.9, E.1 not `401`, E.4 to E.7 not as written, or E.10 not as F.1.
6. Never change `bantukasir-tls.yaml`, Coolify's own files, the other service's configuration, the zone, the shared firewall or the proxy's static configuration.

**I. Renewal of the origin-pull certificate** (at least 60 days before the leaf's expiry, or after a suspected leak; Cloudflare also notifies 30 and 14 days before)

The origin drops Cloudflare's requests once the leaf expires, so the new pair is trusted first and used second.

1. Make a new pair by B.2 in a new empty folder: a new CA and a new leaf, because no CA key is kept.
2. Put the new `ca.pem` beside the old one as `bantukasir-aop-ca-<its expiry date>.pem`, a name no earlier CA used. Add it as a second entry of the common file's `caFiles`, then check that file by B.5 and install it by D.3. The proxy now trusts both CAs. Then E.4 to E.6.
3. Upload the new `leaf.pem` and `leaf.key` in the dashboard and associate them with each BantuKasir hostname. Cloudflare uses the most recently deployed certificate of a hostname. Delete `leaf.key` (C.2), then repeat E.1 to E.7.
4. Once the new leaf is in use for every hostname, delete the old certificate in the dashboard. Then remove the old CA from `caFiles`, install the common file by B.5 and D.3, and delete the old CA file from the proxy's folder. Repeat E.4 to E.7 and record the new expiry dates.

## 8. Owner recovery facts set at installation

At OP-01 the operator records privately, for RB-10: the Owner's telephone number for a call-back and the recovery phrase the Owner chooses. Neither is written in the repository or in the application.

## 9. Routine calendar

| When | Automatic | Operator |
| --- | --- | --- |
| Every 5 minutes | Web heartbeat (SC-04) | Respond to alerts |
| Hourly | Housekeeping (SC-02) | — |
| Five times a day | Backup (SC-03) | — |
| Daily | Reconciliation (SC-01) | — |
| Weekly | Remote re-verification of the latest weekly copy | — |
| Monthly | — | Restore drill RB-02 and its record; review of advisories; look at the system status and the store's usage |
| Quarterly | — | Cloudflare ranges, for the firewall and the ingress's allow-list (ENV-21, RB-14) |
| Weekly, and after a server or Coolify update | — | The proxy's start time against the last RB-14 step E.11; a newer start is followed by E.11 (D-147) |
| Yearly | — | Database passwords rotated (ENVIRONMENTS section 16); free-tier record checked (ENVIRONMENTS section 15); sealed-copy check (BKP-21); full recovery estimate (BACKUP_RECOVERY section 12); certificate expiry checked, the origin-pull certificate's too (ENVIRONMENTS section 16) |

These routine operations are the standing instruction of OPR-01 once the Owner has approved this runbook at gate RELEASE.

## 10. Open items

| Item | Subject | Step |
| --- | --- | --- |
| Gate RELEASE | The Owner names the operator and approves this runbook and BACKUP_RECOVERY | Before the pilot |
| Implementation | OP-06, OP-07, OP-08, SC-02 to SC-04 and the status evidence of section 5, with their tests | RF-7 Tasks |
