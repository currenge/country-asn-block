#!/bin/bash
# 1.2.3 (QA 1.2.2, S-06.3): real updates from 1.2.0, 1.2.1 and 1.2.2 to the new
# release ZIP. Each old version is installed from its own release ZIP, makes
# its links and backup codes, then the new ZIP is installed over it (the
# settings stay, as in a WordPress update). Afterwards: links shown or
# rejected as they should be, a backup code works, blocking still works, and
# the data folder made by the old version is left in place.
# Usage: upgrade-acceptance.sh NEW.zip OLD-1.2.0.zip OLD-1.2.1.zip OLD-1.2.2.zip
NEW=$1; shift
ALLZIPS=("$NEW" "$@")
NEWV=$(unzip -p "$NEW" country-asn-block/country-asn-block.php | grep -m1 'Version:' | awk '{print $NF}')
HERE=$(cd "$(dirname "$0")" && pwd)
cd /var/www/site
W="wp --allow-root"; PASS=0; FAIL=0; ML=/tmp/casnb-mail.log
ok()  { if [ "$2" = "$3" ]; then echo "PASS $1"; PASS=$((PASS+1)); else echo "FAIL $1 (got '$2', want '$3')"; FAIL=$((FAIL+1)); fi; }
has() { if echo "$2" | grep -q -- "$3"; then echo "PASS $1"; PASS=$((PASS+1)); else echo "FAIL $1 (missing '$3')"; FAIL=$((FAIL+1)); fi; }
not() { if echo "$2" | grep -q -- "$3"; then echo "FAIL $1 (found '$3')"; FAIL=$((FAIL+1)); else echo "PASS $1"; PASS=$((PASS+1)); fi; }
install_zip() { # $2 = "activate" for a new install; an update only replaces the files, like WordPress
	[ "${2:-}" = activate ] && $W plugin deactivate country-asn-block >/dev/null 2>&1
	rm -rf wp-content/plugins/country-asn-block
	unzip -q "$1" -d wp-content/plugins/ && chown -R www-data:www-data wp-content/plugins/country-asn-block
	# WordPress writes updated files with the current time; unzip keeps the
	# ZIP's fixed build time, which would let PHP's file cache keep old code.
	find wp-content/plugins/country-asn-block -exec touch {} +
	sleep 3   # PHP rechecks file times every 2 seconds (opcache.revalidate_freq)
	[ "${2:-}" = activate ] && $W plugin activate country-asn-block >/dev/null 2>&1
	return 0
}
fresh() {
	$W plugin deactivate country-asn-block >/dev/null 2>&1
	for o in casnb_settings casnb_state casnb_door casnb_cf_ranges casnb_countries casnb_notices casnb_server_check; do $W option delete $o >/dev/null 2>&1; done
	rm -rf wp-content/plugins/country-asn-block /var/www/country-asn-block-data-* wp-content/uploads/country-asn-block-*
	install_zip "$1" activate; bash "$HERE/live-setup.sh" >/dev/null 2>&1
}
login() { AJ=$(mktemp); H='X-Test-Client-IP: 82.80.0.1'
	curl -s -c $AJ -b $AJ -o /dev/null -H "$H" http://127.0.0.1/wp-login.php
	curl -s -c $AJ -b $AJ -o /dev/null -H "$H" --data 'log=admin&pwd=admin&wp-submit=Log+In&testcookie=1' http://127.0.0.1/wp-login.php; }
for OLD in "$@"; do
	V=$(unzip -p "$OLD" country-asn-block/country-asn-block.php | grep -m1 'Version:' | awk '{print $NF}')
	echo "=== update from $V"
	fresh "$OLD"
	OLDDIR=$($W eval 'echo Casnb\Installer::data_dir();')
	ONE=$($W eval 'echo method_exists("Casnb\\Rescue","generate")?Casnb\Rescue::generate():"";')
	DOORURL=""; CODE=""
	if $W eval 'exit(method_exists("Casnb\\Door","new_link")?0:1);' 2>/dev/null; then
		$W option delete casnb_door >/dev/null 2>&1; : > $ML
		$W eval 'Casnb\Door::start_verify("owner@example.org");' >/dev/null
		C=$(tail -1 $ML | grep -o 'code is: [0-9]\{6\}' | grep -o '[0-9]\{6\}'); $W eval "Casnb\\Door::finish_verify('$C');" >/dev/null
		DOORURL=$($W eval 'echo Casnb\Door::new_link();'); CODE=$($W eval 'echo Casnb\Door::new_codes()[4];')
	fi
	ok "V$V-1 blocking works on $V (China 403)" "$(curl -s -o /dev/null -w '%{http_code}' -H 'X-Test-Client-IP: 1.0.1.1' http://127.0.0.1/)" 403
	install_zip "$NEW"
	ok "V$V-2 right after the update, before any admin visit: China still 403" "$(curl -s -o /dev/null -w '%{http_code}' -H 'X-Test-Client-IP: 1.0.1.1' http://127.0.0.1/)" 403
	if [ -n "$ONE" ]; then
		RC=$(curl -s -o /dev/null -w '%{http_code}' -H 'X-Test-Client-IP: 1.0.1.1' "http://127.0.0.1/wp-login.php?casnb_rescue=${ONE##*casnb_rescue=}")
		if [ "$V" = "1.2.0" ]; then ok "V$V-3 the one-click link from $V is rejected on the first request" "$RC" 403
		else ok "V$V-3 the one-click link from $V is still valid" "$($W eval "echo Casnb\\Rescue::token_valid('${ONE##*casnb_rescue=}')?'valid':'no';")" valid; fi
	fi
	login
	PG=$(curl -s -b $AJ -H "$H" 'http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=door')
	ok "V$V-4 version after the first admin visit" "$($W eval 'echo Casnb\Settings::state()["version"];')" "$NEWV"
	if [ -n "$DOORURL" ]; then
		if [ "$V" = "1.2.0" ]; then
			has "V$V-5 a secret link made by 1.2.0 (only a hash kept) is explained, not shown" "$PG" "made by version 1.2.0 or older"
		else
			has "V$V-5 the secret link made by $V is shown on the Emergency login tab" "$PG" "${DOORURL##*casnb_door=}"
		fi
		D="http://127.0.0.1/?casnb_door=${DOORURL##*casnb_door=}"
		P=$(curl -s -H 'X-Test-Client-IP: 1.0.5.5' --data-urlencode "casnb_do=code" --data-urlencode "casnb_code=$CODE" "$D")
		has "V$V-6 a backup code made by $V lets the owner in" "$P" "You are let through"
	fi
	NOW=$($W eval 'echo Casnb\Installer::data_dir();')
	if [ "$(printf "%s\n%s\n" 1.2.3 "$V" | sort -V | head -1)" = "1.2.3" ]; then   # 1.2.3 and later make their own folder: no move
		ok "V$V-7 a folder $V created stays in use (no move)" "$([ "$NOW" = "$OLDDIR" ] && echo same)$($W eval 'echo Casnb\Installer::read_owner(Casnb\Installer::data_dir())["created"]===Casnb\Installer::site_key()?"-created":"-no";')" same-created
		ok "V$V-8 no notice about an old folder" "$($W eval 'echo empty(Casnb\Settings::state()["data_dir_left"])?"none":"notice";')" none
	else
		ok "V$V-7 the site now uses a folder it created" "$([ "$NOW" != "$OLDDIR" ] && echo new)$($W eval 'echo Casnb\Installer::read_owner(Casnb\Installer::data_dir())["created"]===Casnb\Installer::site_key()?"-created":"-no";')" new-created
		ok "V$V-8 the old folder is left in place with its databases" "$([ -s ${OLDDIR}asn.mmdb ] && echo kept)" kept
	fi
	ok "V$V-9 blocking still works after the admin visit (China 403, Hetzner 403, Britain 200)" "$(curl -s -o /dev/null -w '%{http_code}' -H 'X-Test-Client-IP: 1.0.1.1' http://127.0.0.1/) $(curl -s -o /dev/null -w '%{http_code}' -H 'X-Test-Client-IP: 5.9.0.1' http://127.0.0.1/) $(curl -s -o /dev/null -w '%{http_code}' -H 'X-Test-Client-IP: 81.2.69.142' http://127.0.0.1/)" "403 403 200"
done
# --- QA 1.2.3 V-01 / V-02: a 1.2.2 site with server-level blocking ----------------------
OLD122=""; for OLD in "$@"; do unzip -p "$OLD" country-asn-block/country-asn-block.php | grep -q 'Version: *1.2.2' && OLD122=$OLD; done
if [ -n "$OLD122" ]; then
	echo "=== 1.2.2 with server-level blocking, then 4 administrator requests at once after the update"
	fresh "$OLD122"
	$W eval 'Casnb\Server_Rules::generate();' >/dev/null 2>&1
	OLDDIR=$($W eval 'echo Casnb\Installer::data_dir();'); OLDLIST=${OLDDIR}casnb-blocklist.txt
	ok "S01 the 1.2.2 site has a server list (the root timer reads this path)" "$([ -s $OLDLIST ] && echo yes)" yes
	CASNB_SRC=$OLDLIST CASNB_FW=none CASNB_NGINX=no bash "$HERE/../server/casnb-apply.sh" >/dev/null 2>&1
	rm -rf wp-content/uploads/country-asn-block-QAdupCopy*   # only the test copies (a random folder name can start with QA too)
	install_zip "$NEW"
	dirs() { ls -d /var/www/country-asn-block-data-* wp-content/uploads/country-asn-block-* 2>/dev/null; }
	BEFORE=$(dirs | wc -l)
	login
	echo "  folders before: $(dirs | tr '\n' ' ')"
	for u in 'admin.php?page=country-asn-block' 'admin.php?page=country-asn-block&tab=database' 'index.php' 'admin.php?page=country-asn-block&tab=server'; do
		curl -s -o /dev/null -b $AJ -H "$H" "http://127.0.0.1/wp-admin/$u" &
	done; wait
	AFTER=$(dirs | wc -l)
	echo "  folders after:  $(dirs | tr '\n' ' ')"
	ok "S02 four administrator requests at once make exactly ONE new folder (V-02)" "$((AFTER-BEFORE))" 1
	NEWDIR=$($W eval 'echo Casnb\Installer::data_dir();')
	ok "S03 the site uses the new folder; the old list path is remembered" "$([ "$NEWDIR" != "$OLDDIR" ] && echo moved)|$($W eval 'echo Casnb\Server_Rules::old_src();')" "moved|$OLDLIST"
	PG=$(curl -s -b $AJ -H "$H" 'http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=server')
	has "S04 red notice: server update needed, the firewall still reads the old list" "$PG" "Server update needed: the firewall still reads the old block list"
	has "S04b ...and it explains why: a new protected address must reach the firewall (lock-out), an old one stops being protected" "$PG" "protected address (for example a new home or office IP before you travel) is let through only after the server reads the new list"
	has "S05 ...with the exact drop-in for CASNB_SRC" "$PG" "Environment=CASNB_SRC=${NEWDIR}casnb-blocklist.txt"
	has "S06 ...and for PathChanged, with the reset line" "$PG" "PathChanged=${NEWDIR}casnb-blocklist.txt"
	has "S07 Server level tab: 'The server reads now' the old path" "$PG" "The server reads now:"
	has "S08 the tab shows what the root script last applied (receipt)" "$PG" "Last applied by the server:"
	not "S09 the yellow notice does not invite to delete the old folder yet" "$PG" "you can delete it yourself"
	has "S10 ...it says not to delete it yet" "$PG" "Do not delete it yet"
	$W eval '$s=Casnb\Settings::get("countries"); $s[]="RU"; Casnb\Settings::update(array("countries"=>array_values(array_unique($s)))); Casnb\Server_Rules::generate();' >/dev/null 2>&1
	ENDOLD=$(grep '^# END' $OLDLIST); ENDNEW=$(grep '^# END' ${NEWDIR}casnb-blocklist.txt)
	ok "S11 a rule change (RU added) reaches the OLD path the timer reads: same END line (V-01)" "$ENDOLD" "$ENDNEW"
	CASNB_SRC=$OLDLIST CASNB_FW=none CASNB_NGINX=no bash "$HERE/../server/casnb-apply.sh" >/dev/null 2>&1
	has "S12 the receipt shows the server applied the new list from the old path" "$(curl -s -b $AJ -H "$H" 'http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=server')" "$OLDLIST ($ENDNEW)"
	PG=$(curl -s -b $AJ -H "$H" 'http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=server')
	N=$(printf '%s' "${PG#*casnb_server_src_done}" | grep -o 'name="_wpnonce" value="[^"]*"' | head -1 | sed 's/.*value="//; s/"//')
	curl -s -o /dev/null -b $AJ -H "$H" --data "action=casnb_server_src_done&_wpnonce=$N&casnb_ran_steps=1" http://127.0.0.1/wp-admin/admin-post.php
	ok "S13a 'I updated the server' is refused while the receipt (S12) shows the OLD path" "$($W eval 'echo Casnb\Server_Rules::old_src();')" "$OLDLIST"
	CASNB_SRC=${NEWDIR}casnb-blocklist.txt CASNB_FW=none CASNB_NGINX=no bash "$HERE/../server/casnb-apply.sh" >/dev/null 2>&1   # the owner runs the three steps
	curl -s -o /dev/null -b $AJ -H "$H" --data "action=casnb_server_src_done&_wpnonce=$N&casnb_ran_steps=1" http://127.0.0.1/wp-admin/admin-post.php
	ok "S13 'I updated the server' (ticked, receipt from the new path) stops the mirror" "$($W eval 'echo Casnb\Server_Rules::old_src();')" ""
	$W eval '$s=Casnb\Settings::get("countries"); $s=array_values(array_diff($s,array("RU"))); Casnb\Settings::update(array("countries"=>$s)); Casnb\Server_Rules::generate();' >/dev/null 2>&1
	ok "S14 after that, a change goes only to the new path (old file unchanged)" "$(grep '^# END' $OLDLIST)|$([ "$(grep '^# END' ${NEWDIR}casnb-blocklist.txt)" != "$ENDNEW" ] && echo new-changed)" "$ENDNEW|new-changed"
	CASNB_SRC=${NEWDIR}casnb-blocklist.txt CASNB_FW=none CASNB_NGINX=no bash "$HERE/../server/casnb-apply.sh" >/dev/null 2>&1
	PG=$(curl -s -b $AJ -H "$H" 'http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=server')
	has "S15 the receipt now comes from the new path" "$PG" "from ${NEWDIR}casnb-blocklist.txt"
	not "S16 no red notice any more" "$PG" "Server update needed"
	has "S17 now the yellow notice allows deleting the old folder" "$PG" "you can delete it yourself"
	# A second copy as 1.2.3 could leave it (V-02.5).
	DUP=$(dirname "$NEWDIR")/country-asn-block-QAdupCopyXXX/; mkdir -p $DUP; printf "Country & ASN Block data folder.\ncreated-by: %s x\n" "$($W eval 'echo Casnb\Installer::site_key();')" > ${DUP}owner.txt; chown -R www-data:www-data $DUP
	PG=$(curl -s -b $AJ -H "$H" 'http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=database')
	has "S18 Database tab lists the unused copy this site made" "$PG" "$DUP"
	not "S19 ...but never the folder in use or the old folder as an unused copy" "$(echo "$PG" | grep -o 'Unused copy of the data folder made by this site[^<]*')" "$NEWDIR\|$OLDDIR"
	N=$(printf '%s' "${PG#*casnb_delete_copy}" | grep -o 'name="_wpnonce" value="[^"]*"' | head -1 | sed 's/.*value="//; s/"//')
	curl -s -o /dev/null -b $AJ -H "$H" --data-urlencode "action=casnb_delete_copy" --data-urlencode "path=$OLDDIR" --data-urlencode "_wpnonce=$N" http://127.0.0.1/wp-admin/admin-post.php
	ok "S20 a forged request for the OLD folder deletes nothing" "$([ -s ${OLDDIR}asn.mmdb ] && echo kept)" kept
	curl -s -o /dev/null -b $AJ -H "$H" --data-urlencode "action=casnb_delete_copy" --data-urlencode "path=$DUP" --data-urlencode "_wpnonce=$N" http://127.0.0.1/wp-admin/admin-post.php
	ok "S21 'Delete this unused copy' deletes the copy" "$([ -d $DUP ] && echo still || echo gone)" gone
	# A failed copy is not retried on every page (V-02.4).
	$W eval 'Casnb\Settings::update_state(array("claim_failed"=>array("time"=>time(),"reason"=>"test")));'
	has "S22 a failed copy is shown with the next try time" "$(curl -s -b $AJ -H "$H" 'http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=database')" "Next try at"
	$W eval 'Casnb\Settings::update_state(array("claim_failed"=>array()));'
	DUP2=$(dirname "$NEWDIR")/country-asn-block-QAdupCopyYYY/; mkdir -p $DUP2; printf "Country & ASN Block data folder.\ncreated-by: %s x\n" "$($W eval 'echo Casnb\Installer::site_key();')" > ${DUP2}owner.txt; chown -R www-data:www-data $DUP2
	$W plugin deactivate country-asn-block >/dev/null 2>&1; $W plugin uninstall country-asn-block >/dev/null 2>&1
	ok "S23 uninstall: own folder and own unused copy deleted, old folder (no creator) kept" "$([ -d $NEWDIR ] && echo N)$([ -d $DUP2 ] && echo D)$([ -s ${OLDDIR}asn.mmdb ] && echo O)" O
fi
# --- QA 1.2.4 X-01..X-04: sites that went through 1.2.3, the done button, symlinks -------
zipv() { for z in "${ALLZIPS[@]}"; do unzip -p "$z" country-asn-block/country-asn-block.php | grep -q "Version: *$1\$" && { echo "$z"; return; }; done; }
Z122=$(zipv 1.2.2); Z123=$(zipv 1.2.3); Z124=$(zipv 1.2.4); Z125=$(zipv 1.2.5)
admin_visit() { curl -s -o /dev/null -b $AJ -H "$H" "http://127.0.0.1/wp-admin/admin.php?page=country-asn-block${1:+&tab=$1}"; }
endof() { grep '^# END' "$1" 2>/dev/null; }
addru() { $W eval '$s=Casnb\Settings::get("countries"); $s[]="RU"; Casnb\Settings::update(array("countries"=>array_values(array_unique($s)))); Casnb\Server_Rules::generate();' >/dev/null 2>&1; }
delru() { $W eval '$s=Casnb\Settings::get("countries"); $s=array_values(array_diff($s,array("RU"))); Casnb\Settings::update(array("countries"=>$s)); Casnb\Server_Rules::generate();' >/dev/null 2>&1; }
apply() { CASNB_SRC=$1 CASNB_FW=none CASNB_NGINX=no bash "$HERE/../server/casnb-apply.sh" >/dev/null 2>&1; }
done_click() { # $1 = "tick" to tick the box
	local pg n; pg=$(curl -s -b $AJ -H "$H" 'http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=server')
	n=$(printf '%s' "${pg#*casnb_server_src_done}" | grep -o 'name="_wpnonce" value="[^"]*"' | head -1 | sed 's/.*value="//; s/"//')
	curl -s -o /dev/null -b $AJ -H "$H" --data "action=casnb_server_src_done&_wpnonce=$n${1:+&casnb_ran_steps=1}" http://127.0.0.1/wp-admin/admin-post.php
	curl -s -b $AJ -H "$H" 'http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=server&casnb_msg=1'; }
chain() { # $@ = versions to pass through, each with an administrator visit; then NEW
	fresh "$Z122"; $W eval 'Casnb\Server_Rules::generate();' >/dev/null 2>&1
	OLDDIR=$($W eval 'echo Casnb\Installer::data_dir();'); OLDLIST=${OLDDIR}casnb-blocklist.txt; apply $OLDLIST
	for v in "$@"; do install_zip "$(zipv $v)"; login; admin_visit; done
	[ " $* " = " 1.2.3 " ] || [ " $* " = " 1.2.3 1.2.4 " ] && addru   # a rule change made while 1.2.3 / 1.2.4 ran (the firewall missed it)
	[ " $* " = " 1.2.5 " ] && addru   # under 1.2.5 the change reaches both lists
	install_zip "$NEW"; login; admin_visit; NEWDIR=$($W eval 'echo Casnb\Installer::data_dir();'); }
if [ -n "$Z122" ] && [ -n "$Z123" ]; then
	echo "=== X-01: 1.2.2 (server level) -> 1.2.3 (folder moved, RU added) -> $NEWV"
	chain 1.2.3
	PG=$(curl -s -b $AJ -H "$H" 'http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=server')
	has "X01 a site moved under 1.2.3 gets the red notice" "$PG" "Server update needed"
	has "X02 ...also on the WordPress dashboard" "$(curl -s -b $AJ -H "$H" 'http://127.0.0.1/wp-admin/index.php')" "Server update needed"
	ok  "X03 right after the update the old list (firewall) equals the new list" "$(endof $OLDLIST)" "$(endof ${NEWDIR}casnb-blocklist.txt)"
	delru
	ok  "X04 a later change (RU removed) reaches the old list too" "$(endof $OLDLIST)" "$(endof ${NEWDIR}casnb-blocklist.txt)"
	apply $OLDLIST
	has "X05 the receipt from the old path is shown" "$(curl -s -b $AJ -H "$H" 'http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=server')" "from $OLDLIST"
	# X-02: the done button
	PG=$(done_click tick)
	has "X06 'I updated the server' is refused while the server's receipt shows the OLD path" "$PG" "Not saved: the server applied the OLD path"
	ok  "X07 ...and the old path keeps getting lists" "$($W eval 'echo Casnb\Server_Rules::old_src();')" "$OLDLIST"
	rm -f ${OLDDIR}casnb-applied.txt ${NEWDIR}casnb-applied.txt   # as with a root script older than 1.2.4: no receipts
	has "X08 without the tick the click is refused" "$(done_click)" "Not saved: tick"
	PG=$(done_click tick)
	ok  "X09 with the tick (and no receipt) it is accepted" "$($W eval 'echo Casnb\Server_Rules::old_src();')" ""
	apply $OLDLIST   # but the server was NOT updated
	PG=$(curl -s -b $AJ -H "$H" 'http://127.0.0.1/wp-admin/index.php')
	has "X10 a receipt from the old path after the click: red warning on every admin page" "$PG" "the server firewall still reads the OLD block list"
	has "X11 the Server level tab warns too" "$(curl -s -b $AJ -H "$H" 'http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=server')" "The server still reads the OLD list"
	addru
	N=$(printf '%s' "${PG#*casnb_server_src_undo}" | grep -o 'name="_wpnonce" value="[^"]*"' | head -1 | sed 's/.*value="//; s/"//')
	curl -s -o /dev/null -b $AJ -H "$H" --data "action=casnb_server_src_undo&_wpnonce=$N" http://127.0.0.1/wp-admin/admin-post.php
	ok  "X12 'Keep writing to the old path' brings the old list up to date at once" "$(endof $OLDLIST)" "$(endof ${NEWDIR}casnb-blocklist.txt)"
	ok  "X13 ...and writing to the old path is on again" "$($W eval 'echo Casnb\Server_Rules::old_src();')" "$OLDLIST"
	apply ${NEWDIR}casnb-blocklist.txt   # now the server really reads the new path
	PG=$(done_click tick)
	ok  "X14 with a fresh receipt from the NEW path the click is accepted" "$($W eval 'echo Casnb\Server_Rules::old_src();')" ""
	not "X15 no warning any more" "$(curl -s -b $AJ -H "$H" 'http://127.0.0.1/wp-admin/index.php')" "still reads the OLD block list"
	# X-03: the wording keeps the owner's other settings
	chain 1.2.3
	PG=$(curl -s -b $AJ -H "$H" 'http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=server')
	has "X16 step 1 says to change only the CASNB_SRC line and keep every other line" "$PG" "change only the path in the line Environment=CASNB_SRC="
	not "X17 no 'keep only these two lines' any more" "$PG" "keep only these two lines"
	has "X18 step 3 shows the effective settings" "$PG" "systemctl show casnb-apply.service -p Environment"
	has "X19 the tab says where CASNB_FW goes" "$PG" "Set it in the same place as CASNB_SRC"
	has "X20 the confirmation is inside the steps (after step 3)" "$(printf '%s' "${PG#*Step 3 commands}" | head -c 4000)" "I ran the three steps on the server"
	# X-01.3: the owner deleted the old folder under 1.2.3
	fresh "$Z122"; $W eval 'Casnb\Server_Rules::generate();' >/dev/null 2>&1; OLDDIR=$($W eval 'echo Casnb\Installer::data_dir();')
	install_zip "$Z123"; login; admin_visit; rm -rf -- "$OLDDIR"
	install_zip "$NEW"; login; admin_visit
	PG=$(curl -s -b $AJ -H "$H" 'http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=server')
	has "X21 old folder already deleted: the notice says so at the top" "$PG" "The old list is gone, so the server firewall keeps its last rules"
	# X-01.8: a site that moved under 1.2.3 WITHOUT server level gets no red notice
	fresh "$Z122"; install_zip "$Z123"; login; admin_visit; install_zip "$NEW"; login; admin_visit
	not "X22 no server level: no red notice after the update" "$(curl -s -b $AJ -H "$H" 'http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=server')" "Server update needed"
fi
if [ -n "$Z122" ] && [ -n "$Z123" ] && [ -n "$Z124" ]; then
	echo "=== X-01.7: 1.2.2 -> 1.2.3 -> 1.2.4 (admin visit on each) -> $NEWV"
	chain 1.2.3 1.2.4
	has "X23 a site already on 1.2.4 gets the red notice after this update" "$(curl -s -b $AJ -H "$H" 'http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=server')" "Server update needed"
	ok  "X24 ...and the old list equals the new list at once" "$(endof $OLDLIST)" "$(endof ${NEWDIR}casnb-blocklist.txt)"
fi
if [ -n "$Z122" ] && [ -n "$Z125" ]; then
	echo "=== Y: 1.2.2 (server level) -> 1.2.5 (folder moved there, RU added) -> $NEWV"
	chain 1.2.5
	ok  "Y01 one new folder only (1.2.5 moved it; $NEWV made none)" "$(ls -d /var/www/country-asn-block-data-* /var/www/site/wp-content/uploads/country-asn-block-* 2>/dev/null | grep -vc "^${OLDDIR%/}$")" 1
	has "Y02 the red notice is still there until the server is updated" "$(curl -s -b $AJ -H "$H" 'http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=server')" "Server update needed"
	ok  "Y03 the old list (firewall) equals the new list" "$(endof $OLDLIST)" "$(endof ${NEWDIR}casnb-blocklist.txt)"
	delru
	ok  "Y04 a change under $NEWV reaches the old list too" "$(endof $OLDLIST)" "$(endof ${NEWDIR}casnb-blocklist.txt)"
	ok  "Y05 the data folder stays the one 1.2.5 made" "$($W eval 'echo Casnb\Installer::read_owner(Casnb\Installer::data_dir())["created"]===Casnb\Installer::site_key()?"own":"no";')" own
fi
# --- X-04: a symbolic link named like a copy ------------------------------------------
fresh "$NEW"; login
CUR=$($W eval 'echo Casnb\Installer::data_dir();'); TGT=/tmp/casnb-symlink-target/; rm -rf $TGT; mkdir -p $TGT
printf "Country & ASN Block data folder.\ncreated-by: %s x\n" "$($W eval 'echo Casnb\Installer::site_key();')" > ${TGT}owner.txt; echo canary > ${TGT}canary.txt; chown -R www-data:www-data $TGT
LNK=$(dirname "$CUR")/country-asn-block-QAsymlinkSYM; ln -sfn $TGT $LNK
INNER=$(dirname "$CUR")/country-asn-block-QAinnerLinkX; mkdir -p $INNER; printf "Country & ASN Block data folder.\ncreated-by: %s x\n" "$($W eval 'echo Casnb\Installer::site_key();')" > $INNER/owner.txt; ln -sfn $TGT $INNER/sub; chown -R www-data:www-data $INNER
PG=$(curl -s -b $AJ -H "$H" 'http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=database')
not "X25 a symbolic link named like a copy is not listed" "$(echo "$PG" | grep -o 'Unused copy of the data folder made by this site[^<]*')" "QAsymlinkSYM"
N=$(printf '%s' "${PG#*casnb_delete_copy}" | grep -o 'name="_wpnonce" value="[^"]*"' | head -1 | sed 's/.*value="//; s/"//')
curl -s -o /dev/null -b $AJ -H "$H" --data-urlencode "action=casnb_delete_copy" --data-urlencode "path=$LNK/" --data-urlencode "_wpnonce=$N" http://127.0.0.1/wp-admin/admin-post.php
ok  "X26 a forged delete through the link deletes nothing" "$(cat ${TGT}canary.txt 2>/dev/null)" canary
curl -s -o /dev/null -b $AJ -H "$H" --data-urlencode "action=casnb_delete_copy" --data-urlencode "path=$INNER/" --data-urlencode "_wpnonce=$N" http://127.0.0.1/wp-admin/admin-post.php
ok  "X27 deleting a real copy with a link inside removes the link, not the target" "$([ -L $INNER/sub ] && echo link-kept || echo link-gone)|$(cat ${TGT}canary.txt 2>/dev/null)" "link-gone|canary"
rmdir $INNER 2>/dev/null   # here the parent folder belongs to root, so the web user cannot remove the empty folder itself
$W plugin deactivate country-asn-block >/dev/null 2>&1; $W plugin uninstall country-asn-block >/dev/null 2>&1
ok  "X28 uninstall does not follow the link either" "$(cat ${TGT}canary.txt 2>/dev/null)|$([ -L $LNK ] && echo link-kept)" "canary|link-kept"
rm -f $LNK; rm -rf $TGT
echo "RESULT: $PASS passed, $FAIL failed"
