#!/bin/bash
# Finding N-01 (1.2.5) / QA 1.2.5, Y-01: right after an update from 1.2.2, many
# administrator requests arrive at once. Each round must make exactly ONE new
# data folder (the copy of this site), whatever the database or object cache.
#
# Usage: race-acceptance.sh NEW.zip OLD-1.2.2.zip [rounds] [parallel requests]
# Each round: a fresh 1.2.2 site with a server-level list, files replaced by
# NEW (as WordPress does), one login, then P requests at the same moment to a
# mix of admin pages (plugin tabs, dashboard, Heartbeat, profile, settings).
NEW=$1; OLD=$2; N=${3:-6}; P=${4:-8}; HERE=$(cd "$(dirname "$0")" && pwd)
eval "$(sed -n '/^W="wp --allow-root"/p; /^install_zip()/,/^}/p; /^fresh()/,/^}/p; /^login()/,/curl -s -c \$AJ -b \$AJ -o \/dev\/null -H "\$H" --data/p' $HERE/upgrade-acceptance.sh)"
URLS=( "admin.php?page=country-asn-block" "index.php" "admin.php?page=country-asn-block&tab=server" "admin-ajax.php" "admin.php?page=country-asn-block&tab=database" "profile.php" "options-general.php" "admin.php?page=country-asn-block&tab=rules" )
folders() { ls -d /var/www/country-asn-block-data-* /var/www/site/wp-content/uploads/country-asn-block-* 2>/dev/null | sort; }
cd /var/www/site; bad=0
# --- Deterministic part: hold the gap open on purpose -------------------------------
# B pauses 1 s inside its first state write (decided on the OLD folder); A, started
# 0.3 s later, copies the folder and saves the new one; C comes after both.
# Without one-write-at-a-time, B's write brings the old folder back and C copies again.
MU=wp-content/mu-plugins/casnb-test-slow-state.php
for k in 1 2 3; do
	fresh "$OLD"; $W eval 'Casnb\Server_Rules::generate();' >/dev/null 2>&1
	install_zip "$NEW"; login; cp "$HERE/slow-state-mu.php" $MU
	BEFORE=$(folders)
	curl -s -o /dev/null -b $AJ -H "$H" -H "X-Test-Slow-State: 1" "http://127.0.0.1/wp-admin/index.php" & sleep 0.3
	curl -s -o /dev/null -b $AJ -H "$H" "http://127.0.0.1/wp-admin/admin.php?page=country-asn-block"; wait
	curl -s -o /dev/null -b $AJ -H "$H" "http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=database"
	rm -f $MU
	n=$(comm -13 <(echo "$BEFORE") <(folders) | grep -c .)
	echo "forced gap $k: new folders $n"; [ "$n" -eq 1 ] || bad=$((bad+1))
done
# Same, but every request has a temp folder of its own (as with several web
# servers): no lock is shared, so the second layer must reuse the folder this
# site already made instead of making another one.
for k in 4 5; do
	fresh "$OLD"; $W eval 'Casnb\Server_Rules::generate();' >/dev/null 2>&1
	install_zip "$NEW"; login; cp "$HERE/slow-state-mu.php" $MU
	BEFORE=$(folders); PT='X-Test-Private-Temp: 1'
	curl -s -o /dev/null -b $AJ -H "$H" -H "$PT" -H "X-Test-Slow-State: 1" "http://127.0.0.1/wp-admin/index.php" & sleep 0.3
	curl -s -o /dev/null -b $AJ -H "$H" -H "$PT" "http://127.0.0.1/wp-admin/admin.php?page=country-asn-block"; wait
	curl -s -o /dev/null -b $AJ -H "$H" -H "$PT" "http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=database"
	rm -f $MU; rm -rf /tmp/casnb-private-*
	n=$(comm -13 <(echo "$BEFORE") <(folders) | grep -c .)
	echo "forced gap $k (no shared lock): new folders $n"; [ "$n" -eq 1 ] || bad=$((bad+1))
done
echo "FORCED: $bad bad of 5"; FORCED_BAD=$bad; bad=0
for i in $(seq 1 $N); do
	fresh "$OLD"; $W eval 'Casnb\Server_Rules::generate();' >/dev/null 2>&1
	install_zip "$NEW"; login
	BEFORE=$(folders)
	[ -n "$TRACE" ] && echo "=== ROUND $i" >> "$TRACE"   # optional: a traced test build writes its steps there
	for u in $(seq 1 $P); do
		url=${URLS[$(( (u - 1) % ${#URLS[@]} ))]}
		if [ "$url" = "admin-ajax.php" ]; then
			curl -s -o /dev/null -b $AJ -H "$H" --data "action=heartbeat&interval=15&_nonce=x&data=" "http://127.0.0.1/wp-admin/admin-ajax.php" &
		else
			curl -s -o /dev/null -b $AJ -H "$H" "http://127.0.0.1/wp-admin/$url" &
		fi
	done; wait
	curl -s -o /dev/null -b $AJ -H "$H" "http://127.0.0.1/wp-admin/index.php"
	NEWF=$(comm -13 <(echo "$BEFORE") <(folders))
	n=$(printf '%s' "$NEWF" | grep -c .)
	echo "round $i: new folders $n"
	if [ "$n" -ne 1 ]; then
		bad=$((bad+1))
		USED=$($W eval 'echo Casnb\Settings::state()["data_dir"] ?? "";' 2>/dev/null)
		for f in $NEWF; do echo "   $(stat -c '%y' "$f") $f $(grep -o 'created-by: [0-9a-f]*' "$f/owner.txt" 2>/dev/null) $([ "$f/" = "$USED" ] && echo '(in use)')"; done
	fi
done; echo "STRESS: $bad bad of $N (parallel requests: $P)"
echo "RESULT: $([ $((FORCED_BAD + bad)) -eq 0 ] && echo PASS || echo FAIL)"
