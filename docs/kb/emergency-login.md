# Emergency login: setup and support guide

For site owners and for whoever gives support. Read it **before** turning blocking on.

## In one paragraph

A secret, very long link opens a sign-in page that works even from a blocked country or network. On that page the owner types **one** code: a backup code (10 one-time codes made in advance) or a 6-digit code that the site e-mails to the **verified** address (valid 10 minutes). After a correct code the device's IP address is let through for 24 hours (site level, and the server-level list when automatic server rules are on), and the owner logs in on the normal WordPress login page with the normal password. The page never logs anyone in by itself.

## Setup, step by step (first installation)

The Setup screen and the Dashboard show a reminder until emergency login is ready.

![Reminder on the Setup screen](../screenshots/22-door-setup-card.png)

1. **Country Block → Emergency login.**
   ![Emergency login tab](../screenshots/23-door-tab-start.png)
2. **Step 1:** type an e-mail address that does not depend on this website, click **Send a confirmation code**, type the 6-digit code from the e-mail, click **Verify**.
   ![Confirmation code](../screenshots/24-door-email-code-entered.png)
3. **Step 2:** click **Create my secret link**, then **Copy**. Save it in a password manager or print it. It is shown only now (a copy goes to the verified address).
   ![Secret link](../screenshots/25-door-link-created.png)
4. **Step 3:** click **Create my backup codes**, then **Download as a text file** (or Print / Copy). Keep the file somewhere other than this website. Shown only now.
   ![Backup codes](../screenshots/26-door-codes-created.png)
5. All three steps are green: done.
   ![Ready](../screenshots/27-door-tab-ready.png)

**Where to keep the backup codes:** a password manager entry for the site (with the secret link), or a printed page kept with your other important papers. Not in an e-mail on the same server, not in a file on the website.

## Using it

1. Blocked: the login page shows the block page.
   ![Blocked](../screenshots/28-door-blocked-login.png)
2. Open the secret link.
   ![Emergency page](../screenshots/29-door-page.png)
3. **Send me a code**: type the verified address → **Send code** → type the 6-digit code → **Check the code**.
   ![Code sent](../screenshots/30-door-code-sent.png)
   **or Enter backup codes**: paste one code or the whole list, **one code per line**, for example

   ```
   ABCD-EFGH-JKMN
   PQRS-TUVW-XY23
   ```

   Dashes, spaces and small letters do not matter; the whole downloaded file can be pasted as it is. Only one matching code is used up.
   ![Paste codes](../screenshots/33-door-paste-codes-phone.png)
4. **You are let through** → **Continue to the WordPress login** → log in normally.
   ![Let through](../screenshots/31-door-success.png)
   ![Normal login](../screenshots/32-door-wp-login-open.png)
5. Afterwards WordPress shows who used the emergency sign-in, from which address and when.
   ![Notice](../screenshots/34-door-used-notice.png)

## The login address (security plugins that move wp-login.php)

When the secret link is created, the plugin reads the real login address through WordPress (`wp_login_url()`, with every active plugin's changes applied) and saves it with the link. After a correct code the page sends the owner to that saved address. The emergency page runs very early, before other plugins, so it does not try to work the address out itself.

If the login address changes later, the plugin notices it in the admin area and shows a red notice. **Create a new secret link**: the old one is erased from the database and the new one is tied to the current login address.

## Support: questions and answers

**"The code e-mail does not arrive."** Check spam. The site must be able to send e-mail (an SMTP plugin helps). Codes go only to the verified address; if somebody typed another address, the page answered the same way but sent nothing. Use a backup code instead.

**"It says too many wrong codes."** After 10 wrong codes in one hour from one address the page refuses codes from that address for an hour (the owner gets an e-mail). Wait for the time shown, or try from another network.

**"It says the site already sent 50 sign-in codes today."** The daily limit of code e-mails was reached (somebody may be using your link: make a new one). Use a backup code; e-mailed codes work again the next day.

**"I lost the secret link."** Log in another way (an allowed address, a colleague's admin account, SSH: `wp casnb disable`), then create a new link. The old one stops working.

**"I used all backup codes."** Create a new set. The page shows how many are left.

**"After the code, the login page says Forbidden."** Server-level rules are applied by a root service; wait one minute and reload. With firewall-level blocking (nftables / ipset) the emergency link cannot help from a blocked address.

**"Does it bypass my two-factor plugin?"** No. It only opens the door for the device; the normal WordPress login, including two-factor, follows.

**"Is anything stored in plain text?"** No. The link is stored as a SHA-256 hash, backup codes with `password_hash()`, e-mailed codes as an HMAC that expires after 10 minutes.

## Two things to know

- The 24-hour pass is for the device's **IP address**. People who share that address (an office network, a hotel, a mobile carrier) are let through too for those 24 hours. Remove the address under **Devices let through** once your rules are fixed.
- The secret link appears in your web server's **access log**, like every address that is opened (and in a CDN's logs, if you use one). Keep logs private; if they may have leaked, create a new link.

## Technical summary

| Item | Value |
|---|---|
| Link | `https://example.com/?casnb_door=` + 48 letters/digits (≈285 bits), SHA-256 hash stored |
| Backup codes | 10 × 12 characters from 31 unambiguous letters/digits (≈60 bits each), `password_hash()`, one use |
| E-mailed codes | 6 digits from `random_int()`, HMAC with a site secret, 10 minutes, one use, 5 tries, one per visitor |
| Sending limits | 1 per minute, 5 per hour per address; 50 code e-mails per day per site |
| Lock | 10 wrong codes per hour from one address → that address 1 hour, owner e-mailed; no lock for everybody |
| Pass | device IP, 24 hours, listed and removable; added to the server-level allow side |
| Page headers | no-store, noindex, no-referrer, X-Frame-Options DENY, strict Content-Security-Policy |
| Wrong link | ordinary request (normally the block page), no hint that a door exists |
| nginx / Apache | only the exact link shape passes to WordPress; WordPress checks the secret |

## Changes in 1.2.1 (audit of 1.2.0)

- **Broken IP detection** (for example a proxy header that is not trusted, so every visitor is blocked): a correct code gives **this browser** a pass instead of an address pass. Cookie `casnb_pass` = `id.until.HMAC-SHA256`, key in `casnb_state.door_pass_key`, only sha256(id) stored in `door_passes`; HttpOnly, Secure on HTTPS, SameSite=Lax, 24 hours. New backup codes or a new link end every pass; single passes can be removed on the Emergency login tab.
- **Codes are never wasted**: a backup code or e-mailed code is used up only after the pass was stored. If storing fails, the page says the code was NOT used up.
- **Notices** go to every user with the manage_options permission (Administrator role), one e-mail each, fallback Settings → General (filter `casnb_door_notify_recipients`; switch off one notice with `casnb_door_notify_should_send`), for every opening of the page (owner decision, no limit), a code request (with the typed address), an entry (also to the verified address) and a lock. They are sent on `shutdown`, after the page. Each notice has the site, time with time zone and UTC, IP address, connection address, browser and what to do. Never the link or a code. Button **Send a test notification**.
- **Lock per address only** (1.2.2): 10 wrong codes in an hour from one address close the page for that address for an hour; there is no lock for all addresses (QA 1.2.1, N-02: strangers could lock the owner out). A wrong e-mail address is not a wrong code. Code requests are limited per address (1 a minute, 5 an hour); real code e-mails at most 50 a day (`Door::CODE_MAILS_DAY`), then every requester gets the same honest message (before the address is compared, so it reveals nothing) and administrators get one `code-limit` notice a day.
- **E-mailed codes per visitor** (1.2.2, key changed in 1.2.3): stored in `otps`, keyed by `requester_key()` = sha256('c|' + `casnb_req` cookie) when the browser sent the cookie, else `address_key()` = sha256('a|' + address key). The cookie (96 random bits, HttpOnly, Lax, 1 hour) is set on GET and on a code request; a code asked for before the browser had the cookie is found by the address. So a phone that moves from Wi-Fi to mobile data keeps its code (QA 1.2.2, M-04); the sending limits and the lock stay per address. Max 30 entries, 10 minutes each. Another visitor cannot replace, use or burn the owner's code. Removing the verified address clears them.
- **Backup codes are tagged** (1.2.2): stored as `t:<tag>:<bcrypt>`, tag = first 4 hex characters of an HMAC with `code_tag_key`; bcrypt runs only when the tag matches, so 30 pasted wrong codes take milliseconds (was 5 s, QA 1.2.1 N-07). At most 10 code-shaped pieces are checked per paste. Codes made by 1.2.1 (no tag) still work; since 1.2.3 every pasted piece is checked against them within a budget of 40 slow checks per request (`Door::LEGACY_BUDGET`, about 2 s), so the whole saved list can be pasted (QA 1.2.2, M-03). While such codes exist, `Door::has_legacy_codes()` makes the plugin pages and the Emergency login tab recommend new codes, and a failed paste adds "paste one code at a time".
- **Encrypted copies made by 1.2.1** (1.2.3): `Door::unseal()` reads hex (1.2.2+) and base64 (1.2.1, decoded with `sodium_base642bin`, no base64_decode); the update routine stores the secret link and the one-click link again in hex (QA 1.2.2, M-02).
- **Address change** (1.2.2): `finish_verify()` sends `email-changed` to the administrators and the old address; `remove_email()` sends `email-removed`.
- **Event list**: last 50 events with IP address, connection address and browser.
- **Links are never e-mailed** (owner decision 15:59/16:20): the secret link and the one-click link are shown to administrators with Copy and Refresh, stored encrypted (sodium secretbox, key from `wp_salt('auth')`). **One-click emergency link**: opens the same code form; a correct code pauses blocking for 60 minutes (`paused_until`), settings unchanged; links from 1.2.0 stop working after the update, with a notice.
- **No link at hand**: the documentation (never the public pages) suggests a VPN, for example the free one built into Opera, with three limits, and removing the VPN address afterwards (Lock-out safety → Administrator IPs allowed automatically).

Support answers:
- *"I typed the right code, but the site is still blocked."* — Since 1.2.1 this cannot burn the code. If IP detection is broken, the pass is in the browser that typed the code: use that browser, log in, then fix IP detection.
- *"I got an e-mail that my emergency page was opened."* — If it was not you, someone has the link: create a new link and new backup codes (both end every pass) and check the event list.
