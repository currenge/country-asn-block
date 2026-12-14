Starter databases bundled with Country & ASN Block
==================================================

Two IP databases ship inside the plugin so that blocking by country AND by
network (ASN) works right after activation, before anything is downloaded.
Both are DB-IP Lite data, the full files as DB-IP publishes them (countries
and networks, IPv4 and IPv6). Together they fit under WordPress.org's 10 MB
limit for a plugin ZIP file (the plugin's build refuses to make a ZIP of
10,000,000 bytes or more; the manual, README and changelog are left out of
the release ZIP to make room and are on GitHub).

1. dbip-country-lite-2026-12.mmdb  (countries, IPv4 and IPv6)
   Data:     DB-IP Lite "IP to Country", December 2026 edition (built
             2026-12-01), downloaded from https://db-ip.com and unpacked,
             unchanged.
   MD5:      7e1ded689363cdb717d68a6fa678accb  (as published by DB-IP)
   SHA-1:    4b021e5c70e810a04ef3eee0eafe85b4b232dd9c  (as published by DB-IP)
   SHA-256:  83d74f5ddede7aa8a842e4025318f5428e06db969593a9210b92c80b17c09c1d

2. dbip-asn-lite-2026-12.mmdb  (networks: ASN number and name, IPv4 and IPv6)
   Data:     DB-IP Lite "IP to ASN", December 2026 edition, downloaded from
             https://db-ip.com and unpacked, unchanged.
   MD5:      983d8fd3a2f05b0fb691fd7a08c5426a  (as published by DB-IP)
   SHA-1:    3676b2c5b9f79112809a7338ad95c38186782224  (as published by DB-IP)
   SHA-256:  c9d3c3f57a9dc394e754094f5ff8d596857066efd4a5a862afe817bc97b98f66

Both:
   Credit:   IP Geolocation by DB-IP (https://db-ip.com)
   License:  Creative Commons Attribution 4.0 International (CC BY 4.0)
             https://creativecommons.org/licenses/by/4.0/
             The WordPress.org plugin directory accepts CC BY 4.0 material.

What the plugin does with them
------------------------------
- Each file is used ONLY as the last resort: as soon as a database with the
  same kind of data (countries, or networks) is downloaded or uploaded, the
  downloaded one is used and the starter is ignored.
- They are never changed, moved or deleted by the plugin (they are part of the
  plugin's files and are replaced only by a plugin update). The 30-day
  deletion rule applies to MaxMind data only, which is never bundled.
- They get older with time. Download the current database (Setup ->
  Download now) for up-to-date data; it is then kept up to date.

Your website must credit DB-IP where it uses this data (block page, footer
line or the [casnb_credit] shortcode on a public page). The plugin shows the
DB-IP credit while a starter is in use.
