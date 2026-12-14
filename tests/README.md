# Tests

Development files; none of them is in the release ZIP.

| What | How | Needs |
|---|---|---|
| Unit and integration tests | `php tests/run-tests.php [data-dir]` | PHP 8.3+. Without a data folder the database tests are skipped. With one, it must hold `dbip-asn.mmdb`, `dbip-country.mmdb`, `iptoasn-asn.mmdb` and `iptoasn-country.mmdb`: `sh tests/fetch-test-data.sh /tmp/casnb-data` downloads them. `tests-1.2.php` and `tests-multidb.php` are loaded by `run-tests.php` and are not run on their own. |
| Coding standards | `composer install` then `tools/bin/phpcs` (uses `phpcs.xml.dist`) | Composer. `phpcs.xml.dist` uses WordPress Coding Standards 3 and PHPCompatibilityWP; both come with `composer install` (see `composer.json`), into `tools/` so they never mix with the bundled MMDB reader in `vendor/`. |
| Live acceptance tests | `bash tests/<name>-acceptance.sh` | A test WordPress at `/var/www/site` behind nginx that copies the header `X-Test-Client-IP` into the client address, WP-CLI, and a mu-plugin that writes `wp_mail()` to `/tmp/casnb-mail.log`. They change settings and put them back. |
| Browser tests | `python3 tests/<name>.py` | Playwright with Chrome, same test site. |
