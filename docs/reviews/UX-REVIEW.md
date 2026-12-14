# UX review: Country & ASN Block admin (pre-release)

Scope: `includes/class-admin.php`, `assets/css/admin.css`, `assets/js/admin.js`, with `docs/PLAN.md` as background. I did not change any plugin files.
Overall, the structure is solid. It uses native wp-admin patterns (nav-tab, cards, `widefat`), works without JavaScript, has an anti-lockout guard on save, and the Overview shows "Your connection". The fixes below are ranked by how much they would hurt a site owner. Each one is small enough to apply within the hour.

---

## A. Top 10 issues (ranked by impact)

### 1. "Remove selected" skips the anti-lockout guard (real lock-out path)
`Admin::handle_remove_items()` (line ~1143) saves with `Settings::update( Settings::sanitize( $s ) )` and never calls `Protection::guard_current_admin()`. In **allow-only mode**, removing your own country from the Blocked list blocks you. Removing an "Always allowed" ASN can do the same. Every other save path (`handle_save`, `handle_import`) is guarded.
**Fix:**
```php
$merged = Protection::guard_current_admin( Settings::sanitize( $s ) );
Settings::update( $merged );
```
Also add to the button: `onclick="return confirm(...)"`. A no-JS-safe alternative is a required checkbox. Confirm text: `Remove the selected items from your rules? In allow-only mode, removing a country blocks it.`

### 2. Blocking your own network (ASN) is only safe until your IP changes
The save guard allow-lists the **current IP** only. If the admin's ISP or mobile carrier ASN is in "Blocked ASNs" and their home or mobile IP changes, they are locked out. "Protected countries" do not help against ASN blocks, and "Never block logged-in administrators" does not help on the login page once the admin is logged out. Nothing in the UI warns about this at the moment it matters.
**Fix (server side, `tab_rules()`, before the ASN card):**
```php
$ip   = Client_Ip::get();
$info = '' !== $ip ? Lookup::ip( $ip ) : null;
if ( $info && $info['asn'] && in_array( (int) $info['asn'], $s['blocked_asns'], true ) ) {
    echo '<div class="notice notice-error inline"><p>' . esc_html( sprintf(
        /* translators: 1: ASN, 2: network name, 3: IP */
        __( 'Warning: AS%1$d (%2$s) is your own network. Only your current IP %3$s is allowed. If your IP changes (home or mobile internet), you will be locked out. Add the network to "Always allow these ASNs" or remove it from the blocked list.', 'country-asn-block' ),
        $info['asn'], $info['as_name'], $ip ) ) . '</p></div>';
}
```
**Fix (JS):** pass `myAsn` in `wp_localize_script`. In `addChip()`, if the box is `blocked_asns` and `asn == cfg.myAsn`, write the same warning into `msg`. `msg` is already `aria-live`.

### 3. Server-level rules ignore "Where to block" and the admin bypass, and the UI does not say so
`tab_server()` presents server rules as a faster version of the same thing. In fact they block the **whole site** even when scope is "login only", and logged-in administrators get **no bypass**: a travelling admin is cut off at nginx or the firewall. The copy that says "they cannot lock you out" (intro card) is too strong. It only covers IPs and countries known at generation time.
**Fix:** replace the intro paragraph with:
> `Most sites do not need this. Site-level blocking (the other tabs) is enough unless bots are overloading your server. Server-level rules stop blocked visitors before WordPress starts, which saves CPU, but they work differently: they always block the whole site (the "Where to block" setting is ignored), logged-in administrators are NOT let through, and changes apply only after the files are regenerated. Your allow list, this server's addresses, private networks, recent administrator IPs and protected countries are left out of the files. If you travel, add your network to "Always allow these ASNs" first. You need root (SSH) access or a host who will add one line for you.`

Then add one line at the top of card 2a, 2b and 2c each so the reader can choose:
- 2a: `Choose this if your server runs nginx (most VPS and Plesk/ServerPilot setups).`
- 2b: `Choose this to block the visitors at the firewall for websites and other services. Requires root.`
- 2c: `Choose this only if Apache faces the internet directly. Slow with large country lists.`

### 4. The first-run path is buried and contradicts the tab order
On first visit, "Getting started" sits at the **bottom** of the Overview, below "Test an IP address". The first useful action, downloading a database, appears as a plain card among three. See section D for the tab order.
**Fix (`tab_overview()`):** move the "Getting started" card **above** `<div class="casnb-grid">` while any step is not done. Keep it at the bottom after that:
```php
$setup_done = $db && ( $s['countries'] || $s['blocked_asns'] ) && $s['enabled'];
if ( ! $setup_done ) { /* render Getting started here */ }
```
Make step 1 an actual button, not a link to another tab. Use `self::action_button( 'sync', sprintf( __( 'Download the free database (%s)', 'country-asn-block' ), Sources::get( $s['source'] )['label'] ), 'button button-primary', array( 'force' => '1' ) )`.
Also, `handle_sync()` always redirects to `database`. Pass a `tab` hidden field and use `self::back( $tab_from_post ?: 'database', … )` so the Overview button returns to the Overview.

### 5. "Download / update now" uses the *saved* source, but sits above the source picker
On the Database tab, the primary button is in the first card. The source radios and "Save changes" come below it. A user picks MaxMind and clicks the big blue button, which downloads the old source. The reverse also happens: `handle_save()` only auto-downloads when **no** database exists, so switching source on a site that already has a database silently keeps the old data.
**Fixes:**
- Button label: `sprintf( __( 'Download latest from %s', 'country-asn-block' ), $label )`, so the button names the source it will use.
- In `handle_save()` for `database`, when `source` changed and a database exists, append: `Source changed. Click "Download latest from …" to replace the installed files.` A better option is to call `Database_Manager::sync( true )` whenever the source changed and credentials are present.
- When credentials are missing (`! Sources::has_credentials()`), the save currently just says "Settings saved." Append: `Enter the token or license key for this source, then save again to download.` (error type).
- Credential fields are shown for every source. Wrap the IPinfo `<p>` in `data-casnb-for="ipinfo"` and the MaxMind ones in `data-casnb-for="maxmind"`. A 6-line JS toggle can then hide the irrelevant ones, keeping the no-JS fallback. As a minimum, change the labels to `IPinfo token (only for IPinfo Lite)` and `MaxMind account ID (only for MaxMind GeoLite2)`.

### 6. The upload copy over-promises, and the uploader has no resilience
`tab_database()` says "the PHP upload size limit does not apply". Help says "1 MB pieces". The real chunk size is `max(256 KB, min(1 MB, wp_max_upload_size()-64 KB))`, and WAF or nginx limits still apply. One failed chunk (a network blip on a 60 MB MaxMind tar) aborts the whole upload. A silent `window.location.reload()` loses the success message. Uploading also switches the source, which only the last sentence of a long paragraph mentions.
**Fixes:**
- Replace the paragraph with:
  > `Upload an .mmdb, .mmdb.gz or MaxMind .tar.gz file with ASN and/or country data. Large files are fine: the file is sent in small pieces of %1$s, so your server's upload limit (%2$s) does not matter. Note: uploading switches the source to "My own MMDB files", and automatic updates stop.`

  Fill `%1$s` with `size_format( chunkSize )` and `%2$s` with `size_format( wp_max_upload_size() )`. Put the "switches the source" sentence in `<strong>`.
- JS `next()`: retry a failed chunk up to 3 times with a 1-second delay before calling `fail()`. Show `Uploading… 12 of 48 parts` in `status` instead of a static "Uploading…". Throttle the announcements to every 10%.
- On success, redirect to `location.href = cfg.dbUrl + '&casnb_msg=' + encodeURIComponent(res.data.message)` instead of reloading, so the confirmation survives.
- Help tab, line ~900: change "sends 1 MB pieces" to "sends small pieces (up to 1 MB)".

### 7. Added ASNs and countries feel saved but are not, because Save is far below
On the Rules tab, the user clicks "Add" or "Look up & add", sees a chip, and leaves the page. "Save changes" is at the end of a long form, below a 250-country list, so the changes are lost with no warning.
**Fixes:**
- JS: set `dirty = true` on any change inside `.casnb-form`, add a `beforeunload` handler while dirty, and clear it on submit (about 10 lines).
- After adding a chip, write to `msg`: `Added AS%s. Click "Save changes" to apply.`
- CSS: make the submit row sticky on long forms: `.casnb-form .submit { position: sticky; bottom: 0; background: #f0f0f1; padding: 10px 0; margin: 0; z-index: 2; }`

### 8. Allow-only mode has no warning, and "Blocked list" lists *allowed* countries
"Allow ONLY the selected countries" blocks search engines, payment gateways (Stripe and PayPal webhooks come from US and IE IPs), uptime monitors and CDNs outside the list. The Blocked list tab then shows those countries as "Allowed (allow-only mode)", which contradicts the tab name.
**Fixes:**
- After the radio in `tab_rules()`, add: `<p class="description">` with the text `Careful: allow-only mode also blocks search engines, payment callbacks (Stripe, PayPal) and monitoring services from every country you do not list. Add their networks under "Always allow these ASNs", or use "Where to block: Only login" instead.`
- Rename the tab and card (see section C), and add a "Type" filter. Minimum version: put the mode in the card intro, e.g. `Country mode: allow only the countries below.`

### 9. Export is labelled by file format, not purpose, and the server CIDR list is not discoverable
The owner asked for "download the blocked list". "Download JSON" and "Download CSV" don't say what you get, and the exports include the allow list (`whitelist`, which contains the owner's IPs) without saying so. The actual list of blocked **IP ranges** (the "Plain CIDR list") exists only on the Server level tab.
**Fixes (`tab_list()`):**
- Buttons: `Download as spreadsheet (CSV)` and `Download backup for import (JSON)`.
- Description: `Includes your countries, blocked and allowed networks (ASNs) and your allow list of IP addresses. Keep the file private: it contains your own IPs.`
- Add a third line with a link: `Need the actual IP ranges that are blocked (for a firewall or another tool)? Generate and download the "Plain CIDR list" on the <a href="…server">Server level</a> tab.`

### 10. Safety toggles can be switched off silently, and invalid allow-list lines vanish
In `tab_safety()`, unticking "Always allow this server", "private networks" or "Never block logged-in administrators" gives no warning. Invalid lines in the allow-list textarea are dropped by `sanitize_cidr_list()` while the screen reports "Settings saved."
**Fixes:**
- Add `<strong>Recommended: keep on.</strong>` to each of the three help texts. Rewrite the bypass text as: `If you travel and log in from a blocked place, the site still works once you are logged in. It does not help on the login page while you are logged out, and it does not apply to server-level rules.`
- In `handle_save()` for `safety`, count the non-empty, non-comment lines posted against `count( $merged['whitelist'] )`. If any were dropped, call `self::back( 'safety', sprintf( _n( 'Settings saved, but %d line was not a valid IP address or range and was ignored.', 'Settings saved, but %d lines were not valid IP addresses or ranges and were ignored.', $n, 'country-asn-block' ), $n ), false );`.
- Add under "Add my IP to the allow list" on the Overview: `Best for a fixed office IP. Home and mobile IPs often change, so also keep "Never block logged-in administrators" on.`

**Honourable mentions (only if time allows):**
- `render_flash()` shows any `casnb_msg` text from the URL. A crafted link can display arbitrary "official" instructions inside wp-admin, the message reappears on refresh, and the URL becomes long and ugly. Store the message in a per-user transient (`casnb_flash_{user_id}`) and pass only `casnb_msg=1`.
- `Blocker::decide()` reason strings and the Test IP field labels in `admin.js` (`'IP','ASN','Network','Country','Decision'`) are not translatable. Move the labels to `casnbAdmin.i18n`.

---

## B. Accessibility (WCAG 2.2 AA)

**Labels (3.3.2 and 2.5.3):**
- Country picker search, the "Search the list" box, the ASN text field, "IP to look up", the Test IP field, the upload file input and the "File contains" select all rely on `aria-label` plus a placeholder only. Placeholders disappear and are low contrast. Add visible `<label for>` elements, e.g. `Find a country`, `Add network numbers (ASN)`, `Find the network of an IP address`, `IP address to test`, `Database file`, `File contains`. The ASN field needs a unique `id` per instance: `'casnb-' . $name . '-add'`.
- The two "Add" buttons and two "Look up & add" buttons on the Rules tab have identical names. Add `aria-label="' . esc_attr( sprintf( __( 'Add to %s', … ), $label ) ) . '"`.
- `country_picker()`: the `role="group"` list has no name. Add `aria-label="' . esc_attr__( 'Countries', … ) . '"`, or better, pass the card title in as a param ("Countries to block" / "Protected countries").
- Blocked list rows: the row checkboxes have no label. Add `aria-label="' . esc_attr( sprintf( __( 'Select %s', … ), $row[2] ) ) . '"`.
- `<progress data-casnb-upload-progress>` has no name. Add `aria-label="' . esc_attr__( 'Upload progress', … ) . '"`.

**aria-live (4.1.3):**
- `country_picker()`: `aria-live="polite"` is set on the **summary that contains the chips**. Every tick re-announces the whole chip list, which could be dozens of countries. Remove `aria-live` from `.casnb-picker-summary`. Add a separate `<span class="screen-reader-text" data-casnb-count aria-live="polite"></span>` and set it to `"%d countries selected"` in `refresh()`.
- `data-casnb-filter-count` ("3 / 10") is not live and not in words. Add `aria-live="polite"` and change the JS to `shown + ' of ' + rows.length + ' shown'` (through i18n).
- Picker: pressing Enter with several or zero matches does nothing and says nothing. Write `Type more to narrow down to one country` or `No country matches` into the count live region.

**Focus and keyboard (2.4.3, 2.4.7, 2.4.11):**
- Removing an ASN chip (`chips` click handler) or a summary chip (`refresh()` rebuilds every button) sends focus to `<body>`. After removal, focus the next chip's button, or the text field if none remain. In `refresh()`, remember the index of the activated chip and focus the same index after the rebuild.
- The country list is about 250 checkboxes in tab order before "Save changes". The sticky save from A7 helps. Also add a "Skip to Save" link or make Enter in search the primary path, which the existing behaviour almost is.
- `.casnb-chip-x` has no visible focus style beyond the browser default on a 15px glyph. Add `.casnb-chip-x:focus-visible { outline: 2px solid #2271b1; outline-offset: 1px; border-radius: 2px; }`.

**Target size (2.5.8, 24×24 CSS px):**
- `.casnb-chip-x` is about 19×15px. Add `min-width: 24px; min-height: 24px; display: inline-flex; align-items: center; justify-content: center;`.

**Colour and non-text contrast (1.4.3 and 1.4.11):**
- The `.casnb-chip` border `#72aee6` on `#f0f6fc` is about 2.2:1. For the summary chips, which are buttons, the border is the control boundary. Use `#2271b1` (about 5.5:1).
- Text colours checked: `#646970` on `#f6f7f7` and on `#fff` passes (≥ 5.3:1), and `#007017` and `#b32d2e` on white pass.
- Card status is shown by the left border colour alone (`casnb-ok/warn/bad`). The Protection and Connection cards say it in text, but the **IP database** card does not when it's healthy. Add a status line: `Installed and working` / `Not installed`.
- `.casnb-steps li.done::after { content: " \2713" }` is decorative, and the done state is colour plus a glyph only. Add `<span class="screen-reader-text"> (done)</span>` inside the done `<li>`.

**RTL:**
- `admin.css` line 83: `.casnb-toggle + .description { margin: 0 0 8px 24px; margin-inline-start: 24px; }`. In RTL this produces 24px on **both** sides. Change it to `margin: 0 0 8px; margin-inline-start: 24px;`.
- IPs, CIDRs and code in RTL locales: add `dir="ltr"` to the allow-list textarea (`#casnb-wl`), the trusted proxies textarea (`#casnb-tp`), every IP/CIDR `<code>` (Overview "IP address", the admin IP list, detected server IPs) and the IP/ASN text inputs. Otherwise `2001:db8::/48 # home` renders scrambled.
- Help tab, "Order of rules: a → b → c" (`tab_help()`): the arrows read backwards in RTL. Render it as a nested `<ol>` instead.

**Other:**
- The Test IP result writes `d.action.toUpperCase()` ("BLOCK"). Screen readers spell out capitalised words, and the result is unclear. Use the i18n strings `Would be blocked` / `Allowed`.

---

## C. Copywriting (only where it matters)

| Where | Current | Proposed |
|---|---|---|
| `tabs()` | `Blocked list` | `Lists & export` |
| `tabs()` | `Allow list & safety` | `Lock-out safety` |
| `tabs()` | `Server level` | `Server level (advanced)` |
| `tab_overview()` step 4 | `Turn blocking on (above). Your own IP, the server and your country are protected automatically.` | `Turn blocking on in the Protection box above. Your current IP, this server and the countries administrators log in from are protected automatically.` (The current text over-promises: ASN rules still apply.) |
| `tab_overview()` sync button | `Download / update now` | `Download the latest database` |
| `tab_overview()` no DB | `No database installed yet. Nothing can be blocked until you download one.` | `No IP database yet. Download one (free, takes under a minute) before anything can be blocked.` |
| `tab_rules()` toggle | `Enable site-level blocking` | `Turn on blocking for this site` |
| `tab_rules()` card | `Unknown addresses and response` | `Unknown visitors and the block page` |
| `tab_rules()` legend | `IPs that are not in the database` | `Visitors whose IP is not in the database` |
| `tab_rules()` label | `HTTP status code` | `Response code for blocked visitors`, with the description `403 is right for most sites.` |
| `tab_rules()` | `Protected countries (Allow list & safety tab) are never blocked as a country, whatever you select here.` | `Countries on the Lock-out safety tab (including the ones you log in from) are never blocked as a country, whatever you select here.` |
| `tab_list()` card | `Everything in your rules` | `All countries and networks in your rules` |
| `tab_list()` buttons | `Download JSON` / `Download CSV` | `Download backup for import (JSON)` / `Download as spreadsheet (CSV)` |
| `tab_list()` | `Remove selected` | `Remove selected from rules` |
| `tab_safety()` | `Never block logged-in administrators` help text | see A10 |
| `tab_database()` | `Automatic synchronisation` | `Automatic updates` |
| `tab_database()` toggle help | `Uses WP-Cron. On low-traffic sites, or when DISABLE_WP_CRON is set, run "wp cron event run --due-now" from a system cron job.` | `Runs in the background. On sites with very few visitors, updates may be late; your host can add a server cron job to fix this.` (Keep the WP-CLI command in a `<details>`.) |
| `tab_proxy()` card | `What this request looks like` | `What WordPress sees for your visit` |
| `tab_proxy()` error | `…not trusted yet: add the proxy address below, otherwise nobody can be blocked correctly.` | `WordPress sees a private address instead of your real IP. Your site is behind a proxy (nginx, Cloudflare, a load balancer). Add the proxy's address under "Trusted proxies" below, or blocking will not work.` |
| `ajax_upload_chunk()` | `The chunk did not arrive. A server upload limit may be lower than 256 KB.` | `Part of the file did not reach the server, probably because of a server or firewall upload limit. Use "Upload with SFTP instead" below.` |
| `tab_database()` details summary | `Very large file or the upload fails? Use SFTP instead` | `Upload fails? Upload with SFTP instead` |
| `tab_server()` intro | see A3 | |
| `assets()` i18n | `None selected` | `No countries selected yet.` |
| JS Test output | `BLOCK: <reason>` | `Would be blocked: <reason>` / `Allowed: <reason>` |

---

## D. Tab order and first run

1. **The checklist order and the tab order disagree.** "Getting started" says Database → IP detection → Rules → Turn on. The tabs read Rules, List, Safety, **Database**, **IP detection**. For daily use, Rules near the front is right, so **keep the tab order** and fix first run through the Overview: show the checklist on top while incomplete (A4), with a working download button in step 1.
2. **No entry point after activation.** Blocking starts OFF (PLAN §4.9), which is good, but nothing tells the owner. In `notices()`, on the `plugins` screen only, when `! Lookup::available() && ! $s['enabled']`, show a dismissible info notice: `Country & ASN Block is installed but not blocking anything yet. <a href="%s">Finish setup (2 minutes)</a>.`
3. **Step 2 ("IP detection") is auto-ticked** when the IP is public. That is mostly right, but behind Cloudflare without the header set, the detected IP is a public **Cloudflare** IP and the step is ticked wrongly. Fix: if the resolved IP's ASN is 13335 (Cloudflare) and `ip_header` is not `cf`, leave it unticked and add `It looks like you use Cloudflare: choose CF-Connecting-IP on the IP detection tab.` This is a cheap, high-value catch.
4. **Two "on" switches.** Blocking can be toggled from the Overview (instant) and from the Rules tab (on save). That is acceptable, but the Overview toggle should state its effect: `Turn blocking on` should also say `Blocks visitors from %d countries and %d networks now.`
5. **Server level** is the most technical tab and sits before Help. With the "(advanced)" suffix and the "Most sites do not need this" intro (A3), the position is fine.

---

### Quick apply order (about 60 min)
A1 (5 min), A2 server side (10), A3 copy (5), RTL margin fix and `dir="ltr"` (5), A9 labels (5), A8 description (3), A10 help texts and dropped-lines message (10), A4 move checklist (10), aria-live picker fix (5). Everything else can follow in a point release.
