#!/bin/bash
# 1.2.1 P-04: the one-click emergency link needs a code and only pauses blocking.
cd /var/www/site
W="wp --allow-root"; PASS=0; FAIL=0
ok()  { if [ "$2" = "$3" ]; then echo "PASS $1"; PASS=$((PASS+1)); else echo "FAIL $1 (got '$2', want '$3')"; FAIL=$((FAIL+1)); fi; }
has() { if echo "$2" | grep -q -- "$3"; then echo "PASS $1"; PASS=$((PASS+1)); else echo "FAIL $1 (missing '$3')"; FAIL=$((FAIL+1)); fi; }
code(){ curl -s -o /dev/null -w '%{http_code}' "$@"; }
ML=/tmp/casnb-mail.log
CN='X-Test-Client-IP: 1.0.1.1'
SETTINGS(){ $W eval '$s=Casnb\Settings::all(); echo ($s["enabled"]?"on":"off").":".md5(serialize($s));'; }
$W option delete casnb_door >/dev/null 2>&1
$W eval 'Casnb\Settings::update_state(array("rescue"=>array(),"rescue_used"=>array(),"rescue_retired"=>0,"paused_until"=>0,"rescue_mailed"=>0));'
: > $ML
$W eval 'Casnb\Door::start_verify("owner@example.org");' >/dev/null
C=$(tail -1 $ML | grep -o 'code is: [0-9]\{6\}' | grep -o '[0-9]\{6\}'); $W eval "Casnb\\Door::finish_verify('$C');" >/dev/null
: > $ML
# Admin visit with a verified address and no link: nothing is e-mailed (was automatic in 1.2.0).
AJ=$(mktemp); H='X-Test-Client-IP: 82.80.0.1'
curl -s -c $AJ -b $AJ -o /dev/null -H "$H" http://127.0.0.1/wp-login.php
curl -s -c $AJ -b $AJ -o /dev/null -H "$H" --data 'log=admin&pwd=admin&wp-submit=Log+In&testcookie=1' http://127.0.0.1/wp-login.php
curl -s -b $AJ -o /dev/null -H "$H" 'http://127.0.0.1/wp-admin/admin.php?page=country-asn-block'
sleep 1 # notices are sent after the page (shutdown); wait for them
ok "R01 after verifying the address no 'Emergency link' e-mail is sent by itself" "$(grep -c 'Emergency link' $ML)" 0
$W eval 'Casnb\Installer::activate();' >/dev/null 2>&1
sleep 1 # notices are sent after the page (shutdown); wait for them
ok "R02 activation sends no link either" "$(grep -c 'Emergency link' $ML)" 0
N=$(curl -s -b $AJ -H "$H" 'http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=safety' | python3 -c '
import sys,re
h=sys.stdin.read()
for f in re.findall(r"<form[^>]*>.*?</form>",h,re.S):
    if "casnb_rescue_refresh" in f:
        print(re.search(r"name=\"_wpnonce\" value=\"([^\"]+)\"",f).group(1)); break')
curl -s -b $AJ -o /dev/null -H "$H" --data "action=casnb_rescue_refresh&_wpnonce=$N" http://127.0.0.1/wp-admin/admin-post.php
sleep 1 # notices are sent after the page (shutdown); wait for them
ok "R03 'Create the link' button makes a link; nothing is e-mailed (owner 15:59/16:20)" "$($W eval 'echo Casnb\Rescue::has_link()?"made":"none";')/$(grep -c 'casnb_rescue=' $ML)" "made/0"
PG=$(curl -s -b $AJ -H "$H" 'http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=safety')
URL=$(echo "$PG" | grep -o 'http[^"<]*casnb_rescue=[A-Za-z0-9]*' | head -1 | sed 's/&#038;/\&/g'); TOK=${URL##*casnb_rescue=}
L="http://127.0.0.1/wp-login.php?casnb_rescue=$TOK"
ok "R04 the link is shown on Lock-out safety in a field with Copy" "$(echo "$PG" | grep -c 'aria-label="One-click emergency link"')/${#TOK}" "1/40"
B=$(SETTINGS)
ok "R05 blocked visitor (CN) gets 403 on the login page" "$(code -H "$CN" http://127.0.0.1/wp-login.php)" 403
code -I -H "$CN" "$L" >/dev/null; P=$(curl -s -H "$CN" "$L")
has "R06 the link shows the code form" "$P" 'name="casnb_code"'
has "R07 and says nothing changes without a code" "$P" "Nothing changes without a code"
# The 1.2.0 button: POST without a code.
curl -s -o /dev/null -H "$CN" --data "casnb_rescue=$TOK&casnb_rescue_go=1" "$L"
curl -s -o /dev/null -H "$CN" --data "casnb_rescue=$TOK&casnb_rescue_go=1" http://127.0.0.1/wp-login.php
ok "R08 opening the link and pressing the old button without a code changes no setting" "$(SETTINGS)" "$B"
ok "R09 and does not pause" "$($W eval 'echo Casnb\Blocker::paused()?"paused":"no";')" no
P=$(curl -s -H "$CN" --data "casnb_do=code&casnb_code=AAAA-BBBB-CCCC" "$L")
has "R10 a wrong code is refused" "$P" "None of these backup codes is valid"
ok "R11 still no change" "$(SETTINGS)/$($W eval 'echo Casnb\Blocker::paused()?"paused":"no";')" "$B/no"
CODES=$($W eval 'echo implode(" ",Casnb\Door::new_codes());'); C1=$(echo $CODES | cut -d' ' -f1)
: > $ML
P=$(curl -s -H "$CN" --data "casnb_do=code&casnb_code=$C1" "$L")
has "R12 a correct backup code pauses blocking" "$P" "Blocking is paused for the whole site until"
ok "R13 settings unchanged (blocking stays ON, only paused)" "$(SETTINGS)" "$B"
ok "R14 paused for about 60 minutes" "$($W eval '$u=(int)Casnb\Settings::state()["paused_until"]-time(); echo ($u>3500&&$u<=3600)?"60min":$u;')" 60min
ok "R15 the blocked visitor gets 200 during the pause" "$(code -H "$CN" http://127.0.0.1/wp-login.php)" 200
ok "R16 the link is used up" "$($W eval 'echo Casnb\Rescue::has_link()?"live":"used";')" used
ok "R17 the used link no longer opens the form" "$(curl -s -H 'X-Test-Client-IP: 81.2.69.142' --data "casnb_do=code&casnb_code=$C1" "$L" | grep -c 'Emergency link')" 0
sleep 1 # notices are sent after the page (shutdown); wait for them
has "R18 the administrator is e-mailed (via the link and a code, paused 60 minutes)" "$(cat $ML)" "one-click emergency link and a code"
sleep 1 # notices are sent after the page (shutdown); wait for them
has "R19 the notice has the IP address and browser" "$(cat $ML)" "IP address: 1.0.1.1"
PG=$(curl -s -b $AJ -H "$H" 'http://127.0.0.1/wp-admin/admin.php?page=country-asn-block')
has "R20 wp-admin notice: link used, with a code, paused" "$PG" "[Tt]he one-click emergency link was used"
$W eval 'Casnb\Settings::update_state(array("paused_until"=>time()-1));'
ok "R21 after the hour blocking is back by itself: 403" "$(code -H "$CN" http://127.0.0.1/wp-login.php)" 403
# A link e-mailed by 1.2.0 stops working with the update.
OLD=$($W eval 'echo Casnb\Rescue::generate();'); OT=${OLD##*casnb_rescue=}
# A 1.2.0 record has only the hash (no encrypted copy, no format mark).
$W eval '$r=Casnb\Settings::state()["rescue"]; unset($r["sealed"],$r["v"]); Casnb\Settings::update_state(array("rescue"=>$r,"version"=>"1.1.0")); Casnb\Installer::maybe_upgrade();' >/dev/null 2>&1
P=$(curl -s -H "$CN" "http://127.0.0.1/wp-login.php?casnb_rescue=$OT")
ok "R22 a 1.2.0 link does not work after the update (blocked as usual)" "$(code -H "$CN" "http://127.0.0.1/wp-login.php?casnb_rescue=$OT")" 403
PG=$(curl -s -b $AJ -H "$H" 'http://127.0.0.1/wp-admin/admin.php?page=country-asn-block')
has "R23 the owner is told why and how to get a new one" "$PG" "[Yy]our old emergency link no longer works"
$W eval 'Casnb\Settings::update_state(array("rescue_used"=>array(),"rescue_retired"=>0,"paused_until"=>0));'
echo "RESULT: $PASS passed, $FAIL failed"
