#!/bin/bash
# 1.2.3: live checks for the findings of the QA report on 1.2.2 (M-01 shared
# data folder in both update orders, M-02 / M-03 link and backup codes made by
# 1.2.1, M-04 code after a change of address, M-06 status output).
# Run on the test site after tests/live-setup.sh. A second site is played by
# the same WordPress with another home address (filter on "home"), which is
# exactly how a staging copy differs from the live site.
HERE=$(cd "$(dirname "$0")" && pwd)
cd /var/www/site
W="wp --allow-root"; PASS=0; FAIL=0
ok()  { if [ "$2" = "$3" ]; then echo "PASS $1"; PASS=$((PASS+1)); else echo "FAIL $1 (got '$2', want '$3')"; FAIL=$((FAIL+1)); fi; }
has() { if echo "$2" | grep -q -- "$3"; then echo "PASS $1"; PASS=$((PASS+1)); else echo "FAIL $1 (missing '$3')"; FAIL=$((FAIL+1)); fi; }
not() { if echo "$2" | grep -q -- "$3"; then echo "FAIL $1 (found '$3')"; FAIL=$((FAIL+1)); else echo "PASS $1"; PASS=$((PASS+1)); fi; }
ML=/tmp/casnb-mail.log
# Runs PHP as the staging copy (another home address = another site key).
STG='add_filter("pre_option_home",function(){return "https://staging.example.test";});'
# The uninstall rule itself, taken from uninstall.php (the whole file would delete everything);
# since 1.2.5 also the delete function it calls (never follows a symbolic link).
RM='$src=file_get_contents(WP_PLUGIN_DIR."/country-asn-block/uninstall.php"); preg_match("/function casnb_uninstall_rmdir.*?\n}\n/s",$src,$m); preg_match("/function casnb_uninstall_delete_tree.*?\n}\n/s",$src,$t); if(!function_exists("casnb_uninstall_rmdir")){eval($m[0]);} if(!empty($t[0])&&!function_exists("casnb_uninstall_delete_tree")){eval($t[0]);}'
own()  { grep -o "$2: [a-f0-9]*" "$1owner.txt" 2>/dev/null | awk '{print $2}' | tr '\n' ' ' | sed 's/ $//'; }
LIVEKEY=$($W eval 'echo Casnb\Installer::site_key();')
STGKEY=$($W eval "$STG echo Casnb\\Installer::site_key();")
ORIG=$($W eval 'echo Casnb\Installer::data_dir();')
AJ=$(mktemp); H='X-Test-Client-IP: 82.80.0.1'
curl -s -c $AJ -b $AJ -o /dev/null -H "$H" http://127.0.0.1/wp-login.php
curl -s -c $AJ -b $AJ -o /dev/null -H "$H" --data 'log=admin&pwd=admin&wp-submit=Log+In&testcookie=1' http://127.0.0.1/wp-login.php
mkleg() { # A data folder as 1.2.2 or older left it (no creator recorded), with the databases.
	mkdir -p "$1" && cp ${ORIG}country.mmdb ${ORIG}asn.mmdb "$1" && echo "Country & ASN Block data folder of site key $2" > "$1owner.txt"; [ -z "$2" ] && rm -f "$1owner.txt"; chown -R www-data:www-data "$1"; }
setdir() { $W eval "Casnb\\Settings::update_state(array('data_dir'=>'$1','data_dir_lost'=>array(),'data_dir_left'=>array()));"; }

# --- M-01 pair B: shared 1.2.1 folder, the STAGING copy is updated first --------------
L=/var/www/country-asn-block-data-QAlegacyBBBB/; rm -rf -- "$L"; mkleg "$L" ""
setdir "$L"
S=$($W eval "$STG echo Casnb\\Installer::data_dir(true);")
ok  "U01 staging (updated first) moves to a folder of its own" "$([ "$S" != "$L" ] && [ -s ${S}asn.mmdb ] && echo own)" own
ok  "U02 its new folder is marked created-by the staging site" "$(own $S created-by)" "$STGKEY"
ok  "U03 the shared folder is not taken over: no creator, staging noted as a user" "$(own $L created-by)|$(own $L adopted-by)" "|$STGKEY"
ok  "U04 the shared folder still has its databases" "$([ -s ${L}asn.mmdb ] && [ -s ${L}country.mmdb ] && echo intact)" intact
setdir "$L"   # the live site's own settings still point at the shared folder
ok  "U05 the live site (not yet visited by an admin) still uses the shared folder" "$($W eval 'echo Casnb\Installer::data_dir();')" "$L"
ok  "U06 ...and its lookups still come from it (no switch to the starter)" "$($W eval 'echo Casnb\Lookup::using_starter("asn")?"starter":"folder";')" folder
V=$($W eval 'echo Casnb\Installer::data_dir(true);')
ok  "U07 at the live site's admin visit it moves to a folder of its own too" "$([ "$V" != "$L" ] && [ "$V" != "$S" ] && [ -s ${V}asn.mmdb ] && echo own)" own
ok  "U08 the shared folder now lists both sites, still no creator" "$(own $L created-by)|$(own $L adopted-by)" "|$STGKEY $LIVEKEY"
ok  "U09 the notice for the live site names the staging site" "$($W eval 'echo implode(",",(array)(Casnb\Settings::state()["data_dir_left"]["others"]??array()));')" "staging.example.test"
$W eval "$STG $RM casnb_uninstall_rmdir('$S'); casnb_uninstall_rmdir('$L');"
ok  "U10 uninstall on the staging copy deletes only the folder staging created" "$([ -d $S ] && echo S)$([ -d $L ] && echo L)$([ -d $V ] && echo V)" LV
$W eval "$RM casnb_uninstall_rmdir('$V'); casnb_uninstall_rmdir('$L');"
ok  "U11 uninstall on the live site deletes its own new folder, never the shared one" "$([ -d $V ] && echo V)$([ -d $L ] && echo L)" L
rm -rf -- "$L"

# --- M-01 pair A: the live site is updated first, then a staging copy is made ----------
setdir "$ORIG"
ok  "U12 the live site's folder (made by 1.2.3) is created-by the live site" "$(own $ORIG created-by)" "$LIVEKEY"
ok  "U13 the staging copy does not use the live folder" "$($W eval "$STG echo Casnb\\Installer::data_dir();")" ""
ok  "U14 the reason is 'copy' and names the live site" "$($W eval 'echo Casnb\Settings::state()["data_dir_lost"]["reason"]."|".Casnb\Settings::state()["data_dir_lost"]["other"];')" "copy|$($W eval 'echo Casnb\Installer::site_home();')"
S2=$($W eval "$STG echo Casnb\\Installer::data_dir(true);")
ok  "U15 the staging copy gets a new folder of its own" "$([ -n "$S2" ] && [ "$S2" != "$ORIG" ] && echo own)$(own $S2 created-by | grep -c $STGKEY)" own1
$W eval "$STG $RM casnb_uninstall_rmdir('$S2'); casnb_uninstall_rmdir('$ORIG');"
ok  "U16 uninstall on the staging copy: its folder gone, the live folder kept" "$([ -d $S2 ] && echo S)$([ -s ${ORIG}asn.mmdb ] && echo live)" live
# --- case 3 and 4: one site ------------------------------------------------------------
F=/var/www/country-asn-block-data-QAfreshCCCCC/; mkdir -p $F; chown www-data:www-data $F
printf "Country & ASN Block data folder.\ncreated-by: %s x\n" "$LIVEKEY" > ${F}owner.txt
$W eval "$RM casnb_uninstall_rmdir('$F');"
ok  "U17 a folder this site created is deleted on uninstall (as before)" "$([ -d $F ] && echo kept || echo deleted)" deleted
L4=/var/www/country-asn-block-data-QAsingleDDDD/; rm -rf -- "$L4"; mkleg "$L4" "$LIVEKEY"
setdir "$L4"
N4=$($W eval 'echo Casnb\Installer::data_dir(true);')
ok  "U18 one site updated from 1.2.2 (old owner line): moves to its own folder" "$([ "$N4" != "$L4" ] && [ -s ${N4}country.mmdb ] && echo moved)" moved
$W eval "$RM casnb_uninstall_rmdir('$N4'); casnb_uninstall_rmdir('$L4');"
ok  "U19 uninstall: the new folder deleted, the old one kept (by design)" "$([ -d $N4 ] && echo N)$([ -d $L4 ] && echo L)" L
rm -rf -- "$L4"
# --- notices and status ------------------------------------------------------------------
L5=/var/www/country-asn-block-data-QAnoticeEEEE/; rm -rf -- "$L5"; mkleg "$L5" ""; setdir "$L5"
PG=$(curl -s -b $AJ -H "$H" 'http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=database')
has "U20 an admin visit moves the site out and says so" "$PG" "[Tt]his site now has a data folder of its own"
has "U21 the old folder is shown with its full path" "$PG" "$L5"
has "U22 the Database tab shows the folder status" "$PG" "created by this site; old folder left in place"
has "U23 the Database tab describes every kind of file in the folder" "$PG" "daily block counters (numbers only, no IP addresses)"
N=$(printf '%s' "${PG#*casnb_left_hide}" | grep -o 'name="_wpnonce" value="[^"]*"' | head -1 | sed 's/.*value="//; s/"//')
curl -s -b $AJ -o /dev/null -H "$H" --data "action=casnb_left_hide&_wpnonce=$N" http://127.0.0.1/wp-admin/admin-post.php
not "U24 'I know, hide this' hides the notice" "$(curl -s -b $AJ -H "$H" 'http://127.0.0.1/wp-admin/admin.php?page=country-asn-block')" "[Tt]his site now has a data folder of its own"
NEWDIR=$($W eval 'echo Casnb\Installer::data_dir();'); $W eval "$RM casnb_uninstall_rmdir('$NEWDIR');"; rm -rf -- "$L5"
setdir "$ORIG"
$W eval '$s=Casnb\Settings::state(); Casnb\Settings::update_state(array("data_dir"=>"/srv/gone/country-asn-block-data-QAgoneFFFFFF/","data_dir_lost"=>array()));'
ST=$($W casnb status 2>&1)
has "U25 wp casnb status: one line about the data folder" "$ST" "Data folder:      not available (reason: unreadable"
not "U26 wp casnb status: no 'Database ... built' line for files not in use" "$ST" "^Database "
setdir "$ORIG"
has "U27 wp casnb status on the normal folder" "$($W casnb status 2>&1)" "Data folder:      created by this site"

# --- M-02: secret link and one-click link made by 1.2.1 ---------------------------------
$W option delete casnb_door >/dev/null 2>&1; : > $ML
$W eval 'Casnb\Door::start_verify("owner@example.org");' >/dev/null
C=$(tail -1 $ML | grep -o 'code is: [0-9]\{6\}' | grep -o '[0-9]\{6\}'); $W eval "Casnb\\Door::finish_verify('$C');" >/dev/null
URL=$($W eval 'echo Casnb\Door::new_link();'); TOK=${URL##*casnb_door=}; D="http://127.0.0.1/?casnb_door=$TOK"
ONE=$($W eval 'echo Casnb\Rescue::generate();')
# Store both encrypted copies the way 1.2.1 did (base64 text), and say the site ran 1.2.1.
$W eval '$k=hash("sha256",wp_salt("auth")."|casnb-link",true); $b=function($p)use($k){$n=random_bytes(24); return base64_encode($n.sodium_crypto_secretbox($p,$n,$k));};
$d=get_option("casnb_door"); $t=Casnb\Door::unseal($d["token_sealed"]); $d["token_sealed"]=$b($t); update_option("casnb_door",$d,false);
$r=Casnb\Settings::state()["rescue"]; $rt=Casnb\Door::unseal($r["sealed"]); $r["sealed"]=$b($rt); unset($r["v"]); Casnb\Settings::update_state(array("rescue"=>$r,"version"=>"1.2.1"));'
ok  "U28 the stored copies are now in the 1.2.1 form" "$($W eval '$d=get_option("casnb_door"); echo Casnb\Door::is_legacy_sealed($d["token_sealed"])?"base64":"hex";')" base64
ok  "U29 the link made by 1.2.1 can be read (before the update routine)" "$($W eval 'echo Casnb\Door::current_link();')" "$URL"
PG=$(curl -s -b $AJ -H "$H" 'http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=door')
has "U30 Emergency login tab shows the same link after the update" "$PG" "$TOK"
not "U31 no false 'older version' text" "$PG" "kept only a scrambled form"
ok  "U32 the update stored it again in the current form, same link" "$($W eval '$d=get_option("casnb_door"); echo Casnb\Door::is_legacy_sealed($d["token_sealed"])?"base64":"hex";')|$($W eval 'echo Casnb\Door::current_link();')" "hex|$URL"
ok  "U33 the one-click link made by 1.2.1 is still shown and valid" "$($W eval 'echo Casnb\Rescue::current_link();')" "$ONE"
ok  "U34 the secret link still opens the page" "$(curl -s -o /dev/null -w '%{http_code}' -H 'X-Test-Client-IP: 1.0.1.1' "$D")" 200

# --- M-03: backup codes made by 1.2.1 -----------------------------------------------------
CODES=$($W eval '$a="ABCDEFGHJKMNPQRSTUVWXYZ23456789"; $raw=array(); $h=array(); for($i=0;$i<10;$i++){$c=""; for($j=0;$j<12;$j++){$c.=$a[random_int(0,30)];} $raw[]=$c; $h[]=password_hash($c,PASSWORD_BCRYPT);} $d=get_option("casnb_door"); $d["codes"]=$h; update_option("casnb_door",$d,false); echo implode(" ",array_map(function($c){return substr($c,0,4)."-".substr($c,4,4)."-".substr($c,8,4);},$raw));')
set -- $CODES
PAGE=$(curl -s -b $AJ -H "$H" 'http://127.0.0.1/wp-admin/admin.php?page=country-asn-block')
has "U35 plugin pages recommend new backup codes" "$PAGE" "[Yy]our emergency backup codes were made by an older version"
has "U36 the Emergency login tab says so too" "$(curl -s -b $AJ -H "$H" 'http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=door')" "Your backup codes were made by an older version"
for i in 1 2 3; do c=$(eval echo \${$i}); curl -s -o /dev/null -H "X-Test-Client-IP: 1.0.3.$i" --data-urlencode "casnb_do=code" --data-urlencode "casnb_code=$c" "$D"; done
ok  "U37 three old codes used one by one" "$($W eval 'echo Casnb\Door::codes_left();')" 7
T0=$(date +%s%N); P=$(curl -s -H 'X-Test-Client-IP: 1.0.3.10' --data-urlencode "casnb_do=code" --data-urlencode "casnb_code=$(echo $CODES | tr ' ' '\n')" "$D"); T1=$(date +%s%N); MS=$(( (T1-T0)/1000000 ))
has "U38 the WHOLE old list pasted (first 3 used) lets the owner in" "$P" "You are let through"
ok  "U39 ...in under 3 s (${MS} ms)" "$([ $MS -lt 3000 ] && echo fast)" fast
JUNK=""; for i in $(seq 1 10); do JUNK="$JUNK $(head -c 400 /dev/urandom | tr -dc 'ABCDEFGHJKMNPQRSTUVWXYZ23456789' | head -c 12 | sed 's/\(....\)\(....\)\(....\)/\1-\2-\3/')"; done
T0=$(date +%s%N); P=$(curl -s -H 'X-Test-Client-IP: 1.0.3.11' --data-urlencode "casnb_do=code" --data-urlencode "casnb_code=$JUNK" "$D"); T1=$(date +%s%N); MS=$(( (T1-T0)/1000000 ))
ok  "U40 ten wrong pieces against old codes stay within the budget (${MS} ms, under 3 s)" "$([ $MS -lt 3000 ] && echo fast)" fast
has "U41 the failure message says to paste one code at a time" "$P" "paste one code at a time"
NEW=$($W eval 'echo implode(" ",Casnb\Door::new_codes());')
not "U42 after new codes the recommendation is gone" "$(curl -s -b $AJ -H "$H" 'http://127.0.0.1/wp-admin/admin.php?page=country-asn-block')" "made by an older version"

# --- M-04: a code belongs to the browser, also after a change of address ---------------
$W eval '$d=get_option("casnb_door"); $d["login_sends"]=array(); $d["otps"]=array(); $d["codes_mailed"]=array(); update_option("casnb_door",$d,false);'
lastcode(){ sleep 1; grep -o 'sign-in code is: [0-9]\{6\}' $ML | tail -1 | grep -o '[0-9]\{6\}'; }
B=$(mktemp); : > $ML
curl -s -o /dev/null -c $B -b $B -H 'X-Test-Client-IP: 1.0.4.1' "$D"
curl -s -o /dev/null -c $B -b $B -H 'X-Test-Client-IP: 1.0.4.1' --data "casnb_do=send&casnb_email=owner@example.org" "$D"; OC=$(lastcode)
P=$(curl -s -H 'X-Test-Client-IP: 1.0.4.1' --data "casnb_do=otp&casnb_otp=$OC" "$D")
not "U43 another browser at the SAME address cannot use the code" "$P" "You are let through"
has "U44 ...and is told no code was asked from this browser" "$P" "No code was requested from this browser in the last 10 minutes"
X=$(mktemp); curl -s -o /dev/null -c $X -b $X -H 'X-Test-Client-IP: 1.0.4.9' "$D"
for i in 1 2 3 4 5; do curl -s -o /dev/null -c $X -b $X -H 'X-Test-Client-IP: 1.0.4.9' --data "casnb_do=otp&casnb_otp=00000$i" "$D"; done
P=$(curl -s -c $B -b $B -H 'X-Test-Client-IP: 1.0.4.77' --data "casnb_do=otp&casnb_otp=$OC" "$D")
has "U45 the same browser from a NEW address (Wi-Fi to mobile data) gets in, after 5 wrong tries of another visitor" "$P" "You are let through"
: > $ML
curl -s -o /dev/null -H 'X-Test-Client-IP: 1.0.4.20' --data "casnb_do=send&casnb_email=owner@example.org" "$D"; NC=$(lastcode)
P=$(curl -s -H 'X-Test-Client-IP: 1.0.4.20' --data "casnb_do=otp&casnb_otp=$NC" "$D")
has "U46 a client without cookies still gets in from the same address" "$P" "You are let through"
Y=$(mktemp); : > $ML
curl -s -o /dev/null -c $Y -b $Y -H 'X-Test-Client-IP: 1.0.4.30' --data "casnb_do=send&casnb_email=owner@example.org" "$D"; YC=$(lastcode)
ok  "U47 asking for a code gives the browser the cookie (also without opening the page first)" "$(grep -c casnb_req $Y)" 1
P=$(curl -s -c $Y -b $Y -H 'X-Test-Client-IP: 1.0.4.30' --data "casnb_do=otp&casnb_otp=$YC" "$D")
has "U48 ...and its code works" "$P" "You are let through"

echo "RESULT: $PASS passed, $FAIL failed"
