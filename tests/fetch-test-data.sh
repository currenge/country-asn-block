#!/bin/sh
# Download the four free test databases used by tests/run-tests.php
# (DB-IP Lite and IPtoASN, from the ip-location-db project on GitHub).
#   sh tests/fetch-test-data.sh /tmp/casnb-data && php tests/run-tests.php /tmp/casnb-data
set -eu
DIR="${1:-./test-data}"
BASE="https://github.com/sapics/ip-location-db/releases/download/latest"
mkdir -p "$DIR"
for f in dbip-asn.mmdb dbip-country.mmdb iptoasn-asn.mmdb iptoasn-country.mmdb; do
	echo "downloading $f"
	curl -fsSL -o "$DIR/$f" "$BASE/$f"
done
ls -la "$DIR"
echo "now run: php tests/run-tests.php $DIR"
