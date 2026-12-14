# Databases: sources, licenses and quality

Checked on 2026-12-09 against each provider's own license page. This is not legal advice; read the provider's terms yourself.

## Can the database be bundled inside the plugin zip?

| Source | License | Account to download | Bundling the file in the plugin | Attribution | Notes |
|---|---|---|---|---|---|
| **MaxMind GeoLite2** (ASN, Country) | GeoLite EULA + CC BY-SA 4.0 | free account + license key | **No.** EULA §6.1: disclosure to third parties needs MaxMind's prior written consent (or the paid GeoLite Commercial Redistribution License). | required ("This product includes GeoLite Data created by MaxMind…") | Old copies must be destroyed within 30 days of a new release (EULA §6.3). Not for FCRA purposes or to locate individuals. Free account: 30 downloads / 24 h. |
| **DB-IP Lite** (ASN, Country) | CC BY 4.0 | none | Legally **yes** with attribution (CC BY 4.0 is GPL-compatible) | required: link to db-ip.com on pages that use the results | Updated **monthly**; a bundled copy would be stale and makes the zip larger than WordPress.org likes. |
| **IPinfo Lite** (ASN + Country in one file) | CC BY-SA 4.0 | free token | Possible under CC BY-SA 4.0, but ShareAlike is only one-way compatible with **GPLv3** (not GPLv2), and the download itself needs your token | required ("IP address data powered by IPinfo") | Daily updates, commercial use allowed. |
| **IP2Location LITE ASN** | CC BY-SA 4.0 + IP2Location LITE license agreement | free sign-up | Not recommended: the extra license agreement applies; redistribution of LITE data is not clearly allowed | required | Monthly; separate IPv4 / IPv6 files. Not built into the plugin, but its MMDB files can be uploaded as "My own MMDB files". |
| **IPtoASN** (via the ip-location-db mirror) | PDDL 1.0 (public domain) | none | **Yes**, no conditions | not required | Upstream updates hourly (TSV); the GitHub MMDB mirror is rebuilt daily. Country = country where the network is registered. |

**Integrity (1.1.0, audit finding 4).** Files from the GitHub mirror are verified against the SHA-256 published in the mirror's `checksum` release; MaxMind files against MaxMind's `.sha256`. DB-IP and IPinfo are downloaded over HTTPS directly from the provider. Every new file must also pass plausibility checks before it replaces a working one: 8.8.8.8 = AS15169 and 1.1.1.1 = AS13335; the country of each recent administrator login must not change; size within 50 %–200 % of the file it replaces. A failed check keeps the old file.

**Consent (guideline 7).** Nothing is downloaded before the administrator clicks "Download now" (or saves the Database tab, or runs `wp casnb update-db`). Only then does the daily job keep the file current.

**MaxMind 30-day rule.** With MaxMind selected, automatic updates are forced on (daily or weekly). If updates fail for 30 days, the files are deleted, blocking fails open, and the owner gets an e-mail and an admin notice.

**Decision for this plugin:** no database is shipped. Each site downloads its own copy directly from the provider, which (a) keeps the plugin 100% GPL, (b) respects MaxMind's no-redistribution and 30-day rules, (c) keeps data fresh, and (d) keeps the zip small.

## Which one is more current and better?

| | Freshness | ASN quality | Country quality | IPv6 | Size (MMDB) |
|---|---|---|---|---|---|
| IPtoASN | ★★★★★ hourly upstream, daily mirror | ★★★★★ origin AS straight from BGP tables | ★★ registration country of the AS | yes | ASN 10.7 MB, country 5.0 MB |
| IPinfo Lite | ★★★★ daily | ★★★★ | ★★★★ measured geolocation | yes (one file) | ~42 MB combined |
| MaxMind GeoLite2 | ★★★★ ASN weekdays, Country twice a week | ★★★★ | ★★★★ | yes | ASN ~10 MB, Country ~9 MB |
| DB-IP Lite | ★★ monthly | ★★★★ | ★★★★ | yes | ASN 9.3 MB, country 8.0 MB |
| IP2Location LITE | ★★ monthly | ★★★ | ★★★ | separate files | varies |

Our own measurement (40,000 random public IPv4 addresses, files built 2026-12-08):

- **ASN**: DB-IP Lite and IPtoASN agree on **98.5 %** of addresses known to both.
- **Country**: they agree on **92.4 %**; DB-IP Lite has a country for **~18 % more addresses** than IPtoASN, because IPtoASN only knows a country per announced network.

**Recommendation**
- Blocking **networks (ASN)** only: IPtoASN (public domain, freshest, no credit needed).
- Blocking **countries**: IPinfo Lite (daily, free token) or MaxMind GeoLite2 (free key); DB-IP Lite if you want zero sign-up (the default).
- Need both, no account: DB-IP Lite (default). The plugin falls back to the GitHub mirror of the same data if download.db-ip.com is unreachable.

## Live lookup services (not used by the plugin)
Team Cymru (whois / DNS / HTTPS, free, BGP-based, 4-hour updates) and the IPinfo Lite API (unlimited, token) answer single lookups over the network. They are slower (milliseconds) and send visitor IPs to a third party, so the plugin uses local files instead.
