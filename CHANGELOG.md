# Changelog

All notable changes to Country & ASN Block. The format follows [Keep a Changelog](https://keepachangelog.com/) and the project uses [Semantic Versioning](https://semver.org/).

## [2.0.4] - 2026-12-14

Owner request 22:20: content must never spill out under its box; if it would, the box itself gets a scroll bar on its right side.

### Changed
- `assets/css/admin.css`: the plugin's boxes (`.casnb-card`, the notices box, the server-path notice) have `overflow: auto`, so content taller or wider than its box scrolls inside it instead of spilling; a box that holds the sticky "Save changes" bar is left out (`:not(:has(.submit))`), so that bar stays sticky to the window. The scroll bar of such a box stays visible (10 px, also on systems that hide scroll bars until you scroll; thin in Firefox). Grid columns may shrink (`min-width: 0`), long words break (`overflow-wrap: break-word`), file fields and tables never exceed their box, and on phones boxes and table cells have a little less side padding.
- Found and fixed with a browser check of all 12 tabs at 9 widths: the file field on Lists & export and Database was 3 px wider than its box on phones, and the data-sources table on Help was 2 px wider than its box at 390 px.

### Changed (repository)
- GitHub browser upload: the new test file made the second upload exactly 100 files (GitHub's limit), so `includes` moved to the third upload: docs / guide-screenshots + tests / everything else. `bin/build.sh` checks the three groups; the upload guide says which folders go in each.

### Tests
- New browser test `tests/box-overflow-browser.py` (27 checks): at 1280, 1024, 900, 783, 600, 480, 390, 360 and 320 px, no box needs a scroll bar on a normal page and the page is never wider than the window (at 320 px, narrower than phones in use today, a wide table may scroll inside its box, by design); content made wider or taller than its box scrolls inside it, with a visible scroll bar on its right.

## [2.0.3] - 2026-12-14

Owner requests after 2.0.2 (20:15): the notices at the top of the plugin's screens arranged with a UX/UI review to look good (finding U5 of the 2.0.2 review), and the 9 unused old screenshots deleted.

### Changed
- Notices on the plugin's own screens are collected (`Admin::collect_notices()`, used by the notice functions of `Admin`, `Admin_Setup` and `Admin_Door`) and shown in one panel under the title (`Admin::render_attention()`): a count in the heading ("N things need your attention", or "N notices" when all are information), the most serious first (errors, warnings, information), errors always visible, the rest folded after three behind "Show N more" / "Show less". Each notice is one row with a coloured mark; errors keep a light red background. The plugin name in front of each message is left out on its own page. The developer-message and "Setup is not finished" notices are in the panel too. Other screens (dashboard, plugins) keep normal WordPress notices. If a screen of the plugin does not print the panel, the notices are printed at the end of the page (`attention_fallback()`), so none is lost.
- The result of the last action ("Saved.") stays a separate bar above the panel; notices of WordPress and other plugins appear after the plugin's title line (`wp-header-end`).
- The data-credit notice has a title ("Choose where to show the data credit.") and comes first among the warnings.
- Marks of one circle size (owner 20:44): a blue "i" for notices that are for your information, an amber or red "!" for something to check or fix; no mark in the box heading (owner 20:45). "Country & ASN Block protected your access" and "this site now has a data folder of its own" are information now (blue), not warnings.

### Removed
- 9 old screenshots in `docs/screenshots` that no document used (owner approval 20:15). They were never in the plugin ZIP.

### Changed (repository)
- The 34 pictures of the README user guide moved from `docs/screenshots/guide/` to `guide-screenshots/`, so GitHub's browser upload (at most 100 files at a time) works in three uploads; the upload guide says which folders go in each.

### Tests
- Redis object cache (owner's Redis Object Cache 3.1.1 ZIP, Redis 7.0.15, PhpRedis 5.3.7) on MariaDB 10.11: the main live suites, the race test and the database-failure test (`run-all`, section E). On SQLite the test site's SQLite plugin empties the whole object cache before every redirect (its `x_redirect_by` filter), which also removes the result message; that is a test-environment effect, so the Redis runs use MariaDB, as real sites do.
- Six checks of older suites accept the notice text with or without the plugin name in front (on the plugin's own page the message now starts with a capital letter).
- New live test `tests/notices-panel-acceptance.sh` (16 checks): one panel, the right count, error first, inline (not moved by WordPress), no repeated plugin name, credit notice visible, folding after three, nothing left outside, result bar above, tabs after, dashboard unchanged.

## [2.0.2] - 2026-12-14

Fixes the one finding of the QA update on 2.0.1 (B-02, ticket with 9 sub-tasks; also present in 2.0.0), adds country flag pictures, and a full user guide checked with a usability review and a first-time user.

### Fixed
- One-time records whose save failed (the database could not be read, 2.0.1 B-01 path) were not checked (B-02): a rule change stayed without its 10-minute trial undo, and the emergency page said "You are let through" and used up the backup code although the pass was not stored.
  - `Trial::maybe_start()` returns `null` when the trial record is not saved; new `Trial::guard( $old )` puts the old settings back then. All four places that save rules (tab save, list remove, import, ready-made ASN lists) use it and show one message: "The change was not saved: the database could not be read. Nothing was changed. Please try again." (`Settings::not_saved_message()`).
  - `Door::grant()` returns `fail` when `door_allow` is not stored, so `handle()` shows the existing "The code is correct, but the pass could not be stored. The code was NOT used up." and keeps the code; `issue_cookie_pass()` sets no cookie when `door_passes` is not stored, and `pass_key()` gives no key that was not stored.
  - `Door::revoke()`, `revoke_pass()` and `revoke_all()` return `bool`; removing a pass shows the error instead of "Removed."; a new secret link or new codes add a note when the old passes could not be removed (they end within 24 hours). "I updated the server" and its undo refuse with the message.
  - The comment in `update_state()` no longer says that every change is saved again on the next request.

### Added
- Country flags: `assets/flags/flags.png` (one 640 × 480 image, drawn at twice the shown size) and `flags.css` for all 250 countries of `data/countries.json`, made from flag-icons 7.8.0 (MIT, `assets/flags/LICENSE.txt`). `Countries::flag_html()`; the country picker, its chips, Overview, the counter, the lists and "Test an IP address" use it. Emoji flags were not drawn on Windows.
- README: "User guide" with a picture of every screen and step (`guide-screenshots/`, 34 pictures from version 2.0.2), "What is an ASN, and how do I find it?" (with https://ipinfo.io/8.8.8.8), "What is safe to block, and what is not" (networks and countries), "Avoid these mistakes" and a long FAQ. readme.txt: 17 new FAQ answers; the 12 WordPress.org screenshots were made again from 2.0.2.

### Changed (owner 18:15)
- The block page says only that access is blocked: title, message and the optional contact link. No IP address, no reference and no data credit (`Blocker::render_page()`; the contact e-mail link has no subject with the reference any more). The reference of each block stays in the error-log line for the site owner. The Overview card "A visitor sent you a reference?" became "Why was someone blocked?" (ask for the IP address and test it).
- The credit choice "on the block page" was removed (Setup, Database tab, `Settings::sanitize()`); the choices are the footer line or "elsewhere" (shortcode `[casnb_credit]`). `Installer::maybe_upgrade()` turns a stored `block_page` into "not chosen" and sets `credit_moved`; the credit notice then says why. Blocking keeps working meanwhile.

### Changed (usability review and first-time user test)
- The credit notice pointed to the Database tab; it now points to Setup, step 2, where the choice is.
- The one-click emergency pause link in Setup step 3 now says what it is ("Optional: a one-click emergency pause link …") before anything else.
- Phones: the 12 tabs are one row that scrolls sideways (they took six rows and pushed the content below the screen); the open tab is scrolled into view.
- Developer messages: the two 1.2.0 messages are no longer shown on 2.x (they described changes from older versions); a short welcome points to the Setup tab and the guide.

### Tests
- Unit tests (12 for B-02, 5 for flags, 2 for the block page); on the 2.0.1 behaviour the B-02 tests fail as the reviewer saw.
- New live test `tests/one-time-records-acceptance.sh` (the reviewer's t40 in this test site): 2.0.1 3/12 (code used up, "let through", still 403), 2.0.2 12/12.
- First-time user test and screenshots: `guide-screenshots/`; the script followed only on-screen words and finished every task.
- New live test `tests/block-page-acceptance.sh` (no IP, reference or credit on the block page; the credit migration): 9/9. `live-setup.sh` uses the footer credit; L09 and S14 check the new block page.
- Unit tests 207 on PHP 8.3.6, 8.4.28, 8.5.13 and 8.6.0. Live on the frozen ZIP: 537/537 on Apache + PHP 8.3.6 (12 suites, block page, one-time records, updates 1.2.0–2.0.1, database failure), race 5/5 + 30/30 and database failure 10/10 on SQLite and MariaDB, one-time records 12/12 on MariaDB, 197/197 on each of PHP 8.4.28, 8.5.13, 8.6.0, first-time user test 24/24, Plugin Check 8/8.

## [2.0.1] - 2026-12-14

Fixes the one finding of the QA report on 2.0.0 (B-01, not blocking, also present in 1.2.5), with its ticket's 9 sub-tasks.

### Fixed
- A failed database read while the plugin saves its state erased the whole state (B-01). `Settings::stored_state()` returned an empty array both when the state row did not exist and when the read failed, so `update_state()` merged the change into nothing and wrote it: the QA probe left 1 of 11 fields (data folder in use, emergency-door records, server addresses, version gone; also the trial undo and the old server-level path when set).
  - `Settings::stored_state()` now returns `null` when the read fails (`$wpdb->last_error`), and also when the read returns nothing without an error message but a count of the row is not 0 or fails (drivers that leave no message). An empty array means only "the read worked and there is no state yet". A stored value that is not an array is still treated as empty, so a write can repair it.
  - `Settings::update_state()` writes nothing on `null`, returns `false` (true otherwise) and writes one line to the PHP error log, once per request and without personal data: "Country & ASN Block: the state was not saved, the database read failed. It is saved again on the next administrator request."
  - `Installer::claim_dir()` (the check inside the copy lock) keeps the old folder and copies nothing when the state cannot be read; a copy made then could not be recorded.

### Tests
- Unit tests 188 (13 new, with a stand-in database that fails on command; 10 of them fail on the 2.0.0 code with the QA's result, 11 fields become 1).
- New live test `tests/db-read-failure-acceptance.sh` with the test-only mu-plugin `tests/fail-state-read-mu.php` (WordPress `query` filter): failed reads from WP-CLI and during a real admin page that must save the new version. 2.0.0: 2 of 10 (the state is wiped); 2.0.1: 10 of 10, on SQLite and on MariaDB 10.11.
- WordPress 7.2 with the plugin run and tested on PHP 8.3.6 (Apache, mod_php) and on PHP 8.4.28, 8.5.13 and 8.6.0 (PHP built-in web server in Apache's place behind nginx): the live suites, unchanged, on each.
- An old cleanup slip in the 2.0.0 unit test (a file deleted twice, through a link) fixed.
- `tests/door-acceptance.sh` D16/D17: the "wrong" token was the first 47 characters of the real one plus "x", so it was the real token whenever that ended in "x" (about 1 run in 62; seen once on PHP 8.6.0). The last character is now always changed; the suite then passed 3 times in a row on PHP 8.6.0.

## [2.0.0] - 2026-12-10

Closes the last finding of the QA report on 1.2.5 (N-01, ticket Y-01) at its root. Version 2.0.0 by the owner's decision; no setting, rule or data format changes, and updating from any 1.x version is safe.

### Fixed
- A second data folder after an update when many administrator requests run at once (N-01). Root cause, found with a trace build and proven with a test that holds the gap open: `Settings::update_state()` read the stored state, merged and wrote it, but another request could save its own change in between (for example `data_dir` = the new folder); the older copy written back brought the old folder back, and the next request took the copy lock, saw the old folder and copied again. 1.2.5 narrowed this gap (fresh read) but did not close it.
  - `Settings::update_state()` now takes a per-site state lock (`Installer::file_lock( 'state', 3000 )`, `flock()`, released by the kernel when the process ends, nesting-safe) and merges with `Settings::stored_state()`, which reads the one option row straight from the database (prepared query), past the request's option cache and past a persistent object cache such as Redis. Nothing is written when nothing changes.
  - The check inside the copy lock (`claim_dir()`) uses `Settings::stored_state()` too (QA Y-01.2).
  - Second layer (QA Y-01.3/4): a new copy now has a `copied-from: <old folder>` line in its `owner.txt`, and `move_out()` first looks for a copy of the same old folder that this site already made (`find_own_copy()`: `created-by` with this site's key and that `copied-from` line, never a symbolic link, never the old folder or another site's folder, the plugin's name pattern, the newest). It copies only missing files into it and never deletes a folder it did not make. This covers servers where requests do not share a temp folder (several web servers). A first version reused any folder the site had made; the acceptance suites caught that it then took the folder in use, and the `copied-from` rule replaced it before release.
  - The copy lock and the state lock share one helper (`Installer::file_lock()` / `file_unlock()`).

### Tests
- `tests/race-acceptance.sh`: deterministic part (the test-only mu-plugin `tests/slow-state-mu.php` pauses one request inside its state write; optionally each request gets its own temp folder) and a random part (16 mixed administrator requests at once, many rounds). 1.2.5: a second folder every time the gap is held open; 2.0.0: never, on SQLite and on MariaDB (a persistent object cache such as Redis was not tested). A control build with the second layer switched off fails when no lock is shared, so each layer is proven on its own.
- Unit tests 175 (new: `find_own_copy()` ×8, owner file ×2, locks ×2, state write ×1).
- `tests/upgrade-acceptance.sh`: updates from 1.2.0 to 1.2.5; new chain 1.2.2 → 1.2.5 → 2.0.0 (Y01–Y05).

## [1.2.5] - 2026-12-10

Fixes from the QA report on 1.2.4 (X-01 to X-04) and one finding of our own (N-01).

### Fixed
- Sites that moved their data folder under 1.2.3 (X-01): `Installer::complete_server_src()` runs once after the update (from `maybe_upgrade()` and `admin_init`). When the old folder has a block list or server-level blocking was used, it records `data_dir_left.server_src_old` and copies the current list there at once (`Server_Rules::sync_old_now()`, no regeneration, so manual mode is respected); it marks `server_src_checked` either way. If the old list is gone, the notice says so at the top. Messages of the copy to the old path are translatable.
- "I updated the server" (X-02): the form is inside "Server commands" after step 3 and needs the tick "I ran the three steps on the server"; it is refused while the newest receipt is from the old path and younger than 30 minutes. The receipt of the old folder is read as long as the old path is known (`old_path_known()`), so a receipt from the old path after the click gives a red notice on every admin page with "Keep writing to the old path" (`casnb_server_src_undo`: removes the done mark and copies the list at once).
- Wording that could delete the owner's settings (X-03): step 1 says to change only the `CASNB_SRC` line and keep every other line; step 3 adds `systemctl show casnb-apply.service -p Environment`; the Server level tab and the kit's `casnb-apply.service` say where `CASNB_FW` and the other settings go.
- Symbolic links (X-04): `unused_copies()` and `is_unused_copy()` skip links; `Installer::delete_tree()` and `casnb_uninstall_delete_tree()` remove a link as a link and never follow it; uninstall skips linked folders.
- Parallel administrator requests right after an update (N-01): `Settings::update_state()` merged the state WordPress loaded when the request started, so a request could write back the old `data_dir` after another request had switched folders, and the next request copied again (with 8 requests at once, 1.2.4 made two folders in 5 of 6 rounds). It now reads the stored state fresh before merging.

### Changed
- Tests: `tests/upgrade-acceptance.sh` covers the chains 1.2.2 → 1.2.3 → 1.2.5 and 1.2.2 → 1.2.3 → 1.2.4 → 1.2.5, a 1.2.3 site without server-level blocking, a deleted old folder, the done button (receipt, tick, undo), the wording and symbolic links; updates are tested from 1.2.0 to 1.2.4. New `tests/race-acceptance.sh` (8 parallel requests, several rounds).

## [1.2.4] - 2026-12-10

Fixes from the final QA report on 1.2.3 (V-01 to V-03).

### Fixed
- Server level after the data folder moved (V-01): `data_dir_left.server_src_old` records the old list path; every generation also writes the list there (atomic, only into the old folder this site used, only over an existing list; errors in `server_rules.mirror_error`) until the owner clicks "I updated the server"; a red notice shows the exact `systemctl edit` drop-ins (CASNB_SRC, PathChanged with the reset line), daemon-reload and restart; the Server level tab shows "The server reads now" and "Set it to"; the yellow notice no longer suggests deleting the old folder while the timer reads it.
- Root script (server/casnb-apply.sh): after a successful run it writes `casnb-applied.txt` next to the list as the web user (time, source path, END line). The Server level tab shows "Last applied by the server" and warns when the server read another path, or when a new list has not been applied 30 minutes after it was generated.
- Parallel first requests (V-02): the copy runs under an flock lock in the temp folder (atomic, released when the request ends), the state is read again after the lock, a failed copy is retried after an hour (shown on the Database tab), unused copies this site created are listed on the Database tab with "Delete this unused copy" (capability, nonce, conditions checked again) and are deleted on uninstall.

### Changed
- Upload guide (V-03): step 6 of the GitHub chapter tells Windows users to leave out `.gitignore` and `.wordpress-org` as well, says how many files GitHub should list, and the build fails if that text is missing.
- Tests: `tests/upgrade-acceptance.sh` covers a 1.2.2 site with server-level blocking, four parallel administrator requests, the mirror, the receipt and the unused copies; updates are tested from 1.2.0, 1.2.1, 1.2.2 and 1.2.3.

## [1.2.3] - 2026-12-09

Fixes from the QA report on 1.2.2 (M-01 to M-06, tickets S-01 to S-06).

### Fixed
- Data folder shared by a live site and a staging copy, made by 1.2.2 or older (M-01): `owner.txt` now has a `created-by` line (the site that made the folder) and `adopted-by` lines. Uninstall deletes only a folder with this site's `created-by` line. A folder with no creator recorded is never taken over or deleted: at the next administrator visit or daily job each site copies the databases into a new folder of its own and switches to it; the old folder stays unchanged and a notice names the other sites that used it. Tested in both update orders.
- Secret link and one-click link made by 1.2.1 (M-02): their encrypted copies (base64 text) are read again (`sodium_base642bin`, no base64 functions) and stored again in the current form by the update routine; the tab text tells a 1.2.0 link (only a hash kept) apart from a copy that cannot be opened.
- Backup codes made by 1.2.1 (M-03): every pasted piece is checked against them within a budget of 40 slow checks per request (about 2 s), so the whole saved list can be pasted; notices recommend creating new codes; a failed paste suggests pasting one code at a time.
- E-mailed code after a change of network (M-04): the code belongs to the browser's random cookie (the address only without the cookie); the cookie is also set on a code request; new message "No code was requested from this browser in the last 10 minutes".
- `wp casnb status` (M-06): a "Data folder" line; no "Database ... built" lines for files that are not in use. Database tab: folder status and a description of every kind of file in the folder.
- Comments and texts that still called the included databases "countries only"; readme upgrade notice no longer says links are sent.

### Changed
- `languages/country-asn-block.pot` and the `Domain Path` header left out of the release ZIP (the template stays on GitHub; translate.wordpress.org makes translations). ZIP 9,915,928 bytes.
- Build: the folder count in the guide counts every folder; the guide's `.gitignore` is copied from the source; the build fails if a GitHub browser upload in the guide would exceed 100 files.
- Work log and checklist renamed to `docs/WORKLOG.md` and `docs/CHECKLIST.md`.

## [1.2.2] - 2026-12-09

Fixes from the QA evidence package QA_evidence_CASNB_1.2.1 (N-01 to N-10 and the small items).

### Security
- E-mailed sign-in codes are kept per visitor (address + a cookie set when the page opens, max 30 at a time): another visitor who has the link can no longer replace, use or burn the owner's code (N-02).
- At most 50 code e-mails a day per site; after that every requester gets the same honest message (no false "a code is on its way"), administrators get one notice a day, backup codes keep working (N-02).
- The lock for all addresses after 50 wrong codes is removed: wrong codes lock only the address that typed them, so strangers cannot lock the owner out (N-02).
- One-click links made before 1.2.1 are rejected and retired on the very first request after the update, not only on the first administrator visit (N-04).
- The data folder carries the site's key (`owner.txt`): a folder of another site (for example the live site's folder seen from a staging copy) is never used, adopted or deleted; uninstall on a copy keeps it (N-05).
- Changing or removing the verified e-mail address is told to every administrator and to the old address (N-08).
- Extra addresses on the loopback card (`lo`) are no longer trusted as this server's addresses; only 127.x and ::1 count there.

### Fixed
- Lock-out safety: the confirmation box for removing a server address was a form inside the settings form; it is now outside, and "Yes, remove" works in every browser (N-06).
- Backup codes carry a short keyed tag, so a wrong code costs no slow password check: 30 pasted codes are answered in milliseconds instead of 5 seconds (N-07). Codes made by 1.2.1 still work.
- Emergency login tab: the text after verifying an address says codes go only to that address and notices go to the administrators (N-08).
- Server check: the command is the readable script pasted as one block (here-document), no base64.
- Secrets stored hex-encoded instead of base64; PHPCS WordPress-Extra clean (MaxMind library property names marked).

### Changed
- The networks starter is now the complete DB-IP Lite ASN file (IPv4 and IPv6): network rules work for IPv6 visitors right after installation (N-03).
- The release ZIP no longer contains README.md, CHANGELOG.md and docs/MANUAL.md (they are on GitHub), so both complete DB-IP files fit under WordPress.org's 10 MB limit (ZIP 9,941,183 bytes).

## [1.2.1] - 2026-12-09

Fixes from the security and quality audit of 1.2.0 (cards P-01 to P-13) and the owner's requests of 15:26–16:24.

### Security
- Emergency sign-in works when IP detection is broken: the visitor gets a signed browser pass (cookie, 24 hours, HttpOnly, SameSite=Lax) instead of a pass for an address that does not exist; a code is used up only after the pass is stored; texts say exactly what was granted (F-01, F-14).
- "Only login" scope: late checks on `login_init` and `authenticate` also protect a login page moved by another plugin (F-03).
- Notices to the site administrator and the verified address when the emergency page is opened, a code is requested or used, or the page locks; IP address, connection address, browser, time; never the link or a code; rate limits; "Send a test notification" (F-06).
- Wrong codes lock only the address that typed them (10 an hour; everybody after 50); a wrong e-mail address does not count; per-address send limits; at most 10 backup-code candidates per paste (F-09, F-13).
- One-click emergency link: no longer e-mailed automatically; needs a backup code or an e-mailed code; pauses blocking for 60 minutes instead of turning it off; notifies; links sent by 1.2.0 and older stop working, with a notice (F-04).
- This server's own addresses: permanent merge-only list from every source (interfaces, IPv4/IPv6, request address, host name, DNS without proxy, self-check), always allowed, never removed, no switch; red warning when the admin is detected as the server (F-07).
- Allow list refuses 0.0.0.0/0, ::/0, ranges wider than /8 or /16 and ranges that together cover more than half of the addresses; red "Nothing is blocked" on the Overview; the update removes such entries and says so (F-05).
- Strict network-number parser (AS13335, ASN 13335, 13335; 1–4294967295); everything else is listed as not understood, also on import (F-11).
- `wp-cron.php` is checked like a normal visit except WordPress's own loopback call (F-10).

### QA evidence package (QA_evidence_CASNB_1.2.0) and the owner's answers of 15:59, 16:20 and 16:44
- Emergency notices go to every user with the Administrator role (one e-mail each; fallback: Settings → General); a sign-in also to the verified address; one notice for every opening of the page; code-request notices name the typed address; notices are sent after the page; filters `casnb_door_notify_recipients` and `casnb_door_notify_should_send`.
- The secret link and the one-click link are never e-mailed: administrators see them with Copy and "Refresh link"; both are stored encrypted with the WordPress salts.
- Sign-in codes go only to the last verified address; the confirmation code goes to the address typed in the admin screen. The code e-mail now also states the time and the browser.
- Old server addresses can be removed by hand after a confirmation showing the address (never automatically); the current address cannot be removed.
- A data folder that PHP can no longer read (server move, restored backup, open_basedir, permissions) is detected without warnings, found again when the site moved with it, otherwise recorded and replaced when an administrator is present; the included databases keep blocking meanwhile; red notice.
- The emergency page runs on `after_setup_theme` (no early-translation notice, no `get_users()` fatal error).
- Warning when blocking well-known networks (Cloudflare, Google, Microsoft, Amazon, Meta, Apple, Fastly, Akamai).
- "Pause blocking" also on the Blocking rules tab; tab aliases (`tab=ip` and others).
- Database tab: how MMDB files are read (built-in reader, nothing to install, no clash).
- Uninstall removes every `casnb_` transient and the older `casnb_notices_seen` user meta.
- Development: `tests/fetch-test-data.sh`, `tests/README.md`, `composer.json` (coding-standard tools into `tools/`), clearer unit-test messages; `.gitignore` no longer hides the starter databases from Git.

### Changed
- Two DB-IP Lite starter databases bundled: countries (IPv4 + IPv6) and networks (IPv4); build fails at 10 MB.
- Self-check uses the `https_local_ssl_verify` filter like WordPress core (F-08).
- Uninstall also removes the `casnb_notices_read` user meta and short-lived records (F-12); error messages show no server paths (F-15).
- Phone layout: no sideways scrolling at 390 px; labels for six fields (F-17).
- Setup (the plugin's first screen), readme, README and manual: highlighted reminder to back up first — full WordPress backup, a server snapshot on AWS or similar, and a copy on the owner's own computer (owner's request 16:43).
- Help tab, readme, README and manual: what to do when locked out, including a VPN (with its limits) and forgetting the VPN address afterwards.

## [1.2.0] - 2026-12-09

### Emergency login (added after the first 1.2.0 build, same version)
- Secret 48-character link opens an emergency sign-in page from blocked countries and networks; backup codes (10, one use, paste one or the whole list) or a 6-digit code e-mailed to the verified address (10 minutes, one use, 5 tries); device let through for 24 hours; normal WordPress login afterwards.
- E-mail address verified with a one-time code before any emergency e-mail (also the older one-click emergency link, which no longer goes to an unverified address).
- Real login address saved with the link; red notice when it changes; a new link erases the old one.
- nginx and Apache server-kit rules let the exact link shape through; let-through devices are cut out of the server-level list.
- Limits, lock after 10 wrong codes per hour, e-mail and admin notice on every use, event log, removal of let-through devices.

### Databases
- DB-IP Lite country database (December 2026, CC BY 4.0) included in the plugin as a starter: country blocking works before the first download; used only until a database is downloaded; never changed or deleted by the plugin; DB-IP credit while in use; notice when network rules exist without network data.
- Each source card on the Database tab: where the data comes from, links to sign-up and key pages, step-by-step instructions, and the secret fields for that source (password fields, "saved, hidden" state, wp-config.php constants).

### Plugins screen (external QA report)
- `Plugin URI` (GitHub) and `Author URI` headers; "Visit plugin site" link.
- "View details" window from the plugin's own readme.txt while the plugin is not yet listed on WordPress.org (WordPress's own window takes over after listing). No `plugins_api` filter.

First public release under the name **Country & ASN Block** (slug `country-asn-block`). Earlier development versions (1.0.0, 1.1.0) were called "ASN & Country Guard" and were never published; every name, prefix (`casnb`), file and folder was renamed.

### Fixed (audit evidence of 1.1.0)
- CSV export crashed (fputcsv enclosure argument); all CSV now goes through one helper with formula-injection protection and a UTF-8 byte-order mark.
- Emergency link: opening it only shows a page with a button; mail scanners (GET/HEAD) can no longer use it up or turn blocking off. A lasting notice says when and from where it was used.
- Trial undo restores only the settings that decide who is blocked (texts, source, credit choice stay) and rebuilds the server-level list in the background.
- Import keeps the country mode ("allow only" backups no longer come back as "block"); mixing files of the other mode is refused.
- A protected country removed on purpose is not added back by the lock-out guard.
- Clear messages when the country mode is switched, and when allow-only has no country.
- Root script: UDP is filtered on port 443 only; an empty list is applied only when marked as intended; port 80 can stay open for certificate checks.
- Blocked-request counter no longer makes block responses wait for each other under heavy load.
- A data folder created by another user (WP-CLI as root) is replaced by a writable one.
- UX: one primary button per step, sticky save bar with a clear edge, ready-made lists inside a card, network names shown on ASN chips, tables scroll on small screens.

### Added
- Several databases at once: up to 3 extra databases next to the main one, with the modes Fill gaps (default), Main database only and Strict; side-by-side comparison of up to 4 databases for any IP in the test tool; credits for every database in use; IPv6 tested in every database.
- Lists tab split into separate tabs for Networks (ASN), Countries and IP ranges; the repeated "Rule" column was removed (blocked and always-allowed networks are separate tables).
- Rules table: Date added, ASN number / country code and ASN name / country columns, newest first, sortable columns (up/down), 10 visible rows with scrolling, CSV download buttons beside it with a "Save as" window in Chrome and Edge.
- Error-log line per blocked request with the plugin name, reason, country code and ASN (setting, on by default); injection-safe.
- Simple CSV downloads: blocked ASNs (`BLOCKED ASN NUMBER`, `BLOCKED ASN NAME`), blocked countries (`BLOCKED COUNTRIES ISO`, `BLOCKED COUNTRIES COUNTRY`), only-allowed countries (`ONLY ALLOWED COUNTRIES ISO`, `ONLY ALLOWED COUNTRIES COUNTRY`).
- Network input accepts any mix: `13335`, `AS13335`, `as13335`, `ASN 13335`, `AS13335AS15169`, lists.
- Blocked IP ranges (CIDR) list.
- Pause blocking for 1, 6 or 24 hours.
- SSL certificate checks (`/.well-known/acme-challenge/`, `/.well-known/pki-validation/`) are never blocked (setting, on by default).
- Cloudflare ranges: built-in list (22 ranges, 2026-12-09) plus an add-only refresh from Cloudflare on activation, daily and on demand; nginx snippet with the current list.
- ISO 3166-1 country list as JSON (`data/countries.json`, alpha-2 + alpha-3) with an update button and safe fallback.
- Server check tab: read-only one-line commands with copy buttons, paste-back analysis (web servers, proxy headers, Cloudflare in nginx, other firewalls, firewall backend), one-click IP-detection set-up, existing-blocks report CSV saved one level above the web root.
- Messages tab: messages bundled with each version and an optional weekly developer feed; menu badge for unread messages.
- Database update health: failure date and reason, last success, and for MaxMind the removal date in red; cron heartbeat and a server-cron line.
- Data credit: top of the plugin page, optional footer line, `[casnb_credit]` shortcode.
- Help tab: "Who needs to reach your site" table (updates, certificates, payments, search engines, social networks, AI crawlers) and "Conflicts with other firewalls".
- Ready-made lists to always allow search engines and social networks.
- Own top-level menu right under Dashboard, with sub-items.
- Plain-English manual (`docs/MANUAL.md`).

### Compatibility
- Requires PHP 8.3 or newer. Tested with PHP 8.3.6, 8.4.28, 8.5.13 and 8.6.0 (PHP 8.6.0 is the stable release of 19 November 2026) and WordPress 7.2.

## [1.1.0] - 2026-12-09 (development version, "ASN & Country Guard", not published)

Fixes every finding of the independent audit of 1.0.0 (docs/AUDIT-RESPONSE-2026-12-09.md).

### Security
- Removed the automatic proxy-header mode; one explicit header; private / reserved / malformed header values rejected (except the trusted proxy itself); Cloudflare ranges built in, Cloudflare preset; blocking refuses to start while IP detection is wrong, with a red notice.
- SHA-256 verification of mirror and MaxMind downloads; plausibility checks (ASN anchors, administrators' countries, size) before a new database replaces a working one.
- Login cookies verified with wp_validate_auth_cookie on plugins_loaded.
- IPinfo token sent in an Authorization header.
- Administrator IPs recorded only on login, kept 7 days (configurable), removable; countries protected only explicitly.
- DONOTCACHEPAGE and private no-store headers on the block page.
- Data folder created outside the web root when possible; warning otherwise.

### Lock-out
- Setup wizard (3 steps) with pre-flight checks.
- Trial mode: unconfirmed rule changes undo themselves after 10 minutes.
- Emergency link e-mailed on activation and after each use; `wp casnb rescue-link`.
- "Only login" scope leaves admin-ajax.php, admin-post.php and the public REST API open.
- Server addresses: CDN DNS records ignored; real loopback address learned with a one-time probe; the proxy's own requests are never treated as suspect.

### Licensing
- Explicit credit choice required before blocking (DB-IP, IPinfo, MaxMind).
- MaxMind: auto-update forced (daily / weekly); files deleted after 30 days without an update.
- Apache-2.0 modification notices and NOTICE.txt for the bundled MaxMind reader; license note in readme.
- No download before the administrator asks (guideline 7).

### Added
- Blocked-request counter (no IPs), ASN search by company name, ready-made hosting-provider list, block page in 7 languages with RTL, reference ID and decoder, contact field.
- WordPress.org assets: icon, banner, screenshots.

### Fixed
- Allow-only mode treats "not in the database" and "no country" the same way.
- Admin texts translatable; decisions carry rule codes.
- readme: Contributors, performance wording, accuracy note, FAQ on the server kit.

## [1.0.0] - 2026-12-09

First public release.

### Added
- Site-level blocking by **country** (block mode or allow-only mode) and by **network (ASN)**, plus "always allow" ASNs.
- Local MMDB lookups through a bundled, namespace-prefixed copy of the MaxMind DB Reader for PHP (Apache-2.0).
- Database sources: DB-IP Lite (default, no account; falls back to last month's file and to the GitHub mirror), IPtoASN via the ip-location-db GitHub mirror (public domain, daily), IPinfo Lite (token), MaxMind GeoLite2 (account ID + license key), and your own MMDB files.
- Automatic synchronisation (daily / weekly / monthly through WP-Cron) with ETag / Last-Modified checks, and a "Download now" button.
- Verified, atomic installation of every database file (.mmdb, .mmdb.gz, MaxMind .tar.gz; no Phar dependency). A failed download never replaces a working file.
- Chunked uploader for your own MMDB files (bypasses PHP upload limits), SFTP "incoming" folder import, and `wp casnb import-db`.
- Lock-out protection: activating admin's IP allowed automatically; server IPv4/IPv6 addresses (SERVER_ADDR, host name, site DNS) and private / loopback / link-local / CGNAT ranges always allowed; administrator IPs and countries recorded for 30 days; protected countries; logged-in administrator bypass; save-time guard that allow-lists your IP if new rules would block you; `CASNB_DISABLE` emergency constant; `wp casnb disable`.
- Reverse-proxy support: trusted proxies, X-Forwarded-For (right-to-left), X-Real-IP, CF-Connecting-IP, True-Client-IP; forged loopback addresses in headers are ignored.
- Server level: generates a plain CIDR list (with completeness trailer). The root script `casnb-apply` (server kit) validates it, renders root-owned nginx `geo` / Apache `Require` files with test and rollback, and applies nftables or ipset + iptables rules on TCP 80/443 and UDP 443 only. systemd service, timer and path units included. Let's Encrypt HTTP-01 stays reachable.
- MMDB search-tree walker with per-record decision cache and on-the-fly aggregation; range merge / subtraction on packed 128-bit addresses without GMP or BCMath.
- Admin UI (English): Overview with "your connection" and getting-started checklist, searchable country picker, ASN chips with IP lookup, Lists & export (search, remove, CSV / JSON export, import), Lock-out safety, Database, IP detection, Server level, Help & legal.
- "Test an IP" tool, REST endpoint `GET /wp-json/casnb/v1/lookup` (administrators only) and WP-CLI commands `status`, `update-db`, `import-db`, `lookup`, `server-rules`, `allow`, `enable`, `disable`.
- Notices for: missing database, failed sync, active page cache, MaxMind data older than 30 days, attribution reminder.
- Uninstall removes options, cron event, transients and the data folder (via WP_Filesystem).

### Security
- Independent security review and UX review before release; all blockers fixed (see `docs/QA-REPORT.md`).
