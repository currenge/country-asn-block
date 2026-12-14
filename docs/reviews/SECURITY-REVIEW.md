# Country & ASN Block 1.0.0: Security Review

Reviewer role: application security and Linux web-server hardening. Scope: `docs/PLAN.md`, `country-asn-block.php`, `uninstall.php`, `includes/*.php`, `assets/js/admin.js`. No plugin files were modified.
Date: 2026-12-09. The WordPress 7.2 core source was used to check HTTP redirect behaviour (`wp-includes/Requests/src/Requests.php`).

---

## (A) Verdict summary

**Do not release yet. Four blockers must be fixed first. The rest of the code is clean and careful.**

What is good:
- Every admin-post handler and every AJAX handler checks capability and nonce (`guard()` and `ajax_guard()`). The REST route has a `manage_options` `permission_callback`.
- Output escaping is consistent. `admin.js` writes only through `textContent`, so there are no DOM XSS sinks.
- There is no path traversal: the upload id is checked with a regex, roles and output keys are whitelisted, and tar extraction writes only to a fixed path.
- Downloads use `wp_safe_remote_*` with hard-coded URLs, so there is no SSRF.
- IPv4-mapped IPv6 addresses (`::ffff:a.b.c.d`), bracket and port forms, and zone ids are normalised correctly.
- The IP and CIDR math is sound.

Blockers:
1. **IP spoofing (C1).** The default `ip_header = auto` trusts a client-supplied `X-Real-IP` whenever nginx does not overwrite it. A visitor sends `X-Real-IP: 127.0.0.1`, falls into the private-range allow list, and is allowed. Site-level blocking is fully bypassed.
2. **Server files are a root-escalation path (H1).** The admin UI tells the admin to `include` nginx and Apache files that live in a `www-data`-writable folder. Any PHP compromise can then inject config that root parses (nginx `error_log` to a root file, Apache piped logs), which gives root. The same design takes nginx down if the plugin is deleted.
3. **"Absolute" blocking is not achievable at PHP level (H2).** Page caches (`advanced-cache.php` runs before plugins), static files and uploads that nginx serves directly, and CDN caches never reach the blocker. Only the nginx `geo` layer, or a firewall, is absolute. The UI must say so and steer admins to it.
4. **`server/` is empty (I4).** The UI tells admins to install `server/casnb-apply-ipset.sh` and `server/systemd/*`, and none of these files exist.

Lock-out: site-level anti-lockout is solid (allow list, admin cookie bypass, save-time guard, `ACG_DISABLE`). **Server-level** rules have no session bypass and freeze the admin IP as a /32 snapshot. Because ASN rules still apply to the admin's country, a dynamic IP or a mobile network can lock the admin out of the whole web stack. Section D lists every gap.

---

## (B) Findings

| ID | Sev | File:line | Issue | Concrete fix |
|---|---|---|---|---|
| C1 | **critical** (when nginx does not set `X-Real-IP`, which is common when only XFF is set) | `includes/class-client-ip.php:86-88, 97-101, 128-129`; default in `class-settings.php:83` | `auto` mode reads `X-Real-IP` first. nginx passes a client's `X-Real-IP` through unchanged unless `proxy_set_header X-Real-IP $remote_addr` is set. A single value that equals a trusted proxy (`127.0.0.1`) is returned as the client IP (`return $last`), and that address is in the always-allowed private ranges, so the request is allowed. Any spoofed allowed-country IP also works. | (1) Remove `auto`, or make it "right-most untrusted entry of `X-Forwarded-For`" only. (2) Make the header an explicit choice, and refuse to enable blocking while the resolved IP is private or loopback and `REMOTE_ADDR` is a trusted proxy. (3) In `from_header()`, never return an address that is itself a trusted proxy or private when it came from a header: return `null`, then treat the request as **unknown**, not as `REMOTE_ADDR` (which is loopback, so always allowed). (4) Add a diagnostic warning when `X-Real-IP` differs from the last XFF hop. (5) The documentation must say nginx **must overwrite** both headers (Section C). |
| H1 | **high** | `class-admin.php:855, 867-868, 874`; `class-server-rules.php:207-213` | Root-parsed nginx and Apache configs `include` files that `www-data` writes. A compromised plugin or theme gets root: nginx opens `error_log /root/.bashrc` (or a similar root-owned file) as root, and Apache `ErrorLog "\|cmd"` runs as root. The proposed root ipset script also reads a `www-data` path, which is open to symlink and TOCTOU attacks, and pipes the file's own `create/flush/swap/destroy` commands straight into `ipset restore`. | Use a pull model. PHP writes **only** a plain CIDR list (`casnb-blocklist.txt`) with a `# END <count>` trailer. A root-owned script reads it **with `www-data` rights** (`setpriv --reuid=www-data`) so symlinks cannot escalate, validates every line with a strict regex, and renders its **own** nginx geo file into `/etc/nginx/casnb/` (root:root 0644). It runs `nginx -t`, then reloads, and rolls back on failure. It also builds its own `ipset`/`nft` commands. Never `include` anything from the data folder. Script in Section C. |
| H2 | **high** | `country-asn-block.php:106`; `class-blocker.php:36-65` | Bypasses of PHP-level blocking: (a) `advanced-cache.php` page caches (WP Super Cache, W3TC, WP Rocket) serve HTML before any plugin loads; (b) nginx `proxy_cache`/`fastcgi_cache`; (c) `/wp-content/uploads` and other static files that nginx serves directly; (d) CDN edge caches; (e) Apache reachable directly on `:8080` if it is not bound to loopback. | Document it in the Overview: "site-level blocking is not absolute when any cache or CDN is active". Detect `WP_CACHE` or an existing `wp-content/advanced-cache.php` and show a persistent warning that links to the nginx setup. The recommended production setup is nginx `geo` in `server{}` context, which runs before the cache and before static serving (Section C). With a CDN, the same rules must exist at the CDN (for example a Cloudflare WAF rule on `ip.geoip.country` / `ip.geoip.asnum`). |
| H3 | **high** (lock-out) | `class-server-rules.php:137-143`; `class-protection.php:64-69, 249-264` | Server-level rules: (a) have no logged-in-admin bypass; (b) protect the admin's IP as a /32 snapshot taken at generation time; (c) apply ASN rules to the admin country. A new dynamic IP, an IPv6 privacy address, or a blocked mobile ASN locks the admin out of `/wp-admin` and `/wp-login.php`, and the site-level `ACG_DISABLE` switch cannot help. (d) In allow-only mode, Let's Encrypt HTTP-01 validation from blocked regions fails, the certificate expires, and the site goes down. (e) Blocking an ASN that is your CDN or proxy (for example AS13335) drops all traffic. | (1) Keep a **root-side** allow file (`/etc/casnb/allow.list`) and add the host's own addresses (`ip -o addr`) in the root script, independent of PHP. (2) Exempt `/.well-known/acme-challenge/` in nginx, and do not firewall port 80 in allow-only mode (or use DNS-01). (3) Never filter port 22. (4) Store admin IPv6 addresses as /64. (5) Regenerate the rules when a new admin sighting is recorded. (6) Refuse to generate when a blocked ASN or country contains a trusted proxy or CDN range from `trusted_proxies`. (7) Print the recovery command on the Server tab. |
| M1 | medium | `class-sources.php:174-185`; `class-database-manager.php:201-231` | The MaxMind `Authorization: Basic <account:key>` header is **re-sent to the redirect target**. Requests re-sends `$req_headers` on redirect (`wp-includes/Requests/src/Requests.php:810`), and MaxMind redirects to a Cloudflare R2 presigned URL. The result is a credential leak to a third-party host, and R2 probably rejects the download. | For MaxMind, use `'redirection' => 0`, read `Location`, check that its host ends with `.r2.cloudflarestorage.com` (or the documented MaxMind host), and GET it **without** the `Authorization` header. Do the same for the HEAD request. |
| M2 | medium | `class-blocker.php:202-211` | Scope `login` does not cover the REST API (`/wp-json/*`, `?rest_route=`), which allows application-password brute force and `/wp/v2/users` enumeration. | Treat requests whose URI starts with `rest_get_url_prefix()` or that carry `rest_route` as login-type. Also add `wp-signup.php`, `wp-activate.php` and `wp-comments-post.php` as an option. |
| M3 | medium | `class-blocker.php:164-171`; `class-settings.php:61` | Unknown IPs are always allowed by default, even in **allow-only** country mode. IPs missing from the database, new allocations, and all IPv6 when the database is IPv4-only (`ip_version` 4) pass. | When `country_mode=allow`, default `unknown_action` to `block` (it is applied after the allow list and protections, so there is no lock-out). Warn when an installed database has `ip_version=4`. |
| M4 | medium | `class-blocker.php:59-63, 72-81, 218-225` | Any blocked visitor can send a fake `wordpress_logged_in_x=1` cookie. Every plugin's `plugins_loaded`, `setup_theme` and `after_setup_theme` code, and early `init` callbacks, then runs for that visitor. Some plugins answer requests there. It also costs more CPU per blocked request. | Do the check on `plugins_loaded` at priority `PHP_INT_MIN` (pluggable functions are available by then): `$uid = wp_validate_auth_cookie( '', 'logged_in' ); if ( $uid && user_can( $uid, 'manage_options' ) ) allow; else respond();`. Do not wait for `init`. |
| M5 | medium | `class-protection.php:85-91`; `class-admin.php:116-120` | Any `manage_options` user who opens wp-admin (through a VPN, while travelling, or with a stolen session) silently un-blocks their **whole country** for 30 days, including in the server rules. This conflicts with "absolute". | Ask for confirmation before protecting a new country ("You are in XX; protect XX?"). Otherwise protect only the admin IP. Show the newly protected countries in an admin notice. On multisite, count only super admins. |
| M6 | medium | `class-installer.php:74-79, 104-116`; `class-admin.php:860` | The data folder (MaxMind and IPinfo data, whose licenses forbid public download, plus `incoming/*.gz` and `casnb-blocklist.txt`) relies on a random name. `.htaccess` does nothing on nginx, and Ubuntu Apache ships with `AllowOverride None`. The suggested regex `location ~* …` loses to an earlier regex location such as `\.(gz\|txt\|conf)$`. | Recommend `ACG_DATA_DIR` outside the web root as the default (`/var/lib/casnb-data/<site>/`). Use a prefix location that beats regex locations: `location ^~ /wp-content/uploads/country-asn-block- { deny all; }`. Add a self-test that fetches a sentinel file in the data folder over a loopback HTTP request and warns on HTTP 200. |
| M7 | medium | `class-admin.php:1143`; `class-cli.php:170-172` | `handle_remove_items` saves without `Protection::guard_current_admin()`. Removing an "always allow" ASN can block the admin (who is still saved by the cookie bypass if it is on). | Call `guard_current_admin()` in every path that writes rules. Better: call it inside `Settings::update()` whenever there is a current user and a request IP. |
| M8 | medium | `class-protection.php:186-239` | Behind nginx, `SERVER_ADDR` is `127.0.0.1`, so the host's public IPv4 and IPv6 addresses come only from the domain's DNS. Behind a CDN that DNS returns CDN anycast IPs: the real server IP is missing, and CDN IPs get allow-listed. Loopback calls through the public IP (WP-Cron spawn, Site Health, other vhosts) can then be blocked by nginx `geo` or ipset when the provider's ASN or country is blocked. | Add a "Server public IPs" field. Have the root script always add `ip -o addr` addresses to its allow set. Warn when the domain resolves into `trusted_proxies` or into a known CDN ASN. |
| L1 | low | `class-blocker.php:188-190` | `DOING_CRON` is exempt, so any blocked visitor can hit `/wp-cron.php` and trigger cron runs (a DoS lever). | Exempt cron only when the client IP is loopback, a server IP or allow-listed. Recommend `DISABLE_WP_CRON` plus a system cron. |
| L2 | low | `country-asn-block.php:106` | MU plugins and plugins that sort before `country-asn-block` run before the block and can hook `casnb_should_block`. | Ship an optional `mu-plugins/0-casnb-loader.php` that runs `Blocker::run_early()` first. |
| L3 | low | `class-server-rules.php:207-213` | `file_put_contents` results are not checked. On a full disk a truncated file is renamed into place. | Check that the written byte count equals `strlen`, append a `# END <n>` trailer, and have the root script reject files without it or with a wrong line count. |
| L4 | low | `class-settings.php:86-88, 156`; `class-admin.php:707, 710` | The license key and token sit in an **autoloaded** option (loaded on every request, present in every DB dump) and are echoed back into the HTML `value=` of password fields. | Store secrets in a separate option with `autoload=false`. Never echo them: show a "saved, ends with …1234" placeholder and only replace when the field is not empty. Keep recommending the `wp-config.php` constants. |
| L5 | low | `class-database-manager.php:645-660, 683, 704, 725` | The chunk counter is read-then-written without a lock (parallel chunks can corrupt the file; `verify()` catches this). The `rename()` in `finish_upload` is not checked. `import_incoming` follows symlinks that an SFTP user placed. | Use `flock` on the `.part` file and re-check the index under the lock. Check the `rename()` result. Reject `is_link()` entries in `incoming_files()`. |
| L6 | low | `class-database-manager.php:488-541`; `class-mmdb-walker.php:158-171` | There is no integrity check on downloads; the GitHub mirror is a third party. `verify()` only checks that the probes return *something*, so a poisoned database can block everyone (protected IPs still pass). A crafted MMDB with shared subtrees makes the walker run in exponential time. | Check MaxMind's `?suffix=tar.gz.sha256`. Pin sanity probes (8.8.8.8 → AS15169/US, 1.1.1.1 → AS13335). Refuse an update that changes the decision for more than X% of a fixed probe sample. Bound the walker (total visited ≤ 2 × `node_count`). |
| L7 | low | `class-admin.php:202-210` | The `casnb_msg` flash text comes from the GET parameter: escaped, so no XSS, but an attacker can show arbitrary admin notices through a crafted link. | Pass a message code, or store the message in a per-user transient. |
| L8 | low | `uninstall.php:9-12, 59-69`; `class-installer.php:52-54` | Uninstall deletes the files that nginx and Apache include, so the next `nginx -t`/reload fails and every site on the server goes down. Deactivation leaves server-level blocking active. | Solved by H1 (root keeps its own copy). Also show an explicit notice on deactivation and in the uninstall dialog. |
| L9 | low | `class-admin.php` (CAP = `manage_options`) | On multisite, a sub-site admin can change trusted proxies and generate server-wide rules. | On multisite, require `manage_network_options` for the Proxy and Server tabs. |
| L10 | low | `class-server-rules.php:275-286` | The Apache `<RequireAll>` inside `<Directory>` is overridden by any `.htaccess` `Require` in a subfolder (`AuthMerging Off`). Long lists are also slow. | Document `AuthMerging And`, or tell admins to use the Apache file only when nginx and the firewall are both unavailable. |
| I1 | info | `class-ip-utils.php:35-57` | IPv4-mapped, bracketed `[v6]:port`, `v4:port` and zone ids are handled correctly. nginx `geo` matches mapped addresses against IPv4 entries. Keep `listen [::]:443 ipv6only=on` (the default). | none |
| I2 | info | `class-admin.php:993-998, 1305-1310`; `class-rest.php:34-36` | Capability and nonce checks are present on all 9 admin-post actions and 3 AJAX actions. REST is admin-only. `check_admin_referer` is used for the form posts. | none |
| I3 | info | `class-database-manager.php:393-480` | gunzip is capped at 1 GB; tar extraction writes only to a fixed name (no traversal); roles are whitelisted; `Lookup::path()` is whitelisted. | none |
| I4 | info (release blocker) | `class-admin.php:865-869` | `server/` contains only empty folders. The UI references `casnb-apply-ipset.sh` and `server/systemd/`. | Ship the script and units from Section C before release. |
| I5 | info | n/a | Firewall bypasses: HTTP/3 (UDP 443) gets past a TCP-only rule; Docker-published ports skip `INPUT` (use `DOCKER-USER`); an nginx `server{}` without the snippet (including `default_server`) is open. | Covered in Section C. |
| I6 | info | `class-blocker.php:130-133` | A missing or corrupt database fails open (the documented anti-lockout behaviour). Blocking silently stops until the admin acts on the notice. | Keep it, and also send an email to the admin when the database becomes unavailable while blocking is enabled. |

---

## (C) What to enable on the server (Ubuntu 22.04/24.04, nginx → Apache)

**Recommended layering:**
1. Use **nginx `geo`** as the absolute layer. It sees the real IP (also behind a CDN, with realip) and runs before caches and static files.
2. Use the **firewall** (nftables, or ipset with iptables) as an optional extra on 443/80. Do not use it when a CDN sits in front, because then every source IP is a CDN address.
3. Keep **WordPress site-level** blocking as a fallback and for the "why was I blocked" diagnostics.
4. **PHP never gets sudo.** A root systemd timer pulls the list from PHP.

### C0. Getting the access you need (least privilege)
- You need a **one-time** SSH login as a sudo-capable user (key-based; `PasswordAuthentication no`). Everything afterwards is automatic through systemd.
- **Do not** add `www-data` to sudoers and **do not** give PHP a setuid helper. Data flows one way only: PHP writes a text file, and root reads and validates it.
- On managed hosting without root, use site-level blocking only and send Section C to the host. Without nginx `geo`, blocking is not absolute.

### C1. Data folder outside the web root
```bash
sudo install -d -o www-data -g www-data -m 0750 /var/lib/casnb-data/example.com
sudo install -d -o root -g root -m 0755 /etc/nginx/casnb /etc/casnb
echo 'geo $casnb_blocked { default 0; }' | sudo tee /etc/nginx/casnb/casnb-geo.conf >/dev/null   # empty, so nginx starts
sudoedit /etc/casnb/allow.list     # one IP/CIDR per line: your static/VPN/office IPs, monitoring. Root-owned.
```
wp-config.php: `define( 'ACG_DATA_DIR', '/var/lib/casnb-data/example.com/' );` (add it to `open_basedir` if `open_basedir` is set).

### C2. nginx (http context): `/etc/nginx/conf.d/casnb.conf`
```nginx
# Behind Cloudflare only (otherwise delete these 3 lines). List: https://www.cloudflare.com/ips/
# set_real_ip_from 173.245.48.0/20;  ...one line per published range (v4 and v6)...
# real_ip_header CF-Connecting-IP;
# real_ip_recursive on;

include /etc/nginx/casnb/casnb-geo.conf;          # root-owned, written by casnb-apply (never the WP data folder)

map $uri $casnb_acme { default 0; ~^/\.well-known/acme-challenge/ 1; }
map "$casnb_blocked$casnb_acme" $casnb_deny { default 0; "10" 1; }
```
Server snippet `/etc/nginx/snippets/casnb-enforce.conf`. Include it in **every** `server{}` block on ports 80 and 443, including `default_server`:
```nginx
if ($casnb_deny) { return 403; }    # server-rewrite phase: runs BEFORE proxy_cache/fastcgi_cache, try_files and static files
location ^~ /wp-content/uploads/country-asn-block- { deny all; }   # only needed if the data folder is still under uploads
```
Proxy to Apache. **Overwrite** both headers; never append client values:
```nginx
proxy_set_header Host              $host;
proxy_set_header X-Real-IP         $remote_addr;
proxy_set_header X-Forwarded-For   $remote_addr;
proxy_set_header X-Forwarded-Proto $scheme;
```
Plugin "IP detection" settings: header **X-Real-IP**, trusted proxies `127.0.0.1/32` and `::1/128`. The "Detected visitor IP" must show your public IP.
Apache: in `/etc/apache2/ports.conf` set `Listen 127.0.0.1:8080` (never `0.0.0.0`). Optionally run `a2enmod remoteip` and add `RemoteIPHeader X-Real-IP` and `RemoteIPInternalProxy 127.0.0.1 ::1`.

**Cached pages:** with the `if` above at `server{}` level, nginx caches, WP Rocket or Super Cache static HTML served by `try_files`, and the uploads folder are all covered. nginx does not cache the 403 (`proxy_cache_valid` defaults to 200/301/302). If a **CDN** caches HTML, put the same country and ASN rule in the CDN WAF, or set the CDN to bypass the cache for HTML.

### C3. Root apply script: `/usr/local/sbin/casnb-apply` (root:root 0750)
```bash
#!/bin/bash
# Pull, validate, render, apply. Never trusts the WP-written file's syntax; only its CIDRs.
set -euo pipefail; umask 077
SRC=${ACG_SRC:-/var/lib/casnb-data/example.com/casnb-blocklist.txt}
ALLOW=/etc/casnb/allow.list; NGX=/etc/nginx/casnb/casnb-geo.conf
FW=${ACG_FW:-nft}            # nft | ipset | none
exec 9>/run/casnb-apply.lock; flock -n 9 || exit 0
W=$(mktemp -d /run/casnb.XXXXXX); trap 'rm -rf "$W"' EXIT
V4='^((25[0-5]|2[0-4][0-9]|1[0-9]{2}|[1-9]?[0-9])\.){3}(25[0-5]|2[0-4][0-9]|1[0-9]{2}|[1-9]?[0-9])/([0-9]|[12][0-9]|3[0-2])$'
V6='^[0-9a-f:]{2,39}/([0-9]|[1-9][0-9]|1[01][0-9]|12[0-8])$'

# 1. read with www-data rights (defeats symlink/TOCTOU), size cap, completeness trailer
setpriv --reuid=www-data --regid=www-data --clear-groups -- head -c 209715200 -- "$SRC" > "$W/in"
grep -q '^# END ' "$W/in" || { echo "casnb: incomplete list, keeping current rules"; exit 1; }
grep -Ev '^(#|$)' "$W/in" > "$W/body" || true
BAD=$(grep -Evc -e "$V4" -e "$V6" "$W/body" || true)
[ "$BAD" -eq 0 ] || { echo "casnb: $BAD invalid lines (not logged), keeping current rules"; exit 1; }
grep -Eqx '0\.0\.0\.0/0|::/0' "$W/body" && { echo "casnb: refusing whole-internet block"; exit 1; }
grep -E "$V4" "$W/body" > "$W/b4" || true; grep -E "$V6" "$W/body" > "$W/b6" || true

# 2. root-side allow list = /etc/casnb/allow.list + this host's own addresses (independent of PHP)
{ grep -Ev '^(#|$)' "$ALLOW" 2>/dev/null | awk '{print $1}'
  ip -o addr show | awk '{print $4}'; } | sed -E 's#^([0-9.]+)$#\1/32#; s#^([0-9a-f:]+)$#\1/128#' > "$W/al"
grep -E "$V4" "$W/al" > "$W/a4" || true; grep -E "$V6" "$W/al" > "$W/a6" || true

# 3. nginx geo (longest prefix wins, so "allow 0" overrides a covering block), test, rollback
{ echo 'geo $casnb_blocked {'; echo '    default 0;'
  sed 's/.*/    & 1;/' "$W/b4" "$W/b6"; sed 's/.*/    & 0;/' "$W/a4" "$W/a6"; echo '}'; } > "$W/geo"
cp -p "$NGX" "$W/geo.bak"; install -m 0644 -o root -g root "$W/geo" "$NGX"
if nginx -t -q; then systemctl reload nginx; else cp -p "$W/geo.bak" "$NGX"; echo "casnb: nginx -t failed, rolled back"; exit 1; fi

# 4. firewall: ports 80/443 TCP + 443 UDP (HTTP/3) only; SSH is never touched
case "$FW" in
nft)
  { echo 'table inet casnb {}'; echo 'delete table inet casnb'
    echo 'table inet casnb {'
    for s in a4:ipv4_addr a6:ipv6_addr b4:ipv4_addr b6:ipv6_addr; do n=${s%%:*}; t=${s#*:}
      echo " set $n { type $t; flags interval; auto-merge;"
      [ -s "$W/$n" ] && { printf '  elements = { '; paste -sd, "$W/$n"; echo ' }'; }
      echo ' }'; done
    echo ' chain input { type filter hook input priority filter - 10; policy accept;'
    echo '  ip saddr @a4 return'; echo '  ip6 saddr @a6 return'
    echo '  meta l4proto { tcp, udp } th dport { 80, 443 } ip saddr @b4 drop'
    echo '  meta l4proto { tcp, udp } th dport { 80, 443 } ip6 saddr @b6 drop'
    echo ' }'; echo '}'; } > "$W/casnb.nft"
  nft -c -f "$W/casnb.nft" && nft -f "$W/casnb.nft" ;;          # one atomic transaction
ipset)
  { for v in 4 6; do f=inet; [ $v = 6 ] && f=inet6
      for k in block allow; do s=casnb_$k$v; src=$W/${k:0:1}$v
        echo "create $s hash:net family $f hashsize 4096 maxelem 4194304 -exist"
        echo "create ${s}_t hash:net family $f hashsize 4096 maxelem 4194304 -exist"
        echo "flush ${s}_t"; sed "s/^/add ${s}_t /" "$src"
        echo "swap ${s}_t $s"; echo "destroy ${s}_t"; done; done; } > "$W/restore"
  ipset restore -file "$W/restore" || { for s in casnb_block4_t casnb_allow4_t casnb_block6_t casnb_allow6_t; do ipset destroy $s 2>/dev/null || true; done; exit 1; }
  for v in 4 6; do ipt=iptables; [ $v = 6 ] && ipt=ip6tables
    $ipt -w -N ACG 2>/dev/null || true; $ipt -w -F ACG
    $ipt -w -A ACG -m set --match-set casnb_allow$v src -j RETURN
    $ipt -w -A ACG -p tcp -m multiport --dports 80,443 -m set --match-set casnb_block$v src -j DROP
    $ipt -w -A ACG -p udp --dport 443 -m set --match-set casnb_block$v src -j DROP
    $ipt -w -C INPUT -j ACG 2>/dev/null || $ipt -w -I INPUT 1 -j ACG    # idempotent; re-asserted every run
  done ;;
none) ;;
esac
echo "casnb: applied $(wc -l < "$W/b4") v4 / $(wc -l < "$W/b6") v6 networks"
```
Notes on the planned `casnb-apply-ipset.sh`:
- Do **not** feed the plugin's `casnb-ipset.restore` file to `ipset restore`. Extract the CIDRs and generate the commands yourself, as above.
- Never log rejected lines; they could contain file content read through a symlink.
- An error before `swap` leaves the live set untouched.

**nftables or ipset/iptables on Ubuntu 24.04:**
- `iptables` on 24.04 is `iptables-nft`. `ipset` plus `-m set` still works (`apt install ipset`).
- The **native nft table is recommended**: one atomic transaction, interval sets, no extra package.
- The native table coexists with **ufw**. ufw manages only its own `ip`/`ip6 filter` chains, and a `drop` in any base chain is final, so `ufw reload` does not touch `table inet casnb`.
- With the ipset variant, the timer re-inserts the `INPUT` jump idempotently, so even an unusual ufw reload is repaired within 15 minutes.
- Do not use `netfilter-persistent` together with ufw. The service rebuilds everything at boot.
- **Docker:** published ports bypass `INPUT`. Add the same match in `DOCKER-USER`, or add an nft `forward` hook chain.
- **CDN in front:** set `ACG_FW=none`, because source IPs are CDN edges.
- **Allow-only country mode:** consider removing 80 from the firewall rule, because Let's Encrypt HTTP-01 is validated from several regions. nginx already exempts `/.well-known/acme-challenge/`.

### C4. systemd units
`/etc/systemd/system/casnb-apply.service`
```ini
[Unit]
Description=Country & ASN Block: validate and apply block list
After=network-online.target nginx.service ufw.service docker.service
Wants=network-online.target

[Service]
Type=oneshot
Environment=ACG_SRC=/var/lib/casnb-data/example.com/casnb-blocklist.txt
Environment=ACG_FW=nft
ExecStart=/usr/local/sbin/casnb-apply
Nice=10
IOSchedulingClass=idle
PrivateTmp=yes
ProtectHome=yes
ProtectSystem=full
ReadWritePaths=/etc/nginx/casnb /run
NoNewPrivileges=yes
```
`/etc/systemd/system/casnb-apply.timer`
```ini
[Unit]
Description=Re-apply Country & ASN Block block list

[Timer]
OnBootSec=1min
OnUnitActiveSec=15min
RandomizedDelaySec=60
Persistent=true

[Install]
WantedBy=timers.target
```
Optional `/etc/systemd/system/casnb-apply.path` (applies right after a regeneration):
```ini
[Path]
PathChanged=/var/lib/casnb-data/example.com/casnb-blocklist.txt
Unit=casnb-apply.service
[Install]
WantedBy=multi-user.target
```
Enable and check:
```bash
sudo install -m 0750 casnb-apply /usr/local/sbin/casnb-apply
sudo systemctl daemon-reload && sudo systemctl enable --now casnb-apply.timer   # and casnb-apply.path if wanted
sudo systemctl start casnb-apply.service && journalctl -u casnb-apply -n 20
sudo nft list table inet casnb | head        # or: sudo ipset list -t ; sudo iptables -S ACG
curl -sI -H 'X-Real-IP: 127.0.0.1' https://example.com/ | head -1   # spoof test (C1): must not change anything
```

### C5. Emergency recovery (print this on the Server tab)
```bash
sudo systemctl disable --now casnb-apply.timer casnb-apply.path
sudo nft delete table inet casnb            # or: iptables -D INPUT -j ACG; ip6tables -D INPUT -j ACG; ipset flush
echo 'geo $casnb_blocked { default 0; }' | sudo tee /etc/nginx/casnb/casnb-geo.conf && sudo nginx -t && sudo systemctl reload nginx
# site level: define( 'ACG_DISABLE', true ); in wp-config.php
```

---

## (D) Lock-out risk checklist

| # | Risk | Status in 1.0.0 | Action |
|---|---|---|---|
| 1 | Server's own IPv4/IPv6 blocked (cron/loopback) | **Partial.** Behind nginx `SERVER_ADDR` = 127.0.0.1; public IPs come only from DNS, which is wrong behind a CDN (M8). | Root script adds `ip -o addr` addresses; add a manual "server IPs" field. |
| 2 | Private and loopback ranges | OK (`Ip_Utils::private_ranges`, subtracted from server rules). But this same allowance is what C1 abuses. | Fix C1; keep the ranges. |
| 3 | Admin's current IP at save time | OK for save and import (`guard_current_admin`). **Missing** for remove-items and `wp casnb enable` (M7). | Guard every write path. |
| 4 | Admin's IP changes later (dynamic, mobile, IPv6 privacy) | Site level: OK when logged in (cookie bypass), but **blocked at the login page** if the new IP's ASN or country is blocked. Server level: **locked out** (H3). | Static or VPN IP in `/etc/casnb/allow.list`; IPv6 stored as /64; regenerate on a new sighting. |
| 5 | Admin's country | Protected (manual + auto). By design ASN rules still apply. Auto-protection also weakens blocking (M5). | Confirm prompt; make it visible. |
| 6 | Admin's ISP or VPN ASN blocked | **Lock-out by design** at server level; site level saved only by an existing session. | Warn on save when the current admin's ASN is in `blocked_asns`, and require an allow-list entry first. |
| 7 | CDN or reverse proxy ASN blocked (e.g. AS13335) | **Not handled.** Whole-site outage at ipset or nginx level (H3e). | Refuse ASNs or countries that contain `trusted_proxies`; `ACG_FW=none` behind a CDN. |
| 8 | Wrong IP header or proxy config | Diagnostics panel exists, but `auto` + spoof = everyone allowed (C1). The reverse also matters: a bad config makes everyone resolve to 127.0.0.1, so nothing is blocked. | Explicit header; refuse to enable while the resolved IP is private behind a trusted proxy. |
| 9 | SSH | Never filtered if ports are limited to 80/443 (the plan's default). | Keep it hard-coded; never offer "all ports". |
| 10 | TLS renewal (Let's Encrypt HTTP-01) | **Not handled.** Allow-only mode blocks validators (H3d). | nginx ACME exemption; no firewall on 80, or use DNS-01. |
| 11 | Plugin deleted or deactivated | Deactivate: server rules stay active (L8). Delete: nginx include breaks **all sites** on reload (L8/H1). | Root-owned copy (C3); show notices. |
| 12 | Broken or empty database | Fails open (I6), so no lock-out. | Email the admin. |
| 13 | Corrupt or truncated generated file | nginx reload fails, or ipset gets a partial set (L3). | `# END` trailer, `nginx -t` with rollback, swap only after a full restore (C3). |
| 14 | Emergency switches | `ACG_DISABLE`, `wp casnb disable/allow`, renaming the folder: site level only. | Print the C5 server-level recovery commands in the UI. |
| 15 | Multisite sub-site admin changes proxy or server rules | Possible (L9). | `manage_network_options`. |
