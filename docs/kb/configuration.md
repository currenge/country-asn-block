# Configuration reference

All settings are in **Country Block** (top-level admin menu). Stored in the `casnb_settings` option; machine state in `casnb_state`.

## Blocking rules
| Setting | Values | Notes |
|---|---|---|
| Turn on blocking for this site | on / off | Off after activation. |
| Where to block | whole site · only login | "Only login" = wp-login.php, xmlrpc.php, wp-admin pages, REST requests with credentials and the users endpoint. admin-ajax.php, admin-post.php and the public REST API stay open (forms, carts). |
| Countries – mode | block selected · allow ONLY selected | Allow-only also blocks search engines, payment webhooks and monitors in other countries; add their ASNs to "Always allow". In allow-only mode every visitor without a known, listed country is blocked (whether or not the IP is in the database). |
| Blocked ASNs | list of AS numbers | Type `AS15169, 13335`, look up the ASN of an IP, search by company name, or add the ready-made hosting-provider list. |
| Always allow these ASNs | list | Beats country rules (not the other way round). |
| Visitors whose IP is not in the database | allow (default) · block | |
| Response code | 403 · 404 · 410 · 451 · 503 | |
| Block page title / message | text | Empty = built-in text in the site language (en, he, ar, ru, fr, de, es); RTL for he/ar/fa/ur. |
| Contact | e-mail or URL | Shown on the block page; e-mails get the reference as subject. |
| Count blocked requests | on / off | Per day, rule, country, ASN. No IPs. 30 days. |

## Lock-out safety
| Setting | Default | Notes |
|---|---|---|
| Allow list | your confirmed IP | IPs / CIDRs with notes |
| Server addresses, private networks | on | |
| Administrator login IPs, days | 7 | 1–30, removable one by one |
| Trial mode | on | 10-minute automatic undo |
| Logged-in administrators bypass | on | |
| Protected countries | your country after saving country rules | never blocked as a country |
See [lockout-safety.md](lockout-safety.md).

## Database
| Setting | Notes |
|---|---|
| Source | DB-IP Lite · IPtoASN · IPinfo Lite · MaxMind GeoLite2 · My own MMDB files. Saving a new source downloads it immediately. |
| IPinfo token / MaxMind account ID + license key | Or constants `CASNB_IPINFO_TOKEN`, `CASNB_MAXMIND_ACCOUNT_ID`, `CASNB_MAXMIND_LICENSE_KEY` in wp-config.php (recommended). Saved secrets are never shown again; leave the field empty to keep them. |
| Update automatically + frequency | daily / weekly / monthly via WP-Cron; unchanged files are skipped (ETag / Last-Modified). |
| Credit for the data provider | Required choice for DB-IP / IPinfo / MaxMind: on the block page, or "I credit elsewhere". Blocking cannot start until chosen. |

## IP detection
| Setting | Default | Notes |
|---|---|---|
| Header | REMOTE_ADDR | One of REMOTE_ADDR, X-Real-IP, X-Forwarded-For, CF-Connecting-IP, True-Client-IP. No automatic mode. See reverse-proxy.md. |
| Trusted proxies | 127.0.0.1/32, ::1/128 | Never add 0.0.0.0/0. |

## Constants (wp-config.php)
| Constant | Effect |
|---|---|
| `CASNB_DISABLE` | `true` turns every site-level block off immediately. |
| `CASNB_DATA_DIR` | Absolute path of the data folder (recommended: outside the web root). |
| `CASNB_IPINFO_TOKEN`, `CASNB_MAXMIND_ACCOUNT_ID`, `CASNB_MAXMIND_LICENSE_KEY` | Secrets kept out of the database. |

## Order of evaluation
1. Allow list, server addresses, private networks, administrator IPs → allow
2. Always-allowed ASNs → allow
3. Blocked ASNs → block
4. Protected countries → allow
5. Country rules → block / allow
6. Unknown IPs → setting
Logged-in administrators (bypass on) are let through at `init`.
