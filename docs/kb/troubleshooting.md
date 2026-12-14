# Troubleshooting and FAQ

| Symptom | Cause | Fix |
|---|---|---|
| Nothing is blocked | Blocking off · no database · visitor IP detected as 127.0.0.1 · page served from cache | Overview card states; IP detection tab; page-cache notice → use server level |
| Everyone is blocked | Trusted proxy missing → every visitor appears as the proxy's public IP · CDN ASN blocked | IP detection tab; remove the CDN's ASN |
| I am blocked | ASN of your own network blocked; logged out | Emergency link from the e-mail · wait 10 minutes (trial undo) · `define( 'CASNB_DISABLE', true );` |
| "Blocking cannot be turned on yet" | Setup step missing | Open Setup: confirm IP, download database, choose credit |
| Red notice "not working correctly" | Load balancer / Cloudflare not configured, or invalid proxy header | Setup step 1 presets |
| No emergency e-mail | The site cannot send mail | Configure SMTP (sign-in codes and notices are e-mailed; links are not: copy them from Emergency login and Lock-out safety); with a shell: `wp casnb rescue-link` |
| "SHA-256 checksum mismatch" / "Sanity check failed" | Tampered or broken download, or a big legitimate change | The old file stays in use; retry later or upload the file yourself |
| "Database update failed … HTTP 401/403" | Wrong IPinfo token / MaxMind key | Database tab; MaxMind keys must be "GeoIP Update"-capable license keys |
| "Database update failed … cURL error 28" | Outbound HTTPS blocked by the host | Ask the host to allow it, or upload the file yourself |
| "The data directory is not writable" | uploads folder permissions or `CASNB_DATA_DIR` not owned by the web user | `chown www-data` the folder |
| Upload: "413 Request Entity Too Large" | proxy/WAF body limit below 512 KB | SFTP import or raise `client_max_body_size` |
| Server level: "invalid line(s) in the list" | file edited by hand or tampered with | Generate now; check the WordPress install |
| Server level: "the list is incomplete" | Disk full during generation | Free space; Generate now |
| nginx -t fails after install | `casnb-geo.conf` missing | `echo 'geo $casnb_blocked { default 0; }' \| sudo tee /etc/nginx/casnb/casnb-geo.conf` |
| Updates are late | Low-traffic site, WP-Cron only runs on visits | System cron (see developers.md) |

**Does the plugin log visitors?** No. It stores only administrator IPs (lock-out protection) and your allow list.

**Is blocking by country legal?** Usually, but it depends on your business and country (consumer, accessibility, sanctions rules). You are responsible; see DISCLAIMER.txt.

**Will it slow the site?** No measurable cost: one MMDB lookup (microseconds) per request, only when rules exist.
