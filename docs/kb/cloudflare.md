# Cloudflare ranges: add-only refresh (1.2.0)

Code: `includes/class-cloudflare.php`.

- `BUILTIN`: the 15 IPv4 + 7 IPv6 ranges from cloudflare.com/ips-v4 and /ips-v6 as of 2026-12-09.
- `ranges()` = BUILTIN ∪ learned ranges (option `casnb_cf_ranges`, autoloaded). Used by `Client_Ip::resolve()` as trusted proxies for the `cf_connecting_ip` header, and by `Client_Ip::is_cloudflare()`.
- `refresh()` fetches `https://api.cloudflare.com/client/v4/ips` (the API only; the www pages would be flagged by Plugin Check as an offloading host). Only well-formed public ranges count, at most /12 wide for IPv4 and /29 for IPv6 (Cloudflare's widest are /13 and /29). A range that is NEW must also map to AS13335 or AS209242 in the installed IP database (security review 2026-12-09). The answer is ignored as a whole when it has fewer than 10 or more than 200 ranges, or fewer than 10 of the built-in ones (error page, captive portal, tampering).
- `merge()` only adds. Nothing is ever removed: ranges no longer listed by Cloudflare are kept and reported in `not_listed`.
- When: on activation (if the Cloudflare header or `cf_refresh` is in use), daily via `casnb_cf_refresh`, when the Cloudflare preset is chosen, and on "Refresh from Cloudflare now".
- Trade-off: a range Cloudflare gives up stays trusted. That is the owner's explicit choice (never lose Cloudflare visitors); the risk is limited to someone in such a range forging CF-Connecting-IP.
