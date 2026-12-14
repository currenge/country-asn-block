# Country & ASN Block

Block WordPress visitors by **country** and by **network (ASN)**: stop bot clouds, AI scrapers and spam hosts with a free IP database that lives on your own server. Lock-out safe, works behind nginx, Apache and Cloudflare, with optional server-level rules.

- Version 2.0.4 · WordPress 6.4+ (tested with 7.2) · PHP 8.3+, **tested up to PHP 8.6**: WordPress 7.2 with this plugin was run and tested on PHP 8.3.6, 8.4.28, 8.5.13 and 8.6.0 (see [Tested with](#tested-with))
- License: GPLv2 or later · Text domain: `country-asn-block` · WordPress.org user: `ziegel`
- The complete manual in plain English: [docs/MANUAL.md](docs/MANUAL.md)

## Back up first, before you activate the plugin

> **Make a full backup of your WordPress installation before you activate Country & ASN Block.**
>
> 1. **Full WordPress backup**: all files (including `wp-content` and `wp-config.php`) **and** the database. Use your host's backup tool or a backup plugin.
> 2. **Server snapshot**: if the site runs on a cloud server (for example **AWS** EC2 or Lightsail, Google Cloud, DigitalOcean, Azure), also take a **snapshot** of the server or its disk in the provider's console.
> 3. **A copy on your own computer**: if you can, download the backup, so you still have it when the server or the hosting account cannot be reached.
>
> A wrong blocking rule can lock out your visitors or you. The plugin has many safety nets (trial mode, emergency login, `CASNB_DISABLE`), but a backup is the one that always takes you back to a working site.

The plugin's first screen (Setup) starts with the same reminder:

![Setup starts with the backup reminder](docs/screenshots/05b-setup-backup-first.png)

## Use at your own risk

Country & ASN Block is free software, and we are happy to share it with you. Please read this section before you install it.

The plugin is provided **"as is", without warranty of any kind**, either expressed or implied, including, but not limited to, the implied warranties of merchantability and fitness for a particular purpose. **You use it at your own risk.** The entire risk as to the quality and performance of the plugin is with you. In no event will the authors, the copyright holders or anyone who modifies or redistributes the plugin be liable to you for damages of any kind, including loss of data, lost business, or a failure of the plugin to work with other software, even if they were told that such damages could happen.

This wording follows sections 11 and 12 ("NO WARRANTY") of the GNU General Public License version 2, which is the license of this plugin. The full, binding text is in the [LICENSE](LICENSE) file. This summary is not legal advice. If you need legal certainty for your situation, ask a lawyer.

In practice, this means:

- Test the plugin on a staging copy of your site before you use it on a live site.
- Keep a current backup of your site files and your database.
- Check your site after every update of WordPress, PHP, your theme or this plugin.
- Upload only IP databases that you are legally allowed to use, and give the credit their licenses ask for.

See also [DISCLAIMER.txt](DISCLAIMER.txt).

## What it does

Every visitor comes from an IP address. Each address belongs to a country and to a network (ASN): a home internet provider, a mobile carrier, a hosting company or a cloud. The plugin looks both up in a local database file, in a fraction of a millisecond, and shows a short "Access blocked" page to visitors who match your rules. **No visitor data is sent anywhere.**

Countries are matched by their **two-letter ISO 3166-1 alpha-2 code** (`IL`, `US`, `DE` …), because that is what the IP databases return.

**Only incoming visits are blocked.** Updates of WordPress, plugins, themes and server packages, and outgoing e-mail, are connections your server starts, and they keep working whatever you block. Some services must come *in* to your site (certificate checks, payment confirmations, search engines, link previews, AI assistants, uptime monitors). The manual lists their networks and countries: [What blocking can break](docs/MANUAL.md#19-what-blocking-can-break-and-what-it-never-breaks).

## All features

**Blocking**
- Block selected countries, or allow ONLY selected countries (two-letter ISO codes).
- Block networks (ASNs), typed in any form: `13335`, `AS13335`, `as13335`, `ASN 13335`, `AS13335AS15169`, or a pasted list.
- Find networks by company name or by an IP address; ready-made lists (cloud and hosting providers to block; search engines and social networks to allow).
- Always-allow networks, an allow list of IPs, and blocked IP ranges.
- Scope: whole site, or only login / XML-RPC / REST API / admin.
- SSL certificate checks are never blocked (`/.well-known/acme-challenge/`, `/.well-known/pki-validation/`).
- Pause blocking for 1, 6 or 24 hours without deactivating the plugin.
- Block page in the site language (en, he, ar, ru, fr, de, es), right-to-left where needed. It says only that access is blocked (2.0.2): no IP address, no reference, no credit. An optional contact link. The reference of each block is in the server's error log for you.
- Blocked-request counter per day, country and network (no IP addresses stored).
- One clear error-log line per block (`Country & ASN Block: blocked <IP> - reason: … - country CN (China) - network AS4134 (…) - ref …`), in the message part of the PHP / Apache error log only.

**Lock-out safety**
- 3-step setup wizard with pre-flight checks.
- Trial mode: changes undo themselves after 10 minutes unless confirmed.
- **Emergency login**: a secret 48-character link opens a sign-in page even from a blocked country or network; prove it is you with a **backup code** (10 one-time codes, paste one or the whole list) or a **6-digit code e-mailed to your verified address** (valid 10 minutes). Your device is let through for 24 hours, then you log in normally with your WordPress password. Details: [Emergency login](#emergency-login-get-back-in-when-a-rule-blocks-you).
- E-mail address verified with a one-time code before any emergency e-mail is sent to it.
- One-click emergency link as a last resort: shown on Lock-out safety with Copy and Refresh (never e-mailed); needs a backup code or an e-mailed code; pauses blocking for 60 minutes (resumes by itself).
- Notices to every administrator whenever the emergency page is opened, a code is requested or used (IP, connection address, browser, time); a sign-in also to the verified address; test button.
- Old server addresses can be removed by hand after a confirmation (never automatically).
- Warning when you block networks that well-known services use (Cloudflare, Google, Microsoft, Amazon, Meta, Apple, Fastly, Akamai).
- A data folder that can no longer be read (server move, restored backup, new server rule) is detected and repaired; the bundled databases keep blocking meanwhile.
- This server's own addresses: a permanent list (every IPv4/IPv6 address ever seen, never removed, no switch), so WP-Cron, Site Health and a server move keep working.
- Allow list refuses ranges that would switch all blocking off; strict network-number input lists what it did not understand.
- Your IP, local networks and your country protected visibly; `CASNB_DISABLE` constant and `wp casnb disable`.

**Lists and downloads**
- Rules table with Date added, ASN number / country code and ASN name / country columns; newest first; click a column title to sort up or down; 10 rows visible with scrolling; search and removal.
- CSV download buttons next to the table ("Save as" window in Chrome and Edge); full CSV export, JSON backup and import (country mode kept).
- One-click two-column CSV tables: `BLOCKED ASN NUMBER, BLOCKED ASN NAME` · `BLOCKED COUNTRIES ISO, BLOCKED COUNTRIES COUNTRY` · `ONLY ALLOWED COUNTRIES ISO, ONLY ALLOWED COUNTRIES COUNTRY`.
- ISO 3166-1 country list as JSON (`data/countries.json`) with a safe "Update country list" button.

**Database**
- DB-IP Lite (default), IPtoASN, IPinfo Lite, MaxMind GeoLite2, or your own MMDB files.
- Downloaded only after you click, then updated daily; SHA-256 verified mirror downloads; plausibility checks before replacement.
- Update health with dates; MaxMind removal date in red if updates keep failing (license requirement).
- Chunked upload (no PHP upload limit problems), SFTP import, WP-CLI import.

**Servers, proxies and Cloudflare**
- One explicit proxy header (nginx X-Real-IP, X-Forwarded-For, Cloudflare, True-Client-IP); faked and private addresses rejected.
- Cloudflare's 22 ranges built in, refreshed on activation and daily; a refresh only ever adds ranges.
- Server check: read-only commands with copy buttons (the readable script itself, pasted as one block); paste the answer and the plugin explains your server and sets itself up.
- Existing-blocks report (nftables, iptables incl. legacy, ipset, ufw, firewalld, CSF, fail2ban, Imunify360, Plesk, routes, hosts.deny, nginx, Apache, .htaccess, XDP) saved as CSV one level above the web root.
- Optional server-level blocking via a root script (nginx, Apache, nftables, ipset) with test and rollback; only incoming web ports.

**Everything else**
- Messages tab for news from the developer (bundled with each version, optional weekly feed), menu badge.
- Own menu item right under Dashboard.
- WP-CLI and developer hooks.

## User guide: from zero to blocking, with a picture of every screen

This guide was tested with a first-time user: following only what the screens say, they set up the plugin, blocked a country (Russia) and a network (AS24940, Hetzner), and checked that an attacker from both is blocked while the owner and normal visitors get in. Every picture below is from that run (version 2.0.2, WordPress 7.2).

**The short version (10 minutes):**

1. **Back up your site** (files and database). A wrong rule can lock out visitors or you.
2. **Setup tab, step 1:** check that the address shown is your own, and confirm it.
3. **Setup tab, step 2:** the database is already included; choose how the data provider is credited.
4. **Emergency login tab:** verify your e-mail, create the secret link and the backup codes, and keep them somewhere outside this site.
5. **Blocking rules tab:** tick the countries, type the networks (ASN), tick **Turn on blocking for this site**, click **Save changes**.
6. **Within 10 minutes**, check that your site still works and click **Everything works: keep the new rules**. If you do nothing, the old rules come back by themselves.
7. **Test:** type an address on **Overview → Test an IP address** to see what would happen to it.

### Step 1. Install and find the plugin

Upload `country-asn-block.zip` under **Plugins → Add New Plugin → Upload Plugin**, or install it from WordPress.org, and activate it. Nothing is blocked yet. A menu item **Country Block** appears in the left menu.

![The menu item after activation](guide-screenshots/01-plugins-menu.png)

### Step 2. Setup: confirm your IP address

Click **Country Block**. The **Setup** tab opens with three numbered steps. At the top: back up first.

![Setup, first visit](guide-screenshots/02-setup-first-visit.png)

**Why this matters:** the plugin must see the real address of every visitor. If your site sits behind nginx, a load balancer or Cloudflare, WordPress may see the address of that machine instead (here `127.0.0.1`), and then nothing would ever be blocked, or everyone would. Open any "what is my IP" website and compare. If the addresses differ, click how your site is connected (**Directly**, **nginx or another proxy on this server**, or **Cloudflare**). Then click **Yes, … is my address**.

![After choosing nginx: the real address appears](guide-screenshots/03-setup-after-proxy-choice.png)

![Step 1 confirmed](guide-screenshots/04-setup-ip-confirmed.png)

**Mistake to avoid:** never confirm an address that is not yours (for example `127.0.0.1` or `10.x.x.x`). The screen warns in red when the address is a private one.

### Step 3. Setup: the database and the credit

The plugin already includes a free database (DB-IP Lite) for countries and for networks, so blocking works at once. **Download now** gets the newest month and keeps it up to date by itself. Then choose where the small credit for the data provider appears (its license requires one): **Show the credit in a small line at the bottom of every page**, or **I credit the provider elsewhere on my site myself** (put the shortcode `[casnb_credit]` on a public page, for example your privacy page). The block page never shows it. Click **Save credit choice**.

![Database downloaded](guide-screenshots/05-setup-download-result.png)

![Setup ready](guide-screenshots/06-setup-ready.png)

### Step 4. Emergency login: your way back in

Do this **before** you block anything. If a rule ever blocks you, these get you back in without FTP or SSH.

1. Type your e-mail address and click **Send a confirmation code**. Type the six-digit code from the e-mail.
2. Click **Create my secret link**. Copy it into your password manager.
3. Click **Create my backup codes**. Write them down or print them. They are shown only once.

![Emergency login, start](guide-screenshots/07-door-start.png)

![The confirmation code was sent](guide-screenshots/08-door-code-sent.png)

![E-mail verified](guide-screenshots/09-door-email-verified.png)

![The secret link, with a Copy button](guide-screenshots/10-door-link-created.png)

![The backup codes (shown once)](guide-screenshots/11-door-codes-created.png)

![Emergency login ready](guide-screenshots/12-door-ready.png)

**If you are ever blocked:** open the secret link. A page opens even from a blocked country. Ask for a code by e-mail, or click **Enter backup codes** and paste one. Your device is let through for 24 hours, and you log in to WordPress as usual. Each use is e-mailed to you.

![The emergency sign-in page](guide-screenshots/28-door-page.png)

![Let through](guide-screenshots/29-door-success.png)

### Step 5. Blocking rules: countries and networks

Open **Blocking rules**.

![Blocking rules, empty](guide-screenshots/13-rules-empty.png)

- **Countries:** type a name in the search box (for example `Russia`) and tick it. The selected countries appear above the list as chips with their flag; click a chip to remove it. **Block the selected countries** is the safe mode. **Allow ONLY the selected countries** blocks the whole rest of the world, including search engines and payment services: use it only if you know why.
- **Networks (ASN):** type the network number in **Blocked ASNs**, in any form (`24940`, `AS24940`, `ASN 24940`, or a list). Not sure which network an attacker uses? Type their IP address in **or find the ASN of an IP** and click **Look up & add**. You can also search a company name (**Find a network by company name**: `hetzner`, `amazon`, `ovh`).
- **Always allow these ASNs:** networks that are never blocked, even when their country is (your CDN, payment provider, uptime monitor, search engines).
- **Ready-made lists** at the bottom: one click adds all big cloud and hosting providers to the blocked list, or the search engines and social-network previews to "Always allow".

![Russia ticked, AS24940 typed, blocking turned on](guide-screenshots/14-rules-filled.png)

![Flags for every country in the search list](guide-screenshots/31-flags-in-country-picker.png)

Tick **Turn on blocking for this site** and click **Save changes**.

![Saved: the 10-minute trial starts](guide-screenshots/15-rules-saved-trial.png)

### Step 6. The 10-minute trial: keep or undo

After a save that changes what is blocked, a yellow notice asks you to confirm. Open your site in another browser tab, check that everything works, and click **Everything works: keep the new rules**. If you do not click within 10 minutes (for example because you blocked yourself), the previous rules come back by themselves.

![Overview during the trial](guide-screenshots/16-overview-trial.png)

![Overview: blocking is on](guide-screenshots/17-overview-on.png)

### Step 7. Check that it works

On **Overview → Test an IP address**, type any address. You see its network (ASN), its country and what your rules do with it. Nothing is changed.

![Test an IP address: 8.8.8.8 is AS15169 Google LLC, United States](guide-screenshots/32-test-an-ip-8888.png)

A blocked visitor sees only a short page that says access is blocked: no IP address, no reference, no credit. If someone tells you he is blocked, ask for his IP address (any "what is my IP" website shows it) and type it in **Overview → Test an IP address**. Each block is also written to the server's error log with a reference (for example `CAB-261214-C-RU-13238-7C74`); paste one on **Overview → Why was someone blocked?** to see the country, the network and the rule.

![The block page](guide-screenshots/18-block-page.png)

### The other tabs

| Tab | What it is for | Picture |
|---|---|---|
| **Lists & export** | Everything you block or allow, in tables you can sort and search, with CSV downloads; remove single entries. | ![Lists](guide-screenshots/21-list.png) |
| **Lock-out safety** | Your allow list (addresses never blocked), protected countries (never blocked as a country), this server's own addresses, and trial mode. | ![Lock-out safety](guide-screenshots/22-safety.png) |
| **Database** | Which database is used, where the files are, updates, more databases side by side, and "Compare the databases for one IP address". | ![Database](guide-screenshots/19-database.png) |
| **IP detection** | How the visitor's address is read behind nginx, a load balancer or Cloudflare (proxy header and trusted proxies). | ![IP detection](guide-screenshots/23-proxy.png) |
| **Server level (advanced)** | Optional: the same rules applied by nginx or the server firewall before WordPress runs (needs SSH and root). | ![Server level](guide-screenshots/24-server.png) |
| **Server check** | Optional: one read-only command you run over SSH; the plugin explains your server in plain words. | ![Server check](guide-screenshots/25-check.png) |
| **Messages** | Short messages from the plugin developer (bundled with the plugin; nothing is fetched unless you allow it). | ![Messages](guide-screenshots/26-messages.png) |
| **Help & legal** | Who needs to reach your site (SSL, payments, search engines, AI crawlers, uptime monitors) and conflicts with other firewalls. | ![Help](guide-screenshots/27-help.png) |

On a phone the tabs are one row that scrolls sideways:

![Setup on a phone](guide-screenshots/30-phone-setup.png) ![Blocking rules on a phone](guide-screenshots/30-phone-rules.png)

## What is an ASN, and how do I find it?

**An ASN (Autonomous System Number) is the number of a network on the internet: every internet provider, hosting company, cloud and large company has one, and all of its IP addresses belong to it.** For example, AS15169 is Google, AS24940 is Hetzner (a hosting company), AS8551 is Bezeq International (an Israeli internet provider). Blocking an ASN blocks every address of that network, in every country.

**How to find the ASN of an IP address:**

1. **In the plugin:** **Overview → Test an IP address**: type the address and click **Test**. The row **ASN** shows the number and the name (picture above: `8.8.8.8` → `AS15169 Google LLC`). On **Blocking rules**, **or find the ASN of an IP** does the same and adds the network to the list in one click.
2. **On the web:** open `https://ipinfo.io/` followed by the address, for example [https://ipinfo.io/8.8.8.8](https://ipinfo.io/8.8.8.8). The row **ASN** shows `AS15169 Google LLC`, and the ASN section shows its **ASN Type** (here `Hosting`), which helps you decide whether it is safe to block (next section).
3. **Where do I get the attacker's address?** From your hosting control panel's access log, from a security plugin's log, or from the plugin's own error-log line for each blocked request (it holds the address and a reference).

Your own network is shown on **Overview → Your connection → Network**.

## What is safe to block, and what is not

Blocking is about **who comes in**. Your server's own connections out (WordPress, plugin and theme updates, system updates, e-mail) are never blocked.

**Networks (ASN), from safer to riskier:**

| Type of network | Safe to block? | Why |
|---|---|---|
| Hosting and cloud providers that you do not use and that no service you need runs on (ipinfo "ASN Type: Hosting"; for example many VPS providers) | **Safer.** Most attacks and bad bots come from rented servers; people do not browse from them. | Check first that your SSL provider, payment provider, uptime monitor, backup service, CDN and the search or AI crawlers you want are not hosted there. |
| Big clouds (Amazon AWS, Microsoft Azure, Google Cloud) | **Careful.** | Many good services run there: payment webhooks, monitors, link previews, some search and AI crawlers. Add the ones you need under "Always allow these ASNs" first. |
| Search engines and legitimate AI crawlers (Google AS15169, Microsoft AS8075, Apple AS714, Yandex AS13238) | **Do not block** unless you really want to disappear from them. | Your pages drop out of search results and AI answers. The ready-made "Search engines (always allow)" list protects them. |
| Internet providers for people: home, mobile and office internet (ipinfo "ASN Type: ISP"; for example Bezeq, Partner, Comcast) | **Riskier.** | You block real people, possibly your customers, your staff or yourself. Block a whole provider only when the attack clearly comes from it. |

**Countries, from safer to riskier:**

- **Safer:** far-away countries from which you have no visitors, customers, staff or suppliers, and from which no service you need comes. Look at your analytics first.
- **Careful:** a country can also be the home of services your site needs: updates of server components, payment and SSL checks, CDNs, search engines and legitimate AI crawlers. For example, blocking Russia also blocks the Yandex search crawler, and blocking the USA blocks most clouds, Google, Microsoft and most payment providers. Connections that your server starts (updates) are not blocked, but services that call **into** your site are.
- **Riskier:** your own country, your customers' countries, and the USA (most of the internet's services live there). The plugin never blocks your own country by mistake: it is added to "Protected countries" when you save country rules.
- **Prefer "Block the selected countries"** to "Allow ONLY the selected countries". Allow-only blocks the whole world except your list, including search engines and payment callbacks.
- **Only the login and the admin?** Choose **Where to block → Only login, XML-RPC, the REST API and the admin area**: it stops password-guessing bots and keeps the site public.

## Avoid these mistakes

1. **No backup.** Back up first; a backup always takes you back.
2. **Confirming the wrong IP address** on Setup step 1. Compare with a "what is my IP" website.
3. **Blocking before emergency login is ready.** Set up the secret link and the backup codes first, and keep them outside this site.
4. **Ignoring the 10-minute trial.** Check your site in another tab before you click "keep".
5. **Blocking your own internet provider, country or a big cloud** that a needed service uses. Test an address first (Overview → Test an IP address).
6. **Allow-only mode without "Always allow" for search engines and payments.**
7. **Blocking a country that you or your staff travel to.** Use the emergency link when travelling, or add your address to the allow list.
8. **Locked out anyway?** Open your secret link (Step 4). No link? See "I locked myself out" in the FAQ below.

## Frequently asked questions

**Getting started**

- **Does the plugin block anything right after I activate it?** No. Blocking stays off until you finish Setup and turn it on.
- **Do I need an account or a key?** No. The included DB-IP Lite database is free and needs nothing. Other sources (MaxMind, IPinfo) are optional.
- **How do I block one country?** Blocking rules → type its name → tick it → tick "Turn on blocking" → Save changes → within 10 minutes click "Everything works: keep the new rules".
- **How do I block one attacker's network?** Blocking rules → "or find the ASN of an IP" → paste the attacker's IP → "Look up & add" → Save changes.
- **How do I block one IP address or range?** Blocking rules → "Blocked IP ranges": one address or range per line (for example `203.0.113.7` or `203.0.113.0/24`).
- **How do I see whether a visitor would be blocked?** Overview → Test an IP address.
- **How do I stop blocking for a while?** Overview → Pause 1 hour / 6 hours / 24 hours. Or untick "Turn on blocking" and save.
- **Can I block only the login page and the admin area?** Yes: Blocking rules → Where to block → "Only login, XML-RPC, the REST API and the admin area".

**ASN and countries**

- **What is an ASN?** The number of a network on the internet (a provider, a host, a cloud). See "What is an ASN, and how do I find it?" above.
- **How do I find the ASN of an IP?** In the plugin: Overview → Test an IP address. On the web: `https://ipinfo.io/8.8.8.8` (replace 8.8.8.8 with the address).
- **How do I find my own ASN?** Overview → Your connection → Network.
- **Which networks are safe to block?** Hosting companies you do not use; not internet providers of people, not search engines. See "What is safe to block".
- **Which countries are safe to block?** Far-away countries with no visitors and no services you need. See "What is safe to block".
- **Will my own country ever be blocked?** Not as a country: it is added to Protected countries when you save country rules.
- **Why are the flags pictures and not emoji?** Windows does not draw flag emoji (it shows two letters). The plugin has its own flag picture for every country, the same on every system.
- **Two or three letters for countries?** Two letters (ISO 3166-1 alpha-2, for example `RU`, `IL`); the search box also finds names.

**Safety and lock-out**

- **What if I block myself?** If the 10-minute trial is running, wait: the old rules come back. Otherwise open your secret emergency link and use a backup code or an e-mailed code.
- **I lost the secret link and the backup codes.** Log in through FTP or your host's file manager and rename the folder `wp-content/plugins/country-asn-block`, or add `define( 'CASNB_DISABLE', true );` to `wp-config.php`. Both turn blocking off; undo it afterwards.
- **Are administrators blocked?** Logged-in administrators are never blocked by default. Your confirmed address is on the allow list.
- **Does blocking stop updates or e-mail?** No. Only incoming visits are checked. WordPress, plugin, theme and system updates and outgoing e-mail keep working.
- **Does it stop search engines?** Only if you block their country or network. Add the ready-made "Search engines" list to "Always allow" first.
- **Will SSL certificates still renew?** Yes: "Never block SSL certificate checks" is on by default.

**Running it**

- **Where is the database kept, and is it updated?** In a private folder of its own (the Database tab shows where). The plugin checks for a new edition every day and installs it by itself (DB-IP publishes one every month); the Database tab shows the date.
- **Does it slow my site down?** A lookup takes about 0.015 ms. Nothing is fetched from the internet while visitors browse.
- **What is the box at the top, "N things need your attention"?** All of the plugin's notices, in one place (2.0.3). Red first (act now, for example the emergency sign-in was used), then yellow (check it), then blue (information). A red or yellow "!" means something to fix or check; a blue "i" is only for your information. Red ones are always shown; after three the rest is folded behind **Show N more**. Each one has its own button or link; most disappear by themselves once the matter is fixed. The bar above it ("Saved.") is the result of what you just did.

  ![The notices box](guide-screenshots/33-notices-box.png)
- **What does a blocked visitor see?** Only a short page "Access blocked" with one sentence: no IP address, no reference, no credit (2.0.2). You can change the title and the sentence, and add a contact address, on Blocking rules.
- **A visitor says he is blocked by mistake.** Ask for his IP address (any "what is my IP" website shows it) and type it in Overview → Test an IP address: you see the country, the network and the rule. Then add his address to the allow list (Lock-out safety) or his network to "Always allow these ASNs".
- **Does it work with Cloudflare, nginx or a load balancer?** Yes; choose the right option on Setup step 1 or on the IP detection tab.
- **What is "Server level"?** An optional extra that applies the same block list in nginx or the firewall, before WordPress. You do not need it to start.
- **What does deleting the plugin remove?** Its settings, its scheduled job and the data folder this site created. Folders of other sites (for example a staging copy) are left in place.
- **Which PHP and WordPress versions?** PHP 8.3 or newer and WordPress 6.4 or newer; tested with WordPress 7.2 on PHP 8.3, 8.4, 8.5 and 8.6 (see [Tested with](#tested-with)).

## More details

### Several databases at once (fallback, strict, comparison)

The plugin always asks the **main database** (the source you chose) first. You can keep **up to 3 extra databases** next to it (Database tab, "Several databases"), for example IPtoASN next to DB-IP. They are asked in the order shown, and how they are used is your choice:

| Mode | What happens | When to use it |
|---|---|---|
| **Fill gaps** (default) | The main database decides. Only when it does not know an address's network or country, that value is taken from the first extra database that knows it. When both know it and disagree, the main database wins. | Recommended: fewer "unknown" visitors, same accuracy. |
| **Main database only** | Extra databases are never used for blocking, only for the comparison table. | You want one predictable source. |
| **Strict** | An address is blocked when **any** installed database matches one of your block rules, even if the main database does not. | Maximum blocking. Also more mistakes: old or wrong data in one database is enough. |

Server-level rule files are always built from the main database. Every extra database is downloaded when you save, updated with the main one every day, and its credit is added to the credit line when its license asks for one. A MaxMind copy kept as an extra database follows the same 30-day rule.

**Compare the databases for one address:** type any IPv4 or IPv6 address in "Test an IP address" (Overview tab, also on the Database tab). Under the decision you see a table with one column per installed database (up to 4, left to right) with the ASN number, ASN name, country and range each one gives, and the build date of each database. Cells where the databases disagree are highlighted, so an outdated database is easy to spot. A line under the table says which database gave the ASN and the country used for the decision.

### IPv6

IPv6 is fully supported: visitors, the allow list, blocked ranges, the test tool and server-level rules all work with IPv6, and IPv4 addresses written as IPv6 (`::ffff:8.8.8.8`) are looked up as IPv4. Tested on 2026-12-09 with real files: DB-IP Lite and IPtoASN both return the right network for Google `2001:4860:4860::8888` (AS15169), Cloudflare `2606:4700:4700::1111` (AS13335) and Facebook `2a03:2880:…` (AS32934); the MaxMind GeoLite2 test files return network and country for IPv6 addresses too. The IPinfo Lite sample file contains no IPv6 networks, so IPinfo was checked with IPv4 only; it uses the same file format and lookup code.

## Emergency login: get back in when a rule blocks you

**Set it up right after installing, before you block anything (about 3 minutes):** Country Block → **Emergency login**. The Setup screen and the Dashboard remind you until it is done.

![Setup reminder](docs/screenshots/22-door-setup-card.png)

**Prepare (once):**

1. **Verify your e-mail address.** Type it, click **Send a confirmation code**, type the 6-digit code from the e-mail (valid 10 minutes, 5 tries), click **Verify**. Emergency e-mails go *only* to this verified address.
   ![Step 1](docs/screenshots/24-door-email-code-entered.png)
2. **Create your secret link** and save it (password manager or printout). It stays on this tab in a field with **Copy**, for administrators only, and is never e-mailed; **Refresh link** replaces it. It is stored encrypted with the keys in `wp-config.php`.
   ![Step 2](docs/screenshots/25-door-link-created.png)
3. **Create your backup codes** (10 one-time codes) and download, print or copy them. Shown once; only hashes are stored.
   ![Step 3](docs/screenshots/26-door-codes-created.png)

![Emergency login ready](docs/screenshots/27-door-tab-ready.png)

**On the day you are blocked:** (no link at hand? see "No link at hand? A VPN" below)

1. Open the secret link on the blocked device. It works from blocked countries and networks; a wrong or missing link gets the normal block page, so the page cannot be found by guessing.
   ![Emergency sign-in page](docs/screenshots/29-door-page.png)
2. **Send me a code**: type your verified e-mail address, click **Send code**, type the 6-digit code (valid 10 minutes, works once). A different address gets the same answer but nothing is sent.
   ![Code sent](docs/screenshots/30-door-code-sent.png)
   **or Enter backup codes**: paste one code or your whole saved list, **one code per line** (dashes, spaces and small letters do not matter; pasting the downloaded file works). Only one matching code is used up.
   ![Paste backup codes](docs/screenshots/33-door-paste-codes-phone.png)
3. **You are let through**: this device's address may open the whole site for 24 hours. Click **Continue to the WordPress login** and log in with your normal user name and password (two-factor plugins still ask for their code).
   ![Let through](docs/screenshots/31-door-success.png)

**Who is told.** Every opening of the emergency page, every code request (with the address that was typed), every sign-in and a lock after wrong codes are e-mailed to **every user with the Administrator role** (read from WordPress → Users; the address under Settings → General only when no administrator has a valid address). A sign-in is also e-mailed to the verified address. Each notice has the IP address, the connection address as the server sees it, the browser and the time; one e-mail per person, sent after the page so it never slows it down; never the link or a code. **Send a test notification** on the Emergency login tab checks that they arrive. The last 50 events are listed there with IP address and browser.

![Who is told](docs/screenshots/47-door-notify-recipients.png)

**Where codes go.** The code that confirms an e-mail address goes to the address typed in the plugin's admin screen. The 6-digit sign-in code on the emergency page goes only to the **last verified address** (not to administrators, not to any other address typed on the page).

**When the site cannot detect visitor addresses** (for example a wrong proxy setting, which blocks everybody), the pass is kept in **this browser** only: a signed cookie valid 24 hours. Log in and fix IP detection. Creating new backup codes or a new link ends every pass.

**Codes are never wasted.** A backup code or e-mailed code is used up only after the pass has been stored. Wrong codes close the page only for the address that typed them (10 in an hour); there is no lock for everybody, so a stranger cannot lock you out with wrong codes. Typing a wrong e-mail address does not count as a wrong code.

**Each visitor gets an own e-mailed code** (since 1.2.2). The code is tied to the browser that asked for it (a random cookie set when the page opens; without cookies, its address), so somebody else who has the link cannot replace your code, use it or burn it with wrong tries. Since 1.2.3 it keeps working when your phone moves from Wi-Fi to mobile data. Backup codes made before 1.2.2 still work, also when you paste the whole list; the plugin recommends creating new ones. At most **50 code e-mails a day** are sent; after that the page says honestly that no more codes are sent today (it never claims a code is on its way), administrators get one notice, and backup codes still work.

**Changing the address.** When the verified address is changed or removed, every administrator is told, and the old address gets the notice too, so a change you did not make does not go unnoticed.

**No link at hand? A VPN.** Try to reach your login page from another network through a VPN, for example the free one built into the Opera browser (a third-party product, not connected to this plugin), with a location in a country you do not block. Three limits: it works only if the VPN server's country and network are not blocked by your own rules; it does not help when the lock-out comes from broken IP detection or from server-level blocking; Opera's VPN covers only browsing inside Opera. After logging in through the VPN the plugin remembers that address as an administrator address for 7 days, and everyone using the same VPN address is let through too: fix your rules, then remove it under **Lock-out safety → Administrator IPs allowed automatically** (**Remove**), so the plugin forgets the VPN address.

![Help tab: locked out, in this order](docs/screenshots/37-help-locked-out.png)

**One-click emergency link (last resort).** Shown on the Lock-out safety tab in a field with a **Copy** button; **Refresh link** makes a new one (the old one stops working). It is never e-mailed. Opening it shows the same code form; with a backup code or an e-mailed code, blocking is **paused for the whole site for 60 minutes** and resumes by itself; your settings are not changed. Without a code the link changes nothing. It works once, every use is e-mailed to the administrators and shown in WordPress. Links e-mailed by version 1.2.0 or older (which turned blocking off with one click) stop working with the 1.2.1 update; WordPress tells you once.

**Both links are shown to administrators only and never e-mailed.** They are stored encrypted with the keys in `wp-config.php` (a copy of the database alone does not reveal them). Links made by older versions were kept only as a scrambled hash and cannot be shown: click **Refresh link** once.

![The one-click link on Lock-out safety, with Copy and Refresh](docs/screenshots/39-one-click-link-panel.png)

![The one-click link asks for a code](docs/screenshots/38-one-click-link-page.png)

**What it does and does not do**

- It gets you past the **country and network rules only**. It never logs anyone in: WordPress's own login, your password and any two-factor or security plugin still apply. A leaked code alone never opens the admin area.
- Limits: e-mailed codes are 6 random digits (CSPRNG), valid 10 minutes, one use, 5 tries; one code per visitor (device); at most 1 code a minute and 5 an hour per address, 50 code e-mails a day for the site (then an honest message and one notice). After 10 wrong codes in an hour the page refuses codes from that address for an hour and e-mails you; there is no lock for everybody. Every use is e-mailed to you, shown as a red notice in WordPress and logged with address and time; a let-through device can be removed at once.
- **Your login address is saved with the link.** When you create the secret link, the plugin checks the *real* login address at that moment, with all plugins active (security plugins often move `wp-login.php`), saves it, and sends you there after a correct code.
- **If your login address changes after you created the link** (new security plugin or setting), WordPress shows a red notice: **create a new secret link**. Creating it erases the previous link from the database and ties the new link to the current login address. Save the new link and discard the old one.
- **Server level:** the nginx and Apache rules of the server kit let exactly the link shape `/?casnb_door=<48 letters and digits>` reach WordPress, and a let-through device is removed from the server-level list within about a minute. **Firewall-level** blocking (nftables / ipset) drops blocked addresses before the web server, so the link cannot help there: keep an allowed address, SSH or your hosting panel as a way in.
- The 24-hour pass is for the device's **IP address**. People who share that address (an office network, a hotel, a mobile carrier) are let through too for those 24 hours. Remove the address under **Devices let through** once your rules are fixed.
- The secret link appears in your web server's **access log**, like every address that is opened (and in a CDN's logs, if you use one). Keep logs private; if they may have leaked, create a new link.
- Tested live: 67 tests (blocked visitor, both ways in, wrong / reused / expired codes, try limits, lock, pass expiry, moved login address, server-level list) plus a browser run on desktop and phone. See `docs/QA-REPORT.md`.

## Credits on your public site: required

The free databases are licensed on the condition that **your website** credits them where it uses them. The plugin can do this for you, and you must choose one of these two (Setup step 2, or the Database tab). Since 2.0.2 the block page shows no credit (it says only that access is blocked); a site that had chosen "on the block page" is asked to choose again after the update, and blocking keeps working meanwhile.

| Option | Where the credit appears | Verified live |
|---|---|---|
| **Footer line** | small line at the bottom of every public page | ✓ |
| **Elsewhere, by yourself** | put the shortcode `[casnb_credit]` on a public page you choose, e.g. your privacy page; it prints the credit of the database in use, with its link | ✓ |

**The credit in the plugin's admin page, in this README and on the WordPress.org page is not enough on its own:** those credit the plugin, not your website's use of the data. DB-IP asks for a link "on pages that display or use results"; CC BY and CC BY-SA accept any reasonable manner for the medium, which for a website means a visible credit on the site. If you choose "elsewhere", put the shortcode on a public page. IPtoASN (public domain) needs no credit. This is general information, not legal advice; ask a lawyer if you need certainty.

## When updates fail: what is removed after 30 days

| Database | If updates keep failing |
|---|---|
| **MaxMind GeoLite2** | **Removed 30 days after the last successful update** (the GeoLite license forbids using older data). From the first failure, a red line shows the removal date. On that day the files are deleted, you get an e-mail, and **nothing is blocked by those files** until a download succeeds. |
| DB-IP Lite (default) | **Not removed.** Kept and used; it only gets older. |
| IPinfo Lite | **Not removed.** Kept and used; it only gets older. |
| IPtoASN | **Not removed.** Kept and used; it only gets older. |
| Your own uploaded file | Not removed (you are responsible for its license). |

Failed updates are always shown with date and reason on the Database tab and as a WordPress notice.

## Where the database file is, and replacing it by hand

The files `asn.mmdb`, `country.mmdb` or `combined.mmdb` live in one private folder. When the server allows it, the folder is **next to** the WordPress folder, outside the public web root (for example `/var/www/country-asn-block-data-<random>/`); otherwise `wp-content/uploads/country-asn-block-<random>/`, protected by `.htaccess` and a random name. The **Database** tab shows the exact path and the files. Choose it yourself with:

```php
define( 'CASNB_DATA_DIR', '/var/lib/casnb-data/example.com/' );
```

**Reading the files needs nothing installed.** Every source (DB-IP, IPtoASN, IPinfo, MaxMind, your own uploads) uses the same MMDB file format and is read the same way, by MaxMind's open-source MMDB reader for PHP that is part of this plugin, in plain PHP. No PHP extension (not even `gmp` or `bcmath`), no database server and no installation step are needed; it does not touch MySQL or any other database tool. It runs under its own name inside the plugin (`Casnb\Vendor\MaxMind\Db\Reader`), so it cannot clash with another plugin that brings its own copy or with the optional `maxminddb` PHP extension. A lookup takes about 0.015 ms.

![Database tab: nothing to install](docs/screenshots/46-database-reader.png)

**If the folder can no longer be read** (after a server move, a restored backup, or a new server rule such as `open_basedir` or changed permissions), the plugin notices it without filling the error log: it first looks for the same folder next to WordPress and in the uploads folder (a site moved together with its folder is found again), otherwise it records the loss, keeps blocking with the databases included in the plugin, shows a red notice, and makes a new private folder the next time an administrator opens WordPress. Click **Download now** to fill it.

**Which site owns the folder** (since 1.2.3). The file `owner.txt` in the folder has a `created-by` line with a key made from the address of the site that created the folder, and `adopted-by` lines for sites that used a folder they did not create. Deleting the plugin deletes the folder only on the site in the `created-by` line. A folder of another site (for example the live site's folder seen from a staging copy) is never used and never deleted; the copy makes its own folder and shows a notice naming the other site. A folder made by 1.2.2 or older says nothing reliable about its creator, because a staging copy and the live site can both point at it. No site takes it over or deletes it, in any update order: at the next administrator visit (or the daily job) each site copies the databases into a new folder of its own and switches to it, the old folder stays unchanged, and a notice names the other sites that used it. Delete the old folder by hand when none of them runs an older version any more. `wp casnb status` and the Database tab show the folder status in one line. **Exactly one copy (2.0.0).** Right after an update many administrator requests arrive together (the page, Heartbeat, other tabs). One request copies at a time; every change to the plugin's internal state is written one at a time and based on what is stored in the database at that moment, so no request can bring back the old folder; and before making a folder the plugin looks for a copy of the same old folder that this site already made (a `copied-from` line in its `owner.txt`) and uses it. Versions 1.2.3 to 1.2.5 could still make a second copy now and then; such a copy is shown on the Database tab as "Unused copy of the data folder made by this site" with a **Delete** button, and deleting the plugin removes it too.

Replace the database: upload on the Database tab (chunked, checked), copy by SFTP into the "incoming" folder and click Import, `wp casnb import-db /path/file.mmdb`, or (experts) overwrite the file directly after selecting "My own MMDB files". **At your own risk:** upload only data you are legally allowed to use, and credit it as its license asks.

### Where each database comes from, and how to get a key

| Database | Account / key | Where to get it | Where it goes in the plugin |
|---|---|---|---|
| **DB-IP Lite** (default) | none | [db-ip.com/db/lite.php](https://db-ip.com/db/lite.php), files in [download.db-ip.com/free](https://download.db-ip.com/free/) | nothing to enter; the country part is already **inside the plugin** |
| **IPtoASN** | none | [iptoasn.com](https://iptoasn.com/), MMDB files from [ip-location-db on GitHub](https://github.com/sapics/ip-location-db) | nothing to enter |
| **IPinfo Lite** | free account + **token** | 1. [ipinfo.io/signup](https://ipinfo.io/signup) → 2. activate the free "IPinfo Lite" plan on the dashboard → 3. copy the token at [ipinfo.io/account/token](https://ipinfo.io/account/token) | Database tab → IPinfo card → **IPinfo token (secret)** |
| **MaxMind GeoLite2** | free account + **Account ID + license key** | 1. [maxmind.com/en/geolite2/signup](https://www.maxmind.com/en/geolite2/signup) → 2. Account → [Manage License Keys](https://www.maxmind.com/en/accounts/current/license-key) → "Generate new license key" (answer No to "GeoIP Update") → 3. copy the key at once (shown only once) and the Account ID above the key list | Database tab → MaxMind card → **Account ID** and **license key (secret)** |

The plugin shows these links and steps in each source's card on the Database tab. Secret fields are password fields: once saved they are never shown again ("✓ saved, hidden"); leaving them empty keeps the saved value. To keep secrets out of the database entirely, put them in `wp-config.php`; the fields are then locked:

```php
define( 'CASNB_IPINFO_TOKEN', 'your-ipinfo-token' );
define( 'CASNB_MAXMIND_ACCOUNT_ID', '123456' );
define( 'CASNB_MAXMIND_LICENSE_KEY', 'your-maxmind-license-key' );
```

Secrets are sent only to their own provider over HTTPS and are deleted with the plugin.

![Sources with links, steps and key fields](docs/screenshots/51-database-sources-howto.png)

### The databases included in the plugin

The plugin ships with **two** DB-IP Lite databases (December 2026 edition, CC BY 4.0): **country** data for IPv4 and IPv6 (`data/starter/dbip-country-lite-2026-12.mmdb`, 8.4 MB) and **network (ASN)** data for IPv4 and IPv6 (`data/starter/dbip-asn-lite-2026-12.mmdb`, 9.7 MB). Both are the complete files as DB-IP publishes them, unchanged. Blocking by country and by network therefore works right after installation, before anything is downloaded. Sources and checksums: `data/starter/README.txt`.

![Setup: blocking works with the included databases](docs/screenshots/50-setup-starter.png)

- It is used **only until a database is downloaded or uploaded**; then the downloaded files win and the included file is ignored. It is never changed or deleted by the plugin.
- Both files cover **IPv4 and IPv6** (since 1.2.2; 1.2.1 had only the IPv4 part of the network file, so network rules did not work for IPv6 visitors until a download). The download (**Download now** on Setup step 2, or **Download latest from DB-IP** on the Database tab) only brings newer data; it starts only when you click.
- It gets older every month. Click **Download now** for current data.
- Its credit, "IP Geolocation by DB-IP", is shown wherever you chose to credit the data.
- **Why only these two:** WordPress.org accepts plugin ZIP files under 10 MB (a hard limit of the submission form). The two full DB-IP files (about 9.7 MB networks and 8.4 MB countries, 18 MB unpacked) compress to a ZIP of about 9.94 MB, just under the limit; to make room, the release ZIP leaves out this manual, the README and the changelog (they are here on GitHub, as the WordPress.org developer FAQ advises). The plugin's build refuses to make a ZIP of 10,000,000 bytes or more. All four free files together are about 35 MB, so the IPtoASN files cannot be added (and the IPtoASN country file agreed with DB-IP on only 78 % of addresses). MaxMind data may not be redistributed without a paid license.

## Data sources and credits

| Source | Role | License | Credit |
|---|---|---|---|
| [DB-IP Lite](https://db-ip.com/db/lite.php) | **Default** (country + ASN, monthly); its country file is also **included in the plugin** as a starter | CC BY 4.0 | IP Geolocation by DB-IP |
| [IPtoASN](https://iptoasn.com/) via [ip-location-db](https://github.com/sapics/ip-location-db) | Second free choice (daily, best for ASN); mirror also used as DB-IP fallback | PDDL 1.0 | not required |
| [IPinfo Lite](https://ipinfo.io/products/free-ip-data-downloads) | Optional (free token) | CC BY-SA 4.0 | IP address data powered by IPinfo |
| [MaxMind GeoLite2](https://www.maxmind.com/en/geolite-free-ip-geolocation-data) | Optional (free key) | GeoLite EULA + CC BY-SA 4.0 | This product includes GeoLite Data created by MaxMind |

One database is included in the plugin: DB-IP Lite country data (see below). The credit of the database in use is shown at the top of the plugin's admin page. **On the public site a credit is required:** choose the block page, a footer line or the `[casnb_credit]` shortcode on a public page (see [Credits on your public site](#credits-on-your-public-site-required)).

## Quality checks

### Tested with

Each version of PHP below ran WordPress 7.2 with this release installed, and live test suites ran against it through nginx (the same suites, unchanged). PHP 8.3.6 ran under Apache with mod_php (as most hosts do); 8.4.28, 8.5.13 and 8.6.0 ran under the PHP built-in web server in Apache's place, with 8 workers. The unit and integration tests ran on each version from the command line.

| | PHP 8.3.6 | PHP 8.4.28 | PHP 8.5.13 | PHP 8.6.0 |
|---|---|---|---|---|
| WordPress 7.2, live suites through the web server | 571/571 (Apache: 15 suites, updates, database failure) | 213/213 ¹ | 213/213 ¹ | 213/213 ¹ |
| Unit and integration tests (command line) | 207/207 | 207/207 | 207/207 | 207/207 |
| PHP warnings from the plugin | none | none | none | none |

¹ The 10 suites that cover what a visitor and an administrator do: setup and rules, emergency login, login scope, one-click rescue link, allow lists, server addresses, first-time setup, block page, one-time records and the notices box. In version 2.0.1 all 12 older suites also passed on these versions.

Apache with PHP 8.4–8.6 was not available in the test environment (only command-line builds of those versions), so they ran under the PHP built-in web server. The updates from older versions, the race test and the database-failure test ran on PHP 8.3.6 under Apache, on SQLite and on MariaDB 10.11.

**Redis object cache (2.0.3):** with the Redis Object Cache plugin 3.1.1, Redis 7.0.15 and PhpRedis 5.3.7 on MariaDB 10.11: 10 suites 213/213, race 5/5 + 30/30 (always exactly one new data folder), database failure 10/10.

A first-time user test (24 steps, from installing to blocking Russia and AS24940) ran on the release, with no problems found.

**Boxes (2.0.4):** on all 12 tabs at 9 widths (1280 to 320 px) no content is outside its box: 27/27 checks pass (tests/box-overflow-browser.py).

- **Plugin Check** (the official WordPress.org tool, version 2.2.0), run on the release ZIP with all categories, experimental checks and low-severity errors and warnings: **no errors, no warnings**. Output: `plugin-check-output.txt` in the release package.
- **PHP_CodeSniffer** with the WordPress Coding Standards and PHPCompatibility (PHP 8.3+): clean.
- **Unit and integration tests**: 207 tests pass on PHP 8.3.6, 8.4.28, 8.5.13 and 8.6.0 with real DB-IP and IPtoASN files (`php tests/run-tests.php /path/to/mmdb-folder`).
- **Acceptance tests** in a browser on WordPress 7.2 behind nginx → Apache: setup, rules, trial, CSV downloads, server check with real server output, existing-blocks report and download, block page for a blocked visitor, certificate-check path open. Emergency login, lock-out safety, server addresses, allow lists, cleanup on delete, and real updates from 1.2.0, 1.2.1, 1.2.2, 1.2.3, 1.2.4, 1.2.5, 2.0.0 and 2.0.1 (including server-level blocking after the data folder moved). The race test (`tests/race-acceptance.sh`) holds the moment between reading and writing the plugin's state open on purpose and sends 16 administrator requests at once, on SQLite and on MariaDB: always exactly one new data folder. The database-failure test (`tests/db-read-failure-acceptance.sh`) makes the read of the plugin's state fail, from WP-CLI and in a real admin page: nothing is lost (2.0.1). The one-time-records test (`tests/one-time-records-acceptance.sh`) makes saving fail during a rule change and an emergency login: nothing is done halfway (2.0.2). Also tested with a Redis object cache on MariaDB (2.0.3): the plugin reads its state straight from the database when it writes, so a cached copy never hides a change. All suites are in `tests/` (`*-acceptance.sh`); details in `docs/QA-REPORT.md`.

## Repository layout

```
country-asn-block.php      bootstrap
includes/                  PHP classes (one per file)
assets/                    admin CSS and JS
data/                      countries.json (ISO 3166-1), notices.json (bundled messages)
languages/                 translation template (GitHub only, not in the WordPress.org ZIP)
vendor/maxmind-db-reader/  MaxMind DB Reader (Apache-2.0, namespace renamed)
server/                    server kit sources (embedded in includes/class-server-kit.php for WordPress.org)
docs/                      manual, knowledge base, QA report, plan, dev log
tests/                     unit test runner and live acceptance suites
bin/                       build scripts
.wordpress-org/            WordPress.org banner, icon and screenshots (SVN assets folder)
```

Build the release: `bin/build.sh` creates `country-asn-block.zip` (WordPress.org) and the source ZIP.

## License

Country & ASN Block is licensed under the GNU General Public License, version 2 or (at your option) any later version. See [LICENSE](LICENSE). The plugin is provided "as is", without warranty of any kind; see [Use at your own risk](#use-at-your-own-risk).

The bundled MaxMind DB Reader for PHP is licensed under the Apache License 2.0 (see `vendor/maxmind-db-reader/LICENSE` and `NOTICE.txt`). Because Apache 2.0 code may be combined with GPLv3 code, the plugin as a whole is distributed under GPLv3, which "or any later version" allows.
