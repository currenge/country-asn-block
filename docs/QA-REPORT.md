# QA report: Country & ASN Block 2.0.4 (2026-12-14)

Release ZIP: `country-asn-block.zip` 2.0.4 (9,981,282 bytes, md5 `53c9355873ec655f1f158d32874086cf`), final build after the owner's request of 22:20: content must never spill out under its box; if it would, the box itself gets a scroll bar on its right side. Display only (CSS); no PHP logic changed. Done by one agent, without sub-agents. Every action is in `docs/WORKLOG.md`; the items in `docs/CHECKLIST.md`, section N. The answer in Hebrew: `docs/AUDIT-RESPONSE-2.0.4-he.md`.

| Check | Result |
|---|---|
| Plugin Check 2.2.0, 8 modes | **8 of 8: "No errors found"** |
| PHPCS project rules and WordPress-Extra | 0 errors, 0 warnings |
| Unit / integration tests | **207/207** on PHP 8.3.6, 8.4.28, 8.5.13 and 8.6.0 |
| WordPress 7.2 + Apache 2.4.58 + mod_php 8.3.6, SQLite: 15 live suites | **413/413** |
| Updates 1.2.0 … 2.0.3 → 2.0.4 | **148/148** |
| Race test SQLite / MariaDB 10.11 (5 forced-gap rounds + 30 rounds × 16 requests) | **5/5 + 30/30 / 5/5 + 30/30** |
| Database read failure SQLite / MariaDB | **10/10 / 10/10** |
| MariaDB 10.11 + Redis 7.0.15 object cache: 10 suites, race, database failure | **10 suites 213/213, race 5/5 + 30/30 (always exactly one new data folder), database failure 10/10** |
| WordPress 7.2 on PHP 8.4.28 / 8.5.13 / 8.6.0 (built-in server): 10 suites | **213/213 / 213/213 / 213/213** |
| First-time user test on the frozen ZIP after a real uninstall | **24/24 steps OK, 0 UX problems** |
| Boxes: nothing outside its box, 12 tabs × 9 widths, forced too-wide/too-tall content (`tests/box-overflow-browser.py`) | **27/27** |
| Plugin PHP warnings or notices in the logs | **0 on every version** |

The first attempt of the first-time user test stopped at step 1 (the plugin's menu item was not on the screen), right after Apache restarted from the PHP 8.6.0 part; the rerun after a real uninstall passed 24/24, and the runner now waits until the login page answers before that test.

Before the fix, the same browser check found two small overflows on phones: the file field on Lists & export and Database (3 px) and the data-sources table on Help (2 px at 390 px). At 320 px a wide table may scroll inside its box, by design. Headless Chrome hides scroll bars by default; the test starts it without `--hide-scrollbars` so the 10 px bar is measured.

Not tested here: database read replicas (HyperDB), PHP 8.4–8.6 under Apache or PHP-FPM, a real firewall with systemd, a real e-mail, the real WordPress.org and GitHub screens.

---

# QA report: Country & ASN Block 2.0.3 (2026-12-14)

Release ZIP: `country-asn-block.zip` 2.0.3 (9,980,701 bytes, md5 `4d055544274bc5f2aedd0a2bbbc611af`), final build after the owner's requests of 20:15–20:45: the notices at the top arranged with a UX/UI review (one box; blue "i" for information, "!" of the same size for check/fix, no mark in the heading), the 9 unused old screenshots deleted, a Redis object-cache test with the owner's Redis Object Cache 3.1.1 ZIP, and an answer on the credit. Done by one agent, without sub-agents. Every action is in `docs/WORKLOG.md`; the items in `docs/CHECKLIST.md`, section M. The answer in Hebrew: `docs/AUDIT-RESPONSE-2.0.3-he.md`.

| Check | Result |
|---|---|
| Size | 9,980,701 bytes, 19,299 bytes under the 10,000,000-byte guard |
| Plugin Check 2.2.0, 8 modes | **8 of 8: "No errors found"** |
| PHPCS project rules and WordPress-Extra | 0 errors, 0 warnings |
| Unit / integration tests | **207/207** on PHP 8.3.6, 8.4.28, 8.5.13 and 8.6.0 |
| WordPress 7.2 + Apache 2.4.58 + mod_php 8.3.6, SQLite: 12 live suites + block page + one-time records + notices box | **413/413** |
| Updates 1.2.0, 1.2.1, 1.2.2, 1.2.3, 1.2.4, 1.2.5, 2.0.0, 2.0.1, 2.0.2 → 2.0.3 | **139/139** |
| Race test SQLite / MariaDB 10.11 (5 forced-gap rounds + 30 rounds × 16 requests) | **5/5 + 30/30 / 5/5 + 30/30** |
| Database read failure SQLite / MariaDB | **10/10 / 10/10** |
| MariaDB 10.11 + Redis 7.0.15 object cache (Redis Object Cache 3.1.1, PhpRedis 5.3.7): 10 suites, race, database failure | **10 suites 213/213, race 5/5 + 30/30 (always exactly one new data folder), database failure 10/10** |
| WordPress 7.2 on PHP 8.4.28 / 8.5.13 / 8.6.0 (built-in server, 8 workers, in Apache's place): 10 suites | **213/213 / 213/213 / 213/213** |
| First-time user test (novice.py) on the frozen ZIP after a real uninstall | **24/24 steps OK, 0 UX problems** |
| Plugin PHP warnings or notices in the logs | **0 on every version** |

Redis on SQLite: the test site's SQLite Database Integration plugin flushes the whole object cache before every redirect (`activate.php`, `x_redirect_by` filter at PHP_INT_MAX), which also removes the result message; found with `redis-cli MONITOR` (SETEX of the message, then FLUSHDB) and a temporary backtrace on `redis_object_cache_flush`. A test-environment effect; the Redis runs therefore use MariaDB.

Not tested here: database read replicas (HyperDB), PHP 8.4–8.6 under Apache or PHP-FPM (only command-line builds exist here), a real firewall with systemd, a real e-mail, the real WordPress.org and GitHub screens.

---

# QA report: Country & ASN Block 2.0.2 (2026-12-14)

Release ZIP: `country-asn-block.zip` 2.0.2 (9,977,113 bytes, md5 `b94d84fbe12c2320c33ce23b026c4412`), final build after the QA report update on 2.0.1 (one non-blocking finding, B-02, ticket with 9 sub-tasks) and the owner's requests: a full user guide and FAQ with screenshots, what an ASN is and how to find it, what is safe to block, a UX-expert review and an ordinary-user test, flags for all countries, and a block page that shows only that access is blocked. Done by one agent, without sub-agents. Every action is in `docs/WORKLOG.md`; the items in `docs/CHECKLIST.md`, section L. The answer in Hebrew: `docs/AUDIT-RESPONSE-2.0.2-he.md`.

| Check | Result |
|---|---|
| Size | 9,977,113 bytes, 22,887 bytes under the 10,000,000-byte guard |
| Plugin Check 2.2.0, 8 modes | **8 of 8: "No errors found"** |
| PHPCS project rules and WordPress-Extra | 0 errors, 0 warnings |
| Unit / integration tests | **207/207** on PHP 8.3.6, 8.4.28, 8.5.13 and 8.6.0 (12 new for B-02, the 2.0.1 behaviour fails 6 of them; flags and block-page tests) |
| WordPress 7.2 + Apache 2.4.58 + mod_php 8.3.6, SQLite: 12 live suites | **376/376** |
| New live suites: block page (9), one-time records B-02 (12; 2.0.1: 3/12) | **9/9 and 12/12** |
| Updates 1.2.0, 1.2.1, 1.2.2, 1.2.3, 1.2.4, 1.2.5, 2.0.0, 2.0.1 → 2.0.2 | **130/130** |
| Race test SQLite / MariaDB 10.11 (5 forced-gap rounds + 30 rounds × 16 requests) | **5/5 + 30/30 / 5/5 + 30/30 (always exactly one new data folder)** |
| Database read failure (B-01) SQLite / MariaDB | **10/10 / 10/10** |
| One-time records (B-02) on MariaDB | **12/12** |
| WordPress 7.2 on PHP 8.4.28 / 8.5.13 / 8.6.0 (built-in server, 8 workers, in Apache's place behind nginx): 9 suites (acceptance, door, login scope, rescue link, allow lists, server addresses, starter, block page, one-time records) | **197/197 / 197/197 / 197/197** |
| First-time user test (novice.py) on the frozen ZIP after a real uninstall | **24/24 steps OK, 0 UX problems, no JavaScript errors** |
| Plugin PHP warnings or notices in the logs | **0 on every version** |

Total live tests on the installed release: 537 on PHP 8.3.6 under Apache (SQLite) + 22 on MariaDB + 591 on PHP 8.4–8.6 (197 on each), plus the race test (35 rounds on each database) and the first-time user test (24 steps).

UX review (expert): U1 the credit notice pointed to the Database tab (now Setup, step 2); U2 the one-click pause-link box had no title or explanation (now "Optional: a one-click emergency pause link" with a sentence); U3 on phones the 12 tabs took six rows (now one scrolling row, the active tab scrolled into view); U4 the 1.2.0 "what is new" messages showed on new 2.x installs (now limited to 1.2.x, replaced by a welcome message). U5 (several notices stacked at the top) left for the owner.

Not tested here: a persistent object cache (Redis), database read replicas (HyperDB), PHP 8.4–8.6 under Apache or PHP-FPM (only command-line builds exist here), a real firewall with systemd, a real e-mail, the real WordPress.org and GitHub screens.

---

# QA report: Country & ASN Block 2.0.1 (2026-12-14)

Release ZIP: `country-asn-block.zip` 2.0.1 (9,931,279 bytes, md5 `8a635657f110f2b53bd9e2e0cf11d514`), final build after the QA report on 2.0.0 (one non-blocking finding, B-01, ticket with 9 sub-tasks) and the owner's request to state the tested PHP and WordPress versions in the README after verifying them. Done by one agent, without sub-agents (owner instruction 16:06). Every action is in `docs/WORKLOG.md`; the items in `docs/CHECKLIST.md`, section K. The answer to the QA report, in Hebrew: `docs/AUDIT-RESPONSE-2.0.1-he.md`.

| Check | Result |
|---|---|
| Size | 9,931,279 bytes, 68,721 bytes under the 10,000,000-byte guard |
| Plugin Check 2.2.0, 8 modes | **8 of 8: "No errors found"** |
| PHPCS project rules and WordPress-Extra | 0 errors, 0 warnings |
| Unit / integration tests | **188/188** on PHP 8.3.6, 8.4.28, 8.5.13 and 8.6.0 (13 new for B-01; 10 of them fail on the 2.0.0 code) |
| WordPress 7.2 + Apache 2.4.58 + mod_php 8.3.6, SQLite: 12 live suites | **374/374** |
| Updates 1.2.0, 1.2.1, 1.2.2, 1.2.3, 1.2.4, 1.2.5, 2.0.0 → 2.0.1 | **121/121** |
| Race test SQLite / MariaDB 10.11 (5 forced-gap rounds + 30 rounds × 16 requests each) | **5/5 + 30/30 / 5/5 + 30/30** |
| B-01 live test `db-read-failure-acceptance.sh` SQLite / MariaDB (2.0.0: 2/10 on both) | **10/10 / 10/10** |
| WordPress 7.2 on PHP 8.4.28 / 8.5.13 / 8.6.0 (PHP built-in server, 8 workers, in Apache's place behind nginx): the same 12 live suites | **374/374 / 374/374 / 372/374 on the first run, then the emergency-door suite 3 × 72/72 after a test fix** (D16/D17 built the "wrong" token by appending "x" to the first 47 characters of the real one, which was the real token when it ended in "x") |
| Plugin PHP warnings or notices in the logs | 0 on every version |

Verified before writing it in the README: WordPress on the test site is 7.2; until this round the live suites had run only on PHP 8.3.6 (Apache), and PHP 8.4–8.6 only ran the unit tests. The old readme line "Tested with PHP 8.3.6, 8.4.28, 8.5.13, 8.6.0 and WordPress 7.2" is now true and worded precisely.

Total live tests on the installed release: 540 on PHP 8.3.6 + 45 on MariaDB + 1,122 on PHP 8.4–8.6 (+ 216 door re-runs). Apache could run only PHP 8.3.6 here (the owner asked for PHP above Apache; 8.4–8.6 exist only as command-line builds, without an Apache module or PHP-FPM).

Not tested here: a persistent object cache (Redis), database read replicas (HyperDB), PHP 8.4–8.6 under Apache or PHP-FPM (only command-line builds exist here; the built-in server was used), a real firewall with systemd, a real e-mail, the real WordPress.org and GitHub screens.

---

# QA report: Country & ASN Block 2.0.0 (2026-12-10)

Release ZIP: `country-asn-block.zip` 2.0.0 (9,930,255 bytes, md5 `596db41b43c4f37a228c6c9c440a4902`, both complete DB-IP Lite 2026-12 databases inside), final build after the QA report on 1.2.5 (N-01 partly open, ticket Y-01) and the owner's request to close every finding, with the duplicate copy first, as version 2.0.0. Installed unchanged on WordPress 7.2 with Plugin Check 2.2.0, Ubuntu 24.04, nginx 1.24 → Apache 2.4.58 (mod_php 8.3.6, OPcache on), SQLite; the race test also on MariaDB 10.11.14. Every action is in `docs/WORKLOG.md`; the items in `docs/CHECKLIST.md`, section J. The answer to the QA report, in Hebrew: `docs/AUDIT-RESPONSE-2.0.0-he.md`.

| Check | Result |
|---|---|
| Size | 9,930,255 bytes, 69,745 bytes under the 10,000,000-byte guard |
| Plugin Check 2.2.0, 8 modes | **8 of 8: "No errors found"** (`plugin-check-output.txt`) |
| PHPCS project rules and WordPress-Extra | 0 errors, 0 warnings |
| Unit / integration tests | **175/175** on PHP 8.3.6, 8.4.28, 8.5.13 and 8.6.0 |
| Live suites (acceptance, door, door-1.2.1, login-scope, server-addresses, allowlist-asn, rescue-link, cleanup, starter, qa-evidence, qa-1.2.2, qa-1.2.1) | **374/374** |
| Updates (`tests/upgrade-acceptance.sh`): real release ZIPs 1.2.0–1.2.5 updated to 2.0.0, server level, X-01..X-04, new chain 1.2.2 → 1.2.5 → 2.0.0 (Y01–Y05) | **112/112** |
| `tests/race-acceptance.sh` on SQLite: 5 rounds with the read-write gap held open (2 of them with a temp folder per request, no shared lock), then 30 rounds of 16 mixed administrator requests at once | **5/5 and 30/30 rounds with exactly one new folder** |
| The same on MariaDB 10.11.14 | **5/5 and 30/30** |
| Proof runs (same test): 1.2.5 | gap held open: a second folder every time (SQLite 3/3, MariaDB 5/5); random: SQLite 1 of 20 rounds |
| Proof runs: 2.0.0 with the second layer switched off (test build) | 2 of 2 bad when no lock is shared: each layer does its own work |
| Cost of the state lock | `update_state()` runs 0 times on steady visitor pages (allowed and blocked) and steady admin pages |
| Phone layout (390 px, 12 tabs) | no overflow, no unlabelled control, no JavaScript error |

Total: 175 unit tests on 4 PHP versions and **556 live tests** on the installed release; no PHP warning from the plugin.

Found and fixed during this round's own QA: the first version of the second layer reused any folder this site created (also the folder in use); `qa-1.2.2` and `qa-1.2.1` caught it on the first frozen build (`741e52c7…`, not delivered). The `copied-from` rule replaced it, and every check above ran again on the new build.

Not tested here: a persistent object cache such as Redis (placing the third-party drop-in into the test site was stopped by the session's safety check; the plugin reads the state straight from the database for this case), the root script with real systemd units and a real firewall, the guide's GitHub steps on Windows, a real e-mail to an outside mailbox.

---

# QA report: Country & ASN Block 1.2.5 (2026-12-10)

Release ZIP: `country-asn-block.zip` 1.2.5 (9,928,085 bytes, md5 `39d0d2e18b31d2d900f3a399bb040799`, both complete DB-IP Lite 2026-12 databases inside), final build after the QA report on 1.2.4 (X-01 to X-04) and one finding of our own (N-01). Installed unchanged on WordPress 7.2 with Plugin Check 2.2.0, Ubuntu 24.04, nginx 1.24 → Apache 2.4.58 (mod_php 8.3.6, OPcache on), SQLite. Every action is in `docs/WORKLOG.md`; the items in `docs/CHECKLIST.md`, section I. The answer to the QA report, in Hebrew: `docs/AUDIT-RESPONSE-1.2.5-he.md`.

| Check | Result |
|---|---|
| Size | 9,928,085 bytes, 71,915 bytes under the 10,000,000-byte guard |
| Plugin Check 2.2.0, 8 modes | **8 of 8: "No errors found"** (`plugin-check-output.txt`) |
| PHPCS project rules and WordPress-Extra | 0 errors, 0 warnings |
| Unit / integration tests | **162/162** on PHP 8.3.6, 8.4.28, 8.5.13 and 8.6.0 |
| Live suites (acceptance 20, door 71, door-1.2.1 55, login-scope 12, server-addresses 15, allowlist-asn 14, rescue-link 23, cleanup 12, starter 19, qa-evidence 41, qa-1.2.2 48, qa-1.2.1 44) | **374/374** (qa-1.2.2 ran a second time after a harness fix: it copies the uninstall rule out of uninstall.php and now also copies the new delete function the rule calls) |
| Updates (`tests/upgrade-acceptance.sh`): real release ZIPs 1.2.0–1.2.4 updated to 1.2.5; a 1.2.2 site with server-level blocking (parallel requests, mirror, receipt, refused click while the receipt shows the old path, accepted click after the root script read the new path, unused copies); **new X tests:** chain 1.2.2 → 1.2.3 → 1.2.5 (red notice on the plugin page and the dashboard, old list equal to the new list right after the update and after a later change, receipt from the old path, click refused with a fresh old receipt and without the tick, accepted with the tick, red warning on every admin page when the old path is read after the click, "Keep writing to the old path" updates the old list at once, accepted with a new-path receipt), wording (change only CASNB_SRC, check command, where CASNB_FW goes, confirmation after step 3), old folder deleted under 1.2.3 (message at the top), a 1.2.3 site without server level (no notice), chain 1.2.2 → 1.2.3 → 1.2.4 → 1.2.5, symbolic links (not listed, forged delete refused, link inside a copy removed as a link, uninstall keeps the target) | **98/98** (the same tests on 1.2.4: 22 failures, as expected) |
| `tests/race-acceptance.sh`: 1.2.2 → new, 8 administrator requests at once, 10 rounds | **10/10 rounds with exactly one new folder** (1.2.4: 5 of 6 rounds made two folders, finding N-01) |
| Phone layout (390 px, 12 tabs) and the notice at 1280 and 390 px | no overflow, no JavaScript error |

Total: 162 unit tests on 4 PHP versions and **482 live tests** (374 + 98 + 10 rounds) on the installed release; no PHP warning from the plugin.

Not tested here: the root script with real systemd units and a real nftables / ipset firewall (the script ran with the same variables systemd passes, CASNB_FW=none and CASNB_NGINX=no, and wrote the receipt), the guide's GitHub steps on a real Windows computer, a real e-mail to an outside mailbox.

---

# QA report: Country & ASN Block 1.2.4 (2026-12-10)

Release ZIP: `country-asn-block.zip` 1.2.4 (9,924,678 bytes, md5 `d907c26848d96f240d2b269aa9842f33`, 52 files in 12 folders inside the plugin folder, both complete DB-IP Lite 2026-12 databases inside), final build after the final QA report on 1.2.3 (V-01 to V-03), the owner's request on the protected-IP wording (00:23) and the UI/UX redesign of the server notice (00:40). Installed unchanged on WordPress 7.2 with Plugin Check 2.2.0, Ubuntu 24.04, nginx 1.24 → Apache 2.4.58 (mod_php 8.3.6, OPcache on), SQLite. Every action is in `docs/WORKLOG.md`; the items in `docs/CHECKLIST.md`, section H.

| Check | Result |
|---|---|
| Size | 9,924,678 bytes, 75,322 bytes under the 10,000,000-byte guard |
| Plugin Check 2.2.0, 8 modes | **8 of 8: "No errors found"** |
| PHPCS project rules and WordPress-Extra | 0 errors, 0 warnings |
| Unit / integration tests | **162/162** on PHP 8.3.6, 8.4.28, 8.5.13 and 8.6.0 (database tests included: they run with the test data folder) |
| Live suites (acceptance, door, door-1.2.1, login-scope, server-addresses, allowlist-asn, rescue-link, cleanup, starter, qa-evidence, qa-1.2.2, qa-1.2.1) | **374/374** |
| Updates (`tests/upgrade-acceptance.sh`): real release ZIPs 1.2.0, 1.2.1, 1.2.2 and 1.2.3 updated to 1.2.4 (files replaced, plugin not re-activated, as WordPress does); a 1.2.2 site with server-level blocking: 4 parallel administrator requests → exactly 1 new folder (1.2.3: 3–4), mirror to the old path (same END line), red notice with the drop-ins and the lock-out explanation, receipt from the real root script (CASNB_FW=none), "I updated the server", unused copy listed and deleted, forged delete of the old folder refused, failure backoff shown, uninstall | **60/60** |
| Phone layout (390 px, 12 tabs) and the new notice at 1366 and 390 px | no overflow, 14 px text, no JavaScript error; Copy works |

Total: 162 unit tests on 4 PHP versions and **434 live tests** on the installed release; no PHP warning from the plugin.

Not tested here: the root script with a real nftables / ipset firewall and real systemd units (the sandbox has neither; the script ran with CASNB_FW=none and CASNB_NGINX=no and wrote the receipt), the guide's GitHub steps on a real Windows computer (V-03.5: owner or developer with Windows), a real e-mail to an outside mailbox.

---

# QA report: Country & ASN Block 1.2.3 (2026-12-09)

Release ZIP: `country-asn-block.zip` 1.2.3 (9,916,758 bytes, md5 `60f6c1f4a0b5aec5aa16840f53479e32`, 52 files in 12 folders inside the plugin folder, both complete DB-IP Lite 2026-12 databases inside), final build after the QA report on 1.2.2 (M-01 to M-06, tickets S-01 to S-06), installed unchanged on WordPress 7.2 with Plugin Check 2.2.0, Ubuntu 24.04, nginx 1.24 → Apache 2.4.58 (mod_php 8.3.6), SQLite. Every action is in `docs/WORKLOG.md`; the items in `docs/CHECKLIST.md`, section G.

| Check | Result |
|---|---|
| Size and contents of the release ZIP | 9,916,758 bytes, 83,242 bytes under the 10,000,000-byte guard. Both complete DB-IP files inside; README.md, CHANGELOG.md, docs/ and languages/*.pot are on GitHub only |
| Plugin Check 2.2.0 on the release ZIP, 8 modes | **8 of 8: "No errors found"** (`plugin-check-output-1.2.3.txt`) |
| PHP_CodeSniffer: project rules and WordPress-Extra | 0 errors, 0 warnings in both |
| Unit / integration tests | **162/162** on PHP 8.3.6, 8.4.28, 8.5.13 and 8.6.0 |
| Earlier live suites (acceptance, door, door-1.2.1, login-scope, server-addresses, allowlist-asn, rescue-link, cleanup, starter, qa-evidence, qa-1.2.1) | **326/326** (door D43 now expects the new "No code was requested from this browser" text; qa-1.2.1 uses the 1.2.3 owner-file format) |
| QA report 1.2.2 (`tests/qa-1.2.2-acceptance.sh`, new): shared folder in both update orders with the uninstall rule from uninstall.php, one site created and one upgraded, notice and hide, Database tab, `wp casnb status`; link and one-click link made by 1.2.1 shown and stored again; whole list of 1.2.1 backup codes after 3 used (1.7 s), 10 wrong pieces within the budget (2.2 s), message and recommendation; code per browser across an address change, other browser at the same address refused, client without cookies, cookie on the code request | **48/48** |
| Real updates (`tests/upgrade-acceptance.sh`, new): the 1.2.0, 1.2.1 and 1.2.2 release ZIPs, each with its own links and codes, then the 1.2.3 ZIP installed over it | **27/27** |
| Phone layout (`tests/mobile-ui-check.py`, Chrome 390 px, 12 tabs) | no sideways overflow, no unlabelled field, no JavaScript error from the plugin |

Total: 162 unit tests on 4 PHP versions and **401 live tests** on the installed release; no PHP warning from the plugin in debug.log.

Not tested here: a real e-mail to an outside mailbox (S-06.6: needs a real mail server; the owner's step after installation, see the upload guide chapter 11), real downloads from DB-IP, MaxMind and IPinfo, real IPv6 networking.

---

# QA report: Country & ASN Block 1.2.2 (2026-12-09)

Release ZIP: `country-asn-block.zip` 1.2.2 (9,946,428 bytes, md5 `ba6c6032e8dc5e6cf6a8fb8f2d8511fb`, 53 files in 10 folders, both complete DB-IP Lite 2026-12 databases inside), final build after the QA evidence package QA_evidence_CASNB_1.2.1, installed unchanged on WordPress 7.2 with Plugin Check 2.2.0, Ubuntu 24.04, nginx 1.24 → Apache 2.4.58 (mod_php 8.3.6), SQLite. Every action is logged in `docs/WORKLOG-1.2.1.md` (section from 20:18); the items in `docs/CHECKLIST-1.2.1.md`, section F.

| Check | Result |
|---|---|
| Size and contents of the release ZIP | 9,946,428 bytes, under the 10,000,000-byte guard of `bin/build.sh` (53,572 bytes to spare). `data/starter/dbip-country-lite-2026-12.mmdb` (sha256 83d74f5d…) and `data/starter/dbip-asn-lite-2026-12.mmdb` (sha256 c9d3c3f5…) checked inside the ZIP; README.md, CHANGELOG.md and docs/MANUAL.md left out (on GitHub) |
| Plugin Check 2.2.0 on the release ZIP, 8 modes | **8 of 8: "No errors found"** (`plugin-check-output-1.2.2.txt`) |
| PHP_CodeSniffer: project rules (`phpcs.xml.dist`) and WordPress-Extra (as the QA ran it, s03) | 0 errors, 0 warnings in both (the 11 WordPress-Extra notices were MaxMind library property names, now marked with a reason) |
| Unit / integration tests | **162/162** on PHP 8.3.6, 8.4.28, 8.5.13 and 8.6.0 |
| Hard acceptance (`tests/acceptance.sh`) | **20/20** |
| Emergency login (`tests/door-acceptance.sh`) | **71/71** (D43 now ages the per-visitor codes) |
| Emergency login 1.2.1 (`tests/door-1.2.1-acceptance.sh`) | **55/55** |
| Login-only scope (`tests/login-scope-acceptance.sh`) | **12/12** |
| This server's addresses (`tests/server-addresses-acceptance.sh`) | **15/15** |
| Allow list and network input (`tests/allowlist-asn-acceptance.sh`) | **14/14** |
| One-click link (`tests/rescue-link-acceptance.sh`) | **23/23** (R22 now builds a real 1.2.0 record) |
| Clean-up (`tests/cleanup-acceptance.sh`) | **12/12** |
| Starter databases (`tests/starter-acceptance.sh`): full ASN file, MD5 as published, IPv6 network 2a01:4f8::1 = AS24940 and blocked without a download | **19/19** |
| QA evidence 1.2.0 (`tests/qa-evidence-acceptance.sh`) | **41/41** |
| QA evidence 1.2.1 (`tests/qa-1.2.1-acceptance.sh`, new): per-visitor codes (another visitor cannot replace or burn the owner's code), 50-a-day limit with an honest message and one notice, no lock for everybody after 40 wrong codes from 40 addresses, 30 pasted codes in about 25 ms (was 5.09 s), 1.2.1 codes still work, address change/removal notices (also to the old address), a 1.2.0 link dead on the first request before any admin visit, a 1.2.1 link still valid, no form inside a form on 13 admin pages, "Yes, remove" removes, an extra address on `lo` not trusted, owner.txt, a foreign folder not adopted / not used / reason "copy" / notice, real uninstall keeps a foreign folder | **44/44** |
| Phone layout (`tests/mobile-ui-check.py`, Chrome 390 px, 12 tabs) | 0 sideways overflow, 0 unlabelled fields, no JavaScript error |

Total: 162 unit tests on 4 PHP versions and **326 live tests** on the installed release; no PHP warning from the plugin in debug.log during the full run.

Not tested here: real e-mail delivery (captured with `pre_wp_mail`), MaxMind and IPinfo downloads (no keys), real IPv6 networking (IPv6 visitors simulated through the nginx real-IP header).

---

# QA report: Country & ASN Block 1.2.1 (2026-12-09)

Release ZIP: `country-asn-block.zip` 1.2.1 (8.47 MB, 56 files in 11 folders, two DB-IP Lite starter databases), final build after the QA evidence package (QA_evidence_CASNB_1.2.0) and the owner's answers of 15:59, 16:20 and 16:44, installed unchanged on WordPress 7.2 with Plugin Check 2.2.0, Ubuntu 24.04, nginx 1.24 → Apache 2.4.58 (mod_php 8.3.6), SQLite. Every action is logged in `docs/WORKLOG-1.2.1.md`; the audit cards in `docs/CHECKLIST-1.2.1.md`.

| Check | Result |
|---|---|
| Plugin Check 2.2.0 on the release ZIP, 8 modes (as for 1.2.0) | **8 of 8: "No errors found"** (`plugin-check-output-1.2.1.txt`). A first run warned that the readme Description was too long (two new feature lines); shortened and re-run |
| PHP_CodeSniffer (WordPress Coding Standards + PHPCompatibilityWP) | 0 errors, 0 warnings |
| Unit / integration tests | **162/162** on PHP 8.3.6, 8.4.28, 8.5.13 and 8.6.0 (144 before + 18 for the strict network parser and allow-list width) |
| Hard acceptance (`tests/acceptance.sh`) | **20/20** (emergency-link cases rewritten for the code + pause behaviour) |
| Emergency login (`tests/door-acceptance.sh`), updated to the owner's decisions (links never e-mailed, notices to administrators) | **71/71** |
| Emergency login 1.2.1 (`tests/door-1.2.1-acceptance.sh`): broken IP detection, browser pass, code kept on failure, notices, per-address lock | **55/55** |
| Login-only scope with a moved login page (`tests/login-scope-acceptance.sh`) | **12/12** |
| This server's addresses (`tests/server-addresses-acceptance.sh`): server move keeps A and B, never removed, allowed with the old switch off, CLI, red warning | **15/15** |
| Allow list and network input (`tests/allowlist-asn-acceptance.sh`): 0.0.0.0/0 and ::/0 refused and listed, China still 403, "AS24940, -4, AS0x10" keeps only 24940, import "-5" refused, "Nothing is blocked", update removes old entries | **14/14** |
| One-click link (`tests/rescue-link-acceptance.sh`): no automatic e-mail, code required, 60-minute pause, settings unchanged, 1.2.0 links dead | **23/23** |
| Clean-up (`tests/cleanup-acceptance.sh`): wp-cron from China 403, WordPress's own loopback 200, no server path in errors, uninstall removes meta (also `casnb_notices_seen`) and every `casnb_` transient | **12/12** |
| QA evidence package (`tests/qa-evidence-acceptance.sh`): notices to every administrator (one e-mail each, every opening), codes only to the last verified address, links with Copy/Refresh never e-mailed and stored encrypted, server-address removal with confirmation, network warnings, pause on Blocking rules, `tab=ip`, MMDB explanation, unreadable data folder (still blocking, no warnings, notice, repair, moved site found), no early-translation notice or fatal error | **41/41** (run twice in a row) |
| Starter databases (`tests/starter-acceptance.sh`): both files and checksums, country IPv4/IPv6 and IPv4 networks without a download, China and Hetzner blocked, credit | **17/17** |
| Phone layout (`tests/mobile-ui-check.py`, Chrome 390 px, 12 tabs) | 0 sideways overflow, 0 unlabelled fields, no JavaScript error (also 0 overflow at 1366 px) |
| Browser runs (`door-browser.py`, `details-browser.py`, `database-browser.py`) | passed; only console messages are the blocked Gravatar images of the sandbox |
| First download button (owner 16:24) | fresh-site simulation: Setup step 2 shows the starter text and **Download now**; clicked: four full files downloaded (≈35 MB, which could never be bundled) |

Total: 162 unit tests on 4 PHP versions and 280 live tests on the installed release; no PHP warning from the plugin in debug.log during the full run.

Not tested here: real e-mail delivery (captured with `pre_wp_mail`), MaxMind and IPinfo downloads (no keys), api.github.com.

---

# QA report: Country & ASN Block 1.2.0 (2026-12-09)

Release ZIP: `country-asn-block.zip`, installed on WordPress 7.2 (the current release, 8 December 2026) with Plugin Check 2.2.0 (the current version on WordPress.org), Ubuntu 24.04, nginx 1.24 → Apache 2.4.58 (mod_php 8.3.6), SQLite.

| Check | Result |
|---|---|
| Plugin Check 2.2.0 (official WordPress.org tool) on the release ZIP: default, all categories + experimental + low-severity errors and warnings, `--mode=new`, plugin_repo, security, performance, accessibility, general | **8 of 8 runs: "No errors found"** (`docs/qa/plugin-check-output.txt`) |
| PHP_CodeSniffer, WordPress Coding Standards + PHPCompatibilityWP (PHP 8.3+) | 0 errors, 0 warnings |
| Unit / integration tests (`tests/run-tests.php` with real DB-IP and IPtoASN files) | **144/144** on PHP 8.3.6, 8.4.28, 8.5.13 and 8.6.0 (8.4.28 and 8.5.13 built from the official php-src tags for this test) |
| Browser acceptance test (Playwright/Chrome, `qa/e2e.py`): setup with nginx preset, database download, credit, rules with mixed ASN input, trial, all tabs, 4 CSV downloads, server check with real server output, existing-blocks report download, block page | passed, no PHP warning or notice on any screen |
| Hard acceptance tests (`docs/qa/acceptance-output.txt`, 20 cases) | **20/20**: country and ASN blocking, forged X-Forwarded-For ignored, certificate path open but not with `?rest_route` or POST, fake login cookie, pause/resume, emergency link not used by HEAD/GET (scanner) but by the button, database file not downloadable, MaxMind file 31 days old deleted, report path traversal refused, error-log line exact and without referer/user agent |
| Server check, real run as root on the test server | step 1 parsed, advice correct; step 2 listed sample rules from nftables, iptables-legacy, ipset, a blackhole route, hosts.deny and nginx; file listed and downloaded in wp-admin; a planted symbolic link for the report folder is refused |
| Root apply script guards | refuses `0.0.0.0/1`, `0::/0` (wider than /8 or /16), an empty list not marked as intended; applies a normal list |
| Several databases and IPv6 (real DB-IP Lite + IPtoASN files) | main + extra set installed; IPv6 lookups for Google, Cloudflare and Facebook addresses correct in both; fill-gaps takes the country from the extra database when the main one has none; strict mode blocks 1.1.1.1 when only IPtoASN (US) matches; unselecting removes the files; MaxMind GeoLite2 test files answer IPv6 too. Browser: IPtoASN added as extra database from the Database tab (live download from the GitHub mirror), comparison table for 2606:4700:4700::1111 shows DB-IP=CA, IPtoASN=US highlighted |
| Lists tab | separate tabs for networks / countries / ranges; date added, newest first; sorting up/down on every column; exactly 10 rows visible with scrolling (measured); CSV buttons beside the table |
| Emergency login, live (`tests/door-acceptance.sh`, `docs/qa/door-acceptance-output.txt`) | **67/67**: blocked visitor (China) gets 403 on the login page; e-mail verification code (6 digits, resend limit, wrong / reused code refused); link 48 characters, stored as hash, e-mailed only to the verified address; codes stored hashed; door opens from the blocked country, wrong token = ordinary block page (no oracle); noindex / no-referrer / frame-deny / no-store headers; wrong backup code refused; pasted list (one per line, lower case, no dashes, whole saved file) accepted, only one code used; device let through 24 h, other blocked devices still blocked; real WordPress login (password) required and works; e-mailed code: wrong address gets the same answer and nothing is sent, right address any case, 1-minute limit, wrong / expired / reused / 5-tries refused; 10 wrong codes lock even a right code and e-mail the owner; GET/HEAD change nothing; moved login address (simulated login-hiding plugin) detected, new link saves it, old link erased, success page sends to it; removal and 24-hour expiry; old one-click link only to the verified address, nothing without one; server-level list cuts the let-through device out |
| Emergency login in a browser (`tests/door-browser.py`, Chrome desktop and phone size) | setup reminder; verify e-mail with the code from the mail; link and codes shown once, codes downloaded as a text file; from China: login 403 → secret link → e-mail code → let through → normal WordPress login form; on a phone: pasted the downloaded file → let through; admin notice and event log; no PHP warning, no JavaScript error |
| nginx and Apache server-kit patterns for the secret link (real nginx 1.24 and Apache 2.4.58 test hosts) | exact link shape passes for blocked addresses (also in a sub-folder install); `wp-login.php?casnb_door=`, extra arguments, 49 characters and plain requests stay blocked; `nginx -t` and `apachectl configtest` OK |
| Public data credit (live) | block page mode: credit on the block page; footer mode: credit on every public page and the block page; "elsewhere": `[casnb_credit]` on a page prints the linked credit |
| "View details" and plugin site link (external QA report) | `Plugin URI` header added (https://github.com/currenge/country-asn-block); window also shows "Tested up to PHP: 8.6" and the four tested PHP versions, and links each screenshot caption to its picture on GitHub; Plugins screen shows "Visit plugin site" and "View details"; the window opens with the readme tabs (Description, Installation, FAQ, Changelog) and version / requirements / license; no JavaScript error; request without nonce refused (403); readme markup escaped (tested with a script tag). Not added while WordPress shows its own link. No `plugins_api` filter (directory guideline 8) |
| Included starter database (`tests/starter-acceptance.sh`) | **18/18**: file present with the documented SHA-256; with nothing downloaded, lookups work (IPv4 and IPv6), China blocked, UK allowed, DB-IP credit on the block page (also when another source is chosen), no ASN data reported, downloads go to the data folder never the plugin, server-level list can use it; after a real download (live, GitHub mirror) the downloaded files are used and the included file is unchanged; an installed extra database with countries wins over the starter; the Cloudflare network check applies only when network data exists |
| Database sources explained (`tests/database-browser.py`) | every source card shows its links (13 links, all to the provider's own pages) and steps; key fields inside the IPinfo and MaxMind cards are password fields; Setup step 2 says country blocking already works; no PHP warning, no JavaScript error |
| Independent security review (new reviewer, AI-attack angle) | 12 findings; every high and medium finding fixed and re-tested (see AUDIT-RESPONSE-1.2.0.md) |

Not tested here (no access from the sandbox): live downloads from api.github.com (country list update, developer messages), from MaxMind and IPinfo (no keys), real e-mail delivery (no mail server; the e-mails were captured with WordPress's `pre_wp_mail` filter and read by the tests). Their code paths are covered by unit tests with simulated answers.

---

# QA report: Country & ASN Block 1.1.0

Date: 2026-12-09 · Same environment as 1.0.0 (below): WordPress 7.2, PHP 8.3.6 and 8.6.0, nginx → Apache on Ubuntu 24.04 userland, Plugin Check 2.2.0. Test proxy reproduces the audit's setup: nginx sets only `X-Real-IP` and passes visitor headers through; Apache without mod_remoteip.

| Check | Result |
|---|---|
| `php -l`, 31 files, PHP 8.3 and 8.6 | pass |
| PHPCS (WordPress + PHPCompatibilityWP 7.4-) | 0 errors, 0 warnings |
| Plugin Check 2.2.0, static and runtime, all categories | No errors found |
| Unit / integration tests (`tests/run-tests.php`, real DB-IP and IPtoASN files) | 89/89 on PHP 8.3 and on 8.6 |
| All 9 admin tabs rendered on PHP 8.3 and 8.6, error handler on | no notices |
| Headless Chrome walk-through (5 tabs) | no PHP errors in page text |

## Audit scenarios, live (curl through nginx → Apache)

| Scenario | Expected | Result |
|---|---|---|
| US visitor + forged `X-Forwarded-For: 10.0.0.5` | 403 | 403 |
| US visitor + forged `X-Forwarded-For` Israeli IP | 403 | 403 |
| US visitor + forged `X-Real-IP` (nginx overwrites) | 403 | 403 |
| Fake `wordpress_logged_in_*` cookie from US | 403 | 403 |
| Real administrator cookie from a US address | 200 | 200 |
| Turning blocking on before Setup is complete | refused | refused (enabled=0) |
| Cloudflare edge address as visitor | red notice, cannot enable | "not working correctly… belongs to Cloudflare" |
| Login scope: `/`, admin-post, `/wp-json/`, `/wp-json/wp/v2/posts` | open | 200, 200, 200, 200 (admin-ajax 400 = WordPress "no action") |
| Login scope: `/wp-json/wp/v2/users`, `?rest_route=/wp/v2/users`, REST with Authorization, wp-login, xmlrpc, wp-admin | blocked | 403 × 6 |
| Trial expired without confirmation | rules undone | blocking off, previous rules back |
| Emergency link from a blocked address | blocking off, address allowed | "Blocking is off", 8.8.8.8 allow-listed; reuse inactive; wrong token 403 |
| Block page headers | no-store, private, reference | `Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private`, `X-CASNB-Reference` |
| Block page, site locale he_IL | Hebrew, RTL | `lang="he-IL" dir="rtl"`, Hebrew texts, contact link |
| Credit on block page only when chosen | yes | yes (unit + live) |
| Mirror download with real checksum | installed | installed (DB-IP and IPtoASN) |
| Mirror download with wrong checksum | rejected, old file kept | "SHA-256 checksum mismatch, the file was rejected" |
| Daily job before the admin ever downloaded | no request | last_check stays 0 |
| MaxMind file 31 days without update | deleted + notice + e-mail | deleted, flag set |
| MaxMind with monthly / auto-sync off | forced weekly / on | weekly / on |
| WP-Cron loopback while blocking is on | 200 | 200 (found and fixed during testing) |
| Self probe | address recorded | 204, address recorded |
| Blocked-request counter | per country / ASN, no IPs | 22 requests counted; no IP in the file |
| ASN search "hetzner" | Hetzner networks | AS24940, AS212317, … |
| Reference decoder with the visitor's IP | rule, country, ASN, IP match | all shown, "IP matches: Yes" |
| Ready-made hosting list | all 15 ASNs exist | all found in the ASN database with the expected names |

Not tested here: e-mail delivery (the sandbox has no mail server; the link was generated with `wp casnb rescue-link`, and the admin screen correctly reports "not delivered yet"), live MaxMind / IPinfo downloads (no credentials; checksum and redirect code paths reviewed and the MaxMind 30-day rule tested), real public IPv6 client.

---

# QA report: Country & ASN Block 1.0.0

Date: 2026-12-09 · Release zip: `country-asn-block.zip` (md5 in `plugin-check-output.txt`)

Environment: Ubuntu 24.04 userland, WordPress **7.2** (latest stable) on SQLite, PHP **8.3.6** (Apache mod_php) and PHP **8.6.0** (latest, built from source), nginx 1.24 reverse proxy → Apache 2.4.58 on 127.0.0.1:8080, Plugin Check **2.2.0**, WP-CLI 2.12.0. Real databases: DB-IP Lite ASN + Country and IPtoASN ASN + Country (built 2026-12-08), MaxMind test databases, IPinfo sample.

## Results (PLAN §9)

| ID | Test | Result |
|---|---|---|
| Q1 | `php -l` on all 26 PHP files, PHP 8.3 and 8.6 | **pass** (0 errors) |
| Q2 | PHPCS: WordPress (Core, Docs, Extra) + PHPCompatibilityWP `testVersion 7.4-` | **pass** (0 errors, 0 warnings) |
| Q3 | Plugin Check 2.2.0, static + runtime, all categories incl. experimental and low severity | **pass** ("No errors found") |
| Q4 | Unit tests: IP utils, CIDR, range merge / subtract / to-CIDR, client IP (incl. spoofing), sanitising, decision order | **pass** (69/69 on 8.3 and on 8.6) |
| Q5 | Walker correctness: every sampled range edge and the next address re-checked with the reader (2,889 probes) + 6,000 random IPv4 | **pass** (0 mismatches) |
| Q6 | Real databases: install from .mmdb, .mmdb.gz, .tar.gz; reject an HTML error page; previous file kept after a failed install | **pass** |
| Q7 | WordPress 7.2: activate, configure via WP-CLI and via the admin forms, render all 8 tabs on PHP 8.3 and 8.6, `WP_DEBUG` log clean (only core "cannot reach WordPress.org" warnings of the offline sandbox) | **pass** |
| Q8 | nginx → Apache → WordPress, visitors simulated with nginx `real_ip`: US 403, CN 403, Cloudflare AS13335 403, IL (protected) 200, UK 200, private 200; wp-login, xmlrpc, admin-ajax, REST (`/wp-json/`, `?rest_route=`), feeds all blocked; forged X-Real-IP / X-Forwarded-For from a blocked visitor still 403 | **pass** |
| Q9 | Server level: list generated (162,450 IPv4 + 101,441 IPv6 networks in 3–5 s); `casnb-apply` rendered nginx geo + nft table and ipset + iptables chain; `nginx -t` ok; blocked visitors answered by nginx (never reached Apache); ACME path exempt; `--remove` restores access; tamper tests refused (symlink to /etc/shadow, injected nginx directive, 0.0.0.0/0); Apache Require file tested with mod_remoteip | **pass** |
| Q10 | Uninstall removes options, cron event and the data folder; plugin folder gone | **pass** |
| Q11 | Independent security review and UX review | done, findings below |
| — | Download path: DB-IP official URL unreachable in the sandbox → automatic fallback to the GitHub mirror worked | **pass** |
| — | Chunked upload through nginx with default `client_max_body_size 1m`: 22 × 512 KB pieces, duplicate retry accepted without double append, SHA-256 of the installed file equals the source | **pass** (first run with 1 MB pieces got 413 → pieces reduced to 512 KB) |
| — | AJAX without nonce → `-1`; logged out → `0`; invalid upload id rejected | **pass** |
| — | Save that would block the admin's own network → warning shown; admin still allowed (recent-admin protection) | **pass** |
| — | Shell script: `shellcheck` clean; JS: `node --check` | **pass** |

Not tested here: a real public IPv6 client (the sandbox has no IPv6 listener; IPv6 decisions are covered by unit tests and lookups), MaxMind / IPinfo live downloads (no credentials; the code path is shared with DB-IP and the redirect handling was reviewed against WordPress 7.2's HTTP library), WordPress multisite.

## Security review: findings and status

| ID | Finding | Status |
|---|---|---|
| C1 | `auto` header mode trusted a client-supplied X-Real-IP when nginx did not overwrite it; loopback in a header became "allowed" | **Fixed**: auto mode reads X-Forwarded-For (right-most untrusted) first; loopback addresses in headers are ignored; docs say overwrite both headers; tests added |
| H1 | Root parsed nginx / Apache files written by www-data (path to root); symlink risk; uninstall broke nginx | **Fixed**: plugin writes only a plain CIDR list; new root script validates and renders root-owned files with test + rollback; reads as www-data; deleting the plugin no longer breaks nginx |
| H2 | Site-level blocking cannot be absolute (page caches, static files, CDN) | **Addressed**: documented everywhere, page-cache notice in admin, nginx `if` at server level runs before caches |
| H3 | Server level: no admin bypass, /32 snapshot | **Mitigated**: root allow list `/etc/casnb/allow.list`, host addresses, admin IPs (30 days), protected countries, ACME exemption, explicit warnings in the UI |
| I4 | server/ folder empty at review time | **Done** (server kit written and tested) |
| M1 | MaxMind credentials re-sent to the redirect target | **Fixed**: redirect resolved manually, download without Authorization; HEAD without redirects |
| M2 | "Only login" scope did not cover REST | **Fixed** |
| M3 | Unknown country allowed in allow-only mode | **Fixed**: blocked in allow-only mode |
| M4 | Fake login cookie delays the block until `init` | Accepted (documented): only plugins loading earlier run; the request is still blocked |
| M5 | Admin's country protected silently | By design (owner requirement), visible on the Lock-out safety tab and documented |
| M6 | Data folder on nginx protected by random name only | **Mitigated**: `CASNB_DATA_DIR` outside web root recommended in UI and docs; nginx snippet denies the folder |
| M7 | "Remove selected" skipped the lock-out guard | **Fixed** |
| M8 | Server public IPs behind a proxy | **Mitigated**: DNS records of the site; root script adds `ip addr` |
| Low | wp-cron reachable, secrets echoed, write errors, upload race, flash via URL, multisite sub-site admins | Secrets no longer echoed; write errors checked; upload retries idempotent; flash messages per user (transient); proxy / server tabs need `manage_network_options` on multisite |

## UX review: applied
Lock-out guard on remove; own-ASN warning; Server level intro rewritten (no over-promise, "choose this if…"); Getting started on top with a real Download button; "Download latest from <source>"; saving a new source downloads it; missing credentials message; upload copy with real sizes, 3 retries, success message kept after redirect; unsaved-changes warning + sticky Save; allow-only warning; export buttons by purpose; dropped allow-list lines reported; safety toggles "Recommended: keep on"; labels / aria / live region / focus / 24 px targets / contrast / RTL / `dir="ltr"`; Cloudflare detection hint; Plugins-screen setup notice; copy changes from the review table.
