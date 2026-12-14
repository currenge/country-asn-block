# Country & ASN Block: the complete manual

Version 1.2.1, December 2026. Written in plain English for site owners. You do not need to be a programmer to follow it. When a step needs a server command, the manual tells you which one, and the plugin shows it with a "Copy" button.

> **Use at your own risk.** The plugin is provided "as is", without warranty of any kind. Test it on a staging copy of your site first and keep current backups. See [Use at your own risk](#21-use-at-your-own-risk-and-licenses).

## Contents

1. [What the plugin does, in one minute](#1-what-the-plugin-does-in-one-minute)
2. [Words used in this manual](#2-words-used-in-this-manual)
3. [Before you start](#3-before-you-start)
4. [Install and activate](#4-install-and-activate)
5. [The 3-step setup](#5-the-3-step-setup)
6. [Choose what to block](#6-choose-what-to-block)
7. [Turn blocking on safely (trial mode)](#7-turn-blocking-on-safely-trial-mode)
8. [The Overview tab and pausing](#8-the-overview-tab-and-pausing)
9. [Lists, downloads and backups](#9-lists-downloads-and-backups)
10. [Never lock yourself out](#10-never-lock-yourself-out)
11. [Emergency login: get back in when a rule blocks you](#11-emergency-login-get-back-in-when-a-rule-blocks-you)
12. [The IP database](#12-the-ip-database)
13. [Where the database file is, and how to replace it by hand](#13-where-the-database-file-is-and-how-to-replace-it-by-hand)
14. [Credits for the data providers](#14-credits-for-the-data-providers)
15. [IP detection: nginx, Apache and Cloudflare](#15-ip-detection-nginx-apache-and-cloudflare)
16. [Server check: let the plugin learn your server](#16-server-check-let-the-plugin-learn-your-server)
17. [Report of blocks that already exist on the server](#17-report-of-blocks-that-already-exist-on-the-server)
18. [Server-level blocking (advanced)](#18-server-level-blocking-advanced)
19. [What blocking can break, and what it never breaks](#19-what-blocking-can-break-and-what-it-never-breaks)
20. [Other firewalls on the same server](#20-other-firewalls-on-the-same-server)
21. [Messages from the developer](#21-messages-from-the-developer)
22. [Use at your own risk, and licenses](#22-use-at-your-own-risk-and-licenses)
23. [Troubleshooting](#23-troubleshooting)
24. [Protection against AI-driven bots and attacks](#24-protection-against-ai-driven-bots-and-attacks)

---

## 1. What the plugin does, in one minute

Every visitor reaches your website from an IP address. Each address belongs to a **country** and to a **network**. A network is run by a company: a home internet provider, a mobile carrier, a hosting company or a big cloud such as Amazon. Every network has a number, the **ASN**.

The plugin looks up each visitor's country and network in a free database that is stored **on your own server**, in a fraction of a millisecond. If the visitor matches one of your rules, they see a short "Access blocked" page instead of your site. Nothing about your visitors is sent anywhere.

The benefit: you can stop most bots, spam and attack traffic that come from cloud servers or from countries you do not serve, without slowing your site down and without paying for a service.

## 2. Words used in this manual

- **IP address**: the number that identifies a device on the internet, for example `82.80.0.1` (IPv4) or `2a00:1450::1` (IPv6).
- **Country code**: the two-letter **ISO 3166-1 alpha-2** code of a country, for example `IL` for Israel, `US` for the USA, `DE` for Germany. The plugin blocks and allows countries by this **two-letter** code, because that is what the IP databases return. The three-letter code (alpha-3, for example `ISR`) is shown for reference only.
- **ASN**: Autonomous System Number, the number of a network. `AS15169` is Google, `AS13335` is Cloudflare, `AS24940` is Hetzner.
- **CIDR range**: a block of addresses written as `address/size`, for example `203.0.113.0/24` (256 addresses).
- **MMDB file**: the database file format the plugin reads.
- **Proxy**: a server between the visitor and your site (nginx in front of Apache, Cloudflare, a load balancer).
- **Site level**: blocking done by the plugin inside WordPress.
- **Server level**: optional blocking done by the server's web server or firewall, before WordPress runs.

## 3. Before you start

> **Back up first, before you activate the plugin.** Make a full backup of your WordPress installation: all files (including `wp-content` and `wp-config.php`) and the database. If your site runs on a cloud server (for example **AWS** EC2 or Lightsail), also take a **snapshot** of the server or its disk. If you can, keep a copy of the backup on your own computer, so you still have it when the server or the hosting account cannot be reached. A wrong rule can lock out visitors or you; a backup always takes you back to a working site.
>
> ![Setup starts with the backup reminder](screenshots/05b-setup-backup-first.png)

- WordPress 6.4 or newer (tested with 7.2) and PHP 8.3 or newer (tested with 8.3.6, 8.4.28, 8.5.13 and 8.6.0).
- An administrator account.
- A working e-mail on the site, so you receive the emergency codes and notices. If you are not sure, install an SMTP plugin first.
- The backup and, on a cloud server, the snapshot described above.
- Optional, for the server parts: SSH access with `sudo`.

## 4. Install and activate

1. In WordPress go to **Plugins → Add New Plugin**, search for "Country & ASN Block", click **Install Now**, then **Activate**. (Or upload the ZIP file with **Upload Plugin**.)
2. After activation, **nothing is blocked yet**. The plugin:
   - adds a menu item **Country Block** right under Dashboard, with sub-items for each part;
   - puts your current IP address on its allow list;
   - shows the Setup screen, which starts with a reminder to back up first.
   It sends no e-mail by itself. Set up **Emergency login** (part 11) right after the setup.

![The plugin menu after activation](screenshots/01-plugins-menu.png)

## 5. The 3-step setup

Open **Country Block → Setup**. Blocking cannot be turned on until all three steps are done. This is on purpose: each step protects you from a common mistake.

![Setup, first visit](screenshots/02-setup-first-run.png)

### Step 1: Confirm your IP address

**Why:** if the plugin reads the wrong address, either everybody looks like the same visitor (nothing is blocked) or you are blocked yourself.

1. Look at "Your address as the plugin sees it".
2. Open any "what is my IP" website in another tab and compare.
3. If they are the same, click **Yes, … is my address**.
4. If they differ, click how your site is connected: **Directly**, **nginx or another proxy on this server**, or **Cloudflare**. The address updates. Then confirm it.

Not sure how your server is built? Use the [Server check](#15-server-check-let-the-plugin-learn-your-server); it tells you and sets this up for you.

![After choosing nginx](screenshots/03-setup-after-proxy-choice.png)

### Step 2: Download the IP database

Click **Download now**. The plugin downloads DB-IP Lite (free, no account) and checks it before it uses it. It takes less than a minute. From now on the database is updated automatically every day (see [The IP database](#11-the-ip-database)).

![Database downloaded](screenshots/04-setup-database-downloaded.png)

### Step 3: Choose how the data provider is credited

The free databases ask for a short credit, such as "IP Geolocation by DB-IP". Choose where it appears: in a small line at the bottom of every page, or "I credit it elsewhere myself" (for example on your privacy page with the shortcode `[casnb_credit]`). See [Credits](#13-credits-for-the-data-providers).

![Setup ready](screenshots/05-setup-ready.png)

## 6. Choose what to block

Open **Country Block → Blocking rules**.

![Blocking rules](screenshots/06-rules-filled.png)

### Where to block

- **The whole site**: every page. Use it when you do not want visitors from certain places at all.
- **Only login, XML-RPC, the REST API and the admin area**: your public pages stay open to everybody, but bots cannot try passwords. Good for shops and blogs with international readers.

### SSL certificate checks

Keep **Never block SSL certificate checks** on. Let's Encrypt and other certificate companies check your domain from several countries and clouds. With this on, only the two folders they read stay open: `/.well-known/acme-challenge/` and `/.well-known/pki-validation/`. Nothing else.

### Countries

Choose a mode:

- **Block the selected countries**: visitors from those countries are blocked; everybody else is allowed.
- **Allow ONLY the selected countries**: only visitors from those countries are allowed; **every other country is blocked**. This is strict. It also blocks search engines, payment confirmations and monitoring services from other countries, unless you allow their networks.

Type a country name or its two-letter code in the search box and press Enter, or tick the boxes. When you switch between the two modes, the plugin tells you in plain words what the switch means.

Your own country is added to **Protected countries** when you save, so a country rule never blocks it. Network rules still apply.

### Networks (ASN)

Type network numbers as **AS13335**, **ASN 13335** or **13335** (1 to 4294967295), separated by commas, spaces or new lines. Anything else (for example `-4`, `AS0x10`, `AS-13335`) is not saved and is listed after saving as "not understood", so a typo never blocks a different network. Imported files are checked the same way.

If you block networks that well-known services use (Cloudflare, Google, Microsoft, Amazon, Meta, Apple, Fastly, Akamai), the tab lists what that breaks:

![Warning for well-known networks](screenshots/44-rules-network-warning.png)

Type or paste network numbers into **Blocked ASNs** and click **Add**. You can write them in any form; the plugin finds every number by itself:

`13335` · `AS13335` · `as13335` · `ASN 13335` · `AS-13335` · `13335, AS15169; as16509` · one per line.

Other ways to add networks:

- **Find the ASN of an IP**: type an address (for example from your server log) and click **Look up & add**.
- **Find a network by company name**: type "hetzner", "amazon" or "ovh" and click a result.
- **Ready-made lists** at the bottom of the page: large cloud and hosting providers (to block), search engines and social networks (to always allow).

**Always allow these ASNs** works the other way round: these networks are never blocked, even if their country is. Use it for your CDN, your payment provider, your uptime monitor or search engines.

### Blocked IP ranges (optional)

One address or range per line. Use it for networks that share a big cloud with good services, for example the published address lists of AI crawlers, or the addresses of one attacker. Ranges wider than `/8` (IPv4) or `/16` (IPv6) and private addresses are ignored, so a typo cannot block the whole internet.

### Unknown visitors and the block page

- **Visitors whose IP is not in the database**: "Allow" is recommended.
- **Response code**: 403 is right for most sites.
- **Block page title, message and contact**: optional. Empty fields use a built-in text in your site language (English, Hebrew, Arabic, Russian, French, German, Spanish), right-to-left where needed.
- **Count blocked requests**: counts per day, country and network. No IP addresses are stored.
- **Write each blocked request to the server's error log** (on by default): one clear line per block, in the "message" part of the log line. Where it goes: with Apache and mod_php, the Apache error log of the site (for example `/var/log/apache2/error.log` or the site's own error log); with PHP-FPM, the PHP-FPM log or the file set in `php.ini` (`error_log`); if `WP_DEBUG_LOG` is on in `wp-config.php`, `wp-content/debug.log`. Example from Apache (tested):

  ```
  [Wed Dec 09 13:01:56.214820 2026] [php:notice] [pid 26091] [client 127.0.0.1:40624] Country & ASN Block: blocked 5.9.0.1 - reason: blocked network (ASN rule) - country DE (Germany) - network AS24940 (Hetzner Online GmbH) - ref CAB-261209-A-DE-24940-7935, referer: https://ref.example/page
  ```

  The plugin's text is only the part from "Country & ASN Block:" to the reference. Apache adds the date, level, process and client in front, and its own ", referer: …" at the end when the browser sent one. The plugin never writes into the referer or user-agent fields, and the access log is not changed. The line contains only checked values (address, codes, numbers) and a network name cleaned to letters, digits and simple punctuation, so nobody can slip fake log fields into it. Behind nginx, Apache's "[client …]" shows nginx (127.0.0.1); the plugin's line shows the real visitor address. Turn the option off if your logs must not contain IP addresses.

Click **Save changes** (the button stays at the bottom of the screen while you scroll).

## 7. Turn blocking on safely (trial mode)

Tick **Turn on blocking for this site** and save, or click **Turn blocking on** on the Overview tab.

1. A yellow box appears: **please confirm the new rules**.
2. Open your site in another tab. Check that it works for you.
3. Click **Everything works: keep the new rules**.

If you do not confirm within **10 minutes**, the plugin puts your previous rules back by itself. That is what protects you if a rule locked you out: you just wait 10 minutes. Only the settings that decide who is blocked go back; texts and other settings you changed meanwhile stay.

![Trial banner](screenshots/07-rules-saved-trial.png)

## 8. The Overview tab and pausing

**The notices box (since 2.0.3).** When the plugin has something to tell you, it is shown in one box under the title on every tab of the plugin, for example "3 things need your attention". The most serious comes first: a red "!" means act now (for example, the emergency sign-in was used), a yellow "!" means check it, a blue "i" is only for your information. Red ones are always shown; after three notices the rest is folded behind **Show N more**. Each notice has its own buttons or link. The green or red bar above the box is the result of what you just did (for example "Saved."). On other WordPress screens, such as the dashboard, the plugin's important notices appear as normal WordPress notices.

![The notices box at the top of the plugin](../guide-screenshots/33-notices-box.png)

![Overview](screenshots/09-overview-on.png)

- **Protection**: on, off or paused, and a summary of your rules.
- **Pause blocking**: 1, 6 or 24 hours. The plugin stays active and keeps your rules; nothing is blocked until the pause ends. Use it while you test, or when a service you blocked by mistake must reach your site. **Resume blocking now** ends the pause early.
- **Your connection**: your address, network, country and what the rules would do to you.
- **IP database**: installed files and a button to download the newest version.
- **Test an IP address**: see what the rules would do to any address, without changing anything.
- **Blocked requests**: counts for the last 7 days.
- **Why was someone blocked?** Since 2.0.2 the block page shows only that access is blocked (no IP address, no reference, no credit). Ask the visitor for his IP address and type it in **Test an IP address**. Each block is also written to the server's error log with a reference such as `CAB-261209-C-CN-0-CE2B`; paste it here to see the country, the network and the rule.

## 9. Lists, downloads and backups

Open **Country Block → Lists & export**.

![Lists and export](screenshots/10-lists-export.png)

- **All countries and networks in your rules**: a table with the columns **Date added**, **Type**, **ASN number / country code**, **ASN name / country** and **Rule**. The newest entry is at the top. Click any column title to sort by it (ascending); click again to reverse (descending); an arrow shows the current order. Ten rows are visible at a time; scroll inside the table for the rest (the column titles stay visible). Type in the search box to filter; tick rows and click **Remove selected from rules**. Entries that existed before version 1.2.0 show "before 1.2.0" as their date.
- **Download as CSV** (right next to the search box): each button downloads a CSV file. In Chrome and Edge a "Save as" window opens, so you can browse to the folder where you want to keep the file; other browsers save it in your Downloads folder, or ask where to save it if that is set in the browser. The three tables have two columns each, for Excel or Google Sheets:
  - **Blocked ASNs**: `BLOCKED ASN NUMBER`, `BLOCKED ASN NAME`
  - **Blocked countries**: `BLOCKED COUNTRIES ISO`, `BLOCKED COUNTRIES COUNTRY`
  - **Only allowed countries**: `ONLY ALLOWED COUNTRIES ISO`, `ONLY ALLOWED COUNTRIES COUNTRY`
  A list that does not apply to the current mode downloads with its header only.
- **All rules** (fourth CSV button): every rule with its type. **Backup for import (JSON)**: a file to restore your rules later. The backup includes the country mode, so an "allow only" backup comes back as "allow only".
- **Import**: JSON or CSV from this plugin, or a plain text file with one value per line (`IL`, `AS15169`, `15169`). "Add to the current rules" refuses a file made for the other country mode; "Replace" takes over the file's mode.
- **Country list (ISO 3166-1)**: see the next part.

### The country list and updating it

The plugin ships with the full ISO 3166-1 list (249 countries and territories, plus `XK` Kosovo, which IP databases use). ISO sells its official machine-readable files, so there is no free official JSON. **Update country list now** downloads the same ISO data from the Debian iso-codes project (through the pycountry project on GitHub). If the download fails or looks wrong, you see a message and the plugin keeps working with the list it already has: the last successful update, or the list that came with the plugin. If it keeps failing, please contact the plugin support. Codes used in your rules are never removed by an update.

## 10. Never lock yourself out

Open **Country Block → Lock-out safety**.

![Lock-out safety](screenshots/11-safety.png)

- **Allow list**: addresses that are never blocked, one per line, text after `#` is a note. Ranges that would switch all blocking off are refused and listed after saving: `0.0.0.0/0`, `::/0`, anything wider than /8 (IPv4) or /16 (IPv6), and ranges that together cover more than half of all addresses. If an older version saved such a range, the update removes it and the Overview says so; while one is active the Overview shows a red **Nothing is blocked**.
- **This server's own addresses (always allowed)**: a table of every address the server was ever seen with (the address requests arrive at, network interfaces, host name, the site's DNS records when no proxy or CDN is in front, and a self-check), IPv4 and IPv6, private and public, with the dates first and last seen. New addresses are added at once (also after a server move); old ones are never removed automatically. To remove an old address (for example of the server you left), click **Remove…** in its row: the address is shown with where it was found and when it was last seen, and it is removed only after **Yes, remove this address**. The address the server answers on right now cannot be removed.

  ![Removing an old server address asks first](screenshots/45-server-address-remove-confirm.png) There is no switch to turn this off. If your own detected address is one of these, WordPress shows a red warning: IP detection is wrong and nothing is really blocked.

  ![This server's own addresses](screenshots/36-server-addresses.png)

- **Automatic protection**: local networks and the addresses administrators logged in from (7 days by default).
- **Protected countries**: never blocked as a country. If you remove your own country on purpose, the plugin remembers that and does not add it back by itself.
- **Trial mode**: see part 7.
- **Emergency login** (secret link + backup code or e-mailed code): see part 11. Set it up first.
- **One-click emergency link** (last resort): shown in a field with **Copy**; **Refresh link** makes a new one. Never e-mailed. It shows the same code form as the emergency sign-in page; with a backup code or an e-mailed code it pauses blocking for 60 minutes (settings unchanged), without a code it changes nothing. See part 11.

If everything else fails and you have server access: add `define( 'CASNB_DISABLE', true );` to `wp-config.php`, or run `wp casnb disable`, or rename the plugin folder.

## 11. Emergency login: get back in when a rule blocks you

**Set this up right after installing the plugin, before you block anything.** It takes about three minutes and you need it only on the day something goes wrong: you travel to a blocked country, your internet provider's network is on a blocked list, or a rule was simply a mistake.

![The setup screen reminds you](screenshots/22-door-setup-card.png)

### What you prepare (once)

Open **Country Block → Emergency login**. The page has three steps; each turns green when done.

![Emergency login tab before setup](screenshots/23-door-tab-start.png)

**Step 1 — Verify your e-mail address.**

1. Type an e-mail address you can read when your site is down. Better not an address hosted on the same server.
2. Click **Send a confirmation code**. A 6-digit code arrives by e-mail. It is valid for **10 minutes**; 5 wrong tries cancel it.
3. Type the code and click **Verify**.

![Typing the confirmation code](screenshots/24-door-email-code-entered.png)

Sign-in codes go only to the last verified address; no link is ever e-mailed. An address that was not confirmed never gets a code.

**Step 2 — Create your secret link.** Click **Create my secret link**. You see a very long address (48 random letters and digits) in a field with **Copy**. Keep it in your password manager, or print it. It stays visible on this tab for administrators (stored encrypted with the keys in `wp-config.php`) and is never e-mailed. **Refresh link** makes a new one; the old one stops working at once.

![The secret link with its Copy button](screenshots/25-door-link-created.png)

A copy of the database alone does not reveal the link (it is encrypted with the salts in `wp-config.php`). If it may have leaked, click **Refresh link**: the old one stops working at once, and devices it let through lose their pass.

**Step 3 — Create your backup codes.** Click **Create my backup codes**. You get 10 codes like `ABCD-EFGH-JKMN`, shown **only once**. Click **Download as a text file**, **Print** or **Copy**, and keep them somewhere that is not this website. Each code works once. Codes are also stored only in scrambled form.

![The backup codes, shown once](screenshots/26-door-codes-created.png)

When all three steps are green, emergency login is ready:

![Emergency login ready](screenshots/27-door-tab-ready.png)

### On the day you are blocked

Your login page shows the block page instead of the login form:

![Blocked on the login page](screenshots/28-door-blocked-login.png)

1. Open your **secret link** on the blocked device (phone or computer).

   ![The emergency sign-in page](screenshots/29-door-page.png)

2. Choose one way in:
   - **Send me a code**: type your verified e-mail address and click **Send code**. A 6-digit code arrives; it is valid for 10 minutes and works once. Type it in the second field and click **Check the code**. (If you type a different address, the page answers the same way but sends nothing, so nobody can find out your address from this page.)

     ![Code sent, now type it](screenshots/30-door-code-sent.png)

   - **Enter backup codes**: paste one code, or your whole saved list, **one code per line**, exactly as you saved it. Dashes, spaces and small letters do not matter, and pasting the whole downloaded file works too. Only ONE matching code is used up; the others stay valid.

     ![Pasting backup codes on a phone](screenshots/33-door-paste-codes-phone.png)

3. The page says **You are let through**. Your device's address may open the whole site for **24 hours**.

   ![Let through](screenshots/31-door-success.png)

4. Click **Continue to the WordPress login** and log in with your normal WordPress user name and password (and your two-factor code, if you use a two-factor plugin). Then fix the rule that blocked you.

   ![The normal WordPress login opens](screenshots/32-door-wp-login-open.png)

### Why the page does not log you in by itself

The emergency page only gets you **past the country and network rules**. It never creates a login session. Your WordPress password, WordPress's own login checks and any security or two-factor plugin still apply, exactly as on any other day. A stolen backup code alone therefore never gives anyone access to your admin area.

When you log in through the normal login page, the plugin also remembers that address as an administrator address (Lock-out safety, 7 days by default), so it stays open after the 24 hours too.

### Your login address, if a security plugin changed it

Some security plugins move the login page away from `wp-login.php` (for example to `/my-login/`). When you create the secret link, the plugin saves the **real login address at that moment**, with all your plugins active, and sends you there after a correct code. The emergency page itself runs before those plugins, so it uses the saved address rather than guessing.

**If you change the login address later** (new security plugin, new setting), a red notice appears in WordPress and on the Emergency login tab. **Create a new secret link** then: the old link is erased from the database, and the new link is tied to the new login address. Save the new link and throw away the old one.

**Who is told.** Every opening of the emergency page, every code request (with the address that was typed), every sign-in and a lock after wrong codes are e-mailed to **every user with the Administrator role** (read from WordPress → Users; the address under Settings → General only when no administrator has a valid address). A sign-in is also e-mailed to the verified address. Each notice has the IP address, the connection address as the server sees it, the browser and the time; one e-mail per person, sent after the page so it never slows it down; never the link or a code. **Send a test notification** on the Emergency login tab checks that they arrive. The last 50 events are listed there with IP address and browser.

![Who is told](screenshots/47-door-notify-recipients.png)

**Where codes go.** The code that confirms an e-mail address goes to the address typed in the plugin's admin screen. The 6-digit sign-in code on the emergency page goes only to the **last verified address** (not to administrators, not to any other address typed on the page).

**When the site cannot detect visitor addresses** (for example a wrong proxy setting, which blocks everybody), the pass is kept in **this browser** only: a signed cookie valid 24 hours. Log in and fix IP detection. Creating new backup codes or a new link ends every pass.

**Codes are never wasted.** A backup code or e-mailed code is used up only after the pass has been stored. Wrong codes close the page only for the address that typed them (10 in an hour); there is no lock for everybody, so a stranger cannot lock you out with wrong codes. Typing a wrong e-mail address does not count as a wrong code.

**Each visitor gets an own e-mailed code** (since 1.2.2). The code is tied to the browser that asked for it (a random cookie set when the page opens; without cookies, its address), so somebody else who has the link cannot replace your code, use it or burn it with wrong tries. Since 1.2.3 it keeps working when your phone moves from Wi-Fi to mobile data. Backup codes made before 1.2.2 still work, also when you paste the whole list; the plugin recommends creating new ones. At most **50 code e-mails a day** are sent; after that the page says honestly that no more codes are sent today (it never claims a code is on its way), administrators get one notice, and backup codes still work.

**Changing the address.** When the verified address is changed or removed, every administrator is told, and the old address gets the notice too, so a change you did not make does not go unnoticed.

**No link at hand? A VPN.** Try to reach your login page from another network through a VPN, for example the free one built into the Opera browser (a third-party product, not connected to this plugin), with a location in a country you do not block. Three limits: it works only if the VPN server's country and network are not blocked by your own rules; it does not help when the lock-out comes from broken IP detection or from server-level blocking; Opera's VPN covers only browsing inside Opera. After logging in through the VPN the plugin remembers that address as an administrator address for 7 days, and everyone using the same VPN address is let through too: fix your rules, then remove it under **Lock-out safety → Administrator IPs allowed automatically** (**Remove**), so the plugin forgets the VPN address.

![Help tab: locked out, in this order](screenshots/37-help-locked-out.png)

**One-click emergency link (last resort).** Shown on the Lock-out safety tab in a field with a **Copy** button; **Refresh link** makes a new one (the old one stops working). It is never e-mailed. Opening it shows the same code form; with a backup code or an e-mailed code, blocking is **paused for the whole site for 60 minutes** and resumes by itself; your settings are not changed. Without a code the link changes nothing. It works once, every use is e-mailed to the administrators and shown in WordPress. Links e-mailed by version 1.2.0 or older (which turned blocking off with one click) stop working with the 1.2.1 update; WordPress tells you once.

**Both links are shown to administrators only and never e-mailed.** They are stored encrypted with the keys in `wp-config.php` (a copy of the database alone does not reveal them). Links made by older versions were kept only as a scrambled hash and cannot be shown: click **Refresh link** once.

![The one-click link on Lock-out safety, with Copy and Refresh](screenshots/39-one-click-link-panel.png)

![The one-click link asks for a code](screenshots/38-one-click-link-page.png)

### Safety limits

- E-mailed codes: 6 random digits, valid for 10 minutes, work once, 5 tries each, one per visitor (device). At most one code a minute and 5 an hour per address, and 50 code e-mails a day for the whole site.
- After **10 wrong codes in one hour** from one address the page refuses codes from that address for one hour, and e-mails you. Other addresses are never locked by it.
- Every opening and every use is e-mailed to the administrators, a use is shown as a red notice in WordPress, and everything is listed under **Recent events** with the address, browser and time.

  ![Notice after the emergency sign-in was used](screenshots/34-door-used-notice.png)

- A device that was let through is listed under **Devices let through by the emergency sign-in**; **Remove** blocks it again at once.
- Opening the link (for example by an e-mail scanner) changes nothing; only submitting a correct code does.
- The 24-hour pass is for the device's **IP address**. People who share that address (an office network, a hotel, a mobile carrier) are let through too for those 24 hours. Remove the address under **Devices let through** once your rules are fixed.
- The secret link appears in your web server's **access log**, like every address that is opened (and in a CDN's logs, if you use one). Keep logs private; if they may have leaked, create a new link.
- Someone without the exact link sees your site's normal answer for their address (usually the block page), so the emergency page cannot be found by guessing.

### Server-level and firewall rules

- **nginx and Apache rules from this plugin's server kit** let the secret link through (only the exact link shape, `/?casnb_door=` followed by 48 letters and digits; WordPress checks the secret itself). After a correct code the device is removed from the server-level list too, within about a minute. If the login page says "Forbidden" right after, wait one minute and reload.
- **Firewall-level blocking** (nftables / ipset) drops blocked addresses before the web server sees them. Then the link cannot reach your site from a blocked address. Keep another way in for that case: an allowed address (Lock-out safety), SSH, or your hosting control panel.

## 12. The IP database

Open **Country Block → Database**.

![Database](screenshots/12-database.png)

### Which database is used

- **DB-IP Lite** is the **default**. Free, no account, license CC BY 4.0 (credit required). New file every month. The plugin first tries DB-IP's own server and, if that fails, the same DB-IP file from the checksummed GitHub mirror of the ip-location-db project.
- **IPtoASN** is the second free choice: public domain (no credit), updated daily, very good for networks. Its country is where the network is registered, which is less precise for countries.
- **IPinfo Lite** (free token, CC BY-SA 4.0, credit required) and **MaxMind GeoLite2** (free account and license key, GeoLite license, credit required) are the most current for countries.
- **My own MMDB files**: see part 13.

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

![Sources with links, steps and key fields](screenshots/51-database-sources-howto.png)

### The databases included in the plugin

The plugin ships with **two** DB-IP Lite databases (December 2026 edition, CC BY 4.0): **country** data for IPv4 and IPv6 (`data/starter/dbip-country-lite-2026-12.mmdb`, 8.4 MB) and **network (ASN)** data for IPv4 and IPv6 (`data/starter/dbip-asn-lite-2026-12.mmdb`, 9.7 MB). Both are the complete files as DB-IP publishes them, unchanged. Blocking by country and by network therefore works right after installation, before anything is downloaded. Sources and checksums: `data/starter/README.txt`.

![Setup: blocking works with the included databases](screenshots/50-setup-starter.png)

- It is used **only until a database is downloaded or uploaded**; then the downloaded files win and the included file is ignored. It is never changed or deleted by the plugin.
- Both files cover **IPv4 and IPv6** (since 1.2.2; 1.2.1 had only the IPv4 part of the network file, so network rules did not work for IPv6 visitors until a download). The download (**Download now** on Setup step 2, or **Download latest from DB-IP** on the Database tab) only brings newer data; it starts only when you click.
- It gets older every month. Click **Download now** for current data.
- Its credit, "IP Geolocation by DB-IP", is shown wherever you chose to credit the data.
- **Why only these two:** WordPress.org accepts plugin ZIP files under 10 MB (a hard limit of the submission form). The two full DB-IP files (about 9.7 MB networks and 8.4 MB countries, 18 MB unpacked) compress to a ZIP of about 9.94 MB, just under the limit; to make room, the release ZIP leaves out this manual, the README and the changelog (they are here on GitHub, as the WordPress.org developer FAQ advises). The plugin's build refuses to make a ZIP of 10,000,000 bytes or more. All four free files together are about 35 MB, so the IPtoASN files cannot be added (and the IPtoASN country file agreed with DB-IP on only 78 % of addresses). MaxMind data may not be redistributed without a paid license.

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

### Automatic updates

Leave **Update the database automatically** on. A daily job checks for a new file and downloads it only when it changed. You can choose daily, weekly or monthly. **MaxMind** allows only daily or weekly.

WordPress runs its scheduled jobs when somebody visits the site. On a very quiet site, or if `DISABLE_WP_CRON` is set, open **Make sure the daily job really runs** and copy the line it shows into the server's crontab.

### When an update fails

If an update fails, a box at the top of the Database tab (and a notice in WordPress) shows:

- the date and time of the failed attempt and the reason;
- the date of the last successful update;
- **for MaxMind only**, in red: the date on which the database will be removed if updates keep failing. That date is 30 days after the last successful update, because the MaxMind GeoLite license does not allow using an older copy. On that day the files are deleted, you get an e-mail, and nothing is blocked until a download succeeds.

DB-IP, IPtoASN and IPinfo files are **not** removed when updates fail: their licenses do not require it, and removing them would switch your protection off. They just get older.

## 13. Where the database file is, and how to replace it by hand

The box **Where the database files are on your server** (Database tab) shows the exact folder and the files in it:

| File | Contains |
|---|---|
| `asn.mmdb` | Networks (ASN number and name) |
| `country.mmdb` | Countries (two-letter ISO code) |
| `combined.mmdb` | Both in one file (IPinfo Lite, some uploads) |

**Where the folder is:** when the server allows it, the plugin creates it **next to** the WordPress folder, outside the public web folder (for example `/var/www/country-asn-block-data-<random>/`). Otherwise it is `wp-content/uploads/country-asn-block-<random>/`, protected by `.htaccess` and a random name. You can choose the folder yourself in `wp-config.php`:

```php
define( 'CASNB_DATA_DIR', '/var/lib/casnb-data/example.com/' );
```

**Reading the files needs nothing installed.** Every source (DB-IP, IPtoASN, IPinfo, MaxMind, your own uploads) uses the same MMDB file format and is read the same way, by MaxMind's open-source MMDB reader for PHP that is part of this plugin, in plain PHP. No PHP extension (not even `gmp` or `bcmath`), no database server and no installation step are needed; it does not touch MySQL or any other database tool. It runs under its own name inside the plugin (`Casnb\Vendor\MaxMind\Db\Reader`), so it cannot clash with another plugin that brings its own copy or with the optional `maxminddb` PHP extension. A lookup takes about 0.015 ms.

![Database tab: nothing to install](screenshots/46-database-reader.png)

**If the folder can no longer be read** (after a server move, a restored backup, or a new server rule such as `open_basedir` or changed permissions), the plugin notices it without filling the error log: it first looks for the same folder next to WordPress and in the uploads folder (a site moved together with its folder is found again), otherwise it records the loss, keeps blocking with the databases included in the plugin, shows a red notice, and makes a new private folder the next time an administrator opens WordPress. Click **Download now** to fill it.

**If the database fails for a moment (2.0.1).** The plugin keeps a small internal state in the database (which data folder is in use, the emergency login records, the automatic undo of the 10-minute trial, the old server-level path). Every change to it is based on the state read from the database just before. When that read fails, the plugin now saves nothing instead of saving only the one change (which erased the rest in 1.2.5 and 2.0.0), and writes one line to the PHP error log (the same place as the block lines above): `Country & ASN Block: the state was not saved, the database read failed. It is saved again on the next administrator request.` Nothing needs to be done; if the line appears often, the database server needs attention. Since 2.0.2, actions whose record must not be lost (a rule change with trial mode, an emergency sign-in, removing a pass, "I updated the server") are refused with the message "The change was not saved: the database could not be read. Nothing was changed. Please try again." instead of going on half done; an emergency backup code is then NOT used up.

A step-by-step guide with a picture of every screen, what an ASN is and how to find it, and what is safe to block is in the README ("User guide").

**Which site owns the folder** (since 1.2.3). The file `owner.txt` in the folder has a `created-by` line with a key made from the address of the site that created the folder, and `adopted-by` lines for sites that used a folder they did not create. Deleting the plugin deletes the folder only on the site in the `created-by` line. A folder of another site (for example the live site's folder seen from a staging copy) is never used and never deleted; the copy makes its own folder and shows a notice naming the other site. A folder made by 1.2.2 or older says nothing reliable about its creator, because a staging copy and the live site can both point at it. No site takes it over or deletes it, in any update order: at the next administrator visit (or the daily job) each site copies the databases into a new folder of its own and switches to it, the old folder stays unchanged, and a notice names the other sites that used it. Delete the old folder by hand when none of them runs an older version any more. `wp casnb status` and the Database tab show the folder status in one line. **Exactly one copy (2.0.0).** Right after an update many administrator requests arrive together (the page, Heartbeat, other tabs). One request copies at a time; every change to the plugin's internal state is written one at a time and based on what is stored in the database at that moment, so no request can bring back the old folder; and before making a folder the plugin looks for a copy of the same old folder that this site already made (a `copied-from` line in its `owner.txt`) and uses it. Versions 1.2.3 to 1.2.5 could still make a second copy now and then; such a copy is shown on the Database tab as "Unused copy of the data folder made by this site" with a **Delete** button, and deleting the plugin removes it too.

**How to replace the database yourself** (four ways, easiest first):

1. **Upload your own MMDB file** on the Database tab. The file is sent in small pieces, so PHP upload limits do not matter. The plugin checks it before it replaces the old file.
2. **SFTP**: copy the file into the "incoming" folder shown under the upload box, then click **Import**.
3. **SSH**: `wp casnb import-db /path/to/file.mmdb`
4. **Expert way**: overwrite `asn.mmdb`, `country.mmdb` or `combined.mmdb` in the folder directly, with the same name, readable by the web server user. The plugin does not check such a file, so test some addresses on the Overview tab afterwards. Choose **My own MMDB files** as the source first; otherwise the next automatic update replaces your file.

> **At your own risk.** Upload only a database that you are legally allowed to use on this website, under its license, and give the credit its license asks for. You are responsible for the file and for what it blocks. Uploading, replacing or editing database files is done at your own risk; the plugin is provided "as is", without warranty.

## 14. Credits for the data providers

| Source | License | Credit the plugin can show |
|---|---|---|
| DB-IP Lite (default) | CC BY 4.0 | IP Geolocation by DB-IP (link to db-ip.com) |
| IPtoASN | PDDL 1.0 (public domain) | not required |
| IPinfo Lite | CC BY-SA 4.0 | IP address data powered by IPinfo (link to ipinfo.io) |
| MaxMind GeoLite2 | GeoLite EULA + CC BY-SA 4.0 | This product includes GeoLite Data created by MaxMind, available from maxmind.com |

The credit always appears **at the top of the plugin's admin page**, in this manual, in the README and on the plugin's WordPress.org page. **That is not enough on its own: the licenses ask for a credit on your website, where the data is used.** On your public site you choose one of these (Setup or Database tab); both were checked on a live test site:

- **In a small line at the bottom of every page** (most complete).
- **Elsewhere, by yourself**: put the shortcode `[casnb_credit]` on your privacy or about page; it prints the right credit for the database in use.

**The block page shows no credit (2.0.2).** By the owner's decision the block page says only that access is blocked. A site that had chosen "on the block page" is asked to choose again after the update; blocking keeps working meanwhile.

**Is that enough legally?** DB-IP's page asks web applications to link to DB-IP "on pages that display or use results from the database". The footer option covers every normal page of the site; the block page itself carries no credit any more, which is a choice of the site owner. The CC licenses accept a credit "in any reasonable manner" for the medium. A credit only inside wp-admin or only on WordPress.org credits the plugin, not your website's use, so choose one of the public options above. This is general information, not legal advice; if you need certainty, ask a lawyer.

## 15. IP detection: nginx, Apache and Cloudflare

Open **Country Block → IP detection**. The plugin reads the visitor's address from **one** place you choose. There is no "automatic" mode on purpose: reading several headers would let visitors fake their address.

![IP detection](screenshots/13-ip-detection.png)

- **No proxy**: the visitor connects straight to Apache or nginx with PHP-FPM.
- **nginx in front of Apache** (common on Ubuntu): nginx passes the address in the `X-Real-IP` header; trust `127.0.0.1` and `::1`.
- **Cloudflare**: choose the Cloudflare header. Cloudflare's own address ranges are trusted automatically.

### Cloudflare address ranges

The plugin has Cloudflare's 22 published ranges built in (15 IPv4, 7 IPv6, checked on 2026-12-09). While the Cloudflare header is in use, it asks Cloudflare for its current list on activation and once a day (and when you click **Refresh from Cloudflare now**). A refresh can only **add** ranges. It never removes or resets anything, even if Cloudflare cannot be reached or sends something unexpected. Ranges Cloudflare no longer lists are only reported.

If **nginx** handles Cloudflare (`real_ip_header CF-Connecting-IP;` with `set_real_ip_from` lines), the plugin must read `X-Real-IP` instead, and you can tick **Keep Cloudflare's address list fresh**. The card **nginx lines with the current list** gives you the lines to copy into nginx, and the Server check compares your nginx list with Cloudflare's.

## 16. Server check: let the plugin learn your server

Open **Country Block → Server check**. WordPress cannot look at your server's firewall or web server settings. Here you run **one** read-only command and paste the answer back. The plugin then explains what it found, in large plain text, and sets itself up to match.

![Server check results](screenshots/16-server-check-results.png)

1. Connect to the server with SSH as a user who may use `sudo`.
2. In step 1, click **Copy** and paste the line into the terminal. Press Enter. (Want to know what it runs? Open **Show exactly what this command runs**.)
3. Copy everything from `=== CASNB CHECK 1 BEGIN ===` to `=== CASNB CHECK 1 END ===` and paste it into the box. Click **Read the answer**.
4. Read the results. For example:
   - **nginx in front of Apache** with a button that sets IP detection for you;
   - **Cloudflare is handled by nginx**, and which Cloudflare ranges your nginx list is missing;
   - **Other firewall tools are running** (ufw, firewalld, CSF, fail2ban, Imunify360, Plesk) and what to check;
   - the **recommended firewall backend** for server-level blocking.
5. After you click a button, go back to Setup step 1 and confirm your address.

The command changes nothing. The answer stays in your WordPress database and is never sent anywhere. **Forget this answer** deletes it.

## 17. Report of blocks that already exist on the server

On the same tab, step 2 (optional) builds a CSV file with every block the server already has: nftables, iptables (also the "legacy" variant), ipset, ufw, firewalld, CSF, fail2ban, Imunify360, Plesk, blackhole routes, `/etc/hosts.deny`, nginx `deny` lines, Apache and `.htaccess` rules, and XDP programs.

![Existing blocks report](screenshots/17-server-check-report.png)

- **Where the file is saved**: the tab shows a table with your site's public folder, the folder **one level above it**, and the report folder inside that, for example `/var/www/casnb-reports/`. Visitors cannot open anything there. If the folder above your site is itself public (another website uses it), the plugin uses `/var/lib/casnb-reports` instead and says so.
- **File name**: `server-blocks-YYYY-MM-DD_HH-MM.csv` (date, hour and minute, so every report has its own name).
- **Download**: the plugin lists the reports it can see and offers **Download CSV**. If PHP may not look into that folder (for example because of `open_basedir`), download the file with SFTP.
- **Accuracy**: the report is a best effort and **may be incomplete or partly wrong**. Firewalls of your hosting or cloud provider outside the server cannot be seen from the server.

Tested on Ubuntu 24.04 with sample rules in nftables, iptables-legacy, ipset, a blackhole route, `/etc/hosts.deny` and nginx: every rule appeared in the report and the file downloaded from wp-admin.

## 18. Server-level blocking (advanced)

Site-level blocking runs inside WordPress. Pages served from a full-page cache and static files do not start WordPress. For blocking that nothing bypasses, the **Server level** tab offers a kit: WordPress writes a plain list of address ranges, and a root script you install yourself checks every line and applies it to nginx, Apache, nftables or ipset, with a test and an automatic rollback.

![Server level](screenshots/14-server-level.png)

- Only **incoming web traffic** is filtered: HTTPS (TCP and UDP 443), and plain HTTP (TCP 80) only if you turn off **Leave port 80 open**. SSH, mail and every other port are never touched. Outgoing connections are never filtered.
- An empty list is applied only when the plugin marked it as intended, so a broken file never removes your protection silently.
- Undo everything: `sudo casnb-apply --remove`.
- **Receipt (1.2.4):** after each successful run the root script writes `casnb-applied.txt` next to the list, as the web user (time, the path it read, the END line). The tab shows **Last applied by the server** and warns when the server read another path than the one the plugin writes, or has not applied a new list 30 minutes after it was generated. Older scripts write no receipt: the tab then says "unknown". Download the new `casnb-apply.sh` from the tab and install it again to get it.
- **After the data folder moved (updated from 1.2.2 or older; 1.2.4, completed in 1.2.5):** this is about lock-out protection. The firewall blocks before WordPress, so being logged in or the emergency link cannot help there, and your protected (always allowed) addresses (administrator IPs, allow list, this server's addresses) reach it only through this list. A new address you protect, for example your new home or office IP before you travel, must reach the firewall or you can be locked out; an obsolete address you removed from the protected list must disappear there too. The root timer keeps reading the old path (CASNB_SRC and PathChanged are fixed in systemd). The plugin then writes every new list to the old path too, so rule changes still reach the firewall, and shows a red notice with the exact commands: `sudo systemctl edit casnb-apply.service` with `Environment=CASNB_SRC=<new path>`, `sudo systemctl edit casnb-apply.path` with an empty `PathChanged=` line and then `PathChanged=<new path>`, `sudo systemctl daemon-reload`, `sudo systemctl restart casnb-apply.path`. In the `systemctl edit casnb-apply.service` step change **only** the path in the line `Environment=CASNB_SRC=...` and keep every other line, for example `Environment=CASNB_FW=none` behind Cloudflare (1.2.5; the 1.2.4 text "keep only these two lines" could delete such a setting). Step 3 ends with `systemctl show casnb-apply.service -p Environment`: it must show the new path and your other settings. Then tick **I ran the three steps on the server** and click **I updated the server** (both are inside "Server commands", after step 3). The plugin refuses the click while the newest receipt shows that the server applied the old path less than 30 minutes ago. If a receipt from the old path appears after the click, a red notice on every admin page says that the firewall still reads the old list and offers **Keep writing to the old path**: it writes the current list to the old path at once and turns the copying on again. Only when **Last applied by the server** shows the new path, delete the old folder.
- **Sites that moved under 1.2.3 (1.2.5):** 1.2.3 moved the data folder but did not remember the old list path, and 1.2.4 recognised only moves it made itself, so these sites got neither the copy to the old path nor the notice. 1.2.5 checks every moved site once after the update: if the old folder has a block list (or server-level blocking was used), it remembers the old path, writes the current list there at once (no new list is generated, so manual mode is respected) and shows the red notice. If the old folder was already deleted, the notice says at the top that the firewall keeps its last rules and that you should run the three steps now.
- **Where CASNB_FW and the other settings go:** in the same `systemctl edit casnb-apply.service` drop-in as `CASNB_SRC`, each on its own `Environment=` line (`CASNB_FW`, `CASNB_NGINX`, `CASNB_APACHE`, `CASNB_ALLOW_WIDE`). The kit's `casnb-apply.service` lists them in its comments.

## 19. What blocking can break, and what it never breaks

**Never affected (outgoing):** everything your server downloads itself. WordPress, plugin and theme updates, translations, Ubuntu / Apache / nginx / PHP / Plesk package updates, and sending e-mail keep working whatever you block.

**Can be affected (incoming):** services that must open your site. The Help tab has the full table; this is a summary, checked on 2026-12-09. Networks and countries change and may be incomplete or wrong for your server.

| Service | Comes from (network) | Countries | If blocked |
|---|---|---|---|
| Let's Encrypt certificate checks | ISRG data centres (ASN not published) + Amazon AWS AS16509 | US, SE, SG and more | renewal fails (keep "Never block SSL certificate checks" on) |
| ZeroSSL / Sectigo / DigiCert checks | several clouds, no published list | GB, US, EU, Asia | certificate issue fails |
| Jetpack / WordPress.com / Akismet | AS2635 (Automattic) | US | Jetpack disconnects |
| PayPal, Stripe webhooks | AS17012 (PayPal); Stripe on AS16509 | US | orders stay "pending" |
| Google (Googlebot, Gemini) | AS15169 | US | pages leave Google and Gemini |
| Bing / Copilot | AS8075 (Microsoft) | US | pages leave Bing, DuckDuckGo, Copilot |
| Apple (Applebot) | AS714 | US | no Apple search |
| Facebook / Instagram / WhatsApp previews | AS32934 (Meta) | US, IE | no link previews |
| LinkedIn previews | AS14413 | US | no link previews |
| X / Twitter previews | AS13414 | US | no link cards |
| ChatGPT (GPTBot, OAI-SearchBot, ChatGPT-User) | Microsoft Azure AS8075; OpenAI publishes exact ranges | US | not in ChatGPT answers |
| Claude (ClaudeBot, Claude-User, Claude-SearchBot) | Anthropic publishes its ranges (claude.com/crawling/bots.json) | US | not in Claude answers |
| Perplexity | published ranges, mostly Amazon AS16509 | US | not in Perplexity answers |
| Grok (xAI) | xAI AS63179 reported; no official list | US | unclear |
| Uptime monitors, backups, external cron | Amazon, Google, Hetzner, DigitalOcean… | many | false alarms, missed backups |

Ways to keep blocking on while one of these must get through:

- add its network under **Always allow these ASNs** (there are ready-made lists for search engines and social networks);
- add its addresses to the allow list;
- or **Pause blocking** for a few hours.

## 20. Other firewalls on the same server

Site-level blocking does not touch any firewall. The optional server-level part adds its **own** nftables table (or an iptables chain with ipset sets). Other firewalls keep running next to it. A visitor is blocked if **any** firewall blocks it, and the plugin's allow list cannot open what another firewall closes.

| Tool | What can happen | Check (read only) |
|---|---|---|
| ufw | both run; either can block | `sudo ufw status verbose` |
| firewalld | some versions rebuild all nftables rules on reload, removing the plugin's table until the next automatic re-apply | `sudo firewall-cmd --list-all` |
| CSF / LFD | rebuilds iptables on restart and removes foreign chains (ipset backend); its own country blocking applies too | `grep -E "^CC_(DENY|ALLOW)" /etc/csf/csf.conf` |
| fail2ban | no conflict | `sudo fail2ban-client status` |
| Imunify360 | separate lists; its white list does not cancel the plugin's drops | `imunify360-agent whitelist ip list` |
| Plesk | rewrites iptables and nginx files from templates | `plesk bin ip_ban --info` |
| iptables-legacy + nftables together | two rule sets, hard to see | `sudo iptables-legacy-save; sudo nft list ruleset` |
| Docker | published container ports bypass the INPUT chain | `sudo iptables -L DOCKER-USER -n` |
| Wordfence, Solid Security, AIOS | their country blocking runs too | their settings pages |
| Cloudflare WAF, hosting firewalls | run before your server; invisible from it | your provider's panel |

Before you install the server part: run the Server check (both steps) and keep a copy of the current rules: `sudo nft list ruleset > ~/firewall-before.txt; sudo iptables-save > ~/iptables-before.txt`.

## 21. Messages from the developer

Open **Country Block → Messages**. News, reminders and warnings about the plugin appear here, with a number on the menu when something is new. Messages that come with a plugin update are always shown. If you tick **Check for new messages once a week**, the site also reads a small text file from the plugin's GitHub repository once a week (off by default; nothing about your site is sent). Messages are text only and can never change a setting. **If a message asks you to turn protection off or to type a password somewhere, it is not from us.**

## 22. Use at your own risk, and licenses

### Use at your own risk

This plugin is free software, provided "as is", without warranty of any kind, either expressed or implied, including the implied warranties of merchantability and fitness for a particular purpose. You use it at your own risk. The authors and copyright holders are not liable for any damage or loss that results from using it, including loss of data or a failure to work with other software. This follows sections 11 and 12 of the GNU General Public License version 2, which is the binding text. This summary is not legal advice. Please test the plugin on a staging site first and keep current backups.

### Licenses

- The plugin's own code: **GNU General Public License version 2 or (at your option) any later version** (GPLv2 or later). See `LICENSE`.
- Bundled library: **MaxMind DB Reader for PHP**, Apache License 2.0. Its namespace was renamed so it cannot clash with other plugins; each file says so, and `vendor/maxmind-db-reader/NOTICE.txt` lists the change. Apache 2.0 code may be combined with GPLv3 code, so the plugin as a whole is distributed under GPLv3, which "or later" allows.
- Databases are not included. Their licenses are in part 14.

## 23. Troubleshooting

- **I am blocked.** Wait 10 minutes if you just changed rules. Otherwise open your secret emergency login link and use a backup code or an e-mailed code (part 11); no link at hand: try a VPN (part 11). Last resort: `define( 'CASNB_DISABLE', true );` in `wp-config.php`.
- **Nothing is blocked.** Check that the Overview says "Blocking is ON" (not paused), that a database is installed, and that "Your connection" shows your real address. Pages from a full-page cache do not start WordPress; use server-level blocking or exclude cached pages.
- **Every visitor has the same address.** IP detection is wrong; use the Server check or the IP detection tab.
- **The upload of my own MMDB fails.** See Help & legal → Upload size limits, or use SFTP (part 13).
- **The database update keeps failing.** Read the reason in the red box on the Database tab. A firewall that blocks outgoing connections to github.com or download.db-ip.com is the most common cause.

## 24. Protection against AI-driven bots and attacks

Many attacks today are run by automated, AI-assisted tools that try thousands of addresses from cloud servers, rotate through many networks and adapt quickly. What helps:

- **Block cloud and hosting networks** that real visitors do not use (ready-made list on the Blocking rules tab). Most automated attacks come from there.
- **Use "Only login…" scope** if you have international readers: bots cannot reach the login, XML-RPC and REST authentication, while readers still see your pages.
- **Decide about AI crawlers deliberately.** Blocking them keeps your content out of AI answers. Their companies publish address lists (OpenAI, Anthropic, Perplexity); paste those ranges into **Blocked IP ranges**, and add the matching lines to `robots.txt`. Blocking Google's or Microsoft's whole network also removes you from Google or Bing search.
- **Watch the counter** on the Overview tab. A sudden jump from one network is a sign of an automated campaign; block that network.
- **Treat messages and commands with care.** The plugin shows every server command in readable form before you run it, and developer messages never change settings. Be suspicious of anything, anywhere, that asks you to turn protection off.
- Keep WordPress, PHP and all plugins updated, use strong passwords and two-factor login. Country and network blocking reduces noise; it does not replace those basics.
