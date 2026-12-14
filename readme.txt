=== Country & ASN Block ===
Contributors: ziegel
Tags: country block, geoblocking, block country, asn, bot blocker
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.3
Stable tag: 2.0.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Block visitors by country and network (ASN): stop bot clouds, AI scrapers and spam hosts. Emergency login, local IP database, CSV export.

== Description ==

Country & ASN Block stops visitors by **country** or by **network**. A network (ASN, Autonomous System Number) is the company an address belongs to: a hosting company, a cloud such as Amazon, a mobile carrier. Most bots, scrapers and attack tools run in clouds and hosting networks, so blocking a few networks removes most unwanted traffic, while real visitors are not affected.

Lookups happen **on your own server**, in a local database file, in a fraction of a millisecond. **No visitor data is sent to anybody.**

= Use at your own risk =

This plugin is free software, provided "as is", without warranty of any kind, either expressed or implied, including the implied warranties of merchantability and fitness for a particular purpose. You use it at your own risk. The authors and copyright holders are not liable for any damage or loss that results from using it, including loss of data or a failure to work with other software. This follows sections 11 and 12 of the GNU General Public License version 2, which is the binding text. This summary is not legal advice. **Back up first:** a full site backup, a server snapshot on AWS or similar, and a copy on your own computer (see Installation).

= All features =

**Blocking**

* Block selected countries, or allow ONLY selected countries. Countries are matched by their two-letter ISO 3166-1 alpha-2 code (IL, US, DE…), which is what the IP databases return.
* Block networks (ASNs). Type them in any form: `13335`, `AS13335`, `as13335`, `ASN 13335`, or paste a whole list; every number is found automatically.
* Find a network by company name, or by any IP address.
* Ready-made lists: large cloud and hosting providers (block); search engines and social networks (always allow).
* Always-allow networks, an allow list of IP addresses, and a list of blocked IP ranges.
* Scope: the whole site, or only login, XML-RPC, the REST API and the admin area.
* SSL certificate checks (Let's Encrypt, ZeroSSL, Sectigo, DigiCert) are never blocked, so certificates keep renewing.
* Pause blocking for 1, 6 or 24 hours without deactivating the plugin.
* Block page in your site language (English, Hebrew, Arabic, Russian, French, German, Spanish, or your own text), right-to-left where needed. It says only that access is blocked: no IP address, no reference, no credit (each block's reference is in the server's error log for you), with an optional contact address.
* Counter of blocked requests per day, country and network (no IP addresses stored).
* One clear line per blocked request in the PHP / Apache error log, for example: `Country & ASN Block: blocked 5.9.0.1 - reason: blocked network (ASN rule) - country DE (Germany) - network AS24940 (Hetzner Online GmbH) - ref CAB-…`. Written in the log's message part only; never in the referer or user-agent fields.

**You cannot lock yourself out by accident**

* 3-step setup wizard; blocking cannot start before your IP detection is confirmed, a database is installed and the data credit is chosen.
* Trial mode: rule changes undo themselves after 10 minutes unless you confirm them from your browser.
* **Emergency login**: a secret link opens a sign-in page even from a blocked country; one backup code or a 6-digit code e-mailed to your verified address lets your device through for 24 hours, then you log in as usual. See the FAQ.
* One-click emergency link (last resort, Copy and Refresh in the panel): with a code it pauses blocking for 60 minutes.
* This server's addresses (all ever seen) are always allowed; your IP, local networks and your country are protected, visibly. The allow list refuses ranges that would switch blocking off.
* `define( 'CASNB_DISABLE', true );` and `wp casnb disable` for people with server access.

**Lists and downloads**

* Table of everything in your rules with the date each entry was added, the ASN number or country code, and the network or country name. Newest first; click a column title to sort up or down; 10 rows visible, the rest by scrolling; search and removal.
* CSV download buttons right next to the table; in Chrome and Edge a "Save as" window lets you choose the folder.
* One-click CSV tables: blocked ASNs (`BLOCKED ASN NUMBER`, `BLOCKED ASN NAME`), blocked countries (`BLOCKED COUNTRIES ISO`, `BLOCKED COUNTRIES COUNTRY`), only-allowed countries (`ONLY ALLOWED COUNTRIES ISO`, `ONLY ALLOWED COUNTRIES COUNTRY`).
* Full export (CSV, JSON backup) and import.
* ISO 3166-1 country list (JSON) with an "Update country list" button that never breaks the list in use.

**Database**

* Free databases: DB-IP Lite (default, no account), IPtoASN (public domain, daily), IPinfo Lite (free token) or MaxMind GeoLite2 (free key), or your own MMDB files.
* Downloaded only after you click; then updated automatically every day. Mirror downloads are verified with SHA-256 checksums, and every new file must pass plausibility checks before it replaces a working one.
* Clear report when an update fails: date, reason, last success, and for MaxMind the date on which the data will be removed.
* Upload your own MMDB in small pieces (PHP upload limits do not matter), by SFTP, or with WP-CLI.

**Servers, proxies and Cloudflare**

* Works behind nginx in front of Apache, load balancers and Cloudflare. You choose the one header your proxy sets; faked or private addresses are never believed.
* Cloudflare's 22 published ranges built in, refreshed from Cloudflare on activation and daily. A refresh can only add ranges; it never removes or resets anything.
* Server check: copy one read-only command, paste the answer back, and the plugin explains your server in plain words and sets itself up to match.
* Report of every block that already exists on the server (nftables, iptables, ipset, ufw, firewalld, CSF, fail2ban, Imunify360, Plesk, nginx, Apache, .htaccess…) as a CSV file stored one level above the web root.
* Optional server-level blocking: a root script you install yourself applies the list to nginx, Apache, nftables or ipset, with test and rollback. Only incoming web ports are filtered.

**Everything else**

* Messages tab: news and reminders from the developer, bundled with each version, plus an optional weekly feed.
* Own menu item right under Dashboard.
* WP-CLI: `wp casnb status|update-db|import-db|lookup|server-rules|allow|enable|disable|rescue-link`.
* Developer hooks: `casnb_should_block`, `casnb_blocked`, `casnb_database_synced`, `casnb_settings_updated`.

= What is blocked, and what is not =

Only **incoming** visits are blocked. Everything your server starts itself is **outgoing** and keeps working whatever you block: WordPress, plugin and theme updates, Ubuntu / Apache / nginx / PHP / Plesk package updates, and sending e-mail.

Some features need other services to come **in** to your site. Blocking their country or network can break them. Checked on 2026-12-09; networks and countries change and may be incomplete or wrong for your server:

* Let's Encrypt certificate checks: ISRG data centres (ASN not published) and Amazon AWS AS16509, from the USA, Sweden, Singapore and more. Keep "Never block SSL certificate checks" on.
* ZeroSSL / Sectigo / DigiCert checks: several clouds, no published list.
* Jetpack, WordPress.com, Akismet: AS2635 (Automattic), USA.
* PayPal (AS17012) and Stripe (on Amazon AS16509) payment confirmations, USA.
* Google and Gemini: AS15169. Bing and Copilot: AS8075 (Microsoft). Apple: AS714. Yandex: AS13238.
* Link previews: Meta AS32934 (Facebook, Instagram, WhatsApp), LinkedIn AS14413, X / Twitter AS13414.
* AI assistants: ChatGPT bots on Microsoft Azure AS8075 (OpenAI publishes exact ranges), Claude bots (Anthropic publishes its ranges at claude.com/crawling/bots.json), Perplexity (published ranges, mostly AS16509), Grok / xAI (no official list; AS63179 reported).
* Uptime monitors, backup services and external cron: usually Amazon, Google, Hetzner or DigitalOcean.

To let one of them through while blocking stays on: add its network to "Always allow these ASNs", add its addresses to the allow list, or pause blocking for a few hours. The Help tab inside the plugin has the full table.

= How rules are applied =

The first match decides:

1. Emergency link, paused blocking and SSL certificate checks: never blocked.
2. Allow list, server addresses, private networks and the addresses administrators logged in from: allowed.
3. Always-allowed networks: allowed.
4. Blocked IP ranges: blocked.
5. Blocked networks: blocked (also in protected countries).
6. Protected countries: allowed.
7. Country rules. In "allow only" mode, a visitor whose country is unknown is blocked.
8. Visitors not in the database: as you choose (allowed by default).

= Several databases, and IPv6 =

The plugin always asks the main database first. You can keep up to 3 extra databases next to it and choose how they work together: **Fill gaps** (default: an unknown network or country is taken from the next database), **Main database only**, or **Strict** (block when ANY installed database matches a block rule). The "Test an IP address" tool shows the ASN and country of every installed database side by side, so an outdated database is easy to spot. Server-level rules use the main database.

IPv6 is fully supported (visitors, allow list, ranges, test tool, server rules). Tested with real DB-IP Lite and IPtoASN files and the MaxMind GeoLite2 test files.

= Data credits =

* IP Geolocation by [DB-IP](https://db-ip.com) (DB-IP Lite, CC BY 4.0). **DB-IP Lite is the default database.**
* IPtoASN data by [iptoasn.com](https://iptoasn.com/) (PDDL 1.0, public domain), through the [ip-location-db](https://github.com/sapics/ip-location-db) mirror. The second free choice; no credit required.
* IP address data powered by [IPinfo](https://ipinfo.io) (IPinfo Lite, CC BY-SA 4.0), only if you choose it.
* This product includes GeoLite Data created by MaxMind, available from [https://www.maxmind.com](https://www.maxmind.com), only if you choose it.

The credit of the database in use is shown at the top of the plugin page. **A credit on your public site is required by the database licenses**, and you choose where it appears: in a small line at the bottom of every page, or by yourself with the shortcode `[casnb_credit]` on a public page such as your privacy page. The credit in the admin area, the README and this page alone is not enough, because it does not credit your website's use of the data. (General information, not legal advice.)

= Tested with =

**PHP: requires 8.3, tested up to 8.6** — every test ran on PHP 8.3.6, 8.4.28, 8.5.13 and 8.6.0 (PHP 8.6.0 is the stable release of 19 November 2026). WordPress 7.2 (the current release, 8 December 2026) on Ubuntu 24.04 with nginx in front of Apache. The official Plugin Check tool (version 2.2.0) reported no errors and no warnings, including the "new plugin" and security checks.

== Installation ==

**Back up first, before you activate the plugin.** Make a full backup of your WordPress installation (all files and the database). If your site runs on a cloud server (for example AWS EC2 or Lightsail), also take a snapshot of the server or its disk. If you can, keep a copy of the backup on your own computer too, so you still have it when the server or the hosting account cannot be reached. A wrong blocking rule can lock out visitors or you; a backup takes you back to a working site.

1. In WordPress go to Plugins → Add New Plugin, search for "Country & ASN Block", install and activate it. Blocking stays **off**.
2. Open **Country Block → Setup** and follow the steps: confirm your IP address, download the free database, choose where the data credit appears on your public site.
3. Open **Country Block → Emergency login**: verify your e-mail address, save your secret link and your backup codes.
4. Open **Blocking rules**, choose countries and networks, turn blocking on and save.
5. Browse your site and click **Keep the new rules** within 10 minutes.
6. Optional: **Server check** (read-only commands for SSH) and **Server level** for nginx / Apache / firewall rules.

The full manual in plain English is on GitHub: https://github.com/currenge/country-asn-block/blob/main/docs/MANUAL.md (it is not inside the plugin ZIP, to leave room under WordPress.org's 10 MB limit for the two complete IP databases).

== Frequently Asked Questions ==

= What is an ASN? =

An ASN (Autonomous System Number) is the number of a network on the internet. Every internet provider, hosting company, cloud and large company has one, and all of its IP addresses belong to it: AS15169 is Google, AS24940 is Hetzner (a hosting company), AS8551 is Bezeq International (an Israeli internet provider). Blocking an ASN blocks every address of that network, in every country.

= How do I find the ASN of an IP address? =

* In the plugin: Overview, "Test an IP address": type the address and click Test. The row ASN shows the number and the name (8.8.8.8 is AS15169 Google LLC, screenshot 6). On Blocking rules, "or find the ASN of an IP" does the same and adds the network in one click.
* On the web: open https://ipinfo.io/ followed by the address, for example https://ipinfo.io/8.8.8.8. The row "ASN" shows AS15169 Google LLC, and its "ASN Type" (Hosting, ISP, Business, Education) helps you decide whether it is safe to block.
* Your own network is shown on Overview, "Your connection".
* The attacker's address is in your host's access log, a security plugin's log, or the plugin's error-log line for each blocked request (with the address and a reference).

= Which networks (ASN) are safe to block, and which are not? =

* Safer: hosting and cloud companies that you do not use and that no service you need runs on (ipinfo "ASN Type: Hosting"). Most attacks and bad bots come from rented servers; people do not browse from them.
* Careful: big clouds (Amazon AWS, Microsoft Azure, Google Cloud). Payment webhooks, uptime monitors, link previews and some search and AI crawlers run there. Add the ones you need to "Always allow these ASNs" first.
* Do not block: search engines and legitimate AI crawlers (Google AS15169, Microsoft AS8075, Apple AS714, Yandex AS13238), unless you want to disappear from them. The ready-made "Search engines (always allow)" list protects them.
* Riskier: internet providers for people (home, mobile, office; ipinfo "ASN Type: ISP"). You block real people, maybe your customers or yourself. Block a whole provider only when an attack clearly comes from it.

= Which countries are safe to block, and which are not? =

* Safer: far-away countries from which you have no visitors, customers, staff or suppliers, and from which no service you need comes. Look at your analytics first.
* Careful: a country is also home to services your site needs: search engines and legitimate AI crawlers, payment and SSL checks, CDNs and the update services of server components. For example, blocking Russia also blocks the Yandex search crawler; blocking the USA blocks most clouds, Google, Microsoft and most payment providers. Connections your own server starts (WordPress, plugin and system updates, e-mail) are never blocked; services that call into your site are.
* Riskier: your own country, your customers' countries and the USA. Your own country is added to "Protected countries" when you save country rules, so it is never blocked as a country.
* Prefer "Block the selected countries" to "Allow ONLY the selected countries", which blocks the whole world except your list, including search engines and payment callbacks.

= How do I block one country? =

Blocking rules: type the country's name in the search box, tick it, tick "Turn on blocking for this site", click "Save changes". Within 10 minutes check your site in another tab and click "Everything works: keep the new rules" (screenshots 2 and 3). If you do not click, the previous rules come back by themselves.

= How do I block the network an attack comes from? =

Blocking rules: paste the attacker's IP address in "or find the ASN of an IP" and click "Look up & add", or type the number (24940, AS24940 or ASN 24940) under "Blocked ASNs". Then "Save changes" and confirm within 10 minutes. Check first that it is not an internet provider of real people (see above).

= How do I block one IP address or range? =

Blocking rules, "Blocked IP ranges": one address or range per line, for example 203.0.113.7 or 203.0.113.0/24. Text after # is a note.

= How do I check what happens to an address? =

Overview, "Test an IP address": you see the network, the country and what your rules would do with it. Nothing is changed.

= Can I block only the login page and the admin area? =

Yes. Blocking rules, "Where to block": "Only login, XML-RPC, the REST API and the admin area". It stops password-guessing bots and keeps the site public.

= How do I stop blocking for a while? =

Overview: "Pause 1 hour", "Pause 6 hours" or "Pause 24 hours". The rules are kept; nothing is blocked until the pause ends.

= A visitor says he is blocked by mistake. What do I do? =

Ask for his IP address (any "what is my IP" website shows it) and type it in Overview, "Test an IP address": you see the country, the network and the rule. Then add his address to the allow list (Lock-out safety) or his network to "Always allow these ASNs". The block page itself shows no address and no reference.

= What mistakes should I avoid? =

1. No backup. Back up the files and the database first.
2. Confirming an address that is not yours on Setup step 1 (compare with a "what is my IP" website).
3. Blocking before emergency login is ready (secret link and backup codes, kept outside this site).
4. Clicking "keep the new rules" without checking the site in another tab.
5. Blocking your own internet provider or country, a big cloud a needed service uses, or search engines.
6. "Allow ONLY" mode without the search-engine and payment networks in "Always allow".
7. Blocking a country you travel to (take the secret link with you).

= Why are the flags small pictures and not emoji? =

Windows does not draw flag emoji; it shows two letters. The plugin has its own flag picture for every one of the 250 countries in its list (one small image file), so flags look the same in every browser and system.

= Are administrators blocked? =

Logged-in administrators are not blocked (the default), and the address you confirmed in Setup is on the allow list. Everyone else, including you when logged out, is checked.

= Where is the full guide with pictures? =

In the README on GitHub (github.com/currenge/country-asn-block): every screen and every step, with a picture, tested with a first-time user.

= I locked myself out. What now? =

1. If you changed rules less than 10 minutes ago, wait: unconfirmed changes undo themselves.
2. Open your **secret emergency login link** and use a backup code or a code e-mailed to your verified address. Your device (or, when the site cannot detect visitor addresses, this browser) is let through for 24 hours and you log in as usual.
3. No link at hand? Try to reach the login page from another network through a VPN, for example the free one built into the Opera browser (a third-party product, not connected to this plugin), with a location in a country you do not block. Three limits: it works only if the VPN server's country and network are not blocked by your own rules; it does not help when the lock-out comes from broken IP detection or from server-level blocking; Opera's VPN covers only browsing inside Opera.
4. Last resort: the one-click emergency link (if you asked for one) with a backup code or an e-mailed code pauses blocking for 60 minutes.
5. With server access: add `define( 'CASNB_DISABLE', true );` to wp-config.php, run `wp casnb disable`, or rename the plugin folder. For server-level rules run `sudo casnb-apply --remove`.

After logging in through a VPN, the plugin remembers that address as an administrator address for 7 days (anyone using the same VPN address is let through too). Fix your rules, then remove that address under **Lock-out safety → Administrator IPs allowed automatically** (button **Remove**) so the plugin forgets it.

= How do I set up and use emergency login? =

Set it up right after installing, before you block anything: **Country Block → Emergency login**.

1. Verify your e-mail address: type it, click **Send a confirmation code**, type the 6-digit code (valid 10 minutes), click **Verify**.
2. Click **Create my secret link** and save the link: it stays on that tab with a **Copy** button (administrators only, stored encrypted) and is never e-mailed; **Refresh link** replaces it.
3. Click **Create my backup codes** and download, print or copy the 10 codes (shown once).

If a rule ever blocks you: open the secret link, then either type your verified e-mail address and click **Send code** and type the 6-digit code, or paste your backup codes (one per line). Your device is let through for 24 hours; click **Continue to the WordPress login** and log in as usual. Every opening of the page, every code request and every sign-in are e-mailed to every user with the Administrator role (one e-mail each; a sign-in also to the verified address), with the IP address, the connection address, the browser and the time. Sign-in codes go only to the last verified address. The notices never contain the link or a code; **Send a test notification** on the Emergency login tab checks that they arrive. Every event is also listed there. A code is used up only after the pass is stored. After 10 wrong codes in an hour the page refuses codes from that address for an hour; other addresses are not locked. An e-mailed code belongs to the browser that asked for it, so type it in the same browser (it keeps working if your phone moves from Wi-Fi to mobile data). At most 50 code e-mails are sent a day; after that the page says so and backup codes still work. Backup codes made before version 1.2.2 still work; the plugin recommends creating new ones.

If the site cannot detect visitor addresses (for example a wrong proxy setting, which blocks everybody), the pass is kept in that browser only (a signed cookie, 24 hours); fix IP detection after logging in. Creating new backup codes or a new link ends every pass.

If your login address changes after you created the link (for example a new security plugin moves wp-login.php), WordPress warns you: create a new secret link. That erases the old link and ties the new one to the current login address.

Server-level nginx and Apache rules from the plugin's kit let the secret link through. Firewall-level blocking (nftables / ipset) cannot: keep an allowed address or SSH access for that case.

= Where is the database, and can I replace it by hand? =

Nothing has to be installed to read the files: the plugin includes a plain-PHP MMDB reader (MaxMind's open-source reader, under its own name, so it cannot clash with other plugins or the optional maxminddb extension). DB-IP, IPtoASN, IPinfo and MaxMind files are all read the same way. If the folder can no longer be read (server move, restored backup, a new server rule), the plugin keeps blocking with its included databases, shows a notice and makes a new folder when an administrator opens WordPress.

The plugin keeps its files (`asn.mmdb`, `country.mmdb` or `combined.mmdb`) in one private folder, together with a list of network names (`asn-names.json`), daily block counters (numbers only, no IP addresses), a temporary download folder (`incoming`), protection files (`.htaccess`, `index.php`, `index.html`) and `owner.txt`, which says which site created the folder. When the server allows it, the folder is next to the WordPress folder, outside the public web folder (for example `/var/www/country-asn-block-data-<random>/`); otherwise it is `wp-content/uploads/country-asn-block-<random>/`, protected by `.htaccess` and a random name. The exact path is on the Database tab. You can choose it with `define( 'CASNB_DATA_DIR', '/var/lib/casnb-data/example.com/' );` in wp-config.php.

To replace the database yourself: upload an MMDB file on the Database tab, copy it by SFTP into the "incoming" folder and click Import, run `wp casnb import-db /path/file.mmdb`, or (experts) overwrite the file in the folder with the same name after choosing "My own MMDB files" as the source.

**At your own risk:** upload only a database that you are legally allowed to use on your website, under its license, and give the credit its license asks for. You are responsible for the file and for what it blocks.

= What is the box "N things need your attention" at the top of the plugin? =

All of the plugin's notices in one place (since 2.0.3). Red comes first (act now, for example the emergency sign-in was used), then yellow (check it), then blue (information). A red or yellow "!" means something to fix or check; a blue "i" is only for your information. Red ones are always shown; after three the rest is folded behind "Show N more". Each notice has its own button or link, and most disappear by themselves once the matter is fixed. The bar above the box (for example "Saved.") is the result of what you just did.

= After an update a red notice asks me to update my server. Why? =

Only if you use **Server level** blocking. The server's firewall blocks visitors before WordPress runs, so being logged in or the emergency link cannot let you through there. Your protected addresses (your administrator IPs, your allow list, this server's own addresses) reach the firewall only through the block list file that the root timer reads. An update from 1.2.2 or older moved the data folder, but the timer still reads the list at the old path. If nothing were done, a NEW address you protect (for example your new home or office IP before you travel) would never reach the firewall and you could be locked out, and an OLD, obsolete address you removed from the protected list would stay protected.

So the plugin writes every new list to both paths (since 1.2.5 also for sites that already moved under 1.2.3 or 1.2.4: right after the update the old path gets the current list at once), and the notice shows the commands to point the server at the new path. In step 1 change **only** the path in the line `Environment=CASNB_SRC=...` and keep every other line (for example `CASNB_FW=none` behind Cloudflare). Step 3 ends with `systemctl show casnb-apply.service -p Environment`, so you can see that the settings are right. Then tick **I ran the three steps on the server** and click **I updated the server**. The plugin refuses the click while the server's receipt shows that it still reads the old path. If the server reads the old path after the click, a red notice on every admin page says so and offers **Keep writing to the old path**, which brings the old list up to date at once. Only after the Server level tab shows "Last applied by the server" with the new path, delete the old data folder.

= I deleted the plugin and a folder country-asn-block-data-... is still there. What now? =

Deleting the plugin deletes the data folder only on the site that created it (the `created-by` line in its `owner.txt`). A folder made by version 1.2.2 or older does not say which site made it: a staging copy and the live site can both point at it. So it is never deleted automatically; since 1.2.3 each site moves to a folder of its own at the next administrator visit and leaves the old one unchanged. The `adopted-by` lines in its `owner.txt` list the sites that used it. When none of them runs a version older than 1.2.3 any more, you can delete the folder by hand (SFTP or `rm -r`). It holds only public IP database files and counters, no personal data.

= The Database tab shows "Unused copy of the data folder made by this site". What is it? =

Versions 1.2.3 to 1.2.5 could, now and then, make a second copy of the data folder when many administrator pages opened at once right after an update. The plugin uses only one of them. Click **Delete** next to the unused copy (it is checked again before anything is deleted, and a symbolic link is never followed), or leave it: deleting the plugin removes it too. Since 2.0.0 only one copy is ever made.

= Will my own country ever be blocked? =

When you save country rules, your current country is added to the protected countries, where you can see and remove it. Protected countries are never blocked as a country. Network rules still apply; the Rules tab warns you if you block your own network.

= Are countries matched by two or three letters? =

By the two-letter ISO 3166-1 alpha-2 code, for example IL, US, DE. All supported databases return this code. The three-letter code is shown for reference only.

= Does blocking stop my site from updating? =

No. Blocking applies to incoming visits only. Updates of WordPress, plugins, themes and server packages are downloads your server starts, and they are never blocked. Some incoming services can be affected; see "What is blocked, and what is not".

= What happens when the databases disagree, or one does not know an address? =

In the default "Fill gaps" mode the main database decides; only a network or country it does not know is taken from the next extra database. In "Strict" mode any database that matches a block rule blocks the visitor. In "Main database only" mode extra databases are used for the comparison table only.

= Which database should I choose? =

DB-IP Lite (default) needs no account and is updated monthly. IPtoASN is public domain and updated daily, best for networks; its country is where the network is registered. IPinfo Lite (daily) and MaxMind GeoLite2 are the most current for countries and need a free token or key.

= What happens when the database cannot be updated? =

You see the date of the failed attempt, the reason and the last successful update on the Database tab and as a notice. **Only MaxMind GeoLite2 files are removed**, 30 days after the last successful update, as the MaxMind license requires; the removal date is shown in red from the first failure. **DB-IP Lite, IPinfo Lite and IPtoASN files are not removed**: they keep working and only get older.

= Does it slow my site down? =

No measurable cost: one lookup in a local file. Nothing is queried over the network for visitors.

= Why does the Server check ask me to run a command? =

WordPress cannot see your firewall or web server configuration, and the plugin never runs commands itself. The command only reads information, it is shown in readable form before you run it, and the answer stays in your WordPress database.

= Can it conflict with my firewall? =

Site-level blocking does not touch any firewall. The optional server-level part adds its own nftables table or iptables chain; ufw, firewalld, CSF, fail2ban, Imunify360 and Plesk keep working next to it. A visitor is blocked if any of them blocks it. The Help tab lists what to check for each tool.

= Why are there shell scripts in a WordPress plugin? =

There are none to run. The server kit (root script, systemd units, nginx and Apache snippets) is stored as plain text in `includes/class-server-kit.php` and offered as downloads, for administrators who choose to install it as root themselves.

= The upload of my own MMDB file fails. =

See Help & legal → Upload size limits. Pieces are 512 KB, below PHP's and nginx's default limits, but a firewall or proxy body limit can be lower. Copy the file by SFTP into the "incoming" folder shown on the Database tab and click Import, or run `wp casnb import-db /path/file.mmdb`.

= Where do the databases come from? Do I need an account or a key? =

DB-IP Lite (default) and IPtoASN need no account. The country part of DB-IP Lite is already included in the plugin, so country blocking works right away; the full database (with networks) downloads when you click "Download now".

IPinfo Lite needs a free account and a token: sign up at https://ipinfo.io/signup, activate the free IPinfo Lite plan on the dashboard, copy the token from https://ipinfo.io/account/token, and paste it in Database → IPinfo card → "IPinfo token".

MaxMind GeoLite2 needs a free account, an Account ID and a license key: sign up at https://www.maxmind.com/en/geolite2/signup, open Account → Manage License Keys, generate a key (answer No to "GeoIP Update"), copy it at once (it is shown only once) and enter it with your Account ID in Database → MaxMind card.

Each source card on the Database tab shows these links and steps. Secrets can also go in wp-config.php (CASNB_IPINFO_TOKEN, CASNB_MAXMIND_ACCOUNT_ID, CASNB_MAXMIND_LICENSE_KEY).

= Does it work on multisite? =

Yes. Each site has its own settings and database copy. Proxy and server settings can only be changed by network administrators.

== External services ==

The plugin connects to the services below. **No visitor data is ever sent.** Each request is a plain download; the only data sent is the request itself (your server's IP address and user agent) and, for IPinfo and MaxMind, the token or license key you entered.

* **DB-IP** (default database): files from `https://download.db-ip.com/free/`, only after the administrator clicks "Download now", then daily if automatic updates are on. Terms: https://db-ip.com/db/lite.php - Privacy: https://db-ip.com/privacy-policy
* **GitHub** (release mirror of ip-location-db, fallback for DB-IP and the IPtoASN source; also the country list and, if enabled, developer messages): `https://github.com/sapics/ip-location-db/releases/`, `https://api.github.com/repos/pycountry/pycountry/contents/src/pycountry/databases/iso3166-1.json` (only when you click "Update country list now"), `https://api.github.com/repos/currenge/country-asn-block/contents/notices.json` (only if you tick "Check for new messages once a week"). Terms: https://docs.github.com/en/site-policy/github-terms/github-terms-of-service - Privacy: https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement
* **IPinfo** (only if selected): `https://ipinfo.io/data/ipinfo_lite.mmdb` with your token in an Authorization header. Terms: https://ipinfo.io/terms-of-service - Privacy: https://ipinfo.io/privacy-policy
* **MaxMind** (only if selected): `https://download.maxmind.com/geoip/databases/` with your account ID and license key. Terms: https://www.maxmind.com/en/geolite/eula - Privacy: https://www.maxmind.com/en/privacy-policy
* **Cloudflare** (only while the site uses the Cloudflare header, or "Keep Cloudflare's address list fresh" is ticked, or the administrator clicks "Refresh from Cloudflare now"): `https://api.cloudflare.com/client/v4/ips`, on activation and once a day. Terms: https://www.cloudflare.com/website-terms/ - Privacy: https://www.cloudflare.com/privacypolicy/

Once a day the plugin also requests a page of your own site with a one-time secret, to learn the address its own requests come from, so the server is never blocked.

== Privacy ==

The plugin does not keep its own visitor log. If "Write each blocked request to the server's error log" is on (default), each blocked request adds one line with the visitor's IP address to the server's error log, which your server keeps and rotates. It stores in the WordPress database: the IP address and country of administrators who log in (kept 7 days by default), this server's own IP addresses (kept so they stay allowed), the addresses you add to the allow list, a hash of the emergency link, and the Server check answer you paste (until you delete it). If counting is on, it stores the number of blocked requests per day, country and network (no IP addresses, kept 30 days) in its private folder. Emergency e-mails (codes, the secret link, the one-click link) go only to the e-mail address you verified under Emergency login; the plugin stores that address, a hash of the secret link and hashes of the backup codes. The emergency event list keeps the last 50 events with the IP address, the connection address and the browser name (User-Agent) of whoever opened the page or used a code; notices with the same details are e-mailed to the site's administrators (a sign-in also to the verified address).

== Licenses ==

The plugin is licensed under the GNU General Public License, version 2 or (at your option) any later version. See LICENSE. The plugin is provided "as is", without warranty of any kind; see "Use at your own risk" above.

It bundles the MaxMind DB Reader for PHP (Apache License 2.0). Its namespace was renamed so it cannot clash with other plugins; each changed file says so and `vendor/maxmind-db-reader/NOTICE.txt` lists the change. Apache 2.0 code can be combined with GPLv3 code, so the plugin as a whole is distributed under GPLv3, which "or any later version" allows.

It includes two IP databases from DB-IP Lite (December 2026 edition), licensed under CC BY 4.0 by DB-IP (https://db-ip.com), which the WordPress.org directory accepts: country data for IPv4 and IPv6 (`data/starter/dbip-country-lite-2026-12.mmdb`) and network (ASN) data for IPv4 and IPv6 (`data/starter/dbip-asn-lite-2026-12.mmdb`), both the complete files as DB-IP publishes them. Sources and checksums are in `data/starter/README.txt`. They are used only until a database is downloaded (the **Download now** button gets the current files); the plugin never changes or deletes them. MaxMind data is never included (its license forbids redistribution without a paid license).

The country flags (`assets/flags/flags.png` and `flags.css`, 2.0.2) are made from flag-icons 7.8.0 by Panayiotis Lipiridis and contributors (https://github.com/lipis/flag-icons), MIT license (`assets/flags/LICENSE.txt`), which is compatible with the GPL.

== Screenshots ==

1. Setup: three steps (your IP address, the database and the data credit, emergency login), back up first.
2. Blocking rules: countries by name with flags, networks (ASN) typed in any form or looked up from an IP, blocked IP ranges, ready-made lists.
3. Overview: blocking on, pause buttons, your connection and network, the database, "Test an IP address".
4. Lists & export: everything you block or allow, sortable, with CSV downloads.
5. Lock-out safety: allow list, protected countries, this server's own addresses, trial mode.
6. Test an IP address: 8.8.8.8 is AS15169 Google LLC, United States, with the answer of every installed database.
7. IP detection: proxy header, trusted proxies and Cloudflare.
8. Server check: one read-only command, explained in plain words.
9. Help: who needs to reach your site, and conflicts with other firewalls.
10. The block page a blocked visitor sees: only that access is blocked (no IP address, no reference, no credit).
11. Emergency sign-in page, opened with the secret link from a blocked country.
12. Emergency login tab: verified e-mail, secret link and backup codes.

== Changelog ==

= 2.0.4 =
* Nothing spills out of its box: if content is ever taller or wider than its box, the box itself gets a scroll bar on its right side (shown even where the system hides scroll bars), and the page never becomes wider than the screen. Tables and boxes get a little more room on phones.

= 2.0.3 =
* Tidier notices: on the plugin's screens, all its notices are shown together in one box under the title, the most serious first, with a count ("3 things need your attention"). Errors are always shown; after three notices the rest is folded behind "Show more", so the tabs stay in view, also on phones. Other WordPress screens keep normal notices.
* The data-credit notice has a title and comes first, because blocking cannot be turned on without it.
* Clear marks of one size: a blue "i" means for your information, an amber or red "!" means check or fix something.
* Tested with a Redis object cache (Redis Object Cache plugin) on MariaDB.

= 2.0.2 =
* If the database cannot be read at that moment, a rule change with trial mode and an emergency sign-in are refused with a message, instead of going on without their safety record. Before, the rule stayed without its 10-minute undo, and the emergency page said "You are let through" and used up the backup code while the owner stayed blocked (also in 2.0.0 and 2.0.1). Removing a pass and "I updated the server" say so too when they could not be saved.
* Flags: a picture for every one of the 250 countries (one small image file), the same on every system; Windows showed two letters instead of flag emoji.
* The block page says only that access is blocked: no IP address, no reference and no data credit. The credit goes in the footer of your pages or on a page you choose; a site that had chosen "credit on the block page" is asked to choose again (blocking keeps working).
* Easier to use (tested with a first-time user): the credit notice points to the right place (Setup, step 2), the one-click pause link in Setup says what it is, and on phones the tabs are one row that scrolls sideways.
* A full guide with a picture of every screen in the README, and many new answers in the FAQ: what an ASN is, how to find the ASN of an IP (for example https://ipinfo.io/8.8.8.8), which networks and countries are safer to block, how to block a country, a network or an address, and which mistakes to avoid.

= 2.0.1 =
* A short database error while the plugin saves its state no longer erases the state. Before, one failed read at that moment left only the changed value, and the data folder in use, the emergency login records, the automatic undo of the 10-minute trial and the old server-level path were lost (also in 1.2.5 and 2.0.0). Now nothing is written when the read fails, one line goes to the PHP error log, and the change is saved on the next admin page.
* Tested: WordPress 7.2 with the plugin on PHP 8.3.6, 8.4.28, 8.5.13 and 8.6.0 (live tests through the web server on each), and the database error on SQLite and on MariaDB.

= 2.0.0 =
* An update no longer makes a second data folder when several admin pages open at once. The cause: right after an update each administrator request saves small changes to the plugin's internal state, and one request could save an older copy that brought back the old folder; the next request then copied again. Every change to the state is now written one at a time and based on what is stored in the database at that moment (read straight from the database, so an object cache cannot hand back an old copy), and before making a folder the plugin uses a copy of the same old folder that this site already made (marked by a copied-from line in its owner.txt).
* A copy left by 1.2.3 to 1.2.5 is shown on the Database tab with a Delete button (see the FAQ).
* Tested with a test that holds the gap open on purpose (1.2.5 made a second folder every time, 2.0.0 never), and with 16 administrator requests at once on SQLite and on MariaDB.
* All findings of the QA reports on 1.2.0 to 1.2.5 are closed. No setting, rule or data format changes; updating from any 1.x version is safe.

= 1.2.5 =
* Server level users who updated to 1.2.3 and then to 1.2.4: 1.2.4 did not detect that their data folder had already moved, so it did not write the list to the old path or show the red notice, and new protected IPs never reached the firewall. 1.2.5 detects these sites too, writes the current list to the old path at once (the firewall gets your protected IPs again) and shows the notice.
* "I updated the server" is now inside the steps, needs the tick "I ran the three steps on the server", and is refused while the server's receipt shows the old path. If the server still reads the old path afterwards, a red notice on every admin page offers "Keep writing to the old path", which brings the old list up to date at once.
* The steps no longer tell you to keep only two lines: change only the CASNB_SRC line and keep your other settings (for example CASNB_FW=none behind Cloudflare). A check command shows the settings the server uses. The Server level tab and the kit say where CASNB_FW goes.
* Deleting an unused copy and deleting the plugin never follow a symbolic link; a link that looks like a copy is not listed.
* Several administrator requests at once right after an update could still make a second copy of the data folder (a request wrote back an outdated copy of the plugin's state). Fixed.

= 1.2.4 =
* Server level users who updated to 1.2.3: the block list moved with the data folder. 1.2.4 keeps writing it to the old path too and shows the commands to point CASNB_SRC at the new path. This keeps your protected (always allowed) IP addresses up to date on the server's firewall: a new administrator or office IP you protect is left out of blocking, so you are not locked out, and an obsolete old address you removed from the protected list stops being protected.
* The root script of the server kit leaves a receipt next to the list; the Server level tab shows when and from which path the server last applied it, and warns when it reads another path.
* The copy to a folder of its own is made once, also when several administrator requests arrive together; a failed copy is retried after an hour; unused copies made by 1.2.3 are listed on the Database tab with a delete button and are removed when the plugin is deleted.

= 1.2.3 =
* Data folder shared by a live site and a staging copy (made by 1.2.2 or older): no site takes it over and no site deletes it, in any update order. Each site copies the databases into a folder of its own at the next administrator visit and leaves the old folder unchanged, with a notice. Deleting the plugin deletes only a folder the site itself created.
* The secret link and the one-click link made by 1.2.1 are shown again after the update (1.2.2 could not read their encrypted copies).
* Pasting the whole list of backup codes made by 1.2.1 works again (1.2.2 checked only the first 3 lines); a notice recommends creating new codes.
* An e-mailed code keeps working when the phone changes network; clearer message when no code was asked from this browser.
* `wp casnb status` and the Database tab say who created the data folder and list only database files in use.
* The translation template is on GitHub, not in the ZIP (more room under the 10 MB limit).

= 1.2.2 =
* E-mailed sign-in codes are per visitor: somebody else with the link cannot replace, use or burn your code.
* At most 50 code e-mails a day, with an honest message after that and one notice to the administrators; no lock for everybody after wrong codes (only the address that typed them).
* Old one-click links stop working on the first request after the update; changing or removing the verified address is told to all administrators and the old address.
* The data folder carries the site's key, so a staging copy made from a live site that already runs 1.2.2 does not use or delete its folder. (Not enough when a copy made earlier is updated first: fixed in 1.2.3.)
* "Yes, remove" for an old server address works (it was a form inside a form); 30 pasted backup codes are checked in milliseconds.
* Both included databases are the complete DB-IP Lite files (countries and networks, IPv4 and IPv6). The manual, README and changelog are on GitHub to keep the ZIP under 10 MB.

= 1.2.1 =
* Emergency sign-in works when IP detection is broken (browser pass); a code is used up only after the pass is stored; correct texts.
* Notices to the administrator when the emergency page is opened, a code is asked for or used (IP, connection address, browser, time); test button; event list with IP and browser.
* Wrong codes lock only the address that sent them (1.2.1 also locked everybody after 50; removed in 1.2.2); a wrong e-mail address does not count.
* "Only login" scope also protects a login page moved by another plugin.
* Links are never e-mailed: the secret link and the one-click link are shown to administrators with Copy and Refresh; the one-click link needs a code and pauses blocking for 60 minutes; links sent by older versions stop working.
* Notices go to every administrator, one e-mail each, for every opening of the emergency page; old server addresses can be removed by hand after a confirmation; warning when well-known networks (Cloudflare, Google…) are blocked; an unreadable data folder is detected and repaired.
* This server's addresses: permanent list (all sources, never removed), always allowed.
* Allow list refuses ranges that would switch all blocking off; strict network-number input with a list of what was not understood; "Nothing is blocked" warning.
* Setup starts with a highlighted reminder to back up first (full WordPress backup, a server snapshot on AWS or similar, a copy on your own computer).
* wp-cron.php is no longer open to blocked visitors; uninstall removes every record; no server paths in error messages; phone layout and field labels.
* Two DB-IP Lite starter databases included (countries IPv4 + IPv6, networks IPv4).

= 1.2.0 =
First public release under the name Country & ASN Block. Earlier development versions were called "ASN & Country Guard" and were never published.

* Fixed: CSV export, emergency link triggered by e-mail scanners, trial undo scope, import of "allow only" backups, re-added protected country, root-script port and empty-list handling, counter locking under load.
* New: simple CSV tables, network input in any form, blocked IP ranges, pause blocking, SSL certificate checks never blocked, Cloudflare add-only refresh, ISO country list with update, Server check with copy-and-paste commands, existing-blocks report, Messages tab, database update health with dates, credit options, help tables for updates, search engines, AI crawlers and firewalls, own menu.
* New: emergency login with a secret link, backup codes and e-mailed one-time codes; e-mail verification before any emergency e-mail; the real login address saved with the link.
* New: DB-IP Lite country database included, so country blocking works before the first download; each database source explains where it comes from, how to create the account and key, and where to enter it.
* Requires PHP 8.3+. WordPress 7.2 with the plugin was run and tested on PHP 8.3.6, 8.4.28, 8.5.13 and 8.6.0.

== Upgrade Notice ==

= 2.0.4 =
Display only: content always stays inside its box. No changes to settings or rules.

= 2.0.3 =
Tidier notices: one box with the most important first. No changes to settings or rules.

= 2.0.2 =
The block page now says only that access is blocked; if you showed the data credit there, choose a new place for it (Setup, step 2). Also: safer trial mode and emergency sign-in during a database error, flags for every country, a full guide with pictures.

= 2.0.1 =
A short database error while the plugin saves its state no longer erases the state (data folder, emergency login, trial undo). No changes to settings or rules.

= 2.0.0 =
Exactly one data-folder copy after an update, also when many admin pages open at once. No changes to settings or rules. Server level users coming from 1.2.3 or 1.2.4: follow the red notice after the update.

= 1.2.5 =
Server level users: if you went through 1.2.3, this update writes your protected IPs to the path the firewall still reads, at once; then follow the red notice. Others: safer deleting of unused copies and one folder copy also under load.

= 1.2.4 =
Server level users who updated to 1.2.3: update the path on your server (commands on screen) so new protected IPs reach the firewall and you are not locked out; obsolete IPs are removed.

= 1.2.3 =
Fixes a data-folder case with staging copies (nothing shared is ever deleted), shows links made by 1.2.1 again, and accepts the whole list of older backup codes.

= 1.2.2 =
Security fixes for the emergency sign-in page (codes per visitor, no lock for everybody) and the data folder on staging copies. Network rules now work for IPv6 visitors right after installation.

= 1.2.1 =
Security update for the emergency features: one-click links e-mailed by older versions stop working (create a new one on the Lock-out safety tab if you want it). Allow-list ranges that switched all blocking off are removed and listed on the Overview.

= 1.2.0 =
First public release.
