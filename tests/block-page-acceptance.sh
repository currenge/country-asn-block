#!/bin/bash
# 2.0.2 (owner 18:15): a blocked visitor is told only that access is blocked: no IP
# address, no reference, no data credit. Sites that chose "credit on the block page"
# choose again after the update (blocking keeps working, a notice says why).
HERE=$(cd "$(dirname "$0")" && pwd)
eval "$(sed -n '/^W="wp --allow-root"/p; /^login()/,/curl -s -c \$AJ -b \$AJ -o \/dev\/null -H "\$H" --data/p' $HERE/upgrade-acceptance.sh)"
PASS=0; FAIL=0
ok() { if [ "$2" = "$3" ]; then PASS=$((PASS+1)); echo "PASS $1"; else FAIL=$((FAIL+1)); echo "FAIL $1 (got '$2', want '$3')"; fi; }
cd /var/www/site; bash "$HERE/live-setup.sh" >/dev/null 2>&1
P=$(curl -s -H 'X-Test-Client-IP: 1.0.1.77' http://127.0.0.1/)
ok "P1 a visitor from a blocked country gets 403 and the title 'Access blocked'" "$(curl -s -o /dev/null -w '%{http_code}' -H 'X-Test-Client-IP: 1.0.1.77' http://127.0.0.1/)|$(echo "$P" | grep -c '<h1>Access blocked</h1>')" "403|1"
ok "P2 ...no IP address on the page" "$(echo "$P" | grep -c '1\.0\.1\.77')" 0
ok "P3 ...no reference" "$(echo "$P" | grep -c 'CAB-')" 0
ok "P4 ...no data credit" "$(echo "$P" | grep -ci 'db-ip')" 0
ok "P5 a normal page still has the credit in its footer (credit: footer)" "$(curl -s -H 'X-Test-Client-IP: 81.2.69.142' http://127.0.0.1/ | grep -c 'IP Geolocation by DB-IP')" 1
# A site that chose "credit on the block page" under 2.0.1 updates to this version.
$W eval '$s=get_option("casnb_settings"); $s["attribution_mode"]="block_page"; update_option("casnb_settings",$s); $t=get_option("casnb_state"); $t["version"]="2.0.1"; unset($t["credit_moved"]); update_option("casnb_state",$t);' >/dev/null 2>&1
login; PG=$(curl -s -b $AJ -H "$H" 'http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=overview')
ok "P6 after the update the credit is 'not chosen' (block page no longer allowed)" "$($W eval 'echo Casnb\Settings::get("attribution_mode")?:"none";' 2>/dev/null)" none
ok "P7 ...the notice says why and where to choose" "$(echo "$PG" | grep -c 'Since version 2.0.2 the block page shows only that access is blocked')|$(echo "$PG" | grep -c 'Setup tab, step 2')" "1|1"
ok "P8 ...and blocking keeps working meanwhile" "$($W eval 'echo Casnb\Settings::get("enabled")?"on":"off";' 2>/dev/null)|$(curl -s -o /dev/null -w '%{http_code}' -H 'X-Test-Client-IP: 1.0.1.77' http://127.0.0.1/)" "on|403"
SP=$(curl -s -b $AJ -H "$H" 'http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=setup')
ok "P9 Setup offers only 'footer' and 'elsewhere'" "$(echo "$SP" | grep -c 'name="attribution_mode" value="block_page"')|$(echo "$SP" | grep -c 'name="attribution_mode" value="footer"')" "0|1"
bash "$HERE/live-setup.sh" >/dev/null 2>&1
echo "RESULT: $PASS passed, $FAIL failed"
