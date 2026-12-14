> **First:** set up [Emergency login](emergency-login.md) (secret link + backup codes + verified e-mail).

# Lock-out safety

The plugin is designed so that the administrator does not lock themselves out. What protects you:

| Protection | Site level | Server level | Default |
|---|---|---|---|
| **Setup wizard pre-flight**: blocking cannot start before your IP is confirmed, IP detection has no problem, a database exists and the credit is chosen | ✔ | — | always |
| **Trial mode**: rule changes made while blocking is on undo themselves after 10 minutes unless you confirm them in the browser | ✔ | — | on |
| **Emergency login** (secret link + backup code or e-mailed code): lets your device or browser through for 24 hours, no FTP/SSH | ✔ | — | after setup |
| **One-click emergency link** (1.2.1: Copy/Refresh in the panel, never e-mailed, needs a code, pauses blocking 60 minutes) | ✔ | — | when created |
| **This server's own addresses**: permanent list, never removed automatically (manual Remove… with confirmation), no switch (1.2.1) | ✔ | — | always |
| Your IP when you confirm it in Setup (allow list, visible) | ✔ | ✔ | always |
| This server's IPv4 / IPv6 addresses (SERVER_ADDR, host name, site DNS unless it is a CDN, and the address learned with a one-time loopback probe) | ✔ | ✔ (+ `ip addr` on the host) | on |
| Loopback, private (RFC 1918, ULA), link-local, CGNAT ranges | ✔ | ✔ | on |
| IPs administrators **logged in** from (default 7 days, 1–30, removable) | ✔ | ✔ (when the list is regenerated) | always |
| Your country, added **visibly** to Protected countries when you save country rules | ✔ | ✔ | always |
| Logged-in administrators bypass blocking (cookie verified with `wp_validate_auth_cookie`) | ✔ | ✘ | on |
| Saving rules that would block you adds your IP to the allow list | ✔ | ✔ | always |
| Root allow list `/etc/casnb/allow.list` | — | ✔ | — |

Countries are never protected silently any more (1.0.0 protected every country an administrator was seen in for 30 days; a VPN login or a stolen account could switch a country block off, audit finding 5).

## By design: ASN rules still apply to protected countries
If you block the network (ASN) you use yourself, only your current IP is allowed. When your home or mobile IP changes, you are blocked. The Rules tab warns you when one of your blocked ASNs is your own. Fix: put your ASN in "Always allow these ASNs" or add your IP range to the allow list.

## Emergency exits
0. **No FTP or SSH?** Wait 10 minutes if you just changed rules (unconfirmed changes undo themselves). Otherwise open your secret emergency login link and use a backup code or an e-mailed code. No link at hand: a VPN (see the manual, with its three limits). Last resort: the one-click link with a code (60-minute pause). And before all this, at installation: a full backup and, on a cloud server, a snapshot.
1. `define( 'CASNB_DISABLE', true );` in wp-config.php (above "That's all, stop editing").
2. `wp casnb disable` or `wp casnb allow 203.0.113.10`.
3. Rename `wp-content/plugins/country-asn-block` via SFTP / file manager.
4. Server level: `sudo systemctl disable --now casnb-apply.timer casnb-apply.path && sudo casnb-apply --remove`.

## Things that can still cut you off (and what to do)
- **Allow-only mode + Let's Encrypt**: HTTP-01 validation comes from many countries. nginx snippet exempts `/.well-known/acme-challenge/`; the firewall does not, so keep the firewall off (CASNB_FW=none) or use DNS-01 if you use allow-only mode.
- **Blocking your CDN's ASN** (e.g. Cloudflare AS13335) blocks every visitor when the CDN is in front.
- **Payment webhooks / uptime monitors**: add their ASNs to "Always allow".
- Keep SSH / console access to the server. The firewall rules never touch SSH.
