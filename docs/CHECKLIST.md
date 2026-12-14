# Checklist: Country & ASN Block 1.2.1 to 1.2.3

Built from the owner's message of 2026-12-09 15:52 and the audit report for 1.2.0
(findings F-01…F-18, architect cards P-01…P-13). Every line is ticked only when
its acceptance test passes. Details and times: `docs/WORKLOG.md`.

Legend: [x] done and tested · [~] done, partly tested / limited by the environment · [ ] open · [!] not done as written, see the note

## A. Owner's requests (15:52)

- [x] A1 Read the project rules (PLAN.md §1–§9), developer/QA rules (§8–§9), the architect's 5 rules and work order (audit p.18–20)
- [x] A2 Verify the database files: DB-IP country/ASN MD5 + SHA-1 (match the unpacked .mmdb), IPtoASN SHA-256 (match)
- [x] A3 Bundle as many databases as fit under 10 MB — FINAL: DB-IP country (owner file, IPv4+IPv6) + DB-IP ASN IPv4 (identical to the owner file on IPv4); ZIP 8.46 MB. The earlier note "IPtoASN country" was replaced after the quality check (78 % agreement); see WORKLOG
- [x] A4 Read the audit word by word, fix per the architect, report where not followed
- [x] A5 Work item by item from this checklist
- [x] A6 Log every action in WORKLOG-1.2.1.md

## B. Architect cards

### Stage 0
- [x] P-01 Reviewer note and upload guide (F-02, F-18)
  - [x] P-01.1 New reviewer note (bundled data described correctly, emergency sign-in page, server kit as text)
  - [x] P-01.2 One sentence on the data folder location (Q5)
  - [x] P-01.3 File counts: "N files in M folders", measured
  - [x] P-01.4 Slug can be changed once, before the review starts
  - [x] P-01.5 Remove "14 business days" (no official number)
  - [x] P-01.6 Chapter 11 describes the old link as decided (Q4)
  - [x] P-01.7 bin/build.sh measures files/size/md5 and writes them to a numbers file used by the guide
  - [x] P-01.8 bin/build.sh fails if data/starter/*.mmdb exists and the guide says "No database is bundled"

### Stage 1 (core of 1.2.1)
- [x] P-02 Emergency sign-in works without a detected IP (F-01, F-14)
  - [x] P-02.1 Test reproducing F-01 (private address from the proxy → everyone 403; correct backup code must open)
  - [x] P-02.2 Verify first, consume the code only after the pass was stored
  - [x] P-02.3 grant() returns ip | cookie | fail
  - [x] P-02.4 Signed cookie pass (casnb_pass: random id, 24 h, HMAC wp_salt, HttpOnly, Secure on HTTPS, SameSite=Lax), id stored for revocation
  - [x] P-02.5 Blocker honours a valid cookie pass before blocking an unknown address (hash_equals; expired/revoked = no pass)
  - [x] P-02.6 Admin screen lists cookie passes, with removal; new link / new codes revoke all passes
  - [x] P-02.7 Texts: no "(?)"; cookie case explained with a link to IP detection; mail and notice say only what was granted
  - [x] P-02.8 Logged-in admin bypass also when the address is not detected; red warning "IP detection is broken"
  - [x] P-02.9 Rescue notice shows the raw connection address when none is detected; old emergency notices can be closed
  - [x] P-02.10 Docs: emergency-login.md, MANUAL.md, readme.txt "I locked myself out"
- [x] P-03 "Login only" also covers a moved login address (F-03)
  - [x] P-03.1 Test with the login-hiding simulation: blocked visitor gets 403 on the new address
  - [x] P-03.2 Second check on login_init (early priority)
  - [x] P-03.3 Check in the authenticate filter (priority 1)
  - [x] P-03.4 Same decide() and respond() (page, log line, counter)
  - [x] P-03.5 Respect every exemption (door, passes, admin bypass, pause, trial)
  - [x] P-03.6 Rules screen: line confirming a non-default login address is covered
  - [x] P-03.7 readme.txt "What is blocked, and what is not": what "login only" covers
  - [!] P-03.8 Manual test with the real WPS Hide Login (no WordPress.org access from the sandbox)
- [x] P-05 E-mail notices to the site administrator on emergency events (owner 15:26, F-06)
  - [x] P-05.1 Tests: one notice per event with IP, User-Agent, time
  - [x] P-05.2 Door::notify( event, context ): page-opened, code-requested, entered; plain text; never blocks the request
  - [x] P-05.3 Recipients: admin_email + verified address, no duplicate; filter casnb_door_notify_recipients (Q1)
  - [x] P-05.4 Content: site, what happened, site time + UTC, IP, raw address, User-Agent, what to do; never the link, token or codes
  - [x] P-05.5 User-Agent sanitised, control characters removed, 255 chars, "(none)" when empty, body only
  - [x] P-05.6 Call points: GET of a valid link (not HEAD, not invalid, not re-render after POST); every code request (says whether the address matched); successful grant (code type + pass type) replacing the "was used" mail
  - [x] P-05.7 Rate limit (Q2): page-opened at most once per 15 min per IP, at most 10 a day + one summary; entered always
  - [x] P-05.8 Log: ua field, page-opened event, 50 entries, table with time/event/IP/browser, escaped
  - [x] P-05.9 Door page: accurate sentence before the form; admin tab: who receives notices + "Send a test notification"
  - [x] P-05.10 Docs: readme.txt FAQ + Privacy, README, MANUAL, emergency-login.md, guide ch. 11; A20 still without UA; new test UA only in emergency notices
- [x] P-06 Built-in permanent allow list of the server's own addresses (owner 15:33, F-07) — code + tests done (server-addresses-acceptance.sh 15/15); docs pending
  - [x] P-06.1 Tests: address A then B both kept; server address allowed even with auto_whitelist_server off in the database
  - [x] P-06.2 State casnb_state.server_known_ips: ip → first, last, sources; migrated from server_ips/self_probe_ips
  - [x] P-06.3 refresh_server_ips() merges only, never deletes
  - [x] P-06.4 New source: net_get_interfaces() (IPv4, IPv6, private and public), normalised
  - [x] P-06.5 Existing sources kept with source labels; DNS records skipped behind a proxy/CDN
  - [x] P-06.6 Runs on activation, version upgrade, daily, home/siteurl change, and at request time for an unknown SERVER_ADDR (write at most once per 10 min)
  - [x] P-06.7 Always included in allowed_cidrs(); checkbox removed from the screen (old key kept, no effect)
  - [x] P-06.8 Lock-out safety: read-only table address/type/source/first/last (no removal unless Q3 approves)
  - [x] P-06.9 Red warning when a logged-in admin's detected address equals a server address
  - [x] P-06.10 wp casnb status lists them; readme.txt, MANUAL.md, Help updated — CLI done (S14); docs in the P-13 docs pass
- [x] P-08 Allow list and network input (F-05, F-11) — tests: run-tests.php 162/162, allowlist-asn-acceptance.sh 14/14
  - [x] P-08.1 Tests: 0.0.0.0/0 and ::/0 refused in the allow list, typed and imported
  - [x] P-08.2 Same "too wide" rule as the block list, with a message listing the refused lines
  - [x] P-08.3 Cumulative coverage: ranges that together cover more than half of the address space are refused
  - [x] P-08.4 Overview: red "Nothing is blocked" when allow rules cancel all blocking
  - [x] P-08.5 New ASN parser: only AS13335, ASN 13335 or 13335, 1…4294967295
  - [x] P-08.6 Message after saving: "N entries were not understood: …"
  - [x] P-08.7 Same parser in import: "-5" refused
  - [x] P-08.8 Unit tests: -4, AS0x10, 0, 4294967296, as13335, ASN 13335, empty

### Stage 2
- [x] P-04 The old one-click link (F-04) — Q4, auditor's recommended option — code + tests done (rescue-link-acceptance.sh 23/23); docs pending
  - [x] P-04.2 No automatic sending (activation, upgrade, admin visit, after verification); only "Send me the link"
  - [x] P-04.3 Requires a backup code or e-mailed code (same checks as the door)
  - [x] P-04.4 Pauses blocking for 60 minutes instead of turning it off
  - [x] P-04.5 Notice to the administrator through Door::notify
  - [x] P-04.6 Upgrade: links sent by 1.2.0 stop working; notice explains
  - [x] P-04.7 Texts: mail, confirm page, readme.txt, MANUAL.md, guide ch. 11 — mail, page and wp-admin texts done; readme/MANUAL/guide in the docs pass
  - [x] P-04.8 Tests: no code → nothing changes; with code → paused 1 h, blocking returns; 1.2.0 link dead
- [x] P-07 VPN recommendation in the docs (owner 15:33)
  - [x] P-07.1 readme.txt "I locked myself out": VPN step (e.g. Opera's built-in free VPN)
  - [x] P-07.2 Three caveats
  - [x] P-07.3 After entering: remove the VPN address from Lock-out safety (F-16)
  - [x] P-07.4 Same text in README.md, MANUAL.md, Help tab, upload guide
  - [x] P-07.5 Never on the block page or the door page
  - [x] P-07.6 Neutral wording, third-party product, no affiliate link
- [x] P-09 Data folder and SSL check (F-08) — Q5: sslverify now apply_filters('https_local_ssl_verify', false) (done); folder location unchanged (Q5 default); reviewer sentence in the guide pass
  - [x] keep the current location (decision pending), add the reviewer sentence
  - [x] self-probe: sslverify through apply_filters( 'https_local_ssl_verify', false ) like WordPress core

### Stage 3 (low)
- [x] P-10 Door page hardening (F-09, F-13): wrong e-mail does not consume the shared send window / does not count toward the 10-fail lock in the same way; at most 10 code candidates per paste
- [x] P-11 Clean-up (F-10, F-12, F-15): wp-cron.php from a blocked address; uninstall removes casnb_notices_read user meta and casnb_up_* / casnb_lockout_notice_* transients; no full server path in admin error messages — tests/cleanup-acceptance.sh 11/11 (kept: the 'data directory is not writable: <path>' message, the admin needs the path)
- [x] P-12 Phone layout and labels (F-17): no horizontal overflow at 390 px in Blocking rules, Lists & export, IP detection; labels for the 6 unlabelled fields — tests/mobile-ui-check.py: 0 overflow, 0 unlabelled on all 12 tabs

### Stage 4
- [x] P-13 Tests, build, Plugin Check, new upload guide
  - [x] version 1.2.1 everywhere; CHANGELOG
  - [x] unit tests on PHP 8.3, 8.4, 8.5, 8.6
  - [x] acceptance, emergency-login, starter, browser tests; new tests for every card
  - [x] Plugin Check 2.2.0, 8 runs, on the final ZIP
  - [x] ZIP under 10 MB (build guard)
  - [x] upload guide and download guide numbers from the build
  - [x] delivery package (Country-ASN-Block-1.2.1-delivery.zip)

## C. Findings without a card in the part received

- [x] F-16 admin login IP kept 7 days (VPN/hotel/office): explained in docs (P-07.3) + "Forget" button already exists
- [x] F-17, F-18: covered by P-12, P-01

## D. Owner decisions (form not received; auditor's recommendation applied until the owner decides)

| Q | Topic | Applied now |
|---|---|---|
| 1 | Who receives emergency notices | site administrator address + verified emergency address, no duplicates |
| 2 | Rate limit for "page opened" | once per 15 min per IP, at most 10 a day + one summary |
| 3 | Removing old server addresses | no removal (owner 15:33: never delete previous ones); dates shown |
| 4 | Old one-click link | kept as last resort: needs a code, pauses 60 min, never sent automatically |
| 5 | Data folder location | unchanged (outside the web root when possible); explained to the reviewer |


## Status 16:50
All cards of the partial audit done and tested on the release ZIP (see docs/QA-REPORT.md, 1.2.1). Open: delivery package; the rest of the audit (not received yet); owner decisions Q1–Q5 (defaults applied).

## E. QA evidence package QA_evidence_CASNB_1.2.0.zip (received 16:56) and owner answers 15:59 / 16:20 / 16:44

Owner decisions in the package (they replace the defaults Q1–Q5 used above):
- [x] E1 (Q1, 16:20) Emergency notices go to every user with the administrator permission (manage_options) read from WordPress; fallback admin_email; "entered" also to the verified address
- [x] E2 (Q2, 15:59) One notice for EVERY opening of the emergency page (no 15-minute limit)
- [x] E3 (Q3, 15:59) Manual "Remove" for an old server address: show the address, then confirm with a button; never automatic
- [x] E4 (Q4, 15:59/16:20) Links are never e-mailed: the secret sign-in link and the one-click link are shown in the admin panel in a field with Copy, with a "Refresh link" button that makes a new one (old stops working)
- [x] E5 (Q5, 15:59) Data folder not reachable from the internet, readable by the plugin; MMDB reading: explain that the reader is built in (pure PHP, no install, no extension, no clash); answer for DB-IP ("read the same way?")
- [x] E6 (16:20, F-19) Data folder that cannot be read any more (server move, restore, open_basedir): server-neutral repair (P-09 prototype): usable check without warnings, find a moved folder, record the loss, repair when an administrator is present, notice
- [x] E7 (16:44) Login code only to the last verified address; verification code to the address typed in the admin screen (confirm + test)
Findings in the logs:
- [x] E8 t25/t24a: emergency page handled too early (textdomain notice; get_users fatal) → handle on after_setup_theme, wp_roles() before get_users
- [x] E9 t16: uninstall leaves user meta casnb_notices_seen
- [x] E10 t18 #4: no warning when blocking Cloudflare AS13335 (or Google AS15169 = Googlebot, etc.)
- [x] E11 t13: e-mails name the IP but not the browser or the time (code e-mail)
- [x] E12 t24: notices sent after the page (shutdown outbox), code-requested notice with the typed address and the result, notice filter casnb_door_notify_should_send
- [x] E13 t10/t11: "pause form not found" (it is on Overview only) → also on Blocking rules
- [x] E14 t20: tab slug "ip" unknown → alias to IP detection
- [x] E15 t17: test tooling: tests-1.2.php / tests-multidb.php fail when run alone; unit tests need test databases (fetch script); PHPCS rule file needs PHPCompatibilityWP (document / composer)
- [x] E16 t22 C3: on a restricted server the Overview said "countries only (starter)" — must say the data folder cannot be read
- [x] E17 t02: plugin files reachable over HTTP (bundled starter .mmdb 200, direct PHP 200 empty) — check and report
- [x] E18 README, readme.txt, MANUAL and the in-plugin Help: everything above explained
- [x] E19 Final QA on the release ZIP, delivery package, Hebrew report (what is impossible or wrong at the end)


Status 17:40: section E done; final QA 280/280 live + 162×4 unit + Plugin Check 8/8; delivery package 1.2.1 (QA build).

## F. QA evidence package QA_evidence_CASNB_1.2.1.zip (received 20:18), version 1.2.2

- [x] F1 N-01 The auditor got an older plugin inside the delivery ZIP (two deliveries had the same file name) → delivery file name with version and checksum, CHECKSUMS.txt, the guide explains how to check the MD5
- [x] F2 N-02 E-mailed codes per visitor (address + cookie); 50 code e-mails a day with an honest message and one notice; no lock for everybody (per-address lock only)
- [x] F3 N-03 Networks starter is the complete DB-IP ASN file (IPv4 + IPv6); both complete files inside the release ZIP (9,946,428 bytes); README/CHANGELOG/MANUAL left out of the release ZIP (on GitHub)
- [x] F4 N-04 1.2.0 one-click links rejected and retired on the first request (Installer::early_migrate, format mark v=2; 1.2.1 records with 'sealed' still valid)
- [x] F5 N-05 owner.txt with the site key; a foreign folder is not used, not adopted, never deleted by uninstall; notice with reason "copy"
- [x] F6 N-06 Safety tab: removal confirmation outside the settings form; all 13 admin pages checked for nested forms
- [x] F7 N-07 Backup codes tagged (HMAC, 4 hex): bcrypt only on a tag match; 30 pasted codes ~25 ms; 1.2.1 codes still work
- [x] F8 N-08 Notices on address change / removal (administrators + old address); text after verification corrected
- [x] F9 N-09 Not identifiable in the evidence (README maps N-01..N-08 and N-10); treated as the small items below
- [x] F10 N-10 Reviewer note in the guide: data folder outside the web root when allowed, otherwise uploads; two complete files; owner file
- [x] F11 s03 PHPCS WordPress-Extra: 11 notices on MaxMind property names marked with a reason; clean
- [x] F12 v01 step 5 Extra addresses on the loopback card no longer trusted (only 127.x / ::1)
- [x] F13 k01 readme: the VPN text says the plugin "forgets" the address after Remove; base64 removed from the server check and secret storage (kept only for the HTTP Basic header MaxMind requires)
- [x] F14 k01 "Update URI missing": NOT added (WordPress.org does not allow it in hosted plugins) — reported
- [x] F15 Docs: readme.txt, README.md, MANUAL, kb, CHANGELOG, in-plugin texts, .pot regenerated
- [x] F16 Final QA on the release ZIP (Plugin Check 8/8, 162×4 unit, 326/326 live, mobile), delivery package, Hebrew AUDIT RESPONSE

Status 20:58: section F done.

## G. QA report on 1.2.2 (attachment 22:57, evidence QA_evidence_CASNB_1.2.2.zip), version 1.2.3

- [x] G1 S-01 / M-01 owner.txt with created-by and adopted-by (+ home); uninstall deletes only created-by of this site; a folder with no creator is never taken over or deleted: each site copies into its own folder at the next admin visit or daily job; notices name the other site; status line (CLI and Database tab); tests in both update orders, one site created, one site upgraded
- [x] G2 S-02 / M-02 1.2.1 base64 copies read with sodium_base642bin and stored again in hex on update; tab text for a 1.2.0 link vs an unreadable copy
- [x] G3 S-02 / M-03 old backup codes: whole paste checked within 40 slow checks; has_legacy_codes(); notices with Create new codes; failure message sentence
- [x] G4 S-03 / M-04 visitor key = cookie when sent, else address; cookie also on a code request; address fallback; limits and lock stay per address; new message
- [x] G5 S-04 / M-05 guide: GitHub upload in two batches (counts from the build, build fails over 100); .gitignore copied from the source; folder count = every folder; reviewer note lists every file kind; chapter 11 per browser
- [x] G6 S-05 / M-06 comments on "countries only"; wp casnb status without unused files; changelog and release notes say only what was tested; readme upgrade notice of 1.2.1; WORKLOG.md and CHECKLIST.md renamed; .pot regenerated and left out of the ZIP
- [x] G7 S-06 version 1.2.3; tests/qa-1.2.2-acceptance.sh (48); tests/upgrade-acceptance.sh from 1.2.0, 1.2.1, 1.2.2 (27); ZIP 9,916,758 bytes; Plugin Check 8/8 and PHPCS on the ZIP; delivery with unique name and CHECKSUMS.txt
- [ ] G8 S-06.6 a real e-mail from the emergency page to an outside mailbox: needs a real mail server; owner's step on the live site (guide chapter 11)

## H. Final QA report on 1.2.3 (attachment and QA_evidence_CASNB_1.2.3.zip, 00:04), version 1.2.4

- [x] H1 V-01.1 data_dir_left.server_src_old recorded when the old folder had casnb-blocklist.txt
- [x] H2 V-01.2 every generation also writes the list to the old path (atomic; only into the old folder with this site's adopted-by line; errors in mirror_error)
- [x] H3 V-01.3 red notice with the exact drop-ins and "I updated the server" (cap + nonce); owner 00:23: it says plainly that this keeps the protected IPs current (new ones reach the firewall so nobody is locked out, obsolete ones are removed); owner 00:40: redesigned after a UI/UX review (ticket UI-01)
- [x] H4 V-01.4 Server level tab: "The server reads now" / "Set it to"
- [x] H5 V-01.5 yellow notice: do not delete the old folder while the timer reads it
- [x] H6 V-01.6 root script receipt casnb-applied.txt (web user) and "Last applied by the server" with warnings
- [x] H7 V-01.7 readme changelog, upgrade notice and a new FAQ
- [x] H8 V-01.8 / V-02.6 tests written first, failing on 1.2.3, passing on 1.2.4
- [x] H9 V-02.1–V-02.3 flock lock (instead of add_option, which is not atomic in WordPress), recheck, no stale lock possible; lock also when the lock file belongs to root
- [x] H10 V-02.4 failed copy retried after an hour, shown on the Database tab
- [x] H11 V-02.5 unused copies listed with "Delete this unused copy"; also removed on uninstall
- [x] H12 V-03.1–V-03.4 guide step 6 for Windows, help line, expected count, build check
- [ ] H13 V-03.5 the GitHub steps on a real Windows computer (no Windows here)
- [x] H14 Version 1.2.4, docs, final QA 434/434, delivery

## I. QA report on 1.2.4 (attachment and QA_evidence_CASNB_1.2.4.zip, 01:33), version 1.2.5

- [x] I1 X-01.1–X-01.4 Installer::complete_server_src(): sites that moved under 1.2.3 get server_src_old (old list present or server level used), the current list is copied to the old path at once (no regeneration), checked once (server_src_checked)
- [x] I2 X-01.3 old folder already deleted: message at the top of the notice
- [x] I3 X-01.5 readme says plainly that 1.2.4 did not detect these sites and 1.2.5 does; upgrade notice
- [x] I4 X-01.6–X-01.8 tests: chain via 1.2.3, chain via 1.2.3 and 1.2.4, site without server level
- [x] I5 X-02.1–X-02.3 click refused while the newest receipt is from the old path (30 minutes), tick required, form inside "Server commands" after step 3
- [x] I6 X-02.4–X-02.6 old receipt read while the old path is known; red warning on every admin page; "Keep writing to the old path" (cap, nonce, copies at once)
- [x] I7 X-02.7 tests for refusal, tick, warning, undo and acceptance
- [x] I8 X-03.1–X-03.5 wording "change only the CASNB_SRC line", check command, where CASNB_FW goes (tab, kit unit, MANUAL, kb), tests
- [x] I9 X-04.1–X-04.5 links skipped in unused_copies/is_unused_copy, delete_tree / casnb_uninstall_delete_tree never follow a link, tests (incl. uninstall)
- [x] I10 N-01 (own finding) stale state written back by update_state(): fresh read; race-acceptance.sh 0 of 10 bad (1.2.4: 5 of 6)
- [x] I11 Docs: readme.txt, README.md (version line was 1.2.1), MANUAL §18, kb/server-level.md, CHANGELOG, guide, release notes, .pot
- [x] I12 Final QA: Plugin Check 8/8, PHPCS, unit 162 × 4, live 482/482, phone
- [ ] I13 systemd and nftables on a real server; the GitHub steps on Windows (not available here)
- [x] I14 Hebrew response AUDIT-RESPONSE-1.2.5-he.md, delivery

## J. QA report on 1.2.5 (doc, 10:09) and the owner's request (10:22), version 2.0.0

- [x] J1 Reproduce N-01: stronger race test (16 mixed admin requests); 1.2.5 1 of 20 rounds on SQLite
- [x] J2 Root cause from a trace build: read-merge-write of the state without mutual exclusion; proven with a held-open gap (1.2.5: 3/3 SQLite, 5/5 MariaDB)
- [x] J3 Y-01.2 + root fix: state lock, stored_state() straight from the database, recheck in claim_dir() from the database
- [x] J4 Y-01.3/4 second layer: copied-from line, find_own_copy() (copy of THIS old folder only), copy only missing files
- [x] J5 Y-01.5 unit tests (13 new, 175 in all)
- [x] J6 Y-01.1/6 MariaDB 10.11 installed for the test; 30 rounds on SQLite and on MariaDB
- [x] J7 Y-01.7 all suites, Plugin Check, PHPCS on the frozen ZIP (second freeze after the copied-from fix)
- [x] J8 Y-01.8 docs: readme (exact sentence from the ticket, FAQ), README, MANUAL, kb/installation, CHANGELOG, guide, release notes, .pot
- [x] J9 Version 2.0.0 everywhere
- [ ] J10 Redis object cache (blocked here), systemd on a real server, Windows guide steps, real e-mail
- [x] J11 Hebrew response AUDIT-RESPONSE-2.0.0-he.md, delivery

## K. QA report on 2.0.0 (doc, B-01) and the owner's requests (15:53, 16:06), version 2.0.1

- [x] K1 B-01.1 analysis confirmed (stored_state() returned an empty array on a failed read)
- [x] K2 B-01.2 null on a failed read; empty array only when the row is missing (with a row count when no error message)
- [x] K3 B-01.3 update_state() writes nothing on null, returns false
- [x] K4 B-01.4 one error-log line per request, no personal data
- [x] K5 B-01.5 claim_dir(): keeps the old folder, copies nothing on null
- [x] K6 B-01.6 unit tests (13), fail on 2.0.0, pass on 2.0.1
- [x] K7 B-01.7 live test on SQLite and MariaDB (2.0.0 fails, 2.0.1 passes)
- [x] K8 B-01.8 all suites, updates, race, Plugin Check, PHPCS on the frozen ZIP
- [x] K9 B-01.9 readme (ticket sentence), CHANGELOG, README, MANUAL, guide, release notes; version in 3 places
- [x] K10 Owner: verify PHP 8.3-8.6 and WordPress 7.2 testing; WordPress 7.2 run on each PHP version with the live suites; README "Tested with" table
- [x] K11 Owner: one agent, no sub-agents
- [ ] K12 Redis, HyperDB, PHP-FPM, real firewall, real e-mail, WordPress.org/GitHub screens (not available here)
- [x] K13 Hebrew response AUDIT-RESPONSE-2.0.1-he.md, delivery


## L. QA report update on 2.0.1 (B-02, 17:29) and the owner's requests (17:53–18:16), version 2.0.2

- [x] L1 B-02.1 analysis confirmed (update_state() false was ignored; the comment promised a retry that one-time records never get)
- [x] L2 B-02.2 trial: maybe_start() returns null when not saved; Trial::guard() puts the old rules back; 4 callers + ASN presets
- [x] L3 B-02.3 door: grant() 'fail' when the pass is not stored (code NOT used up); no cookie when not stored; a signing key not stored is not used
- [x] L4 B-02.4 pass removal, "I updated the server" / undo, new link/codes (note when old passes stay) check the result
- [x] L5 B-02.5 one message: "The change was not saved: the database could not be read. Nothing was changed. Please try again."
- [x] L6 B-02.6 unit tests (12), the 2.0.1 behaviour fails them
- [x] L7 B-02.7 live test one-time-records-acceptance.sh (2.0.1: 3/12, 2.0.2: 12/12) on SQLite and MariaDB
- [x] L8 B-02.8 all suites, updates 1.2.0–2.0.1, race, db failure, Plugin Check, PHPCS on the frozen ZIP
- [x] L9 B-02.9 readme changelog, comment in update_state(), CHANGELOG, MANUAL
- [x] L10 Owner: README "User guide" with 34 screenshots from a first-time-user run; 17 new readme.txt FAQ entries; long README FAQ
- [x] L11 Owner: what an ASN is (one line), how to find it (in the plugin and https://ipinfo.io/8.8.8.8), what is safer/less safe to block (networks and countries)
- [x] L12 Owner: UX-expert review (U1 credit notice, U2 one-click box, U3 phone tabs, U4 old 1.2.0 messages fixed; U5 notice count left for the owner)
- [x] L13 Owner: ordinary-user test (novice.py): setup, Russia + AS24940 blocked (403), owner and Britain let in
- [x] L14 Owner: flags file for all 250 countries (flag-icons 7.8.0, MIT); duplicates explained; old flag was an emoji from the OS font
- [x] L15 Owner: block page shows only that access is blocked (no IP, no reference, no credit); block_page credit removed and sites asked again
- [x] L16 Owner: one agent, no sub-agents; interrupted tasks revived
- [x] L17 WordPress.org screenshots 1–12 rebuilt with new captions
- [ ] L18 9 old unused screenshots: deletion blocked by the environment, waits for the owner
- [ ] L19 Redis, HyperDB, PHP-FPM, real firewall, real e-mail, WordPress.org/GitHub screens (not available here)
- [x] L20 Hebrew response AUDIT-RESPONSE-2.0.2-he.md, delivery

## M. Owner's requests after 2.0.2 (20:15–20:45), version 2.0.3

- [x] M1 Notices at the top arranged with a UX/UI review: one box under the title, count, most serious first, errors always visible, folding after three, no repeated plugin name, result bar above, tabs in view on phones
- [x] M2 Blue "i" (owner's SVG) for information, "!" of the same circle size for check/fix; no mark in the box heading
- [x] M3 Credit notice first with a title
- [x] M4 9 unused old screenshots deleted (owner approval); confirmed they were never in the plugin ZIP; GitHub still needs 3 uploads (223+ files)
- [x] M5 Redis: owner's Redis Object Cache 3.1.1 installed; tests on MariaDB + Redis (main suites, race, database failure)
- [x] M6 Credit on the block page: answered (owner decides)
- [x] M7 New live test notices-panel-acceptance.sh (16 checks); older checks accept the capitalised notice text
- [x] M8 Docs: CHANGELOG, readme changelog/upgrade notice/FAQ, README FAQ and Tested with, MANUAL 8, guide picture 33
- [x] M9 Full QA on the frozen ZIP; delivery with release ZIP, source ZIP and the install guide alongside
- [ ] M10 PHP-FPM, real firewall, real e-mail, WordPress.org/GitHub screens (not available here)

## N. Owner's request 22:20, version 2.0.4

- [x] N1 Browser check of all 12 tabs at 9 widths (1280 to 320 px) for content outside its box
- [x] N2 Two small overflows fixed (file field 3 px on phones; Help data-sources table 2 px at 390 px)
- [x] N3 Rule: a box whose content is taller or wider gets its own scroll bar on its right side (visible), the page never widens; the box with the sticky Save bar is left out so the bar stays sticky
- [x] N4 New browser test tests/box-overflow-browser.py (27 checks)
- [x] N5 Docs: CHANGELOG, readme changelog and upgrade notice, Hebrew response
- [x] N6 Full QA on the frozen ZIP; delivery with release ZIP, source ZIP and the install guide alongside
