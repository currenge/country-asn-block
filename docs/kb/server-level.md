# Server-level blocking (nginx, Apache, nftables, ipset)

## Why
Site-level blocking runs inside WordPress. Page caches (`advanced-cache.php`, nginx FastCGI cache, Varnish, CDNs), static files and uploads are served without WordPress, so they are not covered. Server-level rules run in nginx or in the kernel firewall, before any of that: **this is the only absolute block**.

## Security model
- WordPress (www-data) only writes **a plain list of CIDRs**: `casnb-blocklist.txt` in the data folder, ending with `# END <v4> <v6>`.
- The root script **`casnb-apply`** (server kit) reads the list **with www-data rights** (a symlink to a root file fails), rejects any line that is not a valid IPv4/IPv6 CIDR, refuses `0.0.0.0/0` and `::/0`, and adds its own allow list: `/etc/casnb/allow.list`, every address of the host (`ip addr`) and loopback.
- It renders **root-owned** files: `/etc/nginx/casnb/casnb-geo.conf` (and optionally `/etc/apache2/casnb/casnb-require.conf`), runs `nginx -t` / `apachectl configtest`, reloads, and **rolls back** on failure.
- Firewall: one atomic nftables transaction (`table inet casnb`) or ipset swap + iptables chain `CASNB`. Only TCP 80/443 and UDP 443. **SSH is never touched.**
- PHP never gets sudo. Deleting the plugin never breaks nginx (the included file is root-owned and stays).

## One-time setup (Ubuntu 22.04 / 24.04)
Get the server kit files from the **Server level** tab (Download buttons) or from `server/` in the GitHub source. Then, as a sudo user:
```bash
sudo install -m 0750 -o root -g root casnb-apply.sh /usr/local/sbin/casnb-apply
sudo install -d -m 0755 /etc/casnb /etc/nginx/casnb
sudo install -m 0644 allow.list.example /etc/casnb/allow.list      # add your office / VPN IPs
echo 'geo $casnb_blocked { default 0; }' | sudo tee /etc/nginx/casnb/casnb-geo.conf
sudo cp casnb-http.conf /etc/nginx/conf.d/casnb.conf
sudo cp casnb-enforce.conf /etc/nginx/snippets/casnb-enforce.conf
# add "include snippets/casnb-enforce.conf;" to EVERY server {} on 80 and 443, including default_server
sudo nginx -t && sudo systemctl reload nginx
sudo cp casnb-apply.service casnb-apply.timer casnb-apply.path /etc/systemd/system/
sudo systemctl edit casnb-apply.service   # [Service] Environment=CASNB_SRC=/path/shown/on/the/Server/level/tab
sudo systemctl edit casnb-apply.path      # [Path] PathChanged=/same/path
sudo systemctl daemon-reload
sudo systemctl enable --now casnb-apply.timer casnb-apply.path
sudo systemctl start casnb-apply.service && journalctl -u casnb-apply -n 20
```
In WordPress: **Server level → Generate now** (and turn on "Re-generate automatically").

## Options (systemd Environment=)
| Variable | Values | Default |
|---|---|---|
| `CASNB_SRC` | path of casnb-blocklist.txt | (required) |
| `CASNB_FW` | `nft` · `ipset` · `none` | `nft` (use `none` behind a CDN) |
| `CASNB_NGINX` | `auto` · `yes` · `no` | `auto` (if nginx is installed) |
| `CASNB_APACHE` | `yes` · `no` | `no` (Apache facing the internet without nginx) |
| `CASNB_READ_AS` | user that owns the WordPress files | `www-data` |
| `CASNB_ALLOW_WIDE` | `1` | not set (`1` allows ranges wider than /8 or /16, needed for allow-only country mode) |

All of them go into the same `systemctl edit casnb-apply.service` drop-in, each on its own `Environment=` line under `[Service]`. Check what the server uses with `systemctl show casnb-apply.service -p Environment`.

## After the data folder moved (1.2.3+, completed in 1.2.5)
An update from 1.2.2 or older moves the data folder, but systemd keeps reading the list at the old path. The plugin writes every list to the old path too and shows a red notice with three steps. In step 1 change **only** the `CASNB_SRC` line and keep every other line (for example `CASNB_FW=none`). Then tick "I ran the three steps on the server" and click "I updated the server"; the click is refused while the receipt `casnb-applied.txt` shows the old path. A receipt from the old path after the click gives a red notice on every admin page with "Keep writing to the old path". Sites that moved under 1.2.3 are detected by 1.2.5 and get the current list on the old path at once. Why this matters: your protected IPs (administrators, allow list, this server) reach the firewall only through this list.

## Cached pages
The `if ($casnb_deny)` in the server block runs in nginx's rewrite phase: before `proxy_cache`, `fastcgi_cache`, `try_files` and static files. nginx does not cache the 403. If a CDN caches HTML, add the rule in the CDN WAF too.

## Let's Encrypt
`/.well-known/acme-challenge/` is exempt in nginx (map in casnb-http.conf). The firewall backend does not know URLs: in allow-only mode keep `CASNB_FW=none` or use DNS-01.

## Docker / ufw
- nft table `inet casnb` coexists with ufw (ufw only manages its own chains).
- Docker published ports bypass INPUT: add the same match to `DOCKER-USER` if you need it.

## Check and recovery
```bash
sudo nft list table inet casnb | head        # or: sudo ipset list -t ; sudo iptables -S CASNB
grep -c ' 1;' /etc/nginx/casnb/casnb-geo.conf
curl -sI -H 'X-Real-IP: 127.0.0.1' https://example.com/ | head -1   # spoof test: must not change anything
# remove everything
sudo systemctl disable --now casnb-apply.timer casnb-apply.path
sudo casnb-apply --remove
```

## Tested (2026-12-09, Ubuntu 24.04 userland, nginx 1.24, Apache 2.4.58)
nginx geo map with 162,450 IPv4 + 101,441 IPv6 networks loads and blocks before Apache (blocked requests never reached Apache); ACME path exempt; nft and ipset backends applied in < 3 s; tampered lists (symlink to /etc/shadow, injected nginx directive, 0.0.0.0/0) were refused; `--remove` restored access. See ../QA-REPORT.md.
