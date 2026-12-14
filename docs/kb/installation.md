# Installation and first run

## Requirements
- WordPress 6.4 or later (tested up to 7.2), PHP 8.3 or later (tested on 8.3.6, 8.4.28, 8.5.13 and 8.6.0).
- PHP extensions: `zlib` (to unpack .gz downloads). Nothing else; no GMP, BCMath, Phar or mbstring needed.
- Outbound HTTPS from the server to the database provider (or upload the file yourself).

## Install
1. Plugins → Add New Plugin → Upload Plugin → choose `country-asn-block.zip` → Install → Activate.
   (Not the GitHub "Source code" archives: they contain development files.)
2. On activation the plugin creates a private data folder (next to the WordPress folder, outside the web root when the server allows it; otherwise `wp-content/uploads/country-asn-block-<random>/`), detects the server's own IPs, schedules a daily maintenance job and **e-mails you an emergency link**. **Blocking is off. Nothing is downloaded yet.**

## First run: the Setup tab (2 minutes)
The plugin opens on **Setup** until it is finished. Blocking cannot be turned on before all three steps are done.

## First run, details
1. **Country Block → Overview → Download now.** Downloads DB-IP Lite (free, no account): ~10 MB ASN + ~8 MB country.
2. **IP detection** tab: "Detected visitor IP" must be your real public IP. If it shows 127.0.0.1 or 10.x / 172.16-31.x / 192.168.x, your site is behind a proxy: add the proxy's address to "Trusted proxies". Behind Cloudflare choose `CF-Connecting-IP`.
3. **Blocking rules**: pick countries (block mode or allow-only mode) and/or ASNs.
4. **Overview → Turn blocking on.** "Your connection" must say "You are allowed".
5. Test: **Overview → Test an IP address** shows what happens to any IP.

## Recommended on a VPS
```php
// wp-config.php: keep the data folder outside the web root
define( 'CASNB_DATA_DIR', '/var/lib/casnb-data/example.com/' );
```
```bash
sudo install -d -o www-data -g www-data -m 0750 /var/lib/casnb-data/example.com
```
Then open the Database tab and click "Download latest". If `open_basedir` is set, add the folder to it.

## Updating
Update like any plugin. Settings and rules are kept. Server-level files are regenerated automatically if "Re-generate automatically" is on.

Updating from 1.2.2 or older: at the next administrator visit (or the daily job) the site copies its databases once into a data folder of its own and switches to it; the old folder stays unchanged (a staging copy may still use it) and a notice explains it. Since 2.0.0 exactly one copy is made, also when many admin pages open at once. With **Server level** blocking, follow the red notice: the server still reads the block list at the old path until you run the three steps it shows.

## Uninstalling
Deactivate keeps everything. **Delete** removes settings, the cron job and the data folder this site created (the `created-by` line in its `owner.txt`), plus unused copies this site made; a folder another site created, or one made by 1.2.2 or older, is left in place. Server-level configuration you added as root (nginx include, systemd timer, firewall) is not touched: run `sudo casnb-apply --remove` and disable the timer first (see [server-level.md](server-level.md)).
