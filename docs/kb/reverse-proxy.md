# Reverse proxies: nginx in front of Apache, Cloudflare

## Why it matters
Behind a proxy, PHP's `REMOTE_ADDR` is the proxy (127.0.0.1 for nginx on the same host). The real visitor is in a header. Headers can be forged by visitors, so the plugin reads them **only** when `REMOTE_ADDR` is in **Trusted proxies**.

## Ubuntu: nginx (443, public) → Apache (127.0.0.1:8080)
nginx:
```nginx
location / {
    proxy_pass http://127.0.0.1:8080;
    proxy_set_header Host              $host;
    proxy_set_header X-Real-IP         $remote_addr;   # overwrite
    proxy_set_header X-Forwarded-For   $remote_addr;   # overwrite, do not append
    proxy_set_header X-Forwarded-Proto $scheme;
}
```
Apache: `Listen 127.0.0.1:8080` in `/etc/apache2/ports.conf` (never 0.0.0.0, or visitors could reach Apache directly and send their own headers).

Plugin: **Setup → step 1 → "nginx or another proxy on this server"** (header **X-Real-IP**, trusted proxies `127.0.0.1/32` and `::1/128`), then **"Yes, … is my address"**.

Optional `mod_remoteip` (Apache logs and Apache rules see the real IP): `sudo a2enmod remoteip` and
```apache
RemoteIPHeader X-Real-IP
RemoteIPInternalProxy 127.0.0.1 ::1
```
With mod_remoteip, PHP's REMOTE_ADDR is already the visitor; the plugin then uses it directly. Both setups were tested.

## How the visitor address is resolved (1.1.0)
There is **no automatic mode**: reading several headers let a visitor add a header the proxy does not overwrite (audit 2026-12-09, finding 1). You choose exactly one:

| Mode | Use when | Read |
|---|---|---|
| REMOTE_ADDR | no proxy | the TCP connection address |
| X-Real-IP | nginx in front of Apache (overwrites the header) | one address |
| X-Forwarded-For | load balancers that append | right-most address that is not a trusted proxy |
| CF-Connecting-IP | Cloudflare | one address; trusted proxies = Cloudflare ranges (preset) |
| True-Client-IP | Akamai, Cloudflare Enterprise | one address |

1. Headers are read only when `REMOTE_ADDR` is a trusted proxy.
2. A private / loopback / reserved / malformed value from a header is **rejected** (the request is treated as suspect and blocked when rules exist), unless it is itself a trusted proxy (the proxy's own requests: WP-Cron, Site Health).
3. Blocking cannot be turned on (and a red notice appears) while: the detected address is private (load balancer not configured), the connection or the detected address is Cloudflare without the Cloudflare preset, or the header value is rejected.
4. After any change of the header or trusted proxies, the administrator must confirm the detected address again; blocking pauses until then.

## Cloudflare
- In the plugin: **Use Cloudflare settings** (Setup step 1 or IP detection tab) sets CF-Connecting-IP and Cloudflare's published IPv4 and IPv6 ranges.
- In nginx (for server-level rules): `set_real_ip_from <each Cloudflare range>; real_ip_header CF-Connecting-IP;`.
- Do not use the firewall backend (CASNB_FW=none): the firewall only sees Cloudflare.
- Cloudflare may serve cached HTML without reaching your server: add the same country / ASN rule in Cloudflare WAF, or bypass the cache for HTML.

## Check
IP detection tab → "What WordPress sees for your visit" → "Detected visitor IP" must be your public IP (compare with any "what is my IP" site).
