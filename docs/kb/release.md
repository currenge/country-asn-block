# WordPress.org submission and GitHub release

## Artefacts (`bin/build.sh` → `dist/`)
| File | Use |
|---|---|
| `country-asn-block.zip` | **The plugin.** Upload to WordPress (Plugins → Upload) and to WordPress.org "Add your plugin". Contains no shell scripts, tests or dev docs. |
| `country-asn-block-1.0.0-source.zip` | Full source for GitHub: adds `server/`, `docs/`, `tests/`, `bin/`, `phpcs.xml.dist`. |

## Before submitting to WordPress.org
1. Replace `Contributors: yourwordpressorgusername` in readme.txt with your WordPress.org username, and `Author:` in the plugin header with your name. Add `Author URI` / `Plugin URI` only if they open from every country (reviewers check them).
2. Slug = `country-asn-block`, text domain = `country-asn-block` (must match).
3. No `.po` / `.mo` files (translations come from translate.wordpress.org); the `.pot` is fine.
4. Run Plugin Check (static + runtime) and keep the output: `plugin-check-output.txt`.
5. Submit at https://wordpress.org/plugins/developers/add/ with the release zip.
6. Answer reviewer e-mails by uploading a fixed zip on the same page and replying with a numbered list of changes.

## After approval (SVN)
```bash
svn co https://plugins.svn.wordpress.org/country-asn-block asn-svn
unzip country-asn-block.zip && rsync -a --delete country-asn-block/ asn-svn/trunk/
svn cp asn-svn/trunk asn-svn/tags/1.0.0
cd asn-svn && svn add --force . && svn ci -m "Release 1.0.0"
```
Screenshots and banners go into `/assets` of SVN (not into the plugin zip): `screenshot-1.png` … matching the readme's Screenshots section.

## GitHub
```bash
unzip country-asn-block-1.0.0-source.zip && cd country-asn-block
git init && git add . && git commit -m "Country & ASN Block 1.0.0"
git tag v1.0.0 && git remote add origin git@github.com:<you>/country-asn-block.git && git push -u origin main --tags
gh release create v1.0.0 ../country-asn-block.zip --title "1.0.0" --notes-file ../github-release-notes.md
```
Tell users to download `country-asn-block.zip` from the release, not GitHub's "Source code" archives.

## Version bump checklist
`CASNB_VERSION` + `Version:` header (country-asn-block.php) · `Stable tag` + changelog + upgrade notice (readme.txt) · CHANGELOG.md · `bin/build.sh` · Plugin Check · tests.
