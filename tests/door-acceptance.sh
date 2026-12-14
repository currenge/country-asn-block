#!/bin/bash
# Emergency sign-in door: live tests against the test site (blocked visitor = China IP 1.0.1.1).
cd /var/www/site
W="wp --allow-root"
# Written for scope "whole site"; the previous scope is restored at the end.
OLDSCOPE=$($W eval 'echo Casnb\Settings::get("scope");'); $W eval 'Casnb\Settings::update(array("scope"=>"all"));'
PASS=0; FAIL=0
ok() { if [ "$2" = "$3" ]; then echo "PASS $1"; PASS=$((PASS+1)); else echo "FAIL $1 (got '$2', want '$3')"; FAIL=$((FAIL+1)); fi; }
has() { if echo "$2" | grep -q -- "$3"; then echo "PASS $1"; PASS=$((PASS+1)); else echo "FAIL $1 (missing '$3')"; FAIL=$((FAIL+1)); fi; }
CN='X-Test-Client-IP: 1.0.1.1'
CN2='X-Test-Client-IP: 1.0.1.2'
: > /tmp/casnb-mail.log
$W option delete casnb_door >/dev/null 2>&1
$W option delete zz_hide_login >/dev/null 2>&1
$W eval '$s=Casnb\Settings::state(); $k=array_values(array_filter((array)($s["admin_seen"]??array()),function($r){return strpos($r["ip"],"1.0.1.")!==0;})); Casnb\Settings::update_state(array("door_allow"=>array(),"door_used"=>array(),"admin_seen"=>$k));'
ok "D01 blocked visitor gets 403 on wp-login" "$(curl -s -o /dev/null -w '%{http_code}' -H "$CN" http://127.0.0.1/wp-login.php)" 403

# E-mail verification (the admin panel path, called directly).
$W eval 'var_export(Casnb\Door::start_verify("owner@example.org"));' >/dev/null
CODE=$(tail -1 /tmp/casnb-mail.log | grep -o 'code is: [0-9]\{6\}' | grep -o '[0-9]\{6\}')
ok "D02 verification code e-mailed (6 digits)" "${#CODE}" 6
ok "D03 resend within a minute refused" "$($W eval 'echo true===Casnb\Door::start_verify("owner@example.org")?"sent":"wait";')" wait
ok "D04 wrong verification code refused" "$($W eval 'echo true===Casnb\Door::finish_verify("000000")?"ok":"no";')" no
ok "D05 not verified yet" "$($W eval 'echo Casnb\Door::verified_email()?:"none";')" none
ok "D06 right code verifies" "$($W eval "echo true===Casnb\\Door::finish_verify('$CODE')?'ok':'no';")" ok
ok "D07 verified address stored" "$($W eval 'echo Casnb\Door::verified_email();')" owner@example.org
ok "D08 used verification code cannot be reused" "$($W eval "echo true===Casnb\\Door::finish_verify('$CODE')?'ok':'no';")" no

# Link and codes.
URL=$($W eval 'echo Casnb\Door::new_link();')
TOK=${URL##*casnb_door=}
# A wrong token: the real one with its last character changed. (Appending "x" to the
# first 47 characters gave the real token back whenever it ended in "x", about 1 time
# in 62, and then D16/D17 failed although the door behaved correctly; QA 2.0.1 run.)
LAST=${TOK: -1}; [ "$LAST" = "x" ] && NEWC=y || NEWC=x; WRONGTOK="${TOK:0:47}$NEWC"
ok "D09 token is 48 letters/digits" "$(echo -n "$TOK" | grep -cE '^[A-Za-z0-9]{48}$')" 1
sleep 1 # notices are sent after the page (shutdown); wait for them
ok "D10 the secret link is never e-mailed (owner 15:59/16:20)" "$(grep -c 'casnb_door=' /tmp/casnb-mail.log)" 0
ok "D10b the link is shown to administrators (current_link)" "$($W eval 'echo strlen(Casnb\Door::current_link())>60?"shown":"none";')" shown
ok "D11 only a hash is stored" "$($W eval "\$d=Casnb\\Door::data(); echo strpos(json_encode(\$d),'$TOK')===false?'hash-only':'plain';")" hash-only
CODES=$($W eval 'echo implode(" ",Casnb\Door::new_codes());')
C1=$(echo $CODES | cut -d' ' -f1); C2=$(echo $CODES | cut -d' ' -f2)
ok "D12 ten backup codes XXXX-XXXX-XXXX" "$(echo $CODES | tr ' ' '\n' | grep -cE '^[A-Z2-9]{4}-[A-Z2-9]{4}-[A-Z2-9]{4}$')" 10
ok "D13 codes stored hashed" "$($W eval "echo strpos(json_encode(Casnb\\Door::data()),'${C1//-/}')===false?'hash-only':'plain';")" hash-only

# The door page from a blocked address.
P=$(curl -s -H "$CN" "http://127.0.0.1/?casnb_door=$TOK")
has "D14 door opens from a blocked country" "$P" "Emergency sign-in"
ok "D15 door does not reveal the verified address" "$(echo "$P" | grep -c "owner@\|o\*\*\*@")" 0
has "D15b paste guidance one code per line" "$P" "one code per line"
ok "D16 wrong token = normal blocked request" "$([ "$WRONGTOK" != "$TOK" ] && echo differs)" differs; ok "D16b ...answered like any blocked request" "$(curl -s -o /dev/null -w '%{http_code}' -H "$CN" "http://127.0.0.1/?casnb_door=$WRONGTOK")" 403
ok "D17 no oracle: wrong token page is the block page" "$(curl -s -H "$CN" "http://127.0.0.1/?casnb_door=$WRONGTOK" | grep -c 'Emergency sign-in')" 0
H=$(curl -s -I -H "$CN" "http://127.0.0.1/?casnb_door=$TOK")
has "D18 noindex header" "$H" "X-Robots-Tag: noindex"
has "D19 no-referrer header" "$H" "Referrer-Policy: no-referrer"
has "D20 frame denied" "$H" "X-Frame-Options: DENY"
has "D21 no-store" "$H" "no-store"
P=$(curl -s -H "$CN" --data "casnb_do=code&casnb_code=AAAA-BBBB-CCCC" "http://127.0.0.1/?casnb_door=$TOK")
has "D22 wrong backup code refused" "$P" "None of these backup codes is valid"
ok "D23 still blocked after wrong code" "$(curl -s -o /dev/null -w '%{http_code}' -H "$CN" http://127.0.0.1/wp-login.php)" 403
P=$(curl -s -H "$CN" --data-urlencode "casnb_do=code" --data-urlencode "casnb_code=$(printf 'WRNG-WRNG-WRNG\n%s\n' "$(echo $C1 | tr 'A-Z' 'a-z' | tr -d '-')")" "http://127.0.0.1/?casnb_door=$TOK")
has "D24 pasted list (one per line, lower case, no dashes): valid code accepted" "$P" "You are let through"
ok "D24b only the matching code was used (9 left)" "$($W eval 'echo Casnb\Door::codes_left();')" 9
has "D25 success page links to the real login page" "$P" "/wp-login.php\""
ok "D26 login page opens for that device now" "$(curl -s -o /dev/null -w '%{http_code}' -H "$CN" http://127.0.0.1/wp-login.php)" 200
ok "D27 another blocked device still blocked" "$(curl -s -o /dev/null -w '%{http_code}' -H "$CN2" http://127.0.0.1/wp-login.php)" 403
ok "D28 used code is gone (9 left)" "$($W eval 'echo Casnb\Door::codes_left();')" 9
P=$(curl -s -H "$CN2" --data "casnb_do=code&casnb_code=$C1" "http://127.0.0.1/?casnb_door=$TOK")
has "D29 a used code cannot be reused" "$P" "None of these backup codes is valid"
sleep 1 # notices are sent after the page (shutdown); wait for them
has "D30 owner e-mailed about the use" "$(grep 'was used' /tmp/casnb-mail.log | tail -1)" "1.0.1.1"
ok "D31 pass lasts 24 hours" "$($W eval '$r=Casnb\Door::allowed()[0]; echo abs($r["until"]-time()-86400)<60?"24h":"other";')" 24h
has "D32 WordPress login still asks for the password" "$(curl -s -H "$CN" http://127.0.0.1/wp-login.php)" 'name="pwd"'
CK=$(mktemp); curl -s -c $CK -b $CK -H "$CN" -o /dev/null http://127.0.0.1/wp-login.php
ok "D33 real WordPress login works for that device" "$(curl -s -o /dev/null -w '%{http_code}' -c $CK -b $CK -H "$CN" --data 'log=admin&pwd=admin&wp-submit=Log+In&testcookie=1' http://127.0.0.1/wp-login.php)" 302
ok "D34 admin page opens after login" "$(curl -s -o /dev/null -w '%{http_code}' -b $CK -H "$CN" 'http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=door')" 200

# E-mailed code on the door page.
N0=$(wc -l < /tmp/casnb-mail.log)
P=$(curl -s -H "$CN2" --data "casnb_do=send&casnb_email=someone@else.org" "http://127.0.0.1/?casnb_door=$TOK")
has "D34b wrong address gets the same neutral answer" "$P" "If someone@else.org is the verified address"
sleep 1 # notices are sent after the page (shutdown); wait for them
ok "D34c nothing is sent to a wrong address (only a notice to the administrator)" "$(tail -n +$((N0+1)) /tmp/casnb-mail.log | grep -c 'someone@else.org.*code is\|"to":\["someone@else.org\|sign-in code is')" 0
$W eval '$d=get_option("casnb_door"); $d["login_sends"]=array(); $d["fails"]=array(); update_option("casnb_door",$d,false);'
P=$(curl -s -H "$CN2" --data "casnb_do=send&casnb_email=Owner@Example.org" "http://127.0.0.1/?casnb_door=$TOK")
has "D35 typed verified address (any case): code sent, code field shown" "$P" 'name="casnb_otp"'
OTP=$(grep -o 'sign-in code is: [0-9]\{6\}' /tmp/casnb-mail.log | tail -1 | grep -o '[0-9]\{6\}')
ok "D36 sign-in code is 6 digits" "${#OTP}" 6
sleep 1 # notices are sent after the page (shutdown); wait for them
has "D37 code mail names the requesting IP" "$(grep 'sign-in code is' /tmp/casnb-mail.log | tail -1)" "1.0.1.2"
sleep 1 # notices are sent after the page (shutdown); wait for them
has "D37b code mail has the browser and the time (QA t13)" "$(grep 'sign-in code is' /tmp/casnb-mail.log | tail -1)" "UTC"
P=$(curl -s -H "$CN2" --data "casnb_do=send&casnb_email=owner@example.org" "http://127.0.0.1/?casnb_door=$TOK")
has "D38 second send within a minute refused" "$P" "ask for another one in"
P=$(curl -s -H "$CN2" --data "casnb_do=otp&casnb_otp=$(printf '%06d' $(( (10#$OTP + 1) % 1000000 )))" "http://127.0.0.1/?casnb_door=$TOK")
has "D39 wrong e-mailed code refused" "$P" "Wrong code"
P=$(curl -s -H "$CN2" --data "casnb_do=otp&casnb_otp=$OTP" "http://127.0.0.1/?casnb_door=$TOK")
has "D40 right e-mailed code accepted" "$P" "You are let through"
ok "D41 second device now allowed" "$(curl -s -o /dev/null -w '%{http_code}' -H "$CN2" http://127.0.0.1/wp-login.php)" 200
P=$(curl -s -H 'X-Test-Client-IP: 1.0.1.3' --data "casnb_do=otp&casnb_otp=$OTP" "http://127.0.0.1/?casnb_door=$TOK")
has "D42 e-mailed code works once" "$P" "No code was requested from this browser"

# Expiry and tries.
$W eval '$d=get_option("casnb_door"); $d["login_sends"]=array(); update_option("casnb_door",$d,false);'
curl -s -o /dev/null -H 'X-Test-Client-IP: 1.0.1.3' --data "casnb_do=send&casnb_email=owner@example.org" "http://127.0.0.1/?casnb_door=$TOK"
OTP=$(grep -o 'sign-in code is: [0-9]\{6\}' /tmp/casnb-mail.log | tail -1 | grep -o '[0-9]\{6\}')
# 1.2.2: e-mailed codes are kept per visitor ("otps", QA 1.2.1 N-02); age every one.
$W eval '$d=get_option("casnb_door"); foreach((array)($d["otps"]??array()) as $k=>$o){ $d["otps"][$k]["expires"]=time()-1; } update_option("casnb_door",$d,false);'
P=$(curl -s -H 'X-Test-Client-IP: 1.0.1.3' --data "casnb_do=otp&casnb_otp=$OTP" "http://127.0.0.1/?casnb_door=$TOK")
has "D43 code older than 10 minutes refused" "$P" "No code was requested from this browser in the last 10 minutes"
$W eval '$d=get_option("casnb_door"); $d["login_sends"]=array(); $d["fails"]=array(); update_option("casnb_door",$d,false);'
curl -s -o /dev/null -H 'X-Test-Client-IP: 1.0.1.3' --data "casnb_do=send&casnb_email=owner@example.org" "http://127.0.0.1/?casnb_door=$TOK"
OTP=$(grep -o 'sign-in code is: [0-9]\{6\}' /tmp/casnb-mail.log | tail -1 | grep -o '[0-9]\{6\}')
BAD=$(printf '%06d' $(( (10#$OTP + 7) % 1000000 )))
for i in 1 2 3 4 5; do curl -s -o /dev/null -H 'X-Test-Client-IP: 1.0.1.3' --data "casnb_do=otp&casnb_otp=$BAD" "http://127.0.0.1/?casnb_door=$TOK"; done
P=$(curl -s -H 'X-Test-Client-IP: 1.0.1.3' --data "casnb_do=otp&casnb_otp=$OTP" "http://127.0.0.1/?casnb_door=$TOK")
has "D44 after 5 wrong tries even the right code is dead" "$P" "No code was requested from this browser"
for i in 1 2 3 4; do curl -s -o /dev/null -H 'X-Test-Client-IP: 1.0.1.3' --data "casnb_do=code&casnb_code=ZZZZ-ZZZZ-ZZZZ" "http://127.0.0.1/?casnb_door=$TOK"; done
P=$(curl -s -H 'X-Test-Client-IP: 1.0.1.3' --data "casnb_do=code&casnb_code=$C2" "http://127.0.0.1/?casnb_door=$TOK")
has "D45 after 10 wrong codes in an hour the door refuses even a right code" "$P" "Too many wrong codes"
sleep 1 # notices are sent after the page (shutdown); wait for them
has "D46 administrators e-mailed about the lock" "$(grep 'closed after wrong codes' /tmp/casnb-mail.log | tail -1)" "$($W option get admin_email)"
ok "D47 the right code was not used up while locked" "$($W eval 'echo Casnb\Door::codes_left();')" 9
$W eval '$d=get_option("casnb_door"); $d["fails"]=array(); update_option("casnb_door",$d,false);'

# HEAD and GET change nothing.
B=$($W eval '$d=get_option("casnb_door"); echo md5(json_encode(array($d["codes"],$d["otp"]??null,$d["token_hash"],Casnb\Settings::state()["door_allow"]??null,Casnb\Settings::state()["door_passes"]??null)));')
BH=$($W eval 'echo md5(json_encode(get_option("casnb_door")));')
curl -s -o /dev/null -I -H "$CN2" "http://127.0.0.1/?casnb_door=$TOK"
ok "D48 HEAD (link scanners) changes nothing at all" "$($W eval 'echo md5(json_encode(get_option("casnb_door")));')" "$BH"
curl -s -o /dev/null -H "$CN2" "http://127.0.0.1/?casnb_door=$TOK"
ok "D48b GET only records the opening: codes, passes, link unchanged" "$($W eval '$d=get_option("casnb_door"); echo md5(json_encode(array($d["codes"],$d["otp"]??null,$d["token_hash"],Casnb\Settings::state()["door_allow"]??null,Casnb\Settings::state()["door_passes"]??null)));')" "$B"

# Login address tracked with the link.
$W option update zz_hide_login 1 >/dev/null
ok "D49 changed login address detected" "$($W eval 'echo Casnb\Door::login_url_changed()?"changed":"same";')" changed
URL2=$($W eval 'echo Casnb\Door::new_link();'); TOK2=${URL2##*casnb_door=}
ok "D50 new link saves the new (moved) login address" "$($W eval 'echo wp_parse_url(Casnb\Door::login_url(), PHP_URL_PATH);')" "/my-secret-login/"
ok "D51 new link: no warning any more" "$($W eval 'echo Casnb\Door::login_url_changed()?"changed":"same";')" same
ok "D52 old link erased (now an ordinary blocked request)" "$(curl -s -o /dev/null -w '%{http_code}' -H 'X-Test-Client-IP: 1.0.1.9' "http://127.0.0.1/?casnb_door=$TOK")" 403
P=$(curl -s -H 'X-Test-Client-IP: 1.0.1.9' --data "casnb_do=code&casnb_code=$C2" "http://127.0.0.1/?casnb_door=$TOK2")
has "D53 success page sends to the moved login address" "$P" "my-secret-login"
$W option delete zz_hide_login >/dev/null
ok "D54 moving it back is detected again" "$($W eval 'echo Casnb\Door::login_url_changed()?"changed":"same";')" changed

# Revoke and expiry of the pass.
$W eval 'Casnb\Door::revoke("1.0.1.9/32");'
ok "D55 removed device is blocked again" "$(curl -s -o /dev/null -w '%{http_code}' -H 'X-Test-Client-IP: 1.0.1.9' http://127.0.0.1/wp-login.php)" 403
$W eval '$s=Casnb\Settings::state(); foreach($s["door_allow"] as &$r){$r["until"]=time()-1;} Casnb\Settings::update_state(array("door_allow"=>$s["door_allow"]));'
ok "D56 pass expires after 24 hours" "$(curl -s -o /dev/null -w '%{http_code}' -H "$CN2" http://127.0.0.1/wp-login.php)" 403
ok "D56b the device that really logged in stays allowed by the admin-login rule" "$($W eval '$a=Casnb\Protection::allowed_cidrs(); echo strpos($a["1.0.1.1/32"]??"","admin:")===0?"admin":"none";')" admin

# One-click link: never e-mailed, shown to administrators (owner 15:59/16:20).
: > /tmp/casnb-mail.log
$W eval 'Casnb\Rescue::generate();'
sleep 1 # notices are sent after the page (shutdown); wait for them
ok "D57 one-click link: nothing e-mailed" "$(wc -l < /tmp/casnb-mail.log)" 0
ok "D58 one-click link shown to administrators (current_link)" "$($W eval 'echo strpos(Casnb\Rescue::current_link(),"casnb_rescue=")!==false?"shown":"none";')" shown
$W eval 'Casnb\Settings::update_state(array("rescue"=>array()));'
$W eval 'Casnb\Door::remove_email();'
: > /tmp/casnb-mail.log
sleep 1 # notices are sent after the page (shutdown); wait for them
ok "D59 nothing is sent without a verified address" "$(wc -l < /tmp/casnb-mail.log)" 0
P=$(curl -s -H 'X-Test-Client-IP: 1.0.1.9' "http://127.0.0.1/?casnb_door=$TOK2")
has "D60 without a verified address the door offers backup codes only" "$P" "Use a backup code"
# Server-level list: a device let through is cut out of the blocked ranges.
ok "D61 server-level list excludes a let-through device" "$($W eval '$in=function(){ $r=Casnb\Server_Rules::compute(); foreach($r["v4"] as $x){ if(strcmp($x[0],inet_pton("1.0.1.77"))<=0 && strcmp(inet_pton("1.0.1.77"),$x[1])<=0) return "blocked"; } return "open"; }; $a=$in(); Casnb\Settings::update_state(array("door_allow"=>array(array("cidr"=>"1.0.1.77/32","until"=>time()+600,"via"=>"code")))); $b=$in(); Casnb\Settings::update_state(array("door_allow"=>array())); echo $a."-".$b;')" blocked-open
ok "D62 paste formats: whole saved file, lower case, spaces; used and wrong codes refused" "$($W eval '$c=Casnb\Door::new_codes(); $f="Country & ASN Block backup codes for http://www.example.com/, created 2026-12-09.\n\n".implode("\n",$c); $r=array(Casnb\Door::use_any_code($f), Casnb\Door::use_any_code(strtolower(str_replace("-","",$c[1]))), Casnb\Door::use_any_code(str_replace("-"," ",$c[3])), !Casnb\Door::use_any_code($c[0]), !Casnb\Door::use_any_code("ABCDEFGHJKMN")); echo implode("",array_map("intval",$r));')" 11111
# Clean up: leave the site as it was (test addresses, passes, simulated login plugin).
$W option delete zz_hide_login >/dev/null 2>&1
$W eval '$s=Casnb\Settings::state(); $k=array_values(array_filter((array)($s["admin_seen"]??array()),function($r){return strpos($r["ip"],"1.0.1.")!==0;})); Casnb\Settings::update_state(array("door_allow"=>array(),"door_used"=>array(),"admin_seen"=>$k));'
ok "D63 clean-up: blocked test address is blocked again" "$(curl -s -o /dev/null -w '%{http_code}' -H "$CN" http://127.0.0.1/)" 403
$W eval "Casnb\\Settings::update(array(\"scope\"=>\"$OLDSCOPE\"));"
echo "RESULT: $PASS passed, $FAIL failed"
