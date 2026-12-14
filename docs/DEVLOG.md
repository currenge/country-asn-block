# Development log

All times Asia/Jerusalem, 2026-12-09. Hard deadline: 05:00.

| Time | Step |
|---|---|
| 01:37 | Question: real-time IP → ASN lookup. Answer: local MMDB (µs), Team Cymru DNS (ms), HTTP APIs. |
| 01:40 | Question: MaxMind GeoLite2 in a free WordPress plugin. Answer: yes, without bundling (EULA §6.1), 30-day deletion (§6.3), per-site license key. |
| 01:42 | Task: legal check of every source for bundling, quality comparison, full WordPress plugin with English UI. Owner added during the session: country + ASN blocking, allow list for server IPv4/IPv6, local addresses and the owner's country, searchable fields, search + export of the blocked list, site and server level, nginx → Apache on Ubuntu, latest WordPress / PHP, readme / legal / disclaimer / changelog, everything needed for WordPress.org, manual MMDB upload with upload-limit guidance, auto-sync and a manual button, full in-code documentation, KB and this log, UI/UX and security expert reviews. |
| 01:45 | Research: license pages of MaxMind (EULA), DB-IP Lite (CC BY 4.0), IPinfo Lite (CC BY-SA 4.0), IP2Location LITE (CC BY-SA 4.0 + LITE agreement), IPtoASN (PDDL); WordPress.org guidelines (GPL compatibility, CC BY 4.0 compatible, CC BY-SA 4.0 GPLv3 only). |
| 01:50 | Environment: WordPress 7.2 (latest tag) cloned, PHP 8.6.0 (latest) built from source, MaxMind reader 1.15.0, Plugin Check 2.2.0. Direct provider downloads blocked in the sandbox; GitHub mirror reachable. |
| 01:58 | Example plugins from the owner studied: release zip vs source zip, plugin-check-output.txt, START-HERE guide, reviewer feedback (no .po/.mo, no unreachable Author URI, checksums.json). |
| 02:00 | PLAN.md written (architecture, decision order, anti-lockout, server level, legal, file layout, dev rules, QA plan). |
| 02:00–02:12 | Core classes: Settings, Ip_Utils (binary-string range math), Client_Ip, Countries, Sources, Installer, Lookup, Protection, Blocker, Database_Manager (download / gz / tar / verify / atomic install / chunked upload / SFTP import), Mmdb_Walker, Server_Rules, Plugin, Rest, Cli, Admin, admin.js, admin.css, uninstall. |
| 02:13 | Standalone test runner: 66/68 → bug found (partial settings reset booleans to false) → fixed in Settings::sanitize → 68/68 on PHP 8.3 and 8.6. Walker: 0 mismatches. |
| 02:14 | Security and UX expert reviews started in parallel. |
| 02:15–02:18 | Test stack: WordPress 7.2 on SQLite, Apache 127.0.0.1:8080, nginx front with real_ip simulation. Site-level blocking verified (pages, login, xmlrpc, admin-ajax, REST). Server rules in nginx geo, Apache Require (mod_remoteip) and ipset verified. |
| 02:20 | UX review received → ~40 fixes applied (lock-out guard on remove, own-ASN warning, first-run flow, upload resilience, accessibility, RTL, copy). |
| 02:21 | PHPCS (WPCS 3 + PHPCompatibilityWP) from GitHub sources (Packagist blocked). Prefix `casnb` too short → renamed to `casnb` everywhere. |
| 02:22 | Security review received: 4 blockers. Fixed C1 (header spoofing), H1 (root parsed www-data files → new root apply script with validation, rollback, root-owned output), M1 (credentials on redirect), M2, M3, M7, secrets, multisite caps, page-cache notice. Server tab rewritten. |
| 02:26–02:34 | Root script tested: nginx geo + nft, ipset + iptables, tamper tests, removal. |
| 02:35 | Plugin Check: shell scripts not allowed in the directory → server kit embedded as text (`class-server-kit.php`, generated), downloads from the admin; uninstall via WP_FileSystem; "Tested up to" only in readme; hook prefix; DISCLAIMER as .txt. → Plugin Check clean (static + runtime). |
| 02:38 | Upload through nginx failed with 413 (1 MB pieces vs nginx default 1m) → pieces 512 KB; retry idempotent; SHA-256 verified. |
| 02:40 | Admin tabs rendered on PHP 8.3 and 8.6 without notices. PHPCS 0/0. Uninstall cleanup verified. |
| 02:44 | Measured DB-IP vs IPtoASN on 40,000 random IPv4: ASN agreement 98.5 %, country agreement 92.4 %, DB-IP has ~18 % more country coverage. |
| 02:45 | KB (12 articles), QA report, README, CHANGELOG, DISCLAIMER, readme.txt, .pot, build scripts, release + source zips, Plugin Check output. |

## Open items for 1.1
- Live IPv6 end-to-end test on a dual-stack host; MaxMind and IPinfo live download test with real credentials.
- Optional block log with rate-limited aggregation (counts per country/ASN, no IPs).
- Hebrew translation through translate.wordpress.org after approval.
- Screenshots for the WordPress.org listing (`/assets` in SVN).

## 1.1.0, 2026-12-09 (audit by Ehud)

| Time | Step |
|---|---|
| 09:31 | Audit report received: 4 blockers (header spoofing, lock-out without a way back, DB-IP credit default, readme placeholder) and ~30 further items. |
| 09:33 | Plan: P1 IP headers, P2 lock-out, P3 licensing, P4 supply chain, P5–P7 remaining, WordPress.org assets, full QA. Verified facts on the web: WordPress 7.2 scheduled 8.12.2026; 2FA mandatory for plugin committers since 1.10.2024; guideline 10 credits opt-in; guideline 7 consent; mirror publishes SHA-256 files in its "checksum" release. |
| 09:35 | Client_Ip rewritten (no auto, rejection of private / reserved header values, Cloudflare ranges, problems()). Blocker rewritten (rule codes, plugins_loaded cookie check, login scope, DONOTCACHEPAGE, localized RTL block page, reference IDs). Protection rewritten (explicit countries, login-only admin IPs, CDN-aware server detection, self probe). New: Rescue, Trial, Stats, Asn_Index, Admin_Setup. |
| 09:40 | Database_Manager: SHA-256, sanity checks, consent, MaxMind 30-day rule, IPinfo header. Installer: data folder outside the web root, migration (auto → remote_addr pauses blocking). |
| 09:42 | Owner's WordPress.org username received: ziegel. |
| 09:44 | Tests: 88 → 89 passing on PHP 8.3 and 8.6. |
| 09:48 | Live tests reproducing the audit scenarios: all pass. Found and fixed during live testing: the proxy's own loopback requests were rejected as "private header value" (WP-Cron would have been blocked); stale option cache after the self probe. |
| 09:50 | Plugin Check 2.2.0 static + runtime: no errors. PHPCS: clean. Screenshots captured with headless Chrome; icon and banner drawn. |

## 2026-12-09, 12:17-13:10 (version 1.2.0)

| Time | Step |
|---|---|
| 12:20 | Audit evidence of 1.1.0 read (scripts, logs, UX screenshots). Findings: CSV export fatal, rescue link used by mail scanners, trial undo too wide, import loses country mode, empty server list, UDP 80, stats lock, UX issues. |
| 12:22 | Research: PHP 8.4.28 / 8.5.13 / 8.6.0 (GA 19 Nov 2026, not beta), Cloudflare ranges (22, match the owner's list), DB-IP / IPinfo credit terms, ISO 3166 (no free official JSON), Let's Encrypt multi-perspective validation, AI crawler IP lists. |
| 12:24-12:32 | PHP 8.4.28 and 8.5.13 built from php-src tags. |
| 12:25-12:45 | Fixes and features (see CHANGELOG 1.2.0). |
| 12:28 | Owner asked for a marketing review of the name; reviewer recommended "Country & ASN Block", slug country-asn-block (free in WordPress.org SVN on 2026-12-09). Full rename incl. prefix casnb and namespace Casnb. |
| 12:43 | Server check run for real on the test server (step 1 and 2). |
| 12:50 | Independent security review (AI-attack angle): 12 findings; high/medium fixed. |
| 12:57 | Plugin Check flagged www.cloudflare.com and raw.githubusercontent.com as "offloading": switched to api.cloudflare.com and the GitHub contents API. |
| 13:00 | Owner asked for an error-log line per block; added and verified in the Apache error log. |
| 13:05 | Plugin Check 8/8 clean, PHPCS clean, 144/144 tests on 4 PHP versions, 20/20 acceptance tests. |
