# Environments

| | |
| --- | --- |
| Status | CURRENT — written in RF-6 under D-088, 18 October 2026 (Asia/Jakarta); corrected under D-089, 18 October 2026: decryption and the restore-drill target off the VPS (ENV-01, sections 2, 3, 6 and 16; finding B-1 of the RF-6 review); the names of the settings of trusted hosts, trusted proxies and HSTS added to section 11 by TASK-007, 27 October 2026; the exact names and the start-up check added to section 11, and the image's health check to section 6, by TASK-012, 31 October 2026; the sanitized progress record of gate TARGET added as section 17.1 by an `ops/` pull request, 23 November 2026, the gate still OPEN; amended under D-146, 29 November 2026: ENV-06's health exception, ENV-21 and ENV-22, the new ENV-23 and ENV-24 with section 9.1, section 10's shared proxy, section 16's rows, the phases A and C of section 17, and section 17.1, the gate still OPEN; amended under D-147, 29 November 2026: the visitor's address behind the shared proxy (sections 10 and 11); amended under D-159 by TASK-048, 2 December 2026: the temporary performance target (sections 2 and 17.2) |
| Phase | P9 — environments, access, configuration, network, certificates, scheduled tasks, logs, monitoring and the free-tier record |
| Replaces | The runtime, configuration and TLS paragraphs of `docs/09-operations/legacy/09-DEPLOYMENT-OPS.md` and `docs/09-operations/legacy/P9-OPERATIONS.md`; `docs/04-architecture/legacy/P4-ARCHITECTURE.md` §Deployment, operasi dan maintenance (all LEGACY — SUPERSEDED, [LEGACY_INDEX](../00-governance/LEGACY_INDEX.md) section 15) |
| Decisions | D-005, D-053, D-076, D-088, D-089, D-146, D-147; [ADR-002](../adr/ADR-002-minimum-runtime-infrastructure.md), [ADR-003](../adr/ADR-003-hosting-topology.md), [ADR-010](../adr/ADR-010-independent-backup-and-recovery-key-custody.md), [ADR-011](../adr/ADR-011-release-pipeline-environments-and-production-operation.md) |
| Related | [BACKUP_RECOVERY](BACKUP_RECOVERY.md), [OPERATIONS_RUNBOOK](OPERATIONS_RUNBOOK.md), [RELEASE_PROCESS](../10-release/RELEASE_PROCESS.md), [SECURITY_MODEL](../05-security/SECURITY_MODEL.md), [TECHNICAL_RULES](../06-api-performance/TECHNICAL_RULES.md) section 9, [COST_POLICY](../00-governance/COST_POLICY.md) |

Where BantuKasir runs, who may reach each place, and how each environment is configured. Rules are numbered `ENV-nn`; identifiers are permanent. This document is written for a public repository: it names no real address, domain, provider account, credential or backup location (SECURITY_MODEL SEC-SECRET-05). Those facts are recorded privately by the operator at gate TARGET. Setting names below are descriptive; the foundation Task fixes the exact names when it rebuilds `.env.example` (OPEN_ITEMS T-02). Nothing here is installed or created by RF-6.

## 1. Rules

| ID | Rule | Source |
| --- | --- | --- |
| ENV-01 | **Production data stay in production.** Production data exist only in the production environment, in its backups and, decrypted for the length of a drill or a restore, on the operator's own machine and on the restore-drill target of section 2, never elsewhere on the VPS (BACKUP_RECOVERY BKP-07, BKP-08). Otherwise they are never copied to a developer's machine, to CI, to staging or into the repository; no AI agent runs on a machine while it holds them; and they never appear in a test, a log, a screenshot or an evidence record. | PRODUCTION_DATA_SAFETY section 4, ADR-003 item 6, D-088, D-089 |
| ENV-02 | **Separate everything.** Each environment has its own database, file volume, temporary area, application key, secrets, hostname, backup bucket and recovery key pair. No secret is shared between environments. | D-053, SEC-SECRET-02, REQ-OPS-06, ADR-010 |
| ENV-03 | **No agent reaches the server.** Agents hold no credential of the VPS, Coolify, Cloudflare, the backup store or the heartbeat monitor; the operator performs every staging and production operation (question 20). | D-088, ADR-011 item 1 |
| ENV-04 | **Positive identification.** Every environment carries its name in configuration and the same name as a marker on its database, written by the operator when the database is created (`COMMENT ON DATABASE`). Operator procedures, the release preflight and every test-database reset read both and refuse to run when they differ or when the target is not the one named on the command line. A folder or database name alone is never proof (PRODUCTION_DATA_SAFETY section 2). | PDS §2, SECURITY_MODEL section 14 |
| ENV-05 | **One image per revision.** Staging and production run the same release image, by digest; staging runs a candidate before production does. | ADR-011 items 5 and 6, STK-01 |
| ENV-06 | **Staging is closed to the public.** Its hostname is behind an access gate at the proxy (HTTP basic authentication, credential held by the operator) in addition to the application's sign-in, it answers `X-Robots-Tag: noindex`, and it holds only synthetic or anonymized data and its own accounts. The one exception is exactly `GET` and `HEAD` of `/up` (ROUTE_CONTRACTS RH-01), which SC-04 reads through Cloudflare without a credential: it passes no gate, and answers `noindex` and `Cache-Control: no-store`. Any other method, path or casing, `/up/` included, meets the gate (D-146; section 9.1). | D-053, PDS §4, D-146 |

## 2. Environments

| Environment | Where | Data | Used by | Purpose |
| --- | --- | --- | --- | --- |
| Local | A developer's machine, in containers | Synthetic fixtures and the provisional benchmark dataset (TECHNICAL_RULES section 13.2) | Agents and developers | Development; the test levels L1 to L5 of TEST_STRATEGY; rehearsal of migrations and of the restore runbook on synthetic data |
| CI | GitHub-hosted runners, created per run | Synthetic | Workflows (ADR-011 item 4) | The required checks; the release image |
| Staging | The Coolify environment `staging` on the VPS | Synthetic or anonymized only | The operator; the Owner and staff for UAT and training | Release rehearsal; rehearsal of every operator procedure (OPPROC01); UAT; its own backups and drills |
| Production | The Coolify environment `production` on the VPS | The shop's data | The shop; the operator for operations | Live use |
| Restore-drill target | Temporary, never on the VPS: the operator's own machine, or another isolated machine physically or logically separate from the VPS (BACKUP_RECOVERY section 8); no AI agent runs on it while it holds the recovery key in use or decrypted data | A decrypted copy of a production backup, during the drill only; decrypted on the operator's machine or on the target itself, and passed between machines only through an SSH tunnel | The operator | Restore drills (BACKUP_RECOVERY RB-02) and migration rehearsal on representative data (RELEASE_PROCESS section 5); wiped at the end of the drill |
| Performance target | The VPS before production data exist (gate TARGET), in staging or a temporary environment. Since D-159 a temporary environment beside staging: the Compose project `bantukasir-perf` of `docker/perf/compose.yaml`, its own PostgreSQL created by ENV-30's script with the marker and environment name `performance` (ENV-04), the performance image that CI built (`docker/perf/Dockerfile`), every container limited in memory and processors, an internal network with no published port; run, monitored and reported only by `tests/Performance/operator/perf01-runner.sh`; its containers removed after the run, its volumes and image only by the Owner's approval of that exact operation | The provisional benchmark dataset, synthetic | The operator | PERF01; after go-live PERF01 is repeated only in staging, never against production. The growth dataset's check of PERF01's second item runs in CI (D-159) |

## 3. Access

| Who | Holds | Never holds |
| --- | --- | --- |
| Agents (planning agent, executor) | The repository, CI results, local environments | Any credential of the VPS, Coolify, Cloudflare, the backup store or the heartbeat monitor; any environment secret; any recovery key (ENV-03) |
| Operator | SSH key to the VPS; the Coolify administrator account; Cloudflare access; the backup store account and the server's storage keys; the heartbeat monitor; the secrets of staging and production; the migration role credentials; the recovery keys of production and staging, used only off the VPS (BACKUP_RECOVERY BKP-08) | — |
| The shop's Owner (SUPER_ADMIN) | The application; the sealed copy of the production recovery key and backup store access (ADR-010 item 3) | Server access, unless the Owner is also the operator |
| Staff | The application, by role | — |

- The VPS, domain and Cloudflare accounts are opened in the name agreed with the client at gate TARGET; the operator administers them. Each account's own recovery path (recovery codes, a second administrator) is recorded in the operator's private record and in the sealed copy.
- The operator enables two-factor authentication on every infrastructure account that offers it: Cloudflare, the backup store, the heartbeat monitor and Coolify. This is operator practice for infrastructure accounts; it adds no second factor to BantuKasir accounts (D-049).
- Until a second person is named, the operator is a single point of failure; the sealed copy (ADR-010) and the private record make recovery possible without that person.

## 4. Branches, CI and images

The branch model, CI, the release image and the deployment path are [ADR-011](../adr/ADR-011-release-pipeline-environments-and-production-operation.md) items 3 to 6; the required checks are [TEST_STRATEGY](../08-testing/TEST_STRATEGY.md) section 7; the release runbook is [RELEASE_PROCESS](../10-release/RELEASE_PROCESS.md). The transition from the planning branch to `develop` and `main` waits for the Owner (OPEN_ITEMS N-12).

## 5. The server (gate TARGET)

| Item | Requirement |
| --- | --- |
| Operating system | A supported long-term-support Linux release that Coolify supports; automatic security updates enabled |
| Size | At least Coolify's own minimum (2 CPU cores, 2 GB memory, 10 GB disk, ADR-003 item 12) plus production, staging, two PostgreSQL servers and two backup containers. Proposed starting point, an assumption to verify with PERF01 and observed use: 2 vCPU, 4 GB memory, 40 GB SSD |
| Time | Synchronized by NTP; the system time zone is UTC. The application clock is UTC and the scheduler's time zone is Asia/Jakarta in the application's configuration (ARCHITECTURE ARC-50) |
| Accounts | A personal, non-root operator account with `sudo`; SSH by key only; password login and root login over SSH disabled |
| Docker logs | Size-based rotation set in the Docker daemon configuration (section 14) |
| Disk | Watched by the system status (OPERATIONS_RUNBOOK section 5): warning below 20 % free, critical below 10 % |

## 6. Coolify layout

One Coolify project per installation, with the environments `production` and `staging`; a restore drill never runs on the VPS (BACKUP_RECOVERY section 8). Each environment holds three resources:

| Resource | Source | Network | Storage | Hostname | Scheduled task | Notes |
| --- | --- | --- | --- | --- | --- | --- |
| Application | The release image by digest; process role `web` | The environment's private network and the proxy | The file volume, read and write; a separate temporary area for CSV uploads, never backed up (D-054) | The environment's hostname through the proxy | `php artisan schedule:run` every minute (ADR-003 item 7) | Health check on `/up` (ROUTE_CONTRACTS RH-01) |
| Backup | The same image; process role `backup`; its main process serves nothing | The private network only; no published port | The file volume, read only; a private temporary area for the run, emptied at the end of every run | None | `php artisan schedule:run` every minute; in role `backup` the scheduler registers only SC-03 | ADR-010 item 6 |
| PostgreSQL | The official image of the version the foundation Task pins | The private network only; never published | Its persistent volume | None | — | The platform's own scheduled database backup stays off: ADR-010 replaces it |

The image declares its health check (TASK-012): in role web RH-01, on a listener of the loopback address that needs no trusted hop; in role backup, success while the container runs. Role web answers on port 8080, which the resource names. The file volume is mounted on `storage/app/private/media`, which belongs to the image's user `www-data` (mode 0750); an empty volume takes that owner, and a host folder must be given it by the operator. The temporary area of the CSV import is `storage/app/private/csv-imports` in the container's own files, outside that volume, so a new container starts it empty and no backup holds it (TASK-019; ARC-43).

## 7. Cloudflare

| Setting | Value | Source |
| --- | --- | --- |
| Plan | Free | COST_POLICY; D-053 |
| DNS | The production and staging hostnames as proxied records. No record points at the server without the proxy, because an unproxied record would reveal its address | ADR-003 item 1 |
| SSL/TLS mode | Full (strict) | ADR-003 item 9, ADR-011 item 8 |
| Edge | Always Use HTTPS on; minimum TLS version 1.2 | SEC-HDR-04 |
| Caching | The default: HTML is not cached, authenticated responses are `no-store` (TR-HTTP-09), the built assets carry content hashes; no "cache everything" rule | TR-HTTP-09 |
| Security features | The free plan's managed rules as offered; bot-blocking features stay off unless the shop's own devices were tested with them; the request limits are the application's (SECURITY_MODEL section 11) | SECURITY_MODEL section 11 |
| Timeouts and sizes | Cloudflare waits 125 seconds for the origin by default, above the application limit of 60 seconds and the client wait of 65 seconds (TECHNICAL_RULES section 9); the free plan accepts request bodies up to 100 MB, above the largest upload of 8 MiB (RT-12) | TECHNICAL_RULES section 9, ROUTE_CONTRACTS RT-12 |

## 8. Certificates

| ID | Rule | Source |
| --- | --- | --- |
| ENV-10 | The origin presents a Cloudflare Origin CA certificate for exactly the production and staging hostnames; on the free plan a wildcard covers one level of subdomains only. The certificate and key are files in the proxy's certificate directory on the server, the key readable only by root, referenced from the proxy's dynamic configuration; the key is never pasted into the dashboard, a log or the repository. | ADR-011 item 8 |
| ENV-11 | The operator records the certificate's expiry date when it is created and renews it at least 60 days before it (OPERATIONS_RUNBOOK RB-07). Cloudflare sends no expiry notice; an expired or wrong certificate also makes the web heartbeat fail, because Cloudflare refuses the origin. | ADR-011 item 8 |
| ENV-12 | **Exit path.** Before the proxy is ever turned off for a hostname, the proxy is switched to Coolify's default Let's Encrypt certificate for it, because browsers do not trust an Origin CA certificate. | ADR-011 item 8 |

## 9. Network exposure

Rules are set in the provider's network firewall. A host firewall such as ufw is not relied on, because Docker's published ports bypass it; if the provider offers no network firewall, the rules are applied in the host's packet filter in the way Docker documents for published ports, and verified from outside.

| Port | Allowed from | Purpose |
| --- | --- | --- |
| 443/tcp | Cloudflare's published IPv4 and IPv6 ranges; on a server shared with another service, any address at the firewall, with BantuKasir's hostnames protected at the proxy (ENV-23) | HTTPS through Cloudflare |
| 80/tcp | Cloudflare's ranges; on a shared server as for 443 | Redirect to HTTPS |
| 22/tcp | The operator's addresses where practical; otherwise any address, with key-only login | SSH |
| 8000, 6001, 6002/tcp | Nobody | Coolify's dashboard, its real-time updates and its terminal, reached through an SSH tunnel |
| 5432/tcp and every other port | Nobody | The database is never published |

| ID | Rule | Source |
| --- | --- | --- |
| ENV-20 | Outbound traffic stays open for the backup store, the heartbeat monitor, the image registry, Cloudflare's published lists and operating-system updates. | ADR-010, ADR-011 |
| ENV-21 | The Cloudflare ranges are taken from Cloudflare's published lists when the firewall or the allow-list of ENV-23 is set, at every release and at least every three months; a change is applied and recorded. | ADR-011 item 9, D-146 |
| ENV-22 | The rules are verified from outside the server at gate TARGET and after every change: the database and the dashboard ports are unreachable, and BantuKasir's origin is unreachable without Cloudflare. Where the firewall admits only Cloudflare, the origin's 443 from a non-Cloudflare address is unreachable. On a shared server (ENV-23), from a non-Cloudflare address: a TLS connection that names a BantuKasir hostname without Cloudflare's client certificate is refused; a request for a BantuKasir hostname on 80 or 443 gets no BantuKasir answer, only a refusal; and the other services answer as before (SEC02; OPERATIONS_RUNBOOK RB-14). | THR-16, D-146 |
| ENV-23 | **A shared server.** When ports 80 and 443 also serve another service whose firewall rules BantuKasir may not change, BantuKasir's hostnames are protected at the proxy instead, on its own routers only (section 9.1): Cloudflare's authenticated origin pulls per hostname, with BantuKasir's own client certificate, required and verified by one TLS option on every HTTPS router of those hostnames; and an allow-list of Cloudflare's published ranges first on every router of those hostnames, HTTP and HTTPS. Nothing of the zone, the shared firewall, the proxy's static configuration or another service's configuration changes. | D-146 |
| ENV-24 | **Closed when broken.** The ingress is built so that a missing piece closes BantuKasir's hostnames rather than opens them: the file's routers stand above Coolify's own; a fallback router with the same middlewares answers when the application is absent; and Coolify's routers of BantuKasir name the file's middlewares and TLS option, so that without the file they are not served. Those references hold only while Coolify keeps the labels as set ("Readonly labels" off), which RB-14 step E.10 proves. Every deployment and every rollback ends with RB-14's check after a deployment. | D-146 |

### 9.1 The BantuKasir ingress on a shared proxy

Decided by D-146 for a server whose proxy and firewall also serve another service. The templates are in `scripts/operations/ingress/`, as JSON, which Traefik's file provider reads as YAML. They hold no hostname, address, range or credential: the operator fills the placeholders on the server, and the filled files stay there and in the operator's private record. `tests/Unit/StaticChecks/IngressTemplatesTest.php` proves the rules below on the templates, and refuses copies that break one. `tests/Unit/StaticChecks/OriginPullCertificateTest.php` proves the certificate script on disposable synthetic certificates.

| File | Holds | Installed |
| --- | --- | --- |
| `bantukasir-ingress-common.yaml` | The TLS option `bantukasir-aop` (TLS 1.2 at least; the client certificate required and verified against BantuKasir's own CA); the middlewares `bantukasir-cf-allowlist` (Cloudflare's published ranges, matched against the connection's own address), `bantukasir-https-redirect`, `bantukasir-noindex` and `bantukasir-no-store` | Phase A, with the staging file |
| `bantukasir-ingress-staging.yaml` | The access gate `bantukasir-staging-auth` (basic authentication; the hash of the operator's credential; the credential removed before the application); the chains `bantukasir-staging-gate` (allow-list, noindex, gate) and `bantukasir-staging-health` (allow-list, noindex, no-store); four routers | Phase A |
| `bantukasir-ingress-production.yaml` | Three routers, the allow-list on each, no gate | Phase C, before production's installation |

The routers of each hostname:

| Router | Rule | Priority | Middlewares | Service |
| --- | --- | --- | --- | --- |
| `bantukasir-staging-up` | The staging hostname, exactly `Path(/up)`, `GET` or `HEAD` | 10001 | `bantukasir-staging-health` | Coolify's HTTPS service of the staging application |
| `bantukasir-staging-main` | The staging hostname, every path | 10000 | `bantukasir-staging-gate` | The same |
| `bantukasir-staging-closed` | The staging hostname, every path | 9000 | `bantukasir-staging-gate` | `noop@internal`: no application |
| `bantukasir-staging-http` | The staging hostname on port 80 | 10000 | Allow-list, redirect to HTTPS | `noop@internal` |
| `bantukasir-production-main` | The production hostname, every path | 10000 | `bantukasir-cf-allowlist` | Coolify's HTTPS service of the production application |
| `bantukasir-production-closed` | The production hostname, every path | 9000 | `bantukasir-cf-allowlist` | `noop@internal` |
| `bantukasir-production-http` | The production hostname on port 80 | 10000 | Allow-list, redirect to HTTPS | `noop@internal` |

Every HTTPS router names the TLS option `bantukasir-aop` and no certificate resolver.

- **Why it closes when broken (ENV-24).**
  - Coolify's own routers take the length of their rule as priority, far below 9000, so they never answer a request for BantuKasir's hostnames while the file's routers stand.
  - A main router whose Coolify service is absent (before the first deployment, or while the application is stopped) is not served. The fallback at 9000 then answers through the same middlewares, without an application.
  - At each deployment the operator gives Coolify's routers of BantuKasir the file's middlewares and TLS option: `bantukasir-staging-gate@file` on staging's HTTPS router, `bantukasir-cf-allowlist@file` on production's, and `bantukasir-cf-allowlist@file,bantukasir-https-redirect@file` on each HTTP router; `tls.options=bantukasir-aop@file`; and no `tls.certresolver`. Without the file those references do not exist, and the routers are not served. Coolify keeps edited labels only with its "Readonly labels" setting off, and writes them again after a change of domain or a reset. RB-14 step E.10 therefore reads the running container's labels after every deployment, and a rollback of the ingress with an application deployed waits for that proof (RB-14 part H).
  - A deployment or a rollback of the application keeps Coolify's labels and service name, so the file's routers stay in front of it. A new Coolify resource changes the service name: the main router then stops being served, the fallback answers, and the operator puts the new name in the file.
- **The one TLS option (ENV-23).** Traefik maps TLS options to a hostname. When two routers of one hostname on one entry point name different options, it discards both mappings and gives the hostname its default options, which require no client certificate; the routers are still served. Every router of a BantuKasir hostname, the file's and Coolify's, therefore names `bantukasir-aop`. The static setting `core.strictTLSOptions`, which would mark such routers in error instead, belongs to the shared proxy and is not changed. If a router lacks the option, the allow-list remains, and RB-14 steps E.4 to E.6 find the missing client certificate.
- **Cloudflare's authenticated origin pulls, per hostname.**
  - BantuKasir's own client leaf certificate is uploaded to Cloudflare and associated with BantuKasir's hostnames only. Cloudflare refuses a root CA as the upload. The leaf is issued by a dedicated trust CA, which is the only CA the proxy trusts. `scripts/operations/ingress/origin-pull-certificate.sh` makes both and proves them (RB-14 step B.2). Associating it per hostname does not affect the zone-level or global settings.
  - The global setting uses a certificate shared by every Cloudflare account, so it is not used.
  - Cloudflare lists authenticated origin pulls for every plan, the Free plan included. It does not state the per-hostname kind by plan: the operator confirms in the account that the per-hostname upload is offered with no charge before using it. Otherwise it is a stop for the Owner.
  - Its custody and renewal are in section 16.
- **The allow-list.** It matches the connection's own address, never a forwarded header, so a forged header cannot pass it. The ranges are Cloudflare's published lists (ENV-21).
- **The health exception (ENV-06).** Only exactly `GET` and `HEAD` of `/up` on the staging hostname skip the gate, still behind the allow-list and the client certificate. Its answers carry `X-Robots-Tag: noindex` and `Cache-Control: no-store`. Every other path, method or casing meets the gate.
- **Certificates and renewal stay.** The file `bantukasir-tls.yaml`, Coolify's own files and the proxy's static configuration are not changed. BantuKasir's routers name no certificate resolver, and match only BantuKasir's hostnames, so the certificate renewal of the other services' hostnames is untouched.
- **Resources.** The templates add no container, no memory and no cost (section 17.2).

## 10. Client address and trusted proxies

- On a server of BantuKasir's own, Coolify's proxy keeps the forwarded client chain only from Cloudflare's ranges, and Laravel trusts only the proxy hops in front of it; on a shared server, the last bullet of this section applies instead; the address that rate limits and the security log use is the visitor's (SECURITY_MODEL SEC-HDR-05, section 11; ADR-003 item 10).
- Trusted host names are the environment's hostname only; a request for any other host is refused (SEC-HDR-05).
- Proof: SEC01 forges `X-Forwarded-For` and `CF-Connecting-IP` in application tests; SEC02 repeats it on the target from outside, through Cloudflare and directly.
- **On a shared server (ENV-23; D-147).** The proxy's trust of forwarded headers is its shared static configuration, which BantuKasir does not change. The operator recorded on 29 November 2026 that it sets none. That proxy therefore appends to `X-Forwarded-For` the peer it saw, a Cloudflare edge, and the visitor's address reaches the application only in Cloudflare's `CF-Connecting-IP`. The application restores it (`App\Http\Middleware\TrustProxies`):
  - It reads `CF-Connecting-IP` only when the request's own peer is a trusted hop, the proxy, and the last address of `X-Forwarded-For` is a trusted hop too, a Cloudflare range of `APP_TRUSTED_PROXIES`.
  - The chain then becomes that visitor and that edge, and every address a client wrote before them is dropped.
  - From any other peer the header is never read, and a value that is not one address is ignored.
  - Only Cloudflare reaches BantuKasir's routers (ENV-23), and this is how Cloudflare tells an origin to restore the visitor's address: take `CF-Connecting-IP` only from Cloudflare's ranges.
  - Cloudflare's documentation does not say whether it overwrites a `CF-Connecting-IP` that the visitor sent. RB-14 step E.11 therefore proves it with a forged header after every deployment, on staging and on production, and a forged value that reaches the log is a stop for the Owner. The trust rests on the authenticated origin pulls' client certificate: traffic from Cloudflare's own network, such as a Worker's, comes from its ranges but lacks that certificate.
  - `APP_TRUSTED_PROXIES` is the proxy's own address on the application's network, never that network's range, plus Cloudflare's published ranges (ENV-21).
  - A changed proxy address after a restart leaves the proxy untrusted. No forged address is then accepted, but every visitor shares the proxy's address. Sign-in's limit of 10 a minute is then shared by the whole shop: an availability risk, not a bypass. The operator compares the proxy's start time with the last RB-14 step E.11 each day of the pilot and weekly afterwards, and runs E.11 after any newer start (OPERATIONS_RUNBOOK section 9).

## 11. Application configuration

| Setting | Application (`web`) | Backup (`backup`) | Rule |
| --- | --- | --- | --- |
| Environment name | Set | Set | Equals the database marker (ENV-04) |
| Debug | Off | Off | Off in every environment except local (TR-ERR-02) |
| Application URL, trusted hosts | Set | — | The environment's hostname (`APP_URL`, `APP_TRUSTED_HOSTS`, `config/security.php`); an HTTPS address sends plain HTTP to HTTPS (SEC-HDR-04) |
| Trusted proxy hops | Set | — | The platform's proxy, by its own address, and Cloudflare's published ranges, never a wildcard or a network's range (`APP_TRUSTED_PROXIES`; section 10; D-147) |
| Strict-Transport-Security | Off until verified | — | Turned on by the operator once HTTPS is verified on the target; `includeSubDomains` only when every subdomain is (`APP_HSTS`, `APP_HSTS_SUBDOMAINS`; SEC-HDR-02) |
| Application key | Set | — | Per environment; previous keys listed during a rotation (section 16) |
| Runtime database credential | Set | — | SCHEMA SCH-41 |
| Backup database credential | — | Set | SCHEMA SCH-42 |
| Migration database credential | Never | Never | Supplied only to the migration job at run time (ADR-011 item 7) |
| Process role | `web` | `backup` | Selects the scheduled commands of section 13 and the settings checked at start-up |
| Clock and schedule | UTC clock; scheduler time zone Asia/Jakarta | The same | ARC-50 |
| Session and cookie | Secure, HttpOnly, `SameSite=Lax`; database driver | — | SECURITY_MODEL section 4 |
| Backup store endpoint, bucket, key identifier and key | — | Set | ADR-010 item 7 |
| Backup recipient (public key) | — | Set | ADR-010 item 2 |
| Heartbeat ping addresses | The web and reconciliation checks | The backup check | Secret: a ping address lets anyone fake a ping |
| Log level | `info` | `info` | Section 14 |

At start-up each process checks that every setting its role needs is present and not a default, without printing a value, and refuses to start otherwise (SEC-SECRET-03).

The exact names and the check are `App\Domain\Operations\RequiredSettings` and `php artisan settings:check`, which the release image runs at each start (TASK-012); the role is `APP_PROCESS_ROLE`, `web` or `backup`:

| Role | Required | Refused if held |
| --- | --- | --- |
| Both | `APP_ENV`, `APP_ENVIRONMENT_NAME` (`drill`, `staging` or `production`), `DB_HOST`, `DB_DATABASE` | `DB_MIGRATION_USERNAME`, `DB_MIGRATION_PASSWORD` |
| `web` | `APP_URL` (HTTPS), `APP_TRUSTED_PROXIES` (addresses or CIDR ranges, never every address), `APP_KEY`, `DB_USERNAME`, `DB_PASSWORD`, `HEARTBEAT_WEB_URL`, `HEARTBEAT_RECONCILIATION_URL` | `BACKUP_DB_USERNAME`, `BACKUP_DB_PASSWORD`, `BACKUP_STORE_KEY_ID`, `BACKUP_STORE_KEY`, `BACKUP_RECIPIENT`, `HEARTBEAT_BACKUP_URL` |
| `backup` | `BACKUP_DB_USERNAME`, `BACKUP_DB_PASSWORD`, `BACKUP_STORE_ENDPOINT` (HTTPS), `BACKUP_STORE_BUCKET`, `BACKUP_STORE_KEY_ID`, `BACKUP_STORE_KEY`, `BACKUP_RECIPIENT`, `HEARTBEAT_BACKUP_URL` | `APP_KEY`, `APP_PREVIOUS_KEYS`, `DB_USERNAME`, `DB_PASSWORD`, `HEARTBEAT_WEB_URL`, `HEARTBEAT_RECONCILIATION_URL` |

Optional in role `backup` (TASK-013): `BACKUP_RETENTION`, `full` or `reduced` (BACKUP_RECOVERY section 6), any other value refusing the start; `BACKUP_STORE_REGION`, only for a store whose address does not have the form `s3.<region>.<host>`. `config/backup.php` and `config/heartbeat.php` read these settings.

Optional in role `web` (TASK-014): `APP_MAINTENANCE_BYPASS_SECRET`, 32 to 128 letters, digits, `_` or `-`, any other value refusing the start, and refused in role `backup`. Unset, nobody passes maintenance mode. Set, a request for that path gives the browser the framework's signed cookie for 12 hours (RELEASE_PROCESS RB-20 step 7). It is the way past a page and no credential of any data: sign-in and every check of a route still apply. Being a path, it reaches the access log, which only someone who can already read this setting reads; the operator may change it after a window.

Optional in role `web` (TASK-014): `APP_START_IN_MAINTENANCE`, `1` when set, any other value refusing the start, and refused in role `backup`; whatever passes that check switches the mode on. The entrypoint then switches on maintenance mode before the container serves, because the mode is a file of its container and a new digest would otherwise end it (RELEASE_PROCESS RB-20 steps 9 and 10).

`APP_RELEASE_VERSION` and `APP_RELEASE_COMMIT` are set in the image by the release workflow, and the operator sets `APP_RELEASE_IMAGE_DIGEST` on both resources at deployment (RB-20 step 9); the manifest of a backup names them (BACKUP_RECOVERY section 5).

A default is a placeholder, a fallback of `config/` or a value of the local environment: `DB_DATABASE` must not be `bantukasir`, and `DB_USERNAME` and `BACKUP_DB_USERNAME` must not be the local roles' names. When set, `APP_DEBUG` must be off and, in role `web`, `DB_CONNECTION` must be `pgsql`, `SESSION_DRIVER` and `CACHE_STORE` `database` and `SESSION_SECURE_COOKIE` on. In role `backup` the default database connection is the backup role's and the scheduler's lock a file of the container, because that role can only read and insert `backup_runs` (SCH-42). `LOG_CHANNEL` and `LOG_LEVEL` are set in the release image (standard error, `info`). The migration job runs a command in the image, which skips this check, with its own settings (ADR-011 item 7).

## 12. Database setup

| ID | Rule | Source |
| --- | --- | --- |
| ENV-30 | At installation the operator creates the database and its three roles from a reviewed SQL script in the repository, written by the foundation Task, which takes role names and passwords from the operator at run time and writes neither: the migration role owns the schema; the runtime and backup roles get the privileges of SCHEMA section 10; `PUBLIC` loses `CONNECT` and `TEMPORARY` (SCH-43); the environment marker of ENV-04 is set. Where a database exists and its creation by that script cannot be shown after the fact, the read-only check `database/setup/verify.sql` shows instead that it is in the script's state; a mismatch is a stop for the Owner, never a recreation without his approval (D-152). | SCHEMA SCH-40 to SCH-45, D-152 |
| ENV-31 | Role settings: the runtime role works within the limits of TECHNICAL_RULES section 9 (`lock_timeout` 5 seconds, `idle_in_transaction_session_timeout` 30 seconds, statement limits per transaction); the backup role has no statement limit of its own and is bounded by the backup run's limit of 30 minutes; the migration role has a `lock_timeout` of 5 seconds, so that a migration never waits long behind the application. | TECHNICAL_RULES section 9 |
| ENV-32 | Production runs with `synchronous_commit` on, PostgreSQL's default, so that a number shown after a commit is durable; the release preflight checks it. V1 has no replica; promoting a database copy that may lag is treated as a restore. | SCHEMA SCH-28 |
| ENV-33 | The database server's time zone is UTC; `pg_trgm` is created by the migration role (SCHEMA section 11). | SCHEMA section 11 |

## 13. Scheduled tasks

| ID | Container | Command | When (Asia/Jakarta) | Result |
| --- | --- | --- | --- | --- |
| SC-01 | Application | `reconciliation:run` | Daily at 03.00 | Writes a `reconciliation_runs` row; blocks mismatching products (BR-INV-45); pings the reconciliation check when the run completes |
| SC-02 | Application | `housekeeping:run` | Hourly | Removes, in bounded batches: expired one-time link tokens; unreferenced stored files older than one hour; temporary CSV files older than 24 hours; resolved request receipts older than 30 days; security log entries older than 365 days (section 14). Never a business record and never an unresolved receipt |
| SC-03 | Backup | `backup:run` | 00.00, 05.00, 10.00, 15.00 and 20.00 (D-145); the Sunday 00.00 run also writes the weekly copy and re-verifies the latest weekly copy; the 00.00 run on the 1st of the month also writes the monthly copy | ADR-010; writes a `backup_runs` row; pings the backup check after success |
| SC-04 | Application | `monitor:heartbeat` | Every 5 minutes | Fetches the environment's public `/up` through Cloudflare; on success pings the web check |

Every scheduled command runs without overlap, takes its arguments from configuration only and never passes stored data to a process (TR-RUN-04, THR-10). ROUTE_CONTRACTS section 7 lists them.

## 14. Logs and retention

| Record | Where | Kept | Source |
| --- | --- | --- | --- |
| Application and access log lines | The containers' standard output, collected by Docker and shown in Coolify | Size-based rotation: at most five files of 10 MB per container | ARC-90 |
| Security log | `security_log_entries`, and a copy on standard output | 365 days from `occurred_at` in the database, then removed by SC-02; the standard-output copy as above | SEC-LOG-05, D-088 |
| Business audit | `audit_events` | Retained, never removed (class F) | D-044 |
| Request receipts | `command_request_receipts` | A resolved receipt 30 days after `outcome_at`; an unresolved receipt is never removed | ADR-009 section 1 |
| Backup runs, restore drills, reconciliation runs | SCHEMA section 5.12 | Retained (class F) | REQ-OPS-04 |
| Heartbeat pings | The external monitor | Its plan's last 100 pings per check | ADR-011 item 11 |

No log line holds a password, token, cookie, session identifier, cost for staff, payload or production identity (SEC-CH-08). There is no external log or error-tracking service (ARCHITECTURE ARC-92).

## 15. Free-tier record

COST_POLICY section 2 requires this record for every free tier the product depends on. Checked on 18 October 2026; the operator checks it again at gate TARGET and once a year. Checked again by the operator against the providers' official terms on 29 November 2026, in phase A; his report names no change to the terms used here (D-153).

| Service | Free terms used | At the limit | Lock-in | Exit path | Data held |
| --- | --- | --- | --- | --- | --- |
| Cloudflare, Free plan | DNS, proxy, Full (strict), Origin CA certificates, request bodies up to 100 MB, 125-second origin timeout | Not expected to be reached by one shop | DNS hosting | Move the DNS elsewhere; switch the certificate first (ENV-12) | Traffic in transit only |
| Backblaze B2, first 10 GB free (ADR-010) | Storage up to 10 GB, free download up to three times the stored amount, caps at Rp0, Object Lock, lifecycle rules | An upload is refused with `cap_exceeded`; the backup run fails, the status shows it and the heartbeat alerts | None: S3 API, standard formats (age, `pg_dump`) | Create a bucket at another S3-compatible store, change the backup container's settings, run a backup; the old copies expire by their lifecycle. The first Sunday's re-verification then reports `REMOTE_MISMATCH` once, and the Owner is told beforehand to expect the status it shows until the next Sunday (OPERATIONS_RUNBOOK RB-09) | Encrypted backups only |
| Healthchecks.io, Hobbyist (ADR-011) | 20 checks, 100 log entries per check, email alerts | No further check can be added | None | Create the checks elsewhere and change the ping addresses | Ping times only |
| GitHub Actions, public repository | Standard runners free for public repositories | If the repository became private, the private-repository minute allowance would apply | Workflow syntax | A self-hosted runner, also free | Synthetic test data only |
| GitHub Container Registry, public package | Storage and bandwidth currently free | — | Image format is standard | Build on the server from the release tag (ADR-011, alternatives) | The application image, as public as the repository |

## 16. Secrets and rotation

| Secret | Held by | Rotate when | How |
| --- | --- | --- | --- |
| Application key, per environment | The application container | Suspected leak | New key with the old one listed as a previous key for one session lifetime, then removed; every sign-in session ends at the latest then |
| Runtime and backup database passwords | Their containers | Leak; change of operator; at least yearly | The operator changes the role's password, updates the setting and redeploys |
| Migration role password | The operator's password manager only | After each use by another person; leak | As above, never stored in an environment |
| PostgreSQL superuser | The platform's database resource | Leak | Through the platform |
| Storage key of the server | The backup container | Leak; change of operator | The account owner creates a new key with the same capabilities, updates the setting, then deletes the old key |
| Storage account access and recovery key | The operator, off the VPS (BACKUP_RECOVERY BKP-08), and the sealed copy (ADR-010 item 3) | Leak; change of operator or Owner | BACKUP_RECOVERY section 9 |
| Heartbeat ping addresses | The containers | Leak | New addresses in the monitor; update the settings |
| Origin certificate key | The proxy's certificate directory | Leak; renewal | Revoke at Cloudflare; issue and install a new certificate (RB-07) |
| Staging access-gate credential | The operator; the proxy holds only its bcrypt hash, in the staging file of section 9.1, readable by root and shown to Coolify's administrators among the dynamic files | Leak; change of operator. The hash's disclosure in a private chat on 29 November 2026 is carried as R-TGT-03 by the Owner's decision, without rotation (D-153) | Change the hash in that file (OPERATIONS_RUNBOOK RB-14) |
| Origin-pull client certificate (ENV-23) | A client leaf certificate (`CA:FALSE`, `clientAuth`, 730 days) and its dedicated trust CA (760 days), made and proved by `scripts/operations/ingress/origin-pull-certificate.sh` (OPERATIONS_RUNBOOK RB-14 step B.2). The leaf and its key: uploaded to Cloudflare for BantuKasir's hostnames, the key then deleted everywhere else. The CA's certificate, public, is the CA file of the TLS option on the proxy. The CA's key signs once and is deleted, so no CA key is kept anywhere | Leak; renewal at least 60 days before the leaf's expiry, which the operator records; Cloudflare also notifies 30 and 14 days before | RB-14 part I: a new CA and leaf; the new CA trusted beside the old; the new leaf uploaded and associated with every BantuKasir hostname; RB-14's check; then the old certificate and the old CA removed |
| SSH keys, Coolify, Cloudflare, store and monitor accounts | The operator | Leak; change of operator | Replace the key or password; keep two-factor authentication on |

A suspected leak is an incident: OPERATIONS_RUNBOOK RB-05 (SEC-SECRET-04).

## 17. Gate TARGET

Recorded by the operator. Facts that identify the server, the domain, an account or a backup location stay in the operator's private record; the repository records only that each item is verified, with measurements that identify nothing (sizes, versions, durations, dates).

1. The server's provider, size, region and other services, and the domain on Cloudflare (OPEN_ITEMS gate TARGET).
2. Section 5 met; Coolify installed and its version recorded.
3. The firewall of section 9 verified from outside (SEC02); the certificate of section 8 installed, Full (strict) verified, expiry date recorded.
4. Production and staging created as in section 6, separated as ENV-02 requires (SEC02, REQ-OPS-06).
5. Database roles and privileges created and proven on the target (ENV-30; DB01 privilege family).
6. The backup store, its buckets, lifecycle rules, Object Lock, caps at Rp0 and keys created; the first backup run and the first drill passed (BACKUP_RECOVERY; gate G4).
7. The heartbeat checks created and each alert received once in a test.
8. PERF01 run on the server with the provisional dataset (TECHNICAL_RULES section 13).
9. This free-tier record checked again.

D-142 splits these items into three phases, so that no phase waits for a Task that it blocks. Each phase is its own gate in TASK_PLAN section 3, and none of them changes what an item requires.

| Phase | Gate | Items | When |
| --- | --- | --- | --- |
| A — the server and staging before their first deployment | TARGET-STAGING | 1; 2; 3 (the exposure of section 9 verified from outside by ENV-22, on a shared server with staging's ingress of section 9.1 installed and RB-14's check passed; the certificate, Full (strict) and its expiry; R-TGT-01 is not a condition, D-151); 4 for staging, with its access gate and `noindex` (ENV-06), as far as the separation exists before the first deployment — the file volume, application key, secrets and recovery key pair are made at that deployment and proved by AC-045-02 (D-147); 5 for staging, created by ENV-30's script, or shown in that script's state by the read-only check of D-152, and on the pinned PostgreSQL 18.7 image by its minor update (D-150), its privilege test of DB01 being TASK-045's; 7, the heartbeat checks created; 9; and the memory headroom of section 17.2 measured | Before TASK-044, TASK-045, TASK-046 and TASK-048 |
| B — verification after staging's deployment | TARGET (complete with phase A) | 6 for staging: its first backup and its first drill off the VPS (TASK-045); 7, each alert received once (TASK-045); SEC02 from outside against the deployed staging (TASK-045); 8, PERF01 (TASK-048) | Completed by TASK-045 and TASK-048; before TASK-049 |
| C — production before its installation | TARGET-PRODUCTION | 4 and 5 for production: its separation (ENV-02), its database and roles by the script of ENV-30 with its marker, on the version that OPEN_ITEMS question 39 decides; its heartbeat checks; its bucket and keys of G4-STORE; on a shared server its ingress of section 9.1 with its hostname's origin pull, and RB-14's check passed. No application and no data | Before TASK-050 |

Production's first backup and drill, and their acceptance, are gate G4, before the cutover inside TASK-050 (RELEASE_PROCESS RB-23 step 10).

### 17.1 Progress record

Gate TARGET-STAGING, phase A, is **SATISFIED** by D-153, on the operator's report of 29 November 2026. Gates TARGET (phase B) and TARGET-PRODUCTION (phase C) stay **OPEN**. Continuous execution stays held until the Owner's explicit instruction names the resume (DECISIONS D-141). This record tracks the operator's progress, sanitized: it holds no address, hostname, provider name, account, key or other secret, and names no other service on the server. Each entry carries one of three states:

| State | Meaning |
| --- | --- |
| OPERATOR_REPORTED | The operator reported it to the Owner; no check that this repository can cite has confirmed it. No agent reaches the server (ENV-03), so an agent never confirms a fact of the server itself. |
| VERIFIED | Confirmed by a check whose result is recorded: the operator's or the Owner's own recorded verification of the item as this section requires, or a fact of the repository. |
| PENDING | Not done, or not reported. |

Reported on 23 November 2026, reviewed by the host session on the same day. Updated by D-146 with the Owner's own recorded checks of 28 and 29 November 2026, which the host session consolidated without reaching the server. Updated by D-152 with the Owner's further checks of 29 November 2026, given in his directive "Consolidate operational execution", which the host session recorded without reaching the server. Updated by D-153 with the operator's report of phase A of 29 November 2026, which the host session recorded without reaching the server. That report records phase A, and so gate TARGET-STAGING. Nothing else in this subsection closes an item or a gate.

| Item | OPERATOR_REPORTED | VERIFIED | PENDING |
| --- | --- | --- | --- |
| 1. Server and domain | Other services, unrelated to BantuKasir, run on the same server and stay untouched by BantuKasir's operations. | 4 vCPU; memory 15,992 MiB, of which 14,279 MiB available, and 14,289 MiB available when read again on 29 November 2026 (D-152); 187 GB of disk free; the domain's DNS on Cloudflare. The coordination with the other services' owner passed; changes to the shared firewall and proxy are on HOLD, hence ENV-23. Since D-153, in phase A on 29 November 2026: 15,992 MiB in total, 1,695 MiB in use and 14,297 MiB available, read with the other services running as usual (section 17.2); the provider and the region in the operator's private record, evidenced there; the other services documented in the Owner's private infrastructure record, by his statement of 29 November 2026 at the review of D-153. | — |
| 2. Section 5 and Coolify | Coolify installed. | NTP synchronized, system time zone UTC; SSH with public keys, root and password login disabled; the automatic upgrade timer active and enabled; Docker's log rotation 3 files of 10 MB, within section 14. Since D-152: Ubuntu 24.04.5 LTS, a long-term-support release, with Coolify 4.7.6 running on it; automatic security updates enabled; the operator's personal account with `sudo` checked; on the server `python3` present and `htpasswd` absent (RB-14 parts B.1 and B.5). | — |
| 3. Firewall and certificate | The operator checked that the certificate and its key match. | The Cloudflare Origin CA certificate served for both BantuKasir hostnames, its expiry in November 2041 recorded (ENV-11), its key `600 root:root` (ENV-10). Full (strict) for both BantuKasir hostnames by a hostname-specific Cloudflare rule; the zone's own mode for other hostnames stays Full. Staging's HTTPS answers 503 without a TLS error. From outside: 5432, 8000, 6001 and 6002 unreachable; 22, 80 and 443 reachable, 80 and 443 from any address, because the firewall is shared. Since D-152: the certificate's subject alternative names are exactly the two BantuKasir hostnames (ENV-10). Since D-153: staging's ingress of section 9.1 installed by RB-14 parts A.3 to D, its per-hostname origin pull offered at no charge and active; RB-14's check passed, ENV-22 in its shared form (SEC02 before the deployment): E.1 `401`, E.2 `418`, E.3 `401`, E.4 the dedicated CA named, E.5 the handshake refused (`000`), E.6 `421`, E.7 `403`, E.8 the baselines unchanged, E.9 the log clean beyond the messages it permits while staging has no application. | SEC02 from outside against the deployed staging (phase B, TASK-045). Risk R-TGT-01 below is carried as accepted by the Owner and is no condition of this item (D-151). |
| 4. Production and staging | The Coolify environments `production` and `staging` configured. The application is not deployed. | Staging's DNS record proxied. Since D-153: staging's access gate and `X-Robots-Tag: noindex` (RB-14 E.1 and E.2; ENV-06); staging's database resource and hostname separate from production's (ENV-02, as far as the separation exists before the first deployment). | Staging's file volume, application key, secrets and recovery key pair, made at its first deployment and proved by AC-045-02 (D-147). Staging's bucket against production's: production's bucket is not yet created (item 6; G4-STORE OPEN), so that comparison is phase C's (D-153). |
| 5. Database roles | Production: PostgreSQL 18.7, running and healthy, time zone UTC, persistent storage, private access only. Since D-153: its image configuration does not match the repository's pin (the operator's report of 29 November 2026), a stop for the Owner that he deferred to phase C. | Staging: PostgreSQL 18.6 healthy, on the image `postgres:18.6-trixie` (D-152); the marker of ENV-04, the three roles, the schema privileges, the time zone UTC, `pg_trgm` and the revocation from `PUBLIC` checked. The repository pins `postgres:18.7-trixie` by digest since D-150 (`compose.yaml`, `docker/rehearsal/Dockerfile`; TOOLCHAIN). Since D-153: the read-only check of D-152 passed, its verdict `OK`, before and after staging's minor update, which shows ENV-30's provenance by the database's state; staging now runs the pinned image by its digest, `server_version_num` `180007`, collation versions `2.41\|2.41`, healthy. | For staging: the privilege test of DB01 (TASK-045). For production (phase C): its image, either the pinned image itself or the Owner's approval of the exact operation that re-initializes the empty cluster on it (TD-TGT-01); and its three roles, marker and privileges by that script. |
| 6. Backup store, first backup and drill | — | Staging's bucket: private, encrypted, Object Lock with governance retention of 7 days, lifecycle tiers of 3, 14 and 31 days (BACKUP_RECOVERY section 6), every cap at Rp0. The creation of a restricted key checked; that key was then revoked. | Staging's replacement key, before STAGING-DEPLOY; staging's recovery key pair (BKP-20); production's bucket and keys (G4-STORE); the first backup and drill (TASK-045, gate G4). |
| 7. Heartbeat | — | Staging's three checks created. | Production's checks (phase C); each alert received once (TASK-045). |
| 8. PERF01 | — | — | All of it; it needs the application deployed on the target. |
| 9. Free-tier record | — | Since D-153: checked again by the operator against the providers' official terms on 29 November 2026; his report names no change (section 15). | — |

**TD-TGT-01, decided: PostgreSQL 18.7** (OPEN_ITEMS question 39, answered B by D-150). The repository's pin is raised to `postgres:18.7-trixie@sha256:64c8b0d31e4ab6ea665e8426ea406a94bf52de3c05b3a4a8bf713704eefa9328`, which section 6 makes the image of every environment's database, and CI tests it. No downgrade is made.
- **Staging** moves from `postgres:18.6-trixie` to that pinned image as a minor update that keeps its volume, in RB-14's phase A step 1, before its first deployment, once this change's CI has passed. PostgreSQL 18.7's release notes say that no dump and restore is needed within 18. Their advice to reindex concerns indexes that already exist, and staging holds no application table yet, so it has nothing to reindex. Done on 29 November 2026, with the read-only check passed before and after (D-153).
- **Production** reports 18.7 already. The operator's report of 29 November 2026 found that its image configuration does not match the pin; the Owner deferred that stop to phase C, and the report names no change to production (D-153). In phase C the operator checks that it runs the pinned image itself, the same tag and digest, because another build or variant of 18.7 may differ in its operating system and locale (TOOLCHAIN: `en_US.utf8` of glibc 2.41). If it runs another image, it is a stop for the Owner. A switch of image on a cluster that is already initialized is not a minor update. Re-initializing the empty cluster with the pinned image needs his approval of that exact operation (PRODUCTION_DATA_SAFETY section 1).

**R-TGT-01, a risk the Owner accepts: a private key disclosed privately.** A private key of this server's setup was disclosed at an earlier point, by the Owner's report of 23 November 2026. By his statement of 29 November 2026, the disclosure was a private one, to a third-party chat service, and is not a confirmed public exposure. Which key, where and when stay in the operator's private record; the repository holds no material of it. By his decision (D-151), no historical credential is identified, inspected or rotated for it. It is carried as a residual risk that he accepts, with its controls (DECISIONS section 5). It is not recorded as closed: whether the key still works anywhere stays unknown, and the checks of 28 and 29 November 2026 hold no evidence about it. It is no condition of item 3 or of any other item. A concrete sign of misuse later is an S1 incident (OPERATIONS_RUNBOOK RB-05, SEC-SECRET-04), and that key is then replaced as section 16 prescribes for its kind.

**Phase A's record (D-153).** The operator's report of 29 November 2026 gives every result that RB-14's step 5 asks for: step 1's results, E.1 to E.9, and the separation as far as it exists. The repository holds those results only. The entries that RB-14's phase A keeps in the operator's private record:
- item 1: the provider and the region, evidenced privately (step 1);
- A.4: the three baseline codes, which E.8 found unchanged;
- B.1: the gate credential in the password manager, with its hash on the server (and, by R-TGT-03, disclosed in a private chat);
- B.2: the origin-pull leaf's expiry date (section 16);
- C.1: the per-hostname certificate's identifier at Cloudflare.

The report states the item 1 entry explicitly. The other four are inferred from the steps it states completed (A.3 to A.5, and B to D), which include them; the report does not name them one by one. Section 17 item 1 also names the server's other services. The report does not mention them. Asked at the review of D-153, the Owner stated on 29 November 2026 that they are documented in his private infrastructure record. The hostnames, the server's address, the hash, the keys, the identifiers and the names of the other services stay in that record, and none of them is written here.

**R-TGT-02, a risk the Owner accepts: phase A's credential steps with agent sessions open.** RB-14's opening (D-150) runs every step that makes, reads or types a credential or a key with every agent session closed. In phase A of 29 November 2026, agent sessions ran on the operator's machine while he performed the phase. The Owner accepts that exception afterwards (D-153). It covers those steps of the phase: B.1, B.2 to C.2, and the sign-ins to the dashboards.
- Whether an agent session read the gate credential, the origin-pull leaf's key or a sign-in is not known.
- Controls:
  - the leaf's key is deleted once its upload is active (C.2);
  - the gate credential and the origin-pull pair can be replaced at any time (section 16; RB-14 parts B, D and I);
  - the dashboard accounts signed in to also reach production and the other service, so their passwords or keys can be replaced, with two-factor authentication kept on (section 16's last row);
  - staging holds no application and no data before its first deployment;
  - a concrete sign of misuse, such as an unknown sign-in, is an S1 incident (RB-05), and that material is then replaced.
- The exception covers those steps of 29 November 2026 only. Every later step stays under RB-14's opening and section 17.2, whose rule of no AI agent while a recovery key or decrypted data are present has no exception. Another exception needs the Owner's own decision.

**R-TGT-03, a risk the Owner accepts: the staging gate's hash disclosed in a private chat.** The bcrypt hash of staging's access-gate credential was disclosed in a private chat, not publicly (the Owner's report of 29 November 2026). By the Owner's decision (D-153) the credential is not rotated for it. Anyone can reach the gate through Cloudflare, so the hash's only protection is the password's strength against offline guessing.
- Controls:
  - B.1, which the report states completed, makes the hash with bcrypt at cost 12, over a random password of at least 24 characters;
  - staging holds no application and no data before its first deployment;
  - the hash can be changed at any time (section 16, RB-14);
  - a sign of misuse is an S1 incident (RB-05), and the hash is then changed.
- The exception covers that one disclosure only. The hash stays in the private record at every later step.

### 17.2 Resources on the existing hardware

The server's memory and the operator's machine are fixed: no added memory, no spending, no interruption of the server's other services, and no request to free memory (the Owner's constraints, D-142). The plan therefore assumes no headroom; it measures it.

- **The headroom is measured, never assumed.** In phase A the operator records the server's total memory, the memory in use and the memory available, with the other services running as they normally do. Each BantuKasir container then gets a memory limit in Coolify that fits inside that headroom; the limits are recorded here as sizes. A headroom that cannot hold one environment at its limits is a stop for the Owner. It is never answered by stopping another service or by adding memory.
- **One environment at full size at a time.** Until PERF01 has measured both environments' footprint beside the other services, staging and production never run their full workload at once:
  - staging runs until the release image's own staging verification inside TASK-050 is reported (TASK-050 scope item 2), with production not yet installed;
  - it is then stopped before the production installation (RB-23 step 7), stopped and never deleted, its volumes kept;
  - after go-live it is started only for a release rehearsal, outside the shop's hours, and only when the measured headroom holds it beside production.
- **No build on the server.** Every image is built and checked by GitHub Actions; the server pulls the release image by digest (section 6, ENV-05), and Coolify builds nothing. Heavy tests run only in CI (D-108).
- **PERF01** (D-159).
  - The run happens in the temporary performance target of section 2, beside staging and the other services as they run; staging keeps running while the measured headroom holds both, and is never stopped or emptied for it.
  - Every container of the target has an explicit memory and processor limit; k6 runs as a short-lived container with its own small limit. The runner's preflight refuses the run when the measured available memory cannot hold the limits with its reserve, and its monitor stops the load and the target at once when the server's available memory falls below its floor: a stop for the Owner, never a change of memory and never another service stopped.
  - The measured footprint and the worker pool of `docker/app/php-fpm.conf` are checked against the limits (TASK-048, step P-2 of the runner).
  - The operation window is agreed with the other service's owner through the Owner, clear of its backup window (D-157 item 8).
  - A budget missed because the headroom is small goes through change control (TASK-048 scope item 4).
  - **HOLD (D-160).** The run on the server is on HOLD until the Owner lifts it; the operator runs nothing of TASK-048's runner meanwhile. The limits that the first bullet of this section asks to record here are not recorded yet: staging's 1,024 MiB for the application and 1,024 MiB for PostgreSQL are the Owner's report, and no production limit is set. TASK-048's evidence section 9.8 proposes them, with the benchmark at the same limits, for the Owner's approval.
- **The restore drill off the VPS** (BACKUP_RECOVERY section 8). Its feasibility on existing hardware is **not yet verified**. It is measured by the first complete RB-02 on staging's backups, on the machine that will hold the production drill, in TASK-045.
  - **What a complete RB-02 needs.** RB-02 is more than a database restore:
    - the manifest's release image, pulled by digest;
    - a PostgreSQL container of the production version (OPEN_ITEMS question 39);
    - the encrypted download, decrypted with age;
    - the restored database and the restored file volume;
    - the application started on the target, `/up` answering 200, and one receipt and one session report rendered through an Owner recovery link;
    - OP-04 and the sequence advance run on the target.
    It therefore needs about the footprint of the local environment's application and database together, not that of one database container.
  - **A candidate machine, measured on 27 November 2026:** the Owner's machine, with 7.2 GiB of memory, 16 logical processors, and 28 GB of disk free on its system drive, 95 % used. It is not a verified target:
    - Its container engine is shared with another project, within a memory limit of about 3.4 GiB.
    - Its local PostgreSQL suite reached Composer's 1,800-second limit after 126 of its 309 tests on 24 November 2026; that suite ran in CI instead.
    - AI agents run on it in ordinary use.
    - It qualifies as the drill target only while the operator controls it for the whole drill (BACKUP_RECOVERY section 8).
  - **The check before each drill**, recorded as sizes and durations only:
    - **Disk:** the free disk is at least three times the sum of the backup's dump and files (the encrypted copy, the decrypted copy, the restored database and file volume), plus the images not already present.
    - **Memory:** the engine's free memory is at least the peak measured in the last staging drill on that machine. The first staging drill, which has no earlier peak, starts only when that free memory holds the memory limits set for the drill's containers, and records its peak.
    - **No agent:** no AI agent session, scheduled agent task or agent background process runs on the machine.
    A check that fails is a stop for the Owner. It is never answered by stopping another project's containers, by asking to free memory, or by spending money (D-142).
  - **No AI agent while the key or decrypted data are present.** From the moment the recovery key is taken from its custody until every decrypted file is destroyed and the key is closed, no AI agent runs on any machine that holds either. This covers the desktop application, the command line, IDE extensions, browser extensions, scheduled tasks and the executor's watcher. No agent performs, watches or screenshots a step; agents later see only the sanitized durations, sizes and results (ENV-01, ENV-03, BKP-08). The same holds for the creation and test decryption of a key pair (BKP-20), and for a restore (RB-01).
    - **The executor too.** Under continuous execution the host session and its watcher run on the Owner's machine (EXECUTION_CONTEXT CE-03). The Task whose step needs the key — TASK-045's staging drill, TASK-049's key pair and sealed copy, TASK-050's staging drill of the release image, its empty production drill and its populated production drill — stops for the operator (CE-70) before the key is taken. The Owner then closes the host session, stops its watcher and every other agent on that machine, and starts them again only after the operator reports every decrypted file destroyed and the key closed. A watcher or agent found running during that time is an incident (OPERATIONS_RUNBOOK RB-05): the step is repeated, and a key that was in use is treated as exposed and rotated (BACKUP_RECOVERY BKP-22).
  - **Before the production drill (G4):** the production drill runs only on a machine where a complete staging RB-02 passed with these measurements, and where the production backup's size passes the disk check. Otherwise it is a stop for the Owner.

## 18. Open items

| Item | Subject | Step |
| --- | --- | --- |
| Gate TARGET | The real server, domain and accounts; section 17 in its phases A to C (D-142), its progress in section 17.1 (TARGET-STAGING SATISFIED by D-153, TARGET and TARGET-PRODUCTION OPEN; TD-TGT-01 decided by D-150; R-TGT-01 carried as the Owner's accepted risk by D-151, R-TGT-02 and R-TGT-03 by D-153) and its resources in section 17.2 | Phase A before TASK-044, B before TASK-049, C before TASK-050 |
| N-12 | The transition from the planning branch to `develop` and `main` (ADR-011 item 3) | Before the first implementation Task |
| N-08 | GitHub branch protection | The Owner, when convenient |
| T-02 | `.env.example` rebuilt with the settings of section 11, placeholders only | Foundation Task |
