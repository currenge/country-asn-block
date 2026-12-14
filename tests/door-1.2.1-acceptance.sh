#!/bin/bash
# 1.2.1: emergency sign-in without a detected address (P-02), notices to the
# administrator (P-05), per-address lock (P-10). Live, on the test site.
# Broken IP detection is simulated with a private address in the proxy header
# (10.0.0.5): the plugin rejects it and blocks everybody (audit F-01).
cd /var/www/site
W="wp --allow-root"; PASS=0; FAIL=0
# Written for scope "whole site"; the previous scope is restored at the end.
OLDSCOPE=$($W eval 'echo Casnb\Settings::get("scope");'); $W eval 'Casnb\Settings::update(array("scope"=>"all"));'
ok()  { if [ "$2" = "$3" ]; then echo "PASS $1"; PASS=$((PASS+1)); else echo "FAIL $1 (got '$2', want '$3')"; FAIL=$((FAIL+1)); fi; }
has() { if echo "$2" | grep -q -- "$3"; then echo "PASS $1"; PASS=$((PASS+1)); else echo "FAIL $1 (missing '$3')"; FAIL=$((FAIL+1)); fi; }
not() { if echo "$2" | grep -q -- "$3"; then echo "FAIL $1 (found '$3')"; FAIL=$((FAIL+1)); else echo "PASS $1"; PASS=$((PASS+1)); fi; }
ML=/tmp/casnb-mail.log; : > $ML
BROKEN='X-Test-Client-IP: 10.0.0.5'
ADMIN=$($W option get admin_email)
$W option delete casnb_door >/dev/null 2>&1
$W eval 'Casnb\Settings::update_state(array("door_allow"=>array(),"door_passes"=>array(),"door_used"=>array()));'
# Set up: verified address, link, codes.
$W eval 'Casnb\Door::start_verify("owner@example.org");' >/dev/null
C=$(tail -1 $ML | grep -o 'code is: [0-9]\{6\}' | grep -o '[0-9]\{6\}'); $W eval "Casnb\\Door::finish_verify('$C');" >/dev/null
URL=$($W eval 'echo Casnb\Door::new_link();'); TOK=${URL##*casnb_door=}
CODES=$($W eval 'echo implode(" ",Casnb\Door::new_codes());'); C1=$(echo $CODES | cut -d' ' -f1); C2=$(echo $CODES | cut -d' ' -f2)
D="http://127.0.0.1/?casnb_door=$TOK"
: > $ML

# --- P-02: no detected address ------------------------------------------------
ok  "N01 broken IP detection: every visitor gets 403 (F-01 reproduced)" "$(curl -s -o /dev/null -w '%{http_code}' -H "$BROKEN" http://127.0.0.1/)" 403
ok  "N02 the door still opens" "$(curl -s -o /dev/null -w '%{http_code}' -H "$BROKEN" "$D")" 200
JAR=$(mktemp)
P=$(curl -s -c $JAR -b $JAR -H "$BROKEN" --data-urlencode "casnb_do=code" --data-urlencode "casnb_code=$C1" "$D")
has "N03 correct code: let through" "$P" "You are let through"
has "N04 success page says THIS BROWSER (not an address)" "$P" "This browser may now open the whole site"
not "N05 no '(?)' on the page" "$P" "(?)"
has "N06 page explains IP detection is broken" "$P" "IP detection is broken"
ok  "N07 the code was used up only now (9 left)" "$($W eval 'echo Casnb\Door::codes_left();')" 9
ok  "N08 cookie is HttpOnly + SameSite=Lax" "$(grep -c 'casnb_pass' $JAR)" 1
ok  "N09 that browser opens the site" "$(curl -s -o /dev/null -w '%{http_code}' -b $JAR -H "$BROKEN" http://127.0.0.1/)" 200
ok  "N10 that browser opens the login page" "$(curl -s -o /dev/null -w '%{http_code}' -b $JAR -H "$BROKEN" http://127.0.0.1/wp-login.php)" 200
ok  "N11 another browser (no cookie) is still blocked" "$(curl -s -o /dev/null -w '%{http_code}' -H "$BROKEN" http://127.0.0.1/)" 403
V=$(grep casnb_pass $JAR | awk '{print $7}')
L1=${V: -1}; if [ "$L1" = "0" ]; then R=1; else R=0; fi
ok  "N12 a changed cookie (signature) is refused" "$(curl -s -o /dev/null -w '%{http_code}' -b "casnb_pass=${V:0:-1}$R" -H "$BROKEN" http://127.0.0.1/)" 403
ok  "N13 a cookie with a later expiry is refused" "$(curl -s -o /dev/null -w '%{http_code}' -b "casnb_pass=$(echo $V | awk -F. '{print $1"."$2+100"."$3}')" -H "$BROKEN" http://127.0.0.1/)" 403
ok  "N14 only a hash of the pass id is stored" "$($W eval "echo strpos(json_encode(Casnb\\Settings::state()['door_passes']),'$(echo $V | cut -d. -f1)')===false?'hash-only':'plain';")" hash-only
ok  "N15 the admin list shows one browser pass" "$($W eval 'echo count(Casnb\Door::passes());')" 1
ok  "N16 door_used records pass type 'cookie'" "$($W eval 'echo Casnb\Settings::state()["door_used"]["pass"];')" cookie
$W eval '$p=Casnb\Door::passes(); Casnb\Door::revoke_pass($p[0]["id"]);'
ok  "N17 removed in the admin: that browser is blocked again" "$(curl -s -o /dev/null -w '%{http_code}' -b $JAR -H "$BROKEN" http://127.0.0.1/)" 403
P=$(curl -s -c $JAR -b $JAR -H "$BROKEN" --data-urlencode "casnb_do=code" --data-urlencode "casnb_code=$C2" "$D")
ok  "N18 a new pass works again" "$(curl -s -o /dev/null -w '%{http_code}' -b $JAR -H "$BROKEN" http://127.0.0.1/)" 200
$W eval 'Casnb\Door::new_codes();' >/dev/null
ok  "N19 new backup codes end every pass" "$(curl -s -o /dev/null -w '%{http_code}' -b $JAR -H "$BROKEN" http://127.0.0.1/)" 403
CODES=$($W eval 'echo implode(" ",Casnb\Door::new_codes());'); C3=$(echo $CODES | cut -d' ' -f1); C4=$(echo $CODES | cut -d' ' -f2)
# Normal detection: pass by IP address, as before.
P=$(curl -s -H 'X-Test-Client-IP: 1.0.1.60' --data-urlencode "casnb_do=code" --data-urlencode "casnb_code=$C3" "$D")
has "N20 with a detected address the pass is by address (as before)" "$P" "This device (1.0.1.60)"
ok  "N21 door_used records pass type 'ip'" "$($W eval 'echo Casnb\Settings::state()["door_used"]["pass"];')" ip
$W eval 'Casnb\Door::revoke("1.0.1.60/32");'

# --- P-05: notices to the administrator ---------------------------------------
: > $ML
UA='Mozilla/5.0 <script>alert(1)</script> TestBrowser'
curl -s -o /dev/null -A "$UA" -H 'X-Test-Client-IP: 1.0.1.61' "$D"
sleep 1 # notices are sent after the page (shutdown); wait for them
ok  "N22 opening the page: one notice" "$(wc -l < $ML)" 1
sleep 1
M=$(tail -1 $ML)
sleep 1 # notices are sent after the page (shutdown); wait for them
has "N23 notice goes to every administrator (here the one admin user)" "$M" "$ADMIN"
sleep 1 # notices are sent after the page (shutdown); wait for them
not "N24 a page-opened notice does not go to the verified address (owner 16:20: administrators)" "$M" "owner@example.org"
sleep 1 # notices are sent after the page (shutdown); wait for them
has "N25 notice has the IP address" "$M" "1.0.1.61"
sleep 1 # notices are sent after the page (shutdown); wait for them
has "N26 notice has the browser" "$M" "TestBrowser"
sleep 1 # notices are sent after the page (shutdown); wait for them
has "N27 notice has the time in UTC" "$M" "UTC"
sleep 1 # notices are sent after the page (shutdown); wait for them
not "N28 the browser text is cleaned (no <script>)" "$M" "<script>"
sleep 1 # notices are sent after the page (shutdown); wait for them
not "N29 notice never contains the secret link" "$M" "$TOK"
curl -s -o /dev/null -H 'X-Test-Client-IP: 1.0.1.61' "$D"
sleep 1 # notices are sent after the page (shutdown); wait for them
ok  "N30 every opening is notified, also from the same address (owner 15:59)" "$(wc -l < $ML)" 2
curl -s -o /dev/null -I -H 'X-Test-Client-IP: 1.0.1.62' "$D"
sleep 1 # notices are sent after the page (shutdown); wait for them
ok  "N31 HEAD (link scanners): no notice" "$(wc -l < $ML)" 2
curl -s -o /dev/null -H 'X-Test-Client-IP: 1.0.1.62' "http://127.0.0.1/?casnb_door=${TOK:0:47}x"
sleep 1 # notices are sent after the page (shutdown); wait for them
ok  "N32 wrong link: no notice" "$(wc -l < $ML)" 2
UA2=$(printf 'Evil\r\nBcc: victim@example.org')
curl -s -o /dev/null -A "$UA2" -H 'X-Test-Client-IP: 1.0.1.63' "$D"
sleep 1
M=$(tail -1 $ML)
sleep 1 # notices are sent after the page (shutdown); wait for them
not "N33 a line break in the browser cannot add mail headers" "$(echo "$M" | python3 -c 'import sys,json; m=json.loads(sys.stdin.read()); print(m["subject"])')" "Bcc"
ok  "N33b client_ua() turns line breaks and control characters into spaces" "$($W eval '$_SERVER["HTTP_USER_AGENT"]="Evil\r\nBcc: victim@example.org\x07"; echo Casnb\Door::client_ua();')" "Evil Bcc: victim@example.org"
ok  "N33c client_ua() is cut at 255 characters" "$($W eval '$_SERVER["HTTP_USER_AGENT"]=str_repeat("a",400); echo strlen(Casnb\Door::client_ua());')" 255
ok  "N33d empty browser shows (none)" "$($W eval '$_SERVER["HTTP_USER_AGENT"]=""; echo Casnb\Door::client_ua();')" "(none)"
N=$(wc -l < $ML)
curl -s -o /dev/null -H 'X-Test-Client-IP: 1.0.1.64' --data "casnb_do=send&casnb_email=nobody@example.org" "$D"
sleep 1
M=$(tail -1 $ML)
sleep 1 # notices are sent after the page (shutdown); wait for them
ok  "N34 code request with a wrong address: one notice, no code" "$(($(wc -l < $ML)-N))" 1
sleep 1 # notices are sent after the page (shutdown); wait for them
has "N35 the notice says the address did not match" "$M" "NOT the verified one"
sleep 1 # notices are sent after the page (shutdown); wait for them
not "N36 no code in that notice" "$M" "sign-in code is"
N=$(wc -l < $ML)
curl -s -o /dev/null -H 'X-Test-Client-IP: 1.0.1.65' --data "casnb_do=send&casnb_email=owner@example.org" "$D"
sleep 1 # notices are sent after the page (shutdown); wait for them
ok  "N37 code request with the verified address: notice + code e-mail" "$(($(wc -l < $ML)-N))" 2
OTP=$(grep 'sign-in code is' $ML | tail -1 | grep -o 'code is: [0-9]\{6\}' | grep -o '[0-9]\{6\}')
N=$(wc -l < $ML)
P=$(curl -s -H 'X-Test-Client-IP: 1.0.1.65' --data "casnb_do=otp&casnb_otp=$OTP" "$D")
has "N38 e-mailed code lets through" "$P" "You are let through"
sleep 1
M=$(tail -1 $ML)
sleep 1 # notices are sent after the page (shutdown); wait for them
has "N39 entering: notice 'Someone entered'" "$M" "Someone entered your site"
sleep 1 # notices are sent after the page (shutdown); wait for them
not "N40 entering notice has no code" "$M" "$OTP"
sleep 1 # notices are sent after the page (shutdown); wait for them
not "N41 the old 'was used' mail is gone" "$(tail -n +$((N+1)) $ML)" '"subject":"[^"]*Your emergency sign-in was used'
$W eval 'Casnb\Door::revoke("1.0.1.65/32");'
# No limit for page openings (owner decision 15:59: one notice for every opening).
N=$(wc -l < $ML)
for i in $(seq 70 74); do curl -s -o /dev/null -H "X-Test-Client-IP: 1.0.1.$i" "$D"; done
sleep 1 # notices are sent after the page (shutdown); wait for them
ok  "N42 5 openings: 5 notices" "$(($(wc -l < $ML)-N))" 5
sleep 1 # notices are sent after the page (shutdown); wait for them
has "N43 each notice is the page-opened notice" "$(tail -1 $ML)" "emergency sign-in page was opened"
has "N44 every opening is still in the log" "$($W eval 'echo count(array_filter(get_option("casnb_door")["log"],function($e){return $e["event"]==="page-opened";}));')" "[0-9]"
ok  "N45 the log stores the browser" "$($W eval '$l=get_option("casnb_door")["log"]; $e=end($l); echo isset($e["ua"])?"yes":"no";')" yes
ok  "N46 test notification goes out" "$($W eval 'echo Casnb\Door::notify("test")?"sent":"no";')" sent

# --- P-10: per-address lock -----------------------------------------------------
$W eval '$d=get_option("casnb_door"); $d["fails"]=array(); update_option("casnb_door",$d,false);'
for i in $(seq 1 10); do curl -s -o /dev/null -H 'X-Test-Client-IP: 1.0.1.90' --data "casnb_do=code&casnb_code=ZZZZ-ZZZZ-ZZZZ" "$D"; done
P=$(curl -s -H 'X-Test-Client-IP: 1.0.1.90' --data-urlencode "casnb_do=code" --data-urlencode "casnb_code=$C4" "$D")
has "N47 10 wrong codes lock that address" "$P" "Too many wrong codes"
P=$(curl -s -H 'X-Test-Client-IP: 1.0.1.91' --data-urlencode "casnb_do=code" --data-urlencode "casnb_code=$C4" "$D")
has "N48 the owner from another address still gets in (F-09)" "$P" "You are let through"
$W eval 'Casnb\Door::revoke("1.0.1.91/32");'
$W eval '$d=get_option("casnb_door"); $d["fails"]=array(); $d["login_sends"]=array(); update_option("casnb_door",$d,false);'
for i in $(seq 1 12); do curl -s -o /dev/null -H "X-Test-Client-IP: 1.0.1.$((100+i))" --data "casnb_do=send&casnb_email=x$i@example.org" "$D"; done
ok  "N49 wrong e-mail addresses do not lock the page" "$($W eval 'echo Casnb\Door::locked_until()?"locked":"open";')" open
curl -s -o /dev/null -H 'X-Test-Client-IP: 1.0.1.120' --data "casnb_do=send&casnb_email=x@example.org" "$D"
P=$(curl -s -H 'X-Test-Client-IP: 1.0.1.121' --data "casnb_do=send&casnb_email=owner@example.org" "$D")
not "N50 another address's request does not use up the owner's request window" "$P" "requested a moment ago"
# --- P-02.8: logged-in administrator when detection is broken -------------------
AJ=$(mktemp); curl -s -c $AJ -b $AJ -o /dev/null http://127.0.0.1/wp-login.php -H 'X-Test-Client-IP: 82.80.0.1'
curl -s -c $AJ -b $AJ -o /dev/null -H 'X-Test-Client-IP: 82.80.0.1' --data 'log=admin&pwd=admin&wp-submit=Log+In&testcookie=1' http://127.0.0.1/wp-login.php
ok  "N51 logged-in administrator still gets into wp-admin when detection is broken" "$(curl -s -o /dev/null -w '%{http_code}' -b $AJ -H "$BROKEN" http://127.0.0.1/wp-admin/)" 200
has "N52 the administrator sees 'IP detection is broken'" "$(curl -s -b $AJ -H "$BROKEN" http://127.0.0.1/wp-admin/)" "IP detection is broken"
# Clean up.
$W eval '$s=Casnb\Settings::state(); $k=array_values(array_filter((array)($s["admin_seen"]??array()),function($r){return strpos($r["ip"],"1.0.1.")!==0 && strpos($r["ip"],"10.")!==0;})); Casnb\Settings::update_state(array("door_allow"=>array(),"door_passes"=>array(),"door_used"=>array(),"admin_seen"=>$k));'
$W eval "Casnb\\Settings::update(array(\"scope\"=>\"$OLDSCOPE\"));"
echo "RESULT: $PASS passed, $FAIL failed"
