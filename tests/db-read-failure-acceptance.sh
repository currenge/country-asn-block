#!/bin/bash
# QA 2.0.0, B-01: a failed database read while the plugin saves its state must
# never erase the state. Runs on the installed plugin (SQLite or MariaDB).
# Usage: db-read-failure-acceptance.sh [plugin ZIP to install first]
HERE=$(cd "$(dirname "$0")" && pwd)
eval "$(sed -n '/^W="wp --allow-root"/p; /^install_zip()/,/^}/p; /^fresh()/,/^}/p; /^login()/,/curl -s -c \$AJ -b \$AJ -o \/dev\/null -H "\$H" --data/p' $HERE/upgrade-acceptance.sh)"
PASS=0; FAIL=0
ok() { if [ "$2" = "$3" ]; then PASS=$((PASS+1)); echo "PASS $1"; else FAIL=$((FAIL+1)); echo "FAIL $1 (got '$2', want '$3')"; fi; }
cd /var/www/site
[ -n "$1" ] && { fresh "$1"; }
login; for u in "admin.php?page=country-asn-block" "index.php" "admin.php?page=country-asn-block&tab=server"; do curl -s -o /dev/null -b $AJ -H "$H" "http://127.0.0.1/wp-admin/$u"; done
MU=wp-content/mu-plugins/casnb-test-fail-state-read.php; cp "$HERE/fail-state-read-mu.php" $MU
KEYS='echo count((array)get_option("casnb_state"))."|".((array)get_option("casnb_state"))["data_dir"];'
B=$($W eval "$KEYS" 2>/dev/null); echo "before: $B fields|data folder"
LOGF=wp-content/debug.log; logn() { cat $LOGF /tmp/casnb-b01-stderr.txt 2>/dev/null | grep -c 'Country & ASN Block: the state was not saved, the database read failed'; }
: > /tmp/casnb-b01-stderr.txt; L0=$(logn)
# 1. WP-CLI: one failed read (the database answers with an error).
R=$($W eval 'define("CASNB_TEST_FAIL_READS",1); require "'$MU'"; var_export(Casnb\Settings::update_state(array("qa_probe"=>1)));' 2>/tmp/casnb-b01-stderr.txt)
ok "B1 one failed read: update_state() reports 'not saved'" "$R" false
ok "B2 ...and every field (and the data folder) is still there" "$($W eval "$KEYS" 2>/dev/null)" "$B"
ok "B3 ...and the probe value was not written" "$($W eval 'echo isset(get_option("casnb_state")["qa_probe"])?"written":"not written";' 2>/dev/null)" "not written"
ok "B4 one line in the PHP error log (no personal data)" "$(( $(logn) - L0 ))|$(cat $LOGF /tmp/casnb-b01-stderr.txt 2>/dev/null | grep 'the state was not saved' | grep -c '82\.80\.')" "1|0"
# 2. Both reads fail (the value and the count).
R=$($W eval 'define("CASNB_TEST_FAIL_READS",2); require "'$MU'"; var_export(Casnb\Settings::update_state(array("qa_probe"=>2)));' 2>/dev/null)
ok "B5 two failed reads: not saved, nothing lost" "$R|$($W eval "$KEYS" 2>/dev/null)" "false|$B"
# 3. A real administrator request during a short outage, right after an update
#    (the stored version is set older than any build, so the page must save
#    the plugin's version: a real write, made during the outage).
CUR=$($W eval 'echo CASNB_VERSION;' 2>/dev/null)
$W eval '$s=get_option("casnb_state"); $s["version"]="1.9.9"; update_option("casnb_state",$s);' >/dev/null 2>&1
L1=$(logn)
curl -s -o /dev/null -b $AJ -H "$H" -H "X-Test-Fail-State-Read: 50" "http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=server"
ok "B6 an admin page that must save the new version, during an outage: nothing lost" "$($W eval "$KEYS" 2>/dev/null)" "$B"
ok "B6b ...the version stays the old one (not saved) and one log line was written" "$($W eval 'echo get_option("casnb_state")["version"];' 2>/dev/null)|$(( $(logn) - L1 ))" "1.9.9|1"
curl -s -o /dev/null -b $AJ -H "$H" "http://127.0.0.1/wp-admin/admin.php?page=country-asn-block"
ok "B6c the next admin page (no outage) saves the new version" "$($W eval 'echo get_option("casnb_state")["version"];' 2>/dev/null)" "$CUR"
# 4. Afterwards everything works again.
N7=$($W eval 'echo count((array)get_option("casnb_state"));' 2>/dev/null)
R=$($W eval 'var_export(Casnb\Settings::update_state(array("qa_probe"=>3)));' 2>/dev/null)
ok "B7 after the outage a change is saved again, every field kept" "$R|$($W eval 'echo count((array)get_option("casnb_state"));' 2>/dev/null)" "true|$(( N7 + 1 ))"
$W eval 'Casnb\Settings::update_state(array("qa_probe"=>null)); $s=get_option("casnb_state"); unset($s["qa_probe"]); update_option("casnb_state",$s);' >/dev/null 2>&1
CODE=$(curl -s -o /dev/null -w '%{http_code}' -b $AJ -H "$H" "http://127.0.0.1/wp-admin/admin.php?page=country-asn-block")
ok "B8 the plugin page opens normally afterwards" "$CODE" 200
rm -f $MU
echo "RESULT: $PASS passed, $FAIL failed"
