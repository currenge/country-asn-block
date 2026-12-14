# Server check and existing-blocks report (1.2.0)

Code: `includes/class-server-check.php`. Tab: **Server check**.

## Design

- PHP never runs shell commands. The admin copies a command (`sudo bash <<'CASNB_SCRIPT_END'` … `CASNB_SCRIPT_END`, the readable script as a here-document; no base64 since 1.2.2), pastes it into an SSH window and pastes the answer back. The readable script is shown next to the line ("Show exactly what this command runs").
- Step 1 (`STEP1` nowdoc) is read only and prints `key=value` lines between `=== CASNB CHECK 1 BEGIN ===` and `=== CASNB CHECK 1 END ===`.
- `parse()` keeps only lines between the markers that match `^[a-z0-9_.-]{2,40}=`, max 300 values per key, each sanitised and cut to 300 characters. Stored in the non-autoloaded option `casnb_server_check`.
- `analyse()` returns advice items (level ok/info/warn/bad, title, text, optional action):
  - nginx + Apache → X-Real-IP from 127.0.0.1 (button `check_apply`);
  - Cloudflare handled by nginx (real_ip_header CF-Connecting-IP or Cloudflare ranges in set_real_ip_from) → names ranges missing from nginx, recommends X-Real-IP + `cf_refresh`;
  - other firewalls (ufw, firewalld, CSF, fail2ban, Imunify360, Plesk);
  - backend: ipset with CSF or legacy-only iptables, otherwise nft, otherwise none.
  - Without systemd (containers) installed binaries count as running.
- `paths()` decides where the report goes: `dirname(docroot) . '/casnb-reports'`. If that folder is inside any web root seen in the answer (nginx `root`, Apache `DocumentRoot`) or the parent is `/`, it falls back to `/var/lib/casnb-reports`.
- Step 2 (`STEP2`) writes `server-blocks-YYYY-MM-DD_HH-MM.csv` (mode 0640, group = web server user) with columns `source, where, action, address_or_rule, details`. Every cell is CSV-quoted and formula-neutralised. Sources: nftables rules and sets, iptables-save / ip6tables-save (nft and legacy), ipset (members listed up to 2,000 per set), ufw, firewalld rich rules and drop/block zones, CSF deny files, fail2ban jails, Imunify360 blacklist, Plesk ip_ban, blackhole/unreachable/prohibit routes, ip rules, /etc/hosts.deny, nginx `deny`/`return 444`/`geo`, Apache `Require not ip`/`Deny from`, `.htaccess` up to 3 levels under the docroot, XDP programs.
- `reports()` lists matching files only if `open_basedir` allows the folder; `handle_report()` streams a file whose name matches `REPORT_RE` and is in that list.

## Values put into the scripts

Only `docroot` (from `$_SERVER['DOCUMENT_ROOT']`, realpath, or the pasted answer), the report folder and the web-server user. Single quotes are removed and the user name must match `^[a-z_][a-z0-9_.-]{0,31}$`, otherwise `www-data` is used. The values are placed inside single quotes in the script.

## QA (2026-12-09)

Run for real on Ubuntu 24.04 (nginx 1.24 → Apache 2.4.58): step 1 answer parsed, advice correct (nginx in front of Apache, nft). Step 2 with sample rules in nftables, iptables-legacy, ipset, a blackhole route, hosts.deny and nginx: all rows present; the file was listed and downloaded from wp-admin.
