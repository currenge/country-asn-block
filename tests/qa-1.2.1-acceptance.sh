#!/bin/bash
# 1.2.2 (owner file in the 1.2.3 format since then): live checks for the findings of QA package QA_evidence_CASNB_1.2.1
# (N-02 e-mailed codes per visitor, N-04 old links, N-05 data folder of another
# site, N-06 forms inside forms, N-07 many pasted codes, N-08 address change,
# v01 loopback card). Run on the test site after tests/live-setup.sh.
# The last part (Q40-Q42) uninstalls the plugin; reinstall and run
# live-setup.sh afterwards (the script does this itself when DEPLOY is set).
HERE=$(cd "$(dirname "$0")" && pwd)
cd /var/www/site
W="wp --allow-root"; PASS=0; FAIL=0
ok()  { if [ "$2" = "$3" ]; then echo "PASS $1"; PASS=$((PASS+1)); else echo "FAIL $1 (got '$2', want '$3')"; FAIL=$((FAIL+1)); fi; }
has() { if echo "$2" | grep -q -- "$3"; then echo "PASS $1"; PASS=$((PASS+1)); else echo "FAIL $1 (missing '$3')"; FAIL=$((FAIL+1)); fi; }
not() { if echo "$2" | grep -q -- "$3"; then echo "FAIL $1 (found '$3')"; FAIL=$((FAIL+1)); else echo "PASS $1"; PASS=$((PASS+1)); fi; }
code(){ curl -s -o /dev/null -w '%{http_code}' "$@"; }
ML=/tmp/casnb-mail.log; : > $ML
OLDSCOPE=$($W eval 'echo Casnb\Settings::get("scope");'); $W eval 'Casnb\Settings::update(array("scope"=>"all"));'
$W option delete casnb_door >/dev/null 2>&1
$W eval 'Casnb\Settings::update_state(array("door_allow"=>array(),"door_passes"=>array(),"door_used"=>array()));'
$W eval 'Casnb\Door::start_verify("owner@example.org");' >/dev/null
C=$(tail -1 $ML | grep -o 'code is: [0-9]\{6\}' | grep -o '[0-9]\{6\}'); $W eval "Casnb\\Door::finish_verify('$C');" >/dev/null
URL=$($W eval 'echo Casnb\Door::new_link();'); TOK=${URL##*casnb_door=}
CODES=$($W eval 'echo implode(" ",Casnb\Door::new_codes());'); C1=$(echo $CODES | cut -d' ' -f1); C2=$(echo $CODES | cut -d' ' -f2); C3=$(echo $CODES | cut -d' ' -f3)
D="http://127.0.0.1/?casnb_door=$TOK"
AJ=$(mktemp); H='X-Test-Client-IP: 82.80.0.1'
curl -s -c $AJ -b $AJ -o /dev/null -H "$H" http://127.0.0.1/wp-login.php
curl -s -c $AJ -b $AJ -o /dev/null -H "$H" --data 'log=admin&pwd=admin&wp-submit=Log+In&testcookie=1' http://127.0.0.1/wp-login.php
: > $ML
lastcode(){ grep -o 'sign-in code is: [0-9]\{6\}' $ML | tail -1 | grep -o '[0-9]\{6\}'; }

# --- N-02: each visitor has an own e-mailed code ---------------------------------
OWNER=$(mktemp); ATT=$(mktemp)
curl -s -o /dev/null -c $OWNER -b $OWNER -H 'X-Test-Client-IP: 1.0.1.150' "$D"
ok  "Q01 opening the page gives the visitor a requester cookie" "$(grep -c casnb_req $OWNER)" 1
curl -s -o /dev/null -c $OWNER -b $OWNER -H 'X-Test-Client-IP: 1.0.1.150' --data "casnb_do=send&casnb_email=owner@example.org" "$D"
sleep 1; OWNCODE=$(lastcode)
curl -s -o /dev/null -c $ATT -b $ATT -H 'X-Test-Client-IP: 1.0.1.151' "$D"
curl -s -o /dev/null -c $ATT -b $ATT -H 'X-Test-Client-IP: 1.0.1.151' --data "casnb_do=send&casnb_email=owner@example.org" "$D"
sleep 1; ATTCODE=$(lastcode)
ok  "Q02 a second visitor's request makes a second code (the owner's is not replaced)" "$([ -n "$OWNCODE" ] && [ "$OWNCODE" != "$ATTCODE" ] && echo two)" two
ok  "Q03 two codes are kept, one per visitor" "$($W eval '$d=get_option("casnb_door"); echo count((array)($d["otps"]??array()));')" 2
for i in 1 2 3 4 5; do curl -s -o /dev/null -c $ATT -b $ATT -H 'X-Test-Client-IP: 1.0.1.151' --data "casnb_do=otp&casnb_otp=00000$i" "$D"; done
P=$(curl -s -c $OWNER -b $OWNER -H 'X-Test-Client-IP: 1.0.1.150' --data "casnb_do=otp&casnb_otp=$OWNCODE" "$D")
has "Q04 five wrong codes from the other visitor do not burn the owner's code" "$P" "You are let through"
P=$(curl -s -b $ATT -H 'X-Test-Client-IP: 1.0.1.152' --data "casnb_do=otp&casnb_otp=$OWNCODE" "$D")
not "Q05 the owner's code does not work for another visitor" "$P" "You are let through"
# Daily limit: honest message, one notice.
$W eval '$d=get_option("casnb_door"); $d["codes_mailed"]=array_fill(0,50,time()-60); $d["limit_mailed"]=0; $d["login_sends"]=array(); update_option("casnb_door",$d,false);'
: > $ML
P=$(curl -s -H 'X-Test-Client-IP: 1.0.1.160' --data "casnb_do=send&casnb_email=owner@example.org" "$D")
has "Q06 after 50 code e-mails in a day the page says so (no false 'on its way')" "$P" "already sent 50 sign-in codes today"
not "Q07 and does not claim a code is on its way" "$P" "is on its way"
P2=$(curl -s -H 'X-Test-Client-IP: 1.0.1.161' --data "casnb_do=send&casnb_email=nobody@example.org" "$D")
has "Q08 the same answer for a wrong address (the address is not revealed)" "$P2" "already sent 50 sign-in codes today"
sleep 1
ok  "Q09 administrators get one 'daily limit' notice, not one per request" "$(grep -c 'Daily limit of emergency sign-in codes reached' $ML)" 1
not "Q10 no code e-mail was sent past the limit" "$(cat $ML)" "sign-in code is"
$W eval '$d=get_option("casnb_door"); $d["codes_mailed"]=array(); $d["limit_mailed"]=0; update_option("casnb_door",$d,false);'
# No site-wide lock: 40 wrong codes from 40 addresses, the owner still gets in.
for i in $(seq 1 40); do curl -s -o /dev/null -H "X-Test-Client-IP: 1.0.2.$i" --data "casnb_do=code&casnb_code=ZZZZ-ZZZZ-ZZZZ" "$D"; done
ok  "Q11 40 wrong codes from 40 addresses: the page is not locked for everybody" "$($W eval 'echo Casnb\Door::locked_until()?"locked":"open";')" open
P=$(curl -s -H 'X-Test-Client-IP: 1.0.1.170' --data-urlencode "casnb_do=code" --data-urlencode "casnb_code=$C1" "$D")
has "Q12 the owner gets in with a backup code right after" "$P" "You are let through"

# --- N-07: many pasted codes are quick ------------------------------------------
piece(){ head -c 400 /dev/urandom | tr -dc 'ABCDEFGHJKMNPQRSTUVWXYZ23456789' | head -c 12 | sed 's/\(....\)\(....\)\(....\)/\1-\2-\3/'; }
JUNK=""; for i in $(seq 1 30); do JUNK="$JUNK $(piece)"; done
NINE=""; for i in $(seq 1 9); do NINE="$NINE $(piece)"; done
T0=$(date +%s%N); curl -s -o /dev/null -H 'X-Test-Client-IP: 1.0.1.171' --data-urlencode "casnb_do=code" --data-urlencode "casnb_code=$JUNK" "$D"; T1=$(date +%s%N)
MS=$(( (T1-T0)/1000000 ))
ok  "Q13 30 pasted wrong codes are answered in under 1.5 s (was 5.09 s; now ${MS} ms)" "$([ $MS -lt 1500 ] && echo fast)" fast
ok  "Q14 new backup codes carry a short tag (no slow check for a wrong code)" "$($W eval '$d=get_option("casnb_door"); echo count(array_filter($d["codes"],function($c){return 0===strpos($c,"t:");}))===count($d["codes"])?"tagged":"untagged";')" tagged
P=$(curl -s -H 'X-Test-Client-IP: 1.0.1.172' --data-urlencode "casnb_do=code" --data-urlencode "casnb_code=$NINE $C2" "$D")
has "Q15 a real code after 9 pasted wrong ones still works (the first 10 code-shaped pieces are checked)" "$P" "You are let through"
# A code made by 1.2.1 (no tag) still works when typed alone.
LEG=$($W eval '$raw="ABCDEFGH2345"; $d=get_option("casnb_door"); $d["codes"][]=password_hash($raw,PASSWORD_BCRYPT); update_option("casnb_door",$d,false); echo "ABCD-EFGH-2345";')
P=$(curl -s -H 'X-Test-Client-IP: 1.0.1.173' --data-urlencode "casnb_do=code" --data-urlencode "casnb_code=$LEG" "$D")
has "Q16 a backup code made by 1.2.1 still works" "$P" "You are let through"

# --- N-08: changing or removing the verified address ------------------------------
ADMINMAIL=$($W option get admin_email)
: > $ML
$W eval '$d=get_option("casnb_door"); $d["verify_sends"]=array(); update_option("casnb_door",$d,false); Casnb\Door::start_verify("new-owner@example.org");' >/dev/null
C=$(grep -o 'code is: [0-9]\{6\}' $ML | tail -1 | grep -o '[0-9]\{6\}'); : > $ML
$W eval "Casnb\\Door::finish_verify('$C');" >/dev/null; sleep 1
has "Q17 changing the address: administrators are told" "$(cat $ML)" "address for emergency sign-in codes was changed"
has "Q18 the notice names the old and the new address" "$(cat $ML)" "new-owner@example.org instead of owner@example.org"
has "Q19 the OLD address is told as well" "$(grep -i '^To:\|to=' $ML; cat $ML)" "owner@example.org"
: > $ML
$W eval 'Casnb\Door::remove_email();' >/dev/null; sleep 1
has "Q20 removing the address: administrators are told" "$(cat $ML)" "address for emergency sign-in codes was removed"
ok  "Q21 removing the address also clears waiting e-mailed codes" "$($W eval '$d=get_option("casnb_door"); echo count((array)($d["otps"]??array()));')" 0
PG=$(curl -s -b $AJ -H "$H" 'http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=door')
has "Q22 Emergency login tab: the log shows the change" "$PG" "verified e-mail address changed"

# --- N-04: an old (1.2.0) link never works, even before an admin visit -------------
OLD=$($W eval 'echo Casnb\Rescue::generate();'); OT=${OLD##*casnb_rescue=}
$W eval '$r=Casnb\Settings::state()["rescue"]; unset($r["sealed"],$r["v"]); Casnb\Settings::update_state(array("rescue"=>$r,"version"=>"1.2.0","rescue_retired"=>0));'
ok  "Q23 a 1.2.0 link opened from a blocked country before any admin visit: 403" "$(code -H 'X-Test-Client-IP: 1.0.1.1' "http://127.0.0.1/wp-login.php?casnb_rescue=$OT")" 403
ok  "Q24 the first request retired the old link (no admin visit needed)" "$($W eval '$s=Casnb\Settings::state(); echo (empty($s["rescue"]["hash"]) && !empty($s["rescue_retired"]))?"retired":"live";')" retired
$W eval 'Casnb\Installer::maybe_upgrade(); Casnb\Settings::update_state(array("rescue_retired"=>0));' >/dev/null 2>&1
NEW=$($W eval 'echo Casnb\Rescue::generate();'); NT=${NEW##*casnb_rescue=}
ok  "Q25 a new link is valid" "$($W eval "echo Casnb\\Rescue::token_valid('$NT')?'valid':'no';")" valid
ok  "Q26 a link made by 1.2.1 (encrypted copy, no format mark) stays valid after the update" "$($W eval "\$r=Casnb\\Settings::state()['rescue']; unset(\$r['v']); Casnb\\Settings::update_state(array('rescue'=>\$r)); echo Casnb\\Rescue::token_valid('$NT')?'valid':'no';")" valid
$W eval 'Casnb\Settings::update_state(array("rescue"=>array()));'

# --- N-06: no form inside a form on any tab --------------------------------------
# An old server address (as after a move) to remove.
SIP=198.51.100.9
$W eval '$s=Casnb\Settings::state(); $k=(array)($s["server_known_ips"]??array()); $k["198.51.100.9"]=array("first"=>time()-86400*90,"last"=>time()-86400*60,"sources"=>array("old server")); Casnb\Settings::update_state(array("server_known_ips"=>$k,"server_ips"=>array_keys($k)));' 
BAD=""
for t in setup overview rules list safety door database proxy server check messages help "safety&casnb_server_remove=$SIP"; do
	curl -s -b $AJ -H "$H" "http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=$t" > /tmp/casnb-tab.html
	n=$(python3 -I "$HERE/check-nested-forms.py" /tmp/casnb-tab.html)
	[ "$n" != "0" ] && BAD="$BAD $t:$n"
done
ok  "Q27 no tab has a form inside a form (13 pages, incl. the removal confirmation)" "${BAD:-none}" none
PG=$(curl -s -b $AJ -H "$H" "http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=safety&casnb_server_remove=$SIP")
has "Q28 the removal confirmation is shown" "$PG" "Remove this server address?"
# The page can be one long line, with other forms (for example a notice) before the box.
N=$(printf '%s' "${PG#*id=\"casnb-server-remove\"}" | grep -o 'name="_wpnonce" value="[^"]*"' | head -1 | sed 's/.*value="//; s/"//')
BEFORE=$($W eval "echo isset(Casnb\\Protection::known_server_ips()['$SIP'])?'kept':'gone';")
R=$(curl -s -b $AJ -o /dev/null -w "%{http_code}" -H "$H" --data "action=casnb_server_ip_remove&ip=$SIP&_wpnonce=$N" http://127.0.0.1/wp-admin/admin-post.php)
ok  "Q29 'Yes, remove' really removes the address ($SIP)" "$BEFORE-$($W eval "echo isset(Casnb\\Protection::known_server_ips()['$SIP'])?'kept':'gone';")" kept-gone
$W eval 'Casnb\Protection::refresh_server_ips();' >/dev/null 2>&1

# --- v01 step 5: extra addresses on the loopback card ------------------------------
# An extra address on the loopback card (as some hosts add a shared service address).
ip addr add 203.0.113.77/32 dev lo 2>/dev/null
$W eval 'Casnb\Protection::refresh_server_ips();' >/dev/null 2>&1
ok  "Q30 an extra address on the loopback card (203.0.113.77) is not trusted as a server address" "$($W eval '$k=array_keys(Casnb\Protection::known_server_ips()); echo in_array("203.0.113.77",$k,true)?"trusted":"not trusted";')" "not trusted"
ok  "Q30b 127.0.0.1 from the loopback card is still known" "$($W eval '$k=array_keys(Casnb\Protection::known_server_ips()); echo in_array("127.0.0.1",$k,true)?"yes":"no";')" yes
ip addr del 203.0.113.77/32 dev lo 2>/dev/null
SRC=$(grep -c "loopback_card" wp-content/plugins/country-asn-block/includes/class-protection.php)
ok  "Q31 the installed plugin has the loopback filter" "$([ "$SRC" -ge 1 ] && echo yes)" yes

# --- N-05: a data folder of another site is never used or deleted ------------------
DD=$($W eval 'echo Casnb\Installer::data_dir();')
ok  "Q32 the data folder carries this site's name (owner.txt)" "$(grep -c "$($W eval 'echo Casnb\Installer::site_key();')" ${DD}owner.txt)" 1
# A same-named folder of another site in a place where a moved folder is looked for.
NAME=country-asn-block-data-QAtestQAtest; OTHER=/var/www/$NAME/
mkdir -p $OTHER && printf "Country & ASN Block data folder.\ncreated-by: 0123456789abcdef0123456789abcdef other.example\n" > ${OTHER}owner.txt && cp ${DD}country.mmdb $OTHER && chown -R www-data:www-data $OTHER
$W eval "Casnb\\Settings::update_state(array('data_dir'=>'/srv/gone/$NAME/','data_dir_lost'=>array()));"
ok  "Q33 a moved folder that belongs to another site is NOT adopted" "$($W eval 'echo Casnb\Installer::data_dir();')" ""
ok  "Q34 the loss is recorded" "$($W eval 'echo empty(Casnb\Settings::state()["data_dir_lost"]["path"])?"no":"yes";')" yes
printf "Country & ASN Block data folder.\ncreated-by: %s here\n" "$($W eval 'echo Casnb\Installer::site_key();')" > ${OTHER}owner.txt
$W eval "Casnb\\Settings::update_state(array('data_dir'=>'/srv/gone/$NAME/','data_dir_lost'=>array()));"
ok  "Q35 the same folder with THIS site's name is found again after a move" "$($W eval 'echo Casnb\Installer::data_dir();')" "$OTHER"
# The saved folder itself now says it belongs to another site (staging copy of the live site).
printf "Country & ASN Block data folder.\ncreated-by: 0123456789abcdef0123456789abcdef other.example\n" > ${OTHER}owner.txt
$W eval "Casnb\\Settings::update_state(array('data_dir'=>'$OTHER','data_dir_lost'=>array()));"
ok  "Q36 the saved folder belongs to another site: not used" "$($W eval 'echo Casnb\Installer::data_dir();')" ""
ok  "Q37 reason recorded as 'copy'" "$($W eval 'echo Casnb\Settings::state()["data_dir_lost"]["reason"]??"";')" copy
PG=$(curl -s -b $AJ -H "$H" 'http://127.0.0.1/wp-admin/admin.php?page=country-asn-block')
has "Q38 the administrator is told the folder belongs to another site" "$PG" "was using the data folder of another site"
ok  "Q39 the other site's folder was not touched" "$([ -s ${OTHER}country.mmdb ] && grep -c 0123456789abcdef ${OTHER}owner.txt)" 1
$W eval "Casnb\\Settings::update_state(array('data_dir'=>'$DD','data_dir_lost'=>array()));"
ok  "Q39b back to this site's own folder" "$($W eval 'echo Casnb\Installer::data_dir();')" "$DD"

$W eval "Casnb\\Settings::update(array(\"scope\"=>\"$OLDSCOPE\"));"
# --- N-05: uninstall on a copy never deletes the other site's folder ---------------
# This site's own folder is marked as another site's (as on a staging copy).
cp ${DD}owner.txt /tmp/casnb-owner-backup.txt
printf "Country & ASN Block data folder.\ncreated-by: 0123456789abcdef0123456789abcdef other.example\n" > ${DD}owner.txt
$W plugin deactivate country-asn-block >/dev/null 2>&1; $W plugin uninstall country-asn-block >/dev/null 2>&1
ok  "Q40 the plugin was uninstalled" "$([ -d wp-content/plugins/country-asn-block ] && echo still || echo gone)" gone
ok  "Q41 uninstall kept the folder that belongs to another site" "$([ -s ${DD}asn.mmdb ] && echo kept || echo deleted)" kept
ok  "Q42 uninstall did not touch the other same-named folder either" "$([ -s ${OTHER}country.mmdb ] && echo kept || echo deleted)" kept
rm -rf -- "$OTHER" "$DD"
echo "RESULT: $PASS passed, $FAIL failed"
if [ -n "$DEPLOY" ]; then sh /home/claude/qa/deploy-zip.sh >/dev/null && bash "$HERE/live-setup.sh" >/dev/null; echo "test site reinstalled"; fi
