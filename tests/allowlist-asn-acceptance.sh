#!/bin/bash
# 1.2.1 P-08: allow-list width and strict network numbers (live, through the admin screens).
cd /var/www/site; W="wp --allow-root"; PASS=0; FAIL=0
ok(){ if [ "$2" = "$3" ]; then echo "PASS $1"; PASS=$((PASS+1)); else echo "FAIL $1 (got '$2', want '$3')"; FAIL=$((FAIL+1)); fi; }
code(){ curl -s -o /dev/null -w '%{http_code}' "$@"; }
$W eval 'file_put_contents("/tmp/p08-settings.bak", serialize(get_option("casnb_settings")));'
AJ=$(mktemp); H='X-Test-Client-IP: 82.80.0.1'
curl -s -c $AJ -b $AJ -o /dev/null -H "$H" http://127.0.0.1/wp-login.php
curl -s -c $AJ -b $AJ -o /dev/null -H "$H" --data 'log=admin&pwd=admin&wp-submit=Log+In&testcookie=1' http://127.0.0.1/wp-login.php
nonce(){ curl -s -b $AJ -H "$H" "http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=$1" | python3 -c '
import sys,re
h=sys.stdin.read()
for f in re.findall(r"<form[^>]*>.*?</form>",h,re.S):
    if "value=\"casnb_'"$2"'\"" in f:
        m=re.search(r"name=\"_wpnonce\" value=\"([^\"]+)\"",f)
        if m: print(m.group(1)); break'; }
flash(){ curl -s -b $AJ -H "$H" "http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=$1&casnb_msg=1" | grep -o '<div class="notice notice-[a-z]* is-dismissible"><p>[^<]*' | head -1; }
WL=$($W eval 'foreach(Casnb\Settings::all()["whitelist"] as $r){ echo $r["cidr"]." # ".$r["note"]."\n"; }')
N=$(nonce safety save)
curl -s -b $AJ -o /dev/null -H "$H" --data-urlencode "whitelist=${WL}
0.0.0.0/0
::/0" --data "action=casnb_save&tab=safety&_wpnonce=$N&whitelist_private=1" http://127.0.0.1/wp-admin/admin-post.php
ok "P1 0.0.0.0/0 and ::/0 typed into the allow list are not saved" "$($W eval '$c=array_column(Casnb\Settings::all()["whitelist"],"cidr"); echo (in_array("0.0.0.0/0",$c,true)||in_array("::/0",$c,true))?"saved":"refused";')" refused
ok "P2 the visitor from China still gets 403" "$(code -H 'X-Test-Client-IP: 1.0.1.1' http://127.0.0.1/wp-login.php)" 403
MSG=$(flash safety)
ok "P3 refusal message lists both lines" "$(echo "$MSG" | grep -c '2 lines were refused: 0.0.0.0/0, ::/0')" 1
ok "P4 the message is a warning, not 'saved'" "$(echo "$MSG" | grep -c 'notice-error\|notice-warning')" 1
N=$(nonce rules save)
ASNS=$($W eval 'foreach(Casnb\Settings::all()["blocked_asns"] as $a){ echo "&blocked_asns[]=".$a; }')
curl -s -b $AJ -o /dev/null -H "$H" --data "action=casnb_save&tab=rules&_wpnonce=$N&blocked_asns_present=1$ASNS" --data-urlencode "blocked_asns_add=AS24940, -4, AS0x10" http://127.0.0.1/wp-admin/admin-post.php
ok "P5 from 'AS24940, -4, AS0x10' AS4 and AS10 are not created" "$($W eval '$a=Casnb\Settings::all()["blocked_asns"]; echo (in_array(4,$a,true)||in_array(10,$a,true))?"created":"no";')" no
ok "P6 AS24940 kept" "$($W eval 'echo in_array(24940,Casnb\Settings::all()["blocked_asns"],true)?"yes":"no";')" yes
MSG=$(flash rules)
ok "P7 the two others are shown as not understood" "$(echo "$MSG" | grep -c '2 network entries were not understood and were not saved: -4, AS0x10')" 1
# Import: "-5" must not become AS5
N=$(nonce list import)
printf 'asn,-5\nasn,AS13335\n-7\n' > /tmp/p08-import.csv
curl -s -b $AJ -o /dev/null -H "$H" -F "action=casnb_import" -F "_wpnonce=$N" -F "mode=merge" -F "casnb_file=@/tmp/p08-import.csv;type=text/csv" http://127.0.0.1/wp-admin/admin-post.php
ok "P8 import: -5 and -7 are not read as AS5 / AS7" "$($W eval '$a=Casnb\Settings::all()["blocked_asns"]; echo (in_array(5,$a,true)||in_array(7,$a,true))?"created":"no";')" no
ok "P9 import: AS13335 imported" "$($W eval 'echo in_array(13335,Casnb\Settings::all()["blocked_asns"],true)?"yes":"no";')" yes
ok "P10 import: message lists the refused values" "$(flash list | grep -c 'not understood and were not saved: -5, -7')" 1
# A 1.2.0 site with 0.0.0.0/0 stored: Overview says "Nothing is blocked"; the update removes it and says so.
$W eval '$o=get_option("casnb_settings"); $o["whitelist"][]=array("cidr"=>"0.0.0.0/0","note"=>"old"); update_option("casnb_settings",$o);'
PG=$(curl -s -b $AJ -H "$H" 'http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=overview')
ok "P11 Overview: red 'Nothing is blocked', not 'Blocking is ON'" "$(echo "$PG" | grep -c 'casnb-big casnb-red">Nothing is blocked')/$(echo "$PG" | grep -c 'Blocking is ON')" "1/0"
$W eval 'Casnb\Settings::update_state(array("version"=>"1.1.0")); Casnb\Installer::maybe_upgrade();' >/dev/null 2>&1
ok "P12 update to 1.2.1 removes the stored 0.0.0.0/0" "$($W eval 'echo in_array("0.0.0.0/0",array_column(Casnb\Settings::all()["whitelist"],"cidr"),true)?"kept":"removed";')" removed
PG=$(curl -s -b $AJ -H "$H" 'http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=overview')
ok "P13 Overview tells what the update removed" "$(echo "$PG" | grep -c 'removed entries that the stricter checks no longer accept')" 1
ok "P14 and shows Blocking is ON again" "$(echo "$PG" | grep -c 'Blocking is ON')" 1
# restore
$W eval 'update_option("casnb_settings",unserialize(file_get_contents("/tmp/p08-settings.bak"))); Casnb\Settings::update_state(array("upgrade_refused"=>array(),"version"=>CASNB_VERSION));'
echo "RESULT: $PASS passed, $FAIL failed"
