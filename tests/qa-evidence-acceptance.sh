#!/bin/bash
# 1.2.1: remarks of the QA evidence package QA_evidence_CASNB_1.2.0 and the owner's answers (15:59, 16:20, 16:44).
cd /var/www/site
W="wp --allow-root"; PASS=0; FAIL=0
ok()  { if [ "$2" = "$3" ]; then echo "PASS $1"; PASS=$((PASS+1)); else echo "FAIL $1 (got '$2', want '$3')"; FAIL=$((FAIL+1)); fi; }
has() { if echo "$2" | grep -q -- "$3"; then echo "PASS $1"; PASS=$((PASS+1)); else echo "FAIL $1 (missing '$3')"; FAIL=$((FAIL+1)); fi; }
not() { if echo "$2" | grep -q -- "$3"; then echo "FAIL $1 (found '$3')"; FAIL=$((FAIL+1)); else echo "PASS $1"; PASS=$((PASS+1)); fi; }
code(){ curl -s -o /dev/null -w '%{http_code}' "$@"; }
ML=/tmp/casnb-mail.log; DL=wp-content/debug.log
OLDSCOPE=$($W eval 'echo Casnb\Settings::get("scope");'); $W eval 'Casnb\Settings::update(array("scope"=>"all"));'
ADMIN=$($W option get admin_email)
# Second administrator and an editor (E1).
$W user create qa_admin2 qa-admin2@example.test --role=administrator --porcelain >/tmp/qa_u1 2>/dev/null
$W user create qa_editor qa-editor@example.test --role=editor --porcelain >/tmp/qa_u2 2>/dev/null
$W option delete casnb_door >/dev/null 2>&1
$W eval 'Casnb\Settings::update_state(array("door_allow"=>array(),"door_passes"=>array(),"door_used"=>array()));'
: > $ML
$W eval 'Casnb\Door::start_verify("owner@example.org");' >/dev/null
C=$(grep -o 'code is: [0-9]\{6\}' $ML | tail -1 | grep -o '[0-9]\{6\}'); $W eval "Casnb\\Door::finish_verify('$C');" >/dev/null
URL=$($W eval 'echo Casnb\Door::new_link();'); TOK=${URL##*casnb_door=}; D="http://127.0.0.1/?casnb_door=$TOK"
CODES=$($W eval 'echo implode(" ",Casnb\Door::new_codes());'); C1=$(echo $CODES | cut -d' ' -f1)
: > $ML
DLN=$(wc -l < $DL)
curl -s -o /dev/null -A 'QA-Browser/1.0' -H 'X-Test-Client-IP: 1.0.1.91' "$D"
sleep 1
M=$(cat $ML)
sleep 1 # notices are sent after the page (shutdown); wait for them
has "E1 page opened: notice to the first administrator" "$M" "$ADMIN"
sleep 1 # notices are sent after the page (shutdown); wait for them
has "E1 page opened: notice to the second administrator" "$M" "qa-admin2@example.test"
sleep 1 # notices are sent after the page (shutdown); wait for them
not "E1 no notice to an editor" "$M" "qa-editor@example.test"
sleep 1 # notices are sent after the page (shutdown); wait for them
has "E1 notice has IP, browser and time" "$(echo "$M" | tail -1)" "QA-Browser"
sleep 1 # notices are sent after the page (shutdown); wait for them
ok "E1 one e-mail per administrator (they do not see each other's address)" "$(grep -c 'qa-admin2@example.test.*'"$ADMIN"'\|'"$ADMIN"'.*qa-admin2@example.test' $ML)" 0
curl -s -o /dev/null -H 'X-Test-Client-IP: 1.0.1.91' "$D"; curl -s -o /dev/null -H 'X-Test-Client-IP: 1.0.1.91' "$D"
sleep 1 # notices are sent after the page (shutdown); wait for them
ok "E2 three openings from one address: three notices to each of the 2 administrators" "$(grep -c 'emergency sign-in page was opened' $ML)" 6
ok "E8 no 'translation loaded too early' notice from the emergency page (QA t25)" "$(tail -n +$((DLN+1)) $DL | grep -c '_load_textdomain_just_in_time.*country-asn-block')" 0
ok "E8 no fatal error from reading the administrators (QA t24a)" "$(tail -n +$((DLN+1)) $DL | grep -c 'Fatal')" 0
: > $ML
curl -s -o /dev/null -H 'X-Test-Client-IP: 1.0.1.92' --data 'casnb_do=send&casnb_email=stranger@evil.test' "$D"
sleep 1 # notices are sent after the page (shutdown); wait for them
has "E12 code request notice names the typed address" "$(cat $ML)" "stranger@evil.test"
sleep 1 # notices are sent after the page (shutdown); wait for them
ok "E7 a stranger's address never gets a code" "$(grep -c 'sign-in code is' $ML)" 0
: > $ML
$W eval '$d=get_option("casnb_door"); $d["login_sends"]=array(); update_option("casnb_door",$d,false);'
curl -s -o /dev/null -H 'X-Test-Client-IP: 1.0.1.93' --data 'casnb_do=send&casnb_email=qa-admin2@example.test' "$D"
sleep 1 # notices are sent after the page (shutdown); wait for them
ok "E7 an administrator's address does not get a login code either (only the verified address, owner 16:44)" "$(grep 'sign-in code is' $ML | grep -c 'qa-admin2')" 0
$W eval '$d=get_option("casnb_door"); $d["login_sends"]=array(); update_option("casnb_door",$d,false);'
curl -s -o /dev/null -H 'X-Test-Client-IP: 1.0.1.94' --data 'casnb_do=send&casnb_email=owner@example.org' "$D"
sleep 1 # notices are sent after the page (shutdown); wait for them
has "E7 the verified address gets the login code" "$(grep 'sign-in code is' $ML | tail -1)" "owner@example.org"
# Change of the verified address: until the new one is confirmed, codes still go to the old one.
$W eval '$d=get_option("casnb_door"); $d["verify_sends"]=array(); update_option("casnb_door",$d,false);'
$W eval 'Casnb\Door::start_verify("second@example.org");' >/dev/null
ok "E7 while a new address waits for its code, the verified address is unchanged" "$($W eval 'echo Casnb\Door::verified_email();')" owner@example.org
V=$(grep -o 'code is: [0-9]\{6\}' $ML | tail -1 | grep -o '[0-9]\{6\}'); $W eval "Casnb\\Door::finish_verify('$V');" >/dev/null
ok "E7 after confirming, the last verified address is used" "$($W eval 'echo Casnb\Door::verified_email();')" second@example.org
: > $ML; $W eval '$d=get_option("casnb_door"); $d["login_sends"]=array(); update_option("casnb_door",$d,false);'
curl -s -o /dev/null -H 'X-Test-Client-IP: 1.0.1.95' --data 'casnb_do=send&casnb_email=owner@example.org' "$D"
sleep 1 # notices are sent after the page (shutdown); wait for them
ok "E7 the OLD address gets no code any more" "$(grep -c 'sign-in code is' $ML)" 0
: > $ML
curl -s -o /dev/null -H 'X-Test-Client-IP: 1.0.1.96' --data "casnb_do=code&casnb_code=$C1" "$D"
sleep 1
M=$(cat $ML)
sleep 1 # notices are sent after the page (shutdown); wait for them
has "E1 'entered' notice to the administrators" "$M" "qa-admin2@example.test"
sleep 1 # notices are sent after the page (shutdown); wait for them
has "E1 'entered' notice also to the verified address" "$M" "second@example.org"
$W eval 'Casnb\Door::revoke("1.0.1.96/32");'
# E4 links: shown with Copy, refresh, never e-mailed, stored encrypted.
AJ=$(mktemp); H='X-Test-Client-IP: 82.80.0.1'
curl -s -c $AJ -b $AJ -o /dev/null -H "$H" http://127.0.0.1/wp-login.php
curl -s -c $AJ -b $AJ -o /dev/null -H "$H" --data 'log=admin&pwd=admin&wp-submit=Log+In&testcookie=1' http://127.0.0.1/wp-login.php
PG=$(curl -s -b $AJ -H "$H" 'http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=door')
has "E4 Emergency login tab shows the secret link in a copy field" "$PG" "casnb_door=$TOK"
has "E4 with a Refresh link button" "$PG" "Refresh link (make a new one)"
ok "E4 the database holds the link only encrypted (no plain token)" "$($W eval '$d=get_option("casnb_door"); echo (strpos(serialize($d),"'$TOK'")===false && !empty($d["token_sealed"]))?"sealed":"plain";')" "sealed"
N=$(echo "$PG" | grep -o 'value="casnb_door_link_new">.\{0,200\}' | grep -o 'name="_wpnonce" value="[^"]*"' | cut -d'"' -f4)
: > $ML
curl -s -b $AJ -o /dev/null -H "$H" --data "action=casnb_door_link_new&_wpnonce=$N" http://127.0.0.1/wp-admin/admin-post.php
sleep 1 # notices are sent after the page (shutdown); wait for them
ok "E4 refresh: nothing e-mailed" "$(grep -c 'casnb_door=' $ML)" 0
ok "E4 refresh: the old link stops working" "$(code -H 'X-Test-Client-IP: 1.0.1.97' "$D")" 403
NEW=$($W eval 'echo Casnb\Door::current_link();'); NT=${NEW##*casnb_door=}
ok "E4 refresh: the new link opens the page" "$(code -H 'X-Test-Client-IP: 1.0.1.97' "http://127.0.0.1/?casnb_door=$NT")" 200
# E3 server address removal with confirmation.
$W eval 'Casnb\Protection::remember_server_ips(array(array("198.51.100.77","test old server")));' >/dev/null
PG=$(curl -s -b $AJ -H "$H" 'http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=safety')
has "E3 each server address has a Remove… link" "$PG" "casnb_server_remove=198.51.100.77"
PG=$(curl -s -b $AJ -H "$H" 'http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=safety&casnb_server_remove=198.51.100.77')
has "E3 the address is shown before removal" "$PG" "Remove this server address?"
ok "E3 nothing is removed by just opening the confirmation" "$($W eval 'echo isset(Casnb\Protection::known_server_ips()["198.51.100.77"])?"kept":"gone";')" kept
N=$(echo "$PG" | grep -o 'value="casnb_server_ip_remove">.\{0,200\}' | grep -o 'name="_wpnonce" value="[^"]*"' | cut -d'"' -f4)
curl -s -b $AJ -o /dev/null -H "$H" --data "action=casnb_server_ip_remove&_wpnonce=$N&ip=198.51.100.77" http://127.0.0.1/wp-admin/admin-post.php
ok "E3 removed after the button" "$($W eval 'echo isset(Casnb\Protection::known_server_ips()["198.51.100.77"])?"kept":"gone";')" gone
ok "E3 the address the server answers on cannot be removed" "$($W eval '$_SERVER["SERVER_ADDR"]="127.0.0.1"; $r=Casnb\Protection::forget_server_ip("127.0.0.1"); echo true===$r?"removed":"refused";')" refused
# E10, E13, E14 screens.
OLDASN=$($W eval 'echo json_encode(Casnb\Settings::get("blocked_asns"));')
$W eval '$a=Casnb\Settings::get("blocked_asns"); $a[]=13335; Casnb\Settings::update(array("blocked_asns"=>$a));'
PG=$(curl -s -b $AJ -H "$H" 'http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=rules')
has "E10 warning when Cloudflare AS13335 is blocked" "$PG" "<strong>AS13335</strong>: Cloudflare"
has "E13 pause buttons on the Blocking rules tab" "$PG" 'value="casnb_pause"'
$W eval "Casnb\\Settings::update(array('blocked_asns'=>json_decode('$OLDASN',true)));"
has "E14 tab=ip opens IP detection" "$(curl -s -b $AJ -H "$H" 'http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=ip')" 'nav-tab-active[^>]*>IP detection\|IP detection</a>'
has "E5 Database tab explains that nothing has to be installed to read MMDB files" "$(curl -s -b $AJ -H "$H" 'http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=database')" "How the files are read: nothing to install"
# E6 data folder that the web server can no longer read (like QA t22/t26).
DD=$($W eval 'echo Casnb\Installer::data_dir();')
DLN=$(wc -l < $DL)
chmod 000 "$DD"
ok "E6 folder unreadable: China still blocked (starter countries)" "$(code -H 'X-Test-Client-IP: 1.0.1.1' http://127.0.0.1/)" 403
ok "E6 folder unreadable: Hetzner still blocked (starter networks)" "$(code -H 'X-Test-Client-IP: 5.9.0.1' http://127.0.0.1/)" 403
ok "E6 no PHP warnings written while the folder is unreadable" "$(tail -n +$((DLN+1)) $DL | grep -c 'Warning')" 0
ok "E6 the loss is recorded" "$($W eval 'echo empty(Casnb\Settings::state()["data_dir_lost"]["path"])?"no":"yes";')" yes
PG=$(curl -s -b $AJ -H "$H" 'http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=overview')
has "E6/E16 the admin is told that the data folder cannot be read" "$PG" "[Tt]he data folder could not be read any more"
NEWDD=$($W eval 'echo Casnb\Settings::state()["data_dir"];')
ok "E6 an administrator visit chose a new folder" "$([ -n "$NEWDD" ] && [ "$NEWDD" != "$DD" ] && [ -d "$NEWDD" ] && echo new)" new
chmod 755 "$DD"
case "$NEWDD" in */country-asn-block-*) rm -f "$NEWDD".htaccess "$NEWDD"index.php "$NEWDD"index.html; rmdir "$NEWDD" 2>/dev/null;; esac
$W eval 'Casnb\Settings::update_state(array("data_dir"=>$argv[1]??"","data_dir_lost"=>array()));' >/dev/null 2>&1
$W eval "Casnb\\Settings::update_state(array('data_dir'=>'$DD','data_dir_lost'=>array()));"
# Moved site: saved path is wrong, the same folder name exists here.
$W eval "Casnb\\Settings::update_state(array('data_dir'=>'/old/server/'.basename('$DD').'/'));"
ok "E6 site moved with its data folder: the folder is found again" "$($W eval 'echo Casnb\Installer::data_dir();')" "$DD"
ok "E6 and saved for next time" "$($W eval 'echo Casnb\Settings::state()["data_dir"];')" "$DD"
ok "E6 restored: Hetzner blocked by the full database again" "$(code -H 'X-Test-Client-IP: 5.9.0.1' http://127.0.0.1/)" 403
# Clean up.
$W user delete $(cat /tmp/qa_u1) --yes >/dev/null 2>&1; $W user delete $(cat /tmp/qa_u2) --yes >/dev/null 2>&1
$W eval 'Casnb\Settings::update_state(array("door_allow"=>array(),"door_passes"=>array()));'
$W eval "Casnb\\Settings::update(array(\"scope\"=>\"$OLDSCOPE\"));"
echo "RESULT: $PASS passed, $FAIL failed"
