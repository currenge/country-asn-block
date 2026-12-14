#!/bin/sh
# Build the release (WordPress.org) zip and the source (GitHub) zip.
#   bin/build.sh  ->  dist/country-asn-block.zip, dist/country-asn-block-<ver>-source.zip
set -eu
ROOT=$(cd "$(dirname "$0")/.." && pwd)
VER=$(sed -n "s/^define( 'CASNB_VERSION', '\([^']*\)' );/\1/p" "$ROOT/country-asn-block.php")
DIST="${DIST:-$ROOT/../dist2}"
STAGE=$(mktemp -d)
python3 "$ROOT/bin/build-server-kit.py"
# Refuse to build a release that WordPress.org would reject.
if grep -q '^Contributors: yourwordpressorgusername' "$ROOT/readme.txt"; then
	echo "readme.txt: set Contributors to your WordPress.org username first" >&2; exit 1
fi
RV=$(sed -n 's/^Stable tag: //p' "$ROOT/readme.txt")
[ "$RV" = "$VER" ] || { echo "Stable tag ($RV) differs from CASNB_VERSION ($VER)" >&2; exit 1; }
mkdir -p "$DIST" "$STAGE/country-asn-block"
# Release = runtime files only (no shell scripts, tests, dev docs).
# README.md, CHANGELOG.md and docs/ are on GitHub, not in the release ZIP: the
# WordPress.org developer FAQ asks to leave documentation out, and the room
# is used for the two complete DB-IP databases (owner, 9 Dec 2026, 20:18).
# languages/country-asn-block.pot stays on GitHub too (QA 1.2.2, section 5:
# about 35 KB more room; translate.wordpress.org makes the translations).
for f in country-asn-block.php uninstall.php readme.txt LICENSE DISCLAIMER.txt includes assets vendor data; do
	cp -R "$ROOT/$f" "$STAGE/country-asn-block/"
done
( cd "$STAGE/country-asn-block" && python3 - <<'PY'
import hashlib, json, os
out = {}
for dp, dn, fn in os.walk('.'):
    for f in fn:
        p = os.path.join(dp, f)[2:]
        if p == 'checksums.json':
            continue
        out[p] = hashlib.md5(open(p, 'rb').read()).hexdigest()
json.dump(dict(sorted(out.items())), open('checksums.json', 'w'), indent=1)
PY
)
find "$STAGE" -exec touch -d "2026-12-09 00:00:00" {} +
rm -f "$DIST/country-asn-block.zip"
( cd "$STAGE" && zip -qr9X "$DIST/country-asn-block.zip" country-asn-block )
# WordPress.org accepts plugin ZIP files under 10 MB (it includes the starter database).
SIZE=$(wc -c < "$DIST/country-asn-block.zip")
LIMIT=10000000
if [ "$SIZE" -ge "$LIMIT" ]; then echo "country-asn-block.zip is $SIZE bytes: WordPress.org accepts less than 10 MB" >&2; exit 1; fi
if [ "$SIZE" -ge 9000000 ]; then echo "warning: country-asn-block.zip is $SIZE bytes, close to the 10 MB limit" >&2; fi
echo "size check: $SIZE bytes (limit under $LIMIT)"
# Facts for the upload guide, measured here and never typed by hand (audit P-01.7).
MD5=$(md5sum "$DIST/country-asn-block.zip" | cut -d' ' -f1)
FILES=$(unzip -Z1 "$DIST/country-asn-block.zip" | grep -vc '/$')
# Every folder inside the plugin folder, also folders that hold only folders
# (QA 1.2.2, N-09/M-05: the owner sees 13 after unpacking, not 10).
DIRS=$(unzip -Z1 "$DIST/country-asn-block.zip" | grep -v '/$' | python3 -c 'import sys
d=set()
for l in sys.stdin:
    p=l.strip().split("/")[1:-1]
    for i in range(1,len(p)+1): d.add("/".join(p[:i]))
print(len(d))')
STARTERS=$(unzip -Z1 "$DIST/country-asn-block.zip" | grep -c '^country-asn-block/data/starter/.*\.mmdb$' || true)
# Source = everything except local artefacts.
rm -f "$DIST/country-asn-block-$VER-source.zip"
( cd "$ROOT/.." && zip -qrX "$DIST/country-asn-block-$VER-source.zip" country-asn-block -x 'country-asn-block/.git/*' )
rm -rf "$STAGE"
SRCSIZE=$(wc -c < "$DIST/country-asn-block-$VER-source.zip")
SRCFILES=$(unzip -Z1 "$DIST/country-asn-block-$VER-source.zip" | grep -vc '/$')
SRCDOT=$(unzip -Z1 "$DIST/country-asn-block-$VER-source.zip" | grep -v '/$' | grep -c '/\.' || true)
WPORG=$(unzip -Z1 "$DIST/country-asn-block-$VER-source.zip" | grep -v '/$' | grep -c '^country-asn-block/\.wordpress-org/' || true)
# GitHub accepts at most 100 files per upload in the browser (QA 1.2.2, M-05):
# upload 1 = docs, upload 2 = guide-screenshots + tests, upload 3 = everything else
# (files whose path has no dot part; the dot names go up in chapter 8 of the guide).
LIST=$(unzip -Z1 "$DIST/country-asn-block-$VER-source.zip" | grep -v '/$' | grep -v '/\.')
GHDOCS=$(printf '%s\n' "$LIST" | grep -c '^country-asn-block/docs/' || true)
GHMID=$(printf '%s\n' "$LIST" | grep -c '^country-asn-block/\(guide-screenshots\|tests\)/' || true)
GHREST=$(( SRCFILES - SRCDOT - GHDOCS - GHMID ))
if [ "$GHDOCS" -gt 100 ] || [ "$GHMID" -gt 100 ] || [ "$GHREST" -gt 100 ]; then echo "GitHub upload batch over 100 files (docs $GHDOCS, guide-screenshots+tests $GHMID, rest $GHREST): split the guide's chapter 7 further" >&2; exit 1; fi
python3 - "$DIST/build-facts.json" "$ROOT/.gitignore" <<PY
import json, sys
f = {
    'version': '$VER',
    'zip_bytes': '{:,}'.format($SIZE),
    'zip_mb': '{:.2f}'.format($SIZE / 1e6),
    'zip_md5': '$MD5',
    'zip_files': $FILES,
    'zip_dirs': $DIRS,
    'zip_files_dirs': '$FILES files in $DIRS folders',
    'starter_files': $STARTERS,
    'source_zip': 'country-asn-block-$VER-source.zip',
    'source_bytes': '{:,}'.format($SRCSIZE),
    'source_files': $SRCFILES,
    'source_regular': $SRCFILES - $SRCDOT,
    'source_dot': $SRCDOT,
    'wporg_files': $WPORG,
    'gh_docs': $GHDOCS,
    'gh_mid': $GHMID,
    'gh_rest': $GHREST,
    'gitignore': open(sys.argv[2]).read().rstrip('\\n'),
    'gitignore_lines': len(open(sys.argv[2]).read().strip().splitlines()),
}
json.dump(f, open(sys.argv[1], 'w'), indent=1)
PY
echo "facts: $(cat "$DIST/build-facts.json" | tr -d '\n ')"
# Optional: write the numbers into the upload guide and check its wording.
if [ -n "${GUIDE:-}" ]; then python3 "$ROOT/bin/update-guide.py" "$DIST/build-facts.json" "$GUIDE"; fi
echo "built $VER:"; ls -la "$DIST"
