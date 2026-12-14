# CSV downloads, country list, messages (1.2.0)

## CSV (`includes/class-csv.php`)
UTF-8 with BOM, RFC 4180 quoting, cells starting with = + - @ tab or CR get a leading apostrophe. Downloads (Lists & export tab, `admin-post.php?action=casnb_export&format=…`): `blocked_asns`, `blocked_countries`, `allowed_countries` (two columns each, headers exactly as requested by the owner), `csv` (all rules), `json` (backup incl. `country_mode`).

## Country list (`includes/class-countries.php`, `data/countries.json`)
ISO 3166-1 alpha-2 → {alpha3, name}; 249 entries + XK. Update from pycountry (Debian iso-codes) through the GitHub contents API (`api.github.com/repos/pycountry/pycountry/contents/src/pycountry/databases/iso3166-1.json`); accepted only with 240–300 entries and a set of must-have codes; codes in the rules are kept; any failure keeps the list in use and shows a message that asks to contact support if it repeats. "Use the list that came with the plugin" resets.

## Messages (`includes/class-notices.php`, `data/notices.json`)
Bundled messages + optional weekly remote feed (`CASNB_NOTICES_URL`, default `https://api.github.com/repos/currenge/country-asn-block/contents/notices.json`, read with `Accept: application/vnd.github.raw+json`). Text only, links only to github.com / wordpress.org over https, bundled messages win on an id clash, max 20 messages, 1,000 characters each, version filters `min_version` / `max_version`. Read state per user (user meta `casnb_notices_read`). Menu badge on "Messages"; only "important" messages appear on the dashboard (one dismissible line).

To publish a message to all users: commit `notices.json` (same format as `data/notices.json`) to the root of the GitHub repository. Users who opted in see it within a week; or ship it in `data/notices.json` with the next release.
