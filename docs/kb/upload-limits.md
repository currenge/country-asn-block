# Uploading your own MMDB file and upload limits

## Ways to install your own file
1. **Database tab → Upload your own MMDB file.** Accepts `.mmdb`, `.mmdb.gz` and MaxMind `.tar.gz`. The browser sends 512 KB pieces with retries; the server appends them, verifies the result (opens as MMDB, contains ASN and/or country data) and installs it atomically. Maximum 512 MB.
2. **SFTP / scp**: copy the file into the `incoming/` folder shown on the Database tab, then click **Import**. No web limit applies.
3. **WP-CLI**: `wp casnb import-db /path/to/file.mmdb [--role=asn|country|combined]`.

Uploading switches the source to "My own MMDB files"; automatic updates stop until you choose a downloadable source again.

## Where upload limits come from
| Layer | Setting | Typical default | Change |
|---|---|---|---|
| PHP | `upload_max_filesize` | 2M | php.ini, `.user.ini`, PHP-FPM pool (`php_admin_value[upload_max_filesize] = 64M`) |
| PHP | `post_max_size` | 8M | same places; must be ≥ upload_max_filesize |
| PHP | `memory_limit`, `max_execution_time`, `max_input_time` | 128M, 30 s, 60 s | same places |
| WordPress | `wp_max_upload_size()` (min of the two PHP values, filterable) | — | `upload_size_limit` filter |
| WordPress | `WP_MEMORY_LIMIT` / `WP_MAX_MEMORY_LIMIT` | 40M / 256M | wp-config.php |
| WordPress multisite | Network Admin → Settings → Max upload file size (`fileupload_maxk`) | 1500 KB | network settings |
| nginx | `client_max_body_size` | **1m** | `http`, `server` or `location` block |
| Apache | `LimitRequestBody` | 1 GB (Ubuntu) | vhost / .htaccess |
| ModSecurity / WAF | `SecRequestBodyLimit`, host WAF | varies | ask the host |
| Cloudflare / CDN | plan limit (100 MB Free) | — | — |
| Disk | free space in the data folder | — | needs ~2× the file size while installing |

The built-in uploader's 512 KB pieces fit under every default above, including nginx's 1 MB. If a piece is rejected with "413 Request Entity Too Large", a proxy or WAF in front of the site has a lower limit: use SFTP.
