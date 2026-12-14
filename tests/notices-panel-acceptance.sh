#!/bin/bash
# 2.0.3, owner request 20:15 (UX review U5): the plugin's notices on its own screen are
# shown together in one panel under the title, the most serious first, errors always
# visible and the rest folded after three. Other screens keep normal WordPress notices.
# Usage: notices-panel-acceptance.sh [plugin ZIP to install first]
HERE=$(cd "$(dirname "$0")" && pwd)
eval "$(sed -n '/^W="wp --allow-root"/p; /^install_zip()/,/^}/p; /^fresh()/,/^}/p; /^login()/,/curl -s -c \$AJ -b \$AJ -o \/dev\/null -H "\$H" --data/p' $HERE/upgrade-acceptance.sh)"
PASS=0; FAIL=0
ok() { if [ "$2" = "$3" ]; then PASS=$((PASS+1)); echo "PASS $1"; else FAIL=$((FAIL+1)); echo "FAIL $1 (got '$2', want '$3')"; fi; }
cd /var/www/site
[ -n "$1" ] && { fresh "$1"; }
bash "$HERE/live-setup.sh" >/dev/null 2>&1
login
UID1=$($W user get admin --field=ID 2>/dev/null)
page(){ curl -s -b $AJ -H "$H" "http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=$1${2:+&$2}"; }
panel(){ python3 -c '
import sys,re
h=sys.stdin.read()
m=re.search(r"<section class=\"casnb-attention[^\"]*\".*?</section>",h,re.S)
print(m.group(0) if m else "")'; }
clean(){ $W eval '$s=get_option("casnb_state"); unset($s["door_used"],$s["credit_moved"]); update_option("casnb_state",$s); Casnb\Settings::update(array("attribution_mode"=>"footer"));' >/dev/null 2>&1; $W eval "delete_transient('casnb_lockout_notice_$UID1'); update_user_meta($UID1,'casnb_notices_read',wp_list_pluck(Casnb\Notices::all(),'id'));" >/dev/null 2>&1; rm -f wp-content/advanced-cache.php; }
# --- 1. Nothing to say: no panel ---------------------------------------------------------
clean
P=$(page rules | panel); NI=$(echo "$P" | grep -o '<div class="notice inline casnb-att-item' | wc -l)
# Only lasting notices of this test site may be left (its data folder is in the public folder).
ok "N1 few notices: no panel when there is none, else no folding" "$( [ "$NI" -eq 0 ] && echo -n "$P" | wc -c || echo "$P" | grep -c 'casnb-att-more')" 0
# --- 2. Six notices: one error, four warnings, one message --------------------------------
$W eval '$s=get_option("casnb_state"); $s["door_used"]=array("time"=>time(),"ip"=>"1.0.1.1","pass"=>"ip"); $s["credit_moved"]=time(); update_option("casnb_state",$s); Casnb\Settings::update(array("attribution_mode"=>""));' >/dev/null 2>&1
$W eval "set_transient('casnb_lockout_notice_$UID1',array('Your own address 82.80.0.1 is always allowed.'),300); delete_user_meta($UID1,'casnb_notices_read');" >/dev/null 2>&1
touch wp-content/advanced-cache.php
$W eval "set_transient('casnb_flash_$UID1',array('msg'=>'Saved.','ok'=>true),300);" >/dev/null 2>&1
HTML=$(page overview casnb_msg=1); P=$(echo "$HTML" | panel)
ok "N2 one panel with every notice of the plugin" "$(echo "$HTML" | grep -o '<section class="casnb-attention' | wc -l)" 1
ok "N3 the panel says how many things need attention, and the number is right" "$(echo "$P" | grep -oE '[0-9]+ things need your attention' | head -1 | cut -d' ' -f1)" "$(echo "$P" | grep -o '<div class="notice inline casnb-att-item' | wc -l)"
ok "N4 the developer message is inside the panel" "$(echo "$P" | grep -c 'new message from the plugin developer')" 1
ok "N5 an error makes the panel red" "$(echo "$P" | grep -c 'casnb-attention is-error')" 1
ok "N6 the error comes first" "$(echo "$P" | python3 -c '
import sys,re
h=sys.stdin.read()
items=re.findall(r"<div class=\"notice inline casnb-att-item (notice-[a-z]+)",h)
print(items[0] if items else "none")')" "notice-error"
ok "N7 every notice in the panel is inline (WordPress does not move it away)" "$(echo "$P" | grep -o '<div class="notice [^"]*"' | grep -vc 'notice inline casnb-att-item')" 0
ok "N8 the plugin name is not repeated in front of each message" "$(echo "$P" | grep -c 'Country &amp; ASN Block: the emergency')" 0
ok "N9 ...the message itself is there, with a capital letter" "$(echo "$P" | grep -c 'The emergency sign-in was used')" 1
ok "N10 the credit notice is visible (not folded) and has a title" "$(echo "$P" | python3 -c '
import sys
h=sys.stdin.read(); cut=h.find("casnb-att-more")
cut=len(h) if cut<0 else cut
print(int("Choose where to show the data credit." in h[:cut]))')" 1
NALL=$(echo "$P" | grep -o '<div class="notice inline casnb-att-item' | wc -l)
ok "N11 more than three: the rest is folded behind Show N more" "$(echo "$P" | grep -oE 'Show [0-9]+ more' | head -1)" "Show $((NALL-3)) more"
ok "N12 no notice of the plugin is left outside the panel" "$(echo "$HTML" | python3 -c '
import sys,re
h=sys.stdin.read()
h=re.sub(r"<section class=\"casnb-attention.*?</section>","",h,flags=re.S)
print(len(re.findall(r"emergency sign-in was used|Choose where to show the data credit|A page cache is active|protected your access",h)))')" 0
ok "N13 the result of the last action stays above the panel" "$(echo "$HTML" | python3 -c '
import sys
h=sys.stdin.read()
a=h.find("is-dismissible\"><p>"); b=h.find("<section class=\"casnb-attention")
print(int(0<=a<b))')" 1
ok "N14 the tabs follow the panel" "$(echo "$HTML" | python3 -c '
import sys
h=sys.stdin.read()
print(int(0<=h.find("casnb-attention")<h.find("nav-tab-wrapper casnb-tabs")))')" 1
# --- 3. Other screens keep normal WordPress notices ------------------------------------
D=$(curl -s -b $AJ -H "$H" "http://127.0.0.1/wp-admin/index.php")
ok "N15 dashboard: the emergency notice is a normal WordPress notice with the plugin name" "$(echo "$D" | grep -c '<div class="notice notice-error"><p><strong>Country &amp; ASN Block: the emergency sign-in was used')" 1
ok "N16 dashboard: no panel there" "$(echo "$D" | grep -c 'casnb-attention')" 0
clean
echo "RESULT: $PASS passed, $FAIL failed"
