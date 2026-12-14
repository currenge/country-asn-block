# Architecture

```
country-asn-block.php ──► Blocker::run_early()  (at plugin load: earliest point a normal plugin runs)
        │                    ├─ Client_Ip::get()       trusted-proxy aware visitor IP
        │                    ├─ Protection::*          anti-lockout allow data
        │                    ├─ Lookup::ip()           MMDB lookup (vendor MaxMind reader, prefixed namespace)
        │                    └─ respond()              403 page, no-store
        └─► Plugin::boot()
              ├─ Admin (wp-admin UI, admin-post + AJAX handlers, nonces + caps)
              ├─ Rest  (GET casnb/v1/lookup, admins)
              ├─ Cli   (wp casnb …)
              └─ cron  Database_Manager::cron()  → sync() → install_file() → Server_Rules::generate()

Server_Rules ──► Mmdb_Walker (walks the search tree, per-pointer decision cache, aggregation)
             ──► Ip_Utils (merge / subtract ranges on packed 128-bit strings, range → CIDRs)
             ──► casnb-blocklist.txt  ──(root timer)──► casnb-apply ──► nginx geo / Apache / nft / ipset
```

## Key decisions
| Decision | Why |
|---|---|
| Local MMDB, no remote API per visit | speed, privacy, no rate limits |
| Bundled, namespace-prefixed MaxMind reader | no Composer at runtime, no clash with other plugins' copies |
| One autoloaded settings option | the early blocker reads everything with one cached query |
| Rule codes, translated only in the admin | translations must not load while plugins load |
| Trial snapshot in the autoloaded state option | undo costs nothing when no trial runs |
| Emergency link stored as SHA-256 hash only | a database leak does not reveal the link |
| Data folder path stored at activation | `wp_upload_dir()` is not safe before plugins load |
| Fail open on missing / broken database | a sync failure must never take the site down |
| Atomic `rename()` installs | a request never sees a half-written database |
| Plain CIDR list for root, never config | a compromised WordPress cannot inject nginx/Apache directives that root parses |
| No logging of visitors | privacy; a log write per blocked hit is a DoS amplifier |
| Range math on binary strings | 128-bit IPv6 without GMP/BCMath |

## Performance (measured)
- Lookup: about 0.25 ms for the first (cold) lookup of a request, a few microseconds after that.
- Tree walk of a 1.17M-node ASN database: ~1.3 s; country database: ~0.8 s.
- Full generation for US + CN + 1 ASN: 162,450 IPv4 + 101,441 IPv6 networks in 3–5 s, < 30 MB peak memory.
