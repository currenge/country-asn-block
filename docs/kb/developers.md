# WP-CLI, REST API and hooks

## WP-CLI (`wp casnb …`)
| Command | Does |
|---|---|
| `status` | Blocking state, rules, source, data folder, installed databases, last sync |
| `update-db [--force]` | Download / update the database now |
| `import-db <file> [--role=auto\|asn\|country\|combined]` | Install a local .mmdb / .mmdb.gz / .tar.gz |
| `lookup <ip>` | ASN, network, country and the decision with its reason |
| `server-rules` | Generate the server-level block list |
| `allow <ip-or-cidr> [--note=…]` | Add to the allow list |
| `enable [--force]` / `disable` | Turn site-level blocking on (pre-flight checks; `--force` skips only the browser IP confirmation) / off |
| `rescue-link` | Print a new emergency link (older links stop working) |

System cron instead of WP-Cron: `*/30 * * * * cd /var/www/site && wp cron event run --due-now >/dev/null`.

## REST API
`GET /wp-json/casnb/v1/lookup?ip=8.8.8.8` (requires `manage_options`) → `{ lookup: {ip, asn, as_name, country, found, network}, decision: {action, reason, rule} }`. `reason` is English; `rule` is one of allowlist, none, no-database, allowed-asn, blocked-asn, protected-country, not-allowed-country, blocked-country, unknown, invalid-client-ip, default.

## Hooks
| Hook | Type | Arguments |
|---|---|---|
| `casnb_should_block` | filter | `bool $block`, `array $decision` – return false to let a request through |
| `casnb_blocked` | action | `array $decision` – fires before the block page; keep it fast |
| `casnb_database_synced` | action | `bool $ok`, `bool $updated`, `string[] $messages` |
| `casnb_settings_updated` | action | `array $settings` |

Note: blocking runs while plugins load. Hook callbacks must be registered by a must-use plugin (or a plugin that loads earlier) to affect it.

## PHP API
```php
$info     = \Casnb\Lookup::ip( '1.1.1.1' );          // asn, as_name, country, network
$decision = \Casnb\Blocker::decide( '1.1.1.1', \Casnb\Settings::all() );
```
