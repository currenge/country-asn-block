# Country & ASN Block: Architecture, Development Plan and QA Plan

Status: implemented. 1.0.0, revised in 1.1.0 after the audit of 2026-12-09 (see AUDIT-RESPONSE-2026-12-09.md; where this plan and the audit response differ, the audit response wins).
Deadline: 3 hours from 2026-12-09 02:00 (Asia/Jerusalem)
Language of the product UI: English. Text domain: `country-asn-block`.

This document is the single source of truth for how the plugin works,
how it is built and how it is verified. Code comments refer to the section
numbers below (for example "PLAN §3.2").

---

## 1. Goals

1. Block visitors by **country** and/or by **network (ASN)**.
2. Look up IP → ASN / country **locally** (MMDB file, microseconds per lookup,
   no third-party call per visitor).
3. Keep the database current: **automatic sync** (WP-Cron) and a **manual
   "Download now" button**.
4. Two enforcement levels:
   - **Site level**: inside WordPress, for this domain only.
   - **Server level**: generated rule files for nginx, Apache and ipset/iptables
     (whole server, every site and service the admin chooses).
5. Work correctly behind a **reverse proxy** (nginx in front of Apache on
   Ubuntu Linux), with Cloudflare-style headers as an option.
6. **The administrator must never lock themselves out** (§4).
7. Pass WordPress.org review: GPL-compatible, Plugin Check clean, readme.txt,
   external services disclosed, no bundled third-party data with restrictive
   licenses, uninstall cleanup.

Non-goals for 1.0.0: per-page rules, rate limiting, request logging to the
database (a blocked-request log on every hit would itself be a DoS vector).

---

## 2. Data sources (MMDB providers)

| Key | Provider | Files | Account | Update cadence | License | Attribution |
|---|---|---|---|---|---|---|
| `dbip` (default) | DB-IP Lite, official | ASN + Country | none | monthly | CC BY 4.0 | required (link to db-ip.com) |
| `iptoasn` | IPtoASN, via the ip-location-db mirror on GitHub | ASN + Country | none | daily | PDDL 1.0 (public domain) | not required |
| `ipinfo` | IPinfo Lite | one combined file | free token | daily | CC BY-SA 4.0 | required (link to ipinfo.io) |
| `maxmind` | MaxMind GeoLite2 | ASN + Country | free account ID + license key | ASN: weekdays, Country: twice weekly | GeoLite EULA + CC BY-SA 4.0 | required; old copies must be deleted within 30 days |

Rules:
- **Two small starter databases ship inside the plugin** (owner's decision,
  2026-12-09 14:58): DB-IP Lite country (IPv4 + IPv6) and DB-IP Lite ASN
  (IPv4 only), December 2026, CC BY 4.0, in `data/starter/`, so blocking
  works right after activation. They are read only as a last resort (any
  downloaded file wins), never changed or deleted, and credited while in use.
  The full files are downloaded from the provider only after the admin clicks.
  MaxMind data is never shipped (its EULA forbids redistribution). The release
  ZIP must stay under 10 MB (WordPress.org submission limit); bin/build.sh
  fails at 10,000,000 bytes.
- Files are stored in `wp-content/uploads/country-asn-block-<random>/` with
  deny rules for Apache (`.htaccess`) and an empty `index.php`. The random
  suffix prevents discovery on nginx. The location can be moved outside the
  web root with the `CASNB_DATA_DIR` constant.
- Every download is verified (it must open as an MMDB file of the expected
  type and have a plausible size) before it atomically replaces the live
  file. A failed download keeps the previous file.
- Fields are normalised (§3.3) so the rest of the plugin does not care which
  provider is in use.

---

## 3. Request decision (site level)

### 3.1 Client IP resolution

1. Start with `REMOTE_ADDR`.
2. If `REMOTE_ADDR` is inside **Trusted proxies** (default `127.0.0.1/32`,
   `::1/128`), read the configured header:
   - `auto`: `X-Real-IP` if present, else `X-Forwarded-For`.
   - `x_forwarded_for`: walk the list **right to left**, skip trusted
     proxies, take the first untrusted address.
   - `x_real_ip`, `cf_connecting_ip`, `true_client_ip`: single value.
3. Headers are **never** read when `REMOTE_ADDR` is not a trusted proxy
   (otherwise anyone could spoof their IP).
4. Invalid values fall back to `REMOTE_ADDR`.

### 3.2 Order of evaluation (first match wins)

| # | Check | Result |
|---|---|---|
| 0 | `CASNB_DISABLE` constant, WP-CLI, WP-Cron, blocking disabled, no database | allow |
| 1 | Scope = `login` and the request is not login / XML-RPC / wp-admin | allow |
| 2 | IP in **always-allowed**: manual allow list, server IPs, private/loopback ranges, IPs of administrators recorded at login | allow |
| 3 | ASN in **Always-allow ASNs** | allow |
| 4 | ASN in **Blocked ASNs** | **block** |
| 5 | Country is **protected** (manual list + countries where an admin was seen) | allow (country rules are skipped, ASN rules above still applied) |
| 6 | Country mode `block` and the country is listed, or country mode `allow` and the country is not listed | **block** |
| 7 | IP not found in the database | `unknown_action` (allow by default) |
| 8 | otherwise | allow |
| 9 | If the visitor is going to be blocked, has a WordPress login cookie and "Bypass for administrators" is on, the decision is delayed to `init` and the user is allowed if they have `manage_options` | allow |

### 3.3 Normalised lookup record

```
[ 'asn' => int|null, 'as_name' => string, 'country' => 'IL'|'' , 'found' => bool ]
```
Mapping: `autonomous_system_number` | `asn` ("AS123") → `asn`;
`autonomous_system_organization` | `as_name` → `as_name`;
`country.iso_code` | `country_code` | `country` (2 letters) → `country`.

### 3.4 Block response

HTTP status (403 default; 404/410/451/503 selectable), `Cache-Control: no-store`,
plain HTML page with the admin message, optional data credit (opt-in, §6).
No redirect, no external assets.

---

## 4. Anti-lockout (mandatory)

1. On activation the activating admin's IP is added to the allow list with
   the note "Added automatically on activation".
2. Server addresses are always allowed: `SERVER_ADDR`, `LOCAL_ADDR`, the
   host name's addresses and the site domain's A/AAAA records (IPv4 and
   IPv6). They are refreshed daily and shown read-only in the UI.
3. Private and local ranges are allowed by default: `127.0.0.0/8`, `10.0.0.0/8`,
   `172.16.0.0/12`, `192.168.0.0/16`, `100.64.0.0/10`, `169.254.0.0/16`,
   `::1/128`, `fc00::/7`, `fe80::/10`.
4. **Protected countries**: the country of every administrator who opens a
   plugin screen is recorded and is never blocked *as a country*. The admin can
   also add countries manually (for example "Israel"). ASN rules still apply,
   by design: if the admin's own provider is blocked by ASN they must
   allow-list their IP or remove the ASN.
5. On every save, the plugin evaluates the **current admin's** request with
   the new settings. If it would be blocked, the admin's IP is added to the
   allow list automatically and a notice explains why.
6. Logged-in administrators bypass blocking (§3.2 #9), on by default.
7. Emergency switches: `define( 'CASNB_DISABLE', true );` in wp-config.php,
   `wp casnb disable`, or deleting the plugin folder. All documented in the UI.
8. Server-level files subtract every allow-listed range (1-4 above) from the
   block list, so the server rules can never block the server or the admin.
9. Blocking starts **disabled** after activation. The admin first downloads
   the database, reviews the rules and then turns blocking on.

---

## 5. Server level

*Revised after the security review (finding H1): WordPress never writes web-server or firewall configuration.*

The plugin writes **one plain file**: `casnb-blocklist.txt` (one CIDR per line, header comments, last line `# END <v4> <v6>`). The root script `casnb-apply` (server kit, run by a systemd timer / path unit):

1. reads the list with the web server's rights (symlink-safe), size-capped, requires the END trailer;
2. accepts only valid IPv4/IPv6 CIDRs, refuses 0.0.0.0/0 and ::/0;
3. adds its own allow list: `/etc/casnb/allow.list`, every address of the host, loopback;
4. renders root-owned `/etc/nginx/casnb/casnb-geo.conf` (and optionally `/etc/apache2/casnb/casnb-require.conf`), tests (`nginx -t`, `apachectl configtest`), reloads, rolls back on failure;
5. applies the firewall in one transaction: nftables `table inet casnb` (default) or ipset + iptables chain `CASNB`, TCP 80/443 + UDP 443 only, never SSH.

Generation in PHP: walk the MMDB search tree(s), merge, subtract allow ranges (allow list, server IPs, private ranges, admin IPs, always-allowed ASNs, protected countries), convert to minimal CIDRs, write to a temp file, rename.

nginx enforcement is an `if ($casnb_deny)` at `server{}` level (rewrite phase: before caches, try_files, static files); `/.well-known/acme-challenge/` is exempt through a `map`.

The WordPress.org release cannot contain shell scripts, so the server kit is embedded as text in `includes/class-server-kit.php` (generated from `server/` by `bin/build-server-kit.py`) and downloaded from the admin.

---

## 6. Legal and directory compliance

- Plugin code: GPL-2.0-or-later. Bundled MaxMind DB Reader: Apache-2.0
  (GPLv3-compatible), namespace-prefixed, LICENSE kept.
- Only the two CC BY 4.0 DB-IP Lite starter files ship with the plugin (see §1);
  the reviewer note and readme.txt say so.
- External services are listed in readme.txt (`== External services ==`):
  which URL, what is sent (nothing about visitors), when.
- No credit link on the public site unless the admin opts in
  (`show_attribution`). The admin screen explains that DB-IP, IPinfo and
  MaxMind licenses require attribution and IPtoASN does not.
- Disclaimer "provided AS IS, use at your own risk" in readme.txt, README.md,
  DISCLAIMER.txt and the plugin's Help tab.
- No `.po`/`.mo` files in the release (translations come from
  translate.wordpress.org); a `.pot` file is included.
- No Plugin URI / Author URI unless they resolve (reviewer requirement seen
  in an earlier submission). Plugin URI = https://github.com/currenge/country-asn-block:
  the owner must create that public repository before submitting.

---

## 7. File layout

```
country-asn-block/
  country-asn-block.php        bootstrap, constants, autoloader, early blocker
  uninstall.php                removes options, cron, data directory
  readme.txt                   WordPress.org readme
  README.md CHANGELOG.md LICENSE DISCLAIMER.txt checksums.json
  includes/
    class-plugin.php           hook wiring
    class-installer.php        activation / deactivation / data dir
    class-settings.php         options schema + sanitising
    class-ip-utils.php         IP / CIDR / range math (binary strings)
    class-client-ip.php        real client IP behind proxies
    class-countries.php        ISO 3166 list
    class-sources.php          provider definitions
    class-lookup.php           normalised MMDB lookups
    class-database-manager.php download / verify / install / cron
    class-protection.php       anti-lockout data (server IPs, admin IPs, ranges)
    class-blocker.php          decision + response
    class-mmdb-walker.php      search-tree walker for server rules
    class-server-rules.php     block-list generation
    class-server-kit.php       server kit files as text (generated)
    class-admin.php            admin screens and actions
    class-rest.php             REST lookup endpoint (admins only)
    class-cli.php              WP-CLI commands
  assets/css/admin.css  assets/js/admin.js
  languages/country-asn-block.pot
  vendor/maxmind-db-reader/    Apache-2.0, prefixed namespace
  (server kit embedded in includes/class-server-kit.php)
```

Source package (GitHub) adds `server/` (canonical server kit), `docs/` (KB,
this plan, dev log, QA report, reviews), `tests/`, `bin/`, `.gitignore`,
`phpcs.xml.dist`.

---

## 8. Development instructions

1. Every PHP file starts with `defined( 'ABSPATH' ) || exit;` (except vendor).
2. Every function and class has a docblock that says *why*, not only *what*.
3. Prefix: namespace `Casnb`, options `casnb_*`, hooks `casnb_*`,
   constants `CASNB_*`, CSS classes `casnb-*`.
4. All input: `wp_unslash` → sanitise through `Settings::sanitize*`.
   All output: `esc_html`, `esc_attr`, `esc_url`, `wp_kses_post`.
5. Every state-changing action: `current_user_can( 'manage_options' )` +
   nonce (`check_admin_referer`).
6. Network calls only in the database manager, only to the URLs in
   `Sources`, only from cron / admin action / WP-CLI. Never per visitor.
7. The early blocker must not call anything that is not loaded yet
   (no `wp_get_current_user()`, no `wp_upload_dir()`): the data directory
   path is stored in the state option at activation.
8. Fail open: missing or broken database ⇒ never block, show an admin notice.
9. PHP 7.4 syntax compatible; tested on 8.3 and 8.6.

---

## 9. QA plan (all must pass before release)

| ID | Test | Tool |
|---|---|---|
| Q1 | PHP lint on 8.3 and 8.6 | `php -l` |
| Q2 | Coding standards and PHP 7.4–8.6 compatibility | PHPCS + WPCS + PHPCompatibilityWP |
| Q3 | Plugin Check: static + runtime, all categories | `wp plugin check` |
| Q4 | Unit tests: IP utils, CIDR, range subtraction, client IP, sanitising, decision order | `tests/run-tests.php` |
| Q5 | Walker correctness: every generated CIDR re-checked with the reader; random IPs outside the list are not blocked | `tests/run-tests.php` |
| Q6 | Real databases from every no-account provider open and resolve 8.8.8.8, 1.1.1.1, IPv6 | `tests/run-tests.php` |
| Q7 | WordPress 7.2 install, activate, configure via WP-CLI, `WP_DEBUG` clean | WP-CLI + SQLite |
| Q8 | nginx (real-IP simulation) → Apache → WordPress: blocked country gets 403, allowed gets 200, admin IP / private / protected country never blocked | curl |
| Q9 | Server rules: nginx `geo` file loads (`nginx -t`) and blocks; Apache `Require` file loads (`apachectl -t`) | nginx, apache2 |
| Q10 | Uninstall removes options, cron and files | WP-CLI |
| Q11 | Independent security review and UX review (separate reviewers) | review agents |
| Q12 | Live acceptance suites on the installed release ZIP (test site prepared by `tests/live-setup.sh`), including the QA-package checks `tests/qa-evidence-acceptance.sh` and `tests/qa-1.2.1-acceptance.sh` | bash + curl + WP-CLI |
| Q13 | Release ZIP under 10,000,000 bytes with both complete starter databases inside; unique delivery file name with CHECKSUMS.txt | `bin/build.sh`, delivery script |

Results are recorded in `docs/QA-REPORT.md` and `plugin-check-output.txt`.
