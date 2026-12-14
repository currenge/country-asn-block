#!/bin/bash
# QA 2.0.1, B-02 (the reviewer's t40, in this test site): one-time records whose
# save fails must refuse the action with a message, never half do it.
# Uses tests/fail-state-read-mu.php (header X-Test-Fail-State-Read: N).
# Usage: one-time-records-acceptance.sh [plugin ZIP to install first]
HERE=$(cd "$(dirname "$0")" && pwd)
eval "$(sed -n '/^W="wp --allow-root"/p; /^install_zip()/,/^}/p; /^fresh()/,/^}/p; /^login()/,/curl -s -c \$AJ -b \$AJ -o \/dev\/null -H "\$H" --data/p' $HERE/upgrade-acceptance.sh)"
PASS=0; FAIL=0
ok() { if [ "$2" = "$3" ]; then PASS=$((PASS+1)); echo "PASS $1"; else FAIL=$((FAIL+1)); echo "FAIL $1 (got '$2', want '$3')"; fi; }
cd /var/www/site
[ -n "$1" ] && { fresh "$1"; }
bash "$HERE/live-setup.sh" >/dev/null 2>&1
login
MU=wp-content/mu-plugins/casnb-test-fail-state-read.php; cp "$HERE/fail-state-read-mu.php" $MU
FAILH='X-Test-Fail-State-Read: 50'
nonce(){ curl -s -b $AJ -H "$H" "http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=$1" | python3 -c '
import sys,re
h=sys.stdin.read()
for f in re.findall(r"<form[^>]*>.*?</form>",h,re.S):
    if "value=\"casnb_'"$2"'\"" in f:
        m=re.search(r"name=\"_wpnonce\" value=\"([^\"]+)\"",f)
        if m: print(m.group(1)); break'; }
flash(){ curl -s -b $AJ -H "$H" "http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=$1&casnb_msg=1" | grep -o '<div class="notice notice-[a-z]* is-dismissible"><p>[^<]*' | head -1; }
countries(){ $W eval 'echo implode(",",Casnb\Settings::get("countries"));' 2>/dev/null; }
trialrec(){ $W eval '$t=get_option("casnb_state")["trial"]??array(); echo empty($t["until"])?"none":"set";' 2>/dev/null; }
# --- 1. Trial: the administrator (Israel) saves a rule that blocks his own country -------
setup_trial(){ $W eval 'Casnb\Settings::update(array("enabled"=>true,"scope"=>"all","country_mode"=>"block","countries"=>array("CN"),"bypass_admins"=>false,"trial_mode"=>true)); $s=get_option("casnb_state"); unset($s["trial"]); update_option("casnb_state",$s);' >/dev/null 2>&1; }
save_cn_il(){ N=$(nonce rules save); curl -s -o /dev/null -b $AJ -H "$H" ${1:+-H "$1"} --data "action=casnb_save&tab=rules&_wpnonce=$N&countries_present=1&countries[]=CN&countries[]=IL" http://127.0.0.1/wp-admin/admin-post.php; }
setup_trial; save_cn_il "$FAILH"
ok "R1 failed save of the trial record: the rule change is put back (CN only)" "$(countries)" "CN"
ok "R2 ...no trial record" "$(trialrec)" "none"
ok "R3 ...and the administrator is told" "$(flash rules | grep -c 'The change was not saved: the database could not be read. Nothing was changed. Please try again.')" 1
setup_trial; save_cn_il
ok "R4 control (no failure): the rule is saved with its 10-minute undo" "$(countries)|$(trialrec)" "CN,IL|set"
$W eval 'Casnb\Settings::update(array("countries"=>array("CN"),"trial_mode"=>false,"bypass_admins"=>true)); $s=get_option("casnb_state"); unset($s["trial"]); update_option("casnb_state",$s);' >/dev/null 2>&1
# --- 2. Emergency door: the blocked owner (China) types a right backup code -------------
URL=$($W eval 'echo Casnb\Door::new_link();' 2>/dev/null); TOK=${URL##*casnb_door=}
read -r C1 C2 _ <<< "$($W eval 'echo implode(" ",Casnb\Door::new_codes());' 2>/dev/null)"
left(){ $W eval 'echo count((array)(get_option("casnb_door")["codes"]??array()));' 2>/dev/null; }
L0=$(left)
P=$(curl -s -H 'X-Test-Client-IP: 1.2.4.60' -H "$FAILH" --data "casnb_do=code&casnb_code=$C1" "http://127.0.0.1/?casnb_door=$TOK")
ok "D1 pass not stored: the page says so (and not 'let through')" "$(echo "$P" | grep -c 'The code is correct, but the pass could not be stored. The code was NOT used up')|$(echo "$P" | grep -c 'You are let through')" "1|0"
ok "D2 ...the code was NOT used up" "$(left)" "$L0"
ok "D3 ...and the owner is still blocked (nothing half done)" "$(curl -s -o /dev/null -w '%{http_code}' -H 'X-Test-Client-IP: 1.2.4.60' http://127.0.0.1/)" 403
P=$(curl -s -H 'X-Test-Client-IP: 1.2.4.60' --data "casnb_do=code&casnb_code=$C1" "http://127.0.0.1/?casnb_door=$TOK")
ok "D4 the same code again, no failure: let through, the code is used up now" "$(echo "$P" | grep -c 'You are let through')|$(left)" "1|$((L0-1))"
ok "D5 ...and the owner gets in" "$(curl -s -o /dev/null -w '%{http_code}' -H 'X-Test-Client-IP: 1.2.4.60' http://127.0.0.1/)" 200
# --- 3. Removing that pass on the Emergency login tab ----------------------------------
CIDR=$($W eval 'foreach((array)(get_option("casnb_state")["door_allow"]??array()) as $r){ echo $r["cidr"]; break; }' 2>/dev/null)
N=$(nonce door door_revoke)
curl -s -o /dev/null -b $AJ -H "$H" -H "$FAILH" --data-urlencode "cidr=$CIDR" --data "action=casnb_door_revoke&_wpnonce=$N" http://127.0.0.1/wp-admin/admin-post.php
ok "A1 removing a pass that cannot be saved: an error, not 'Removed.'" "$(flash door | grep -c 'The change was not saved')" 1
ok "A2 ...the pass is still there (the owner still gets in)" "$(curl -s -o /dev/null -w '%{http_code}' -H 'X-Test-Client-IP: 1.2.4.60' http://127.0.0.1/)" 200
N=$(nonce door door_revoke)
curl -s -o /dev/null -b $AJ -H "$H" --data-urlencode "cidr=$CIDR" --data "action=casnb_door_revoke&_wpnonce=$N" http://127.0.0.1/wp-admin/admin-post.php
ok "A3 control: removed, and the address is blocked again" "$(flash door | grep -c 'Removed.')|$(curl -s -o /dev/null -w '%{http_code}' -H 'X-Test-Client-IP: 1.2.4.60' http://127.0.0.1/)" "1|403"
rm -f $MU
bash "$HERE/live-setup.sh" >/dev/null 2>&1
echo "RESULT: $PASS passed, $FAIL failed"
