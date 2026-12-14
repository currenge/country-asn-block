#!/bin/bash
# 1.2.1 P-11: wp-cron.php from blocked visitors, uninstall leftovers, no server path in errors.
cd /var/www/site; W="wp --allow-root"; PASS=0; FAIL=0
ok(){ if [ "$2" = "$3" ]; then echo "PASS $1"; PASS=$((PASS+1)); else echo "FAIL $1 (got '$2', want '$3')"; FAIL=$((FAIL+1)); fi; }
code(){ curl -s -o /dev/null -w '%{http_code}' "$@"; }
OLDSCOPE=$($W eval 'echo Casnb\Settings::get("scope");'); $W eval 'Casnb\Settings::update(array("scope"=>"all"));'
ok "C01 wp-cron.php from a blocked country (CN): 403 (was 200)" "$(code -H 'X-Test-Client-IP: 1.0.1.1' http://127.0.0.1/wp-cron.php)" 403
ok "C02 wp-cron.php with a made-up lock value from CN: 403" "$(code -H 'X-Test-Client-IP: 1.0.1.1' 'http://127.0.0.1/wp-cron.php?doing_wp_cron=123.456')" 403
LOCK=$($W eval '$l=sprintf("%.22F",microtime(true)); set_transient("doing_cron",$l); echo $l;')
ok "C03 WordPress's own loopback call (carries the lock it set) is never blocked" "$(code -H 'X-Test-Client-IP: 1.0.1.1' "http://127.0.0.1/wp-cron.php?doing_wp_cron=$LOCK")" 200
SIP=$($W eval '$k=array_keys(Casnb\Protection::known_server_ips()); foreach($k as $ip){ if(!Casnb\Ip_Utils::is_non_public($ip)&&strpos($ip,":")===false){ echo $ip; break; } }')
if [ -n "$SIP" ]; then ok "C04 wp-cron.php from this server's own public address: allowed" "$(code -H "X-Test-Client-IP: $SIP" http://127.0.0.1/wp-cron.php)" 200; else ok "C04 (no public server IPv4 on this machine: skipped)" skip skip; fi
ok "C05 wp-cron.php from an allowed country (GB): 200" "$(code -H 'X-Test-Client-IP: 81.2.69.142' http://127.0.0.1/wp-cron.php)" 200
ok "C06 system cron / WP-CLI still runs" "$($W cron event run --due-now >/dev/null 2>&1 && echo ok)" ok
$W eval "Casnb\\Settings::update(array(\"scope\"=>\"$OLDSCOPE\"));"
# F-15: a damaged upload names no server path.
MSG=$($W eval 'file_put_contents("/tmp/bad.mmdb",random_bytes(60000)); $t=Casnb\Installer::data_dir()."tmp-upload-test1"; copy("/tmp/bad.mmdb",$t); echo Casnb\Database_Manager::install_file($t,"auto","custom","bad.mmdb");')
ok "C07 error for a damaged file has no server path" "$(echo "$MSG" | grep -c '/var/\|/home/\|/tmp/\|wp-content')" 0
echo "     message: $MSG"
# F-12: uninstall removes user meta and the short-lived records too.
DD=$($W eval 'echo Casnb\Installer::data_dir();'); rm -rf /tmp/casnb-dd-bak && cp -a "$DD" /tmp/casnb-dd-bak
$W eval 'foreach(array("casnb_settings","casnb_state","casnb_cf_ranges","casnb_countries","casnb_notices","casnb_server_check","casnb_added","casnb_door") as $o){ $b[$o]=get_option($o,null); } file_put_contents("/tmp/casnb-opt-bak", serialize($b));'
$W eval 'update_user_meta(1,"casnb_notices_seen",array("y")); update_user_meta(1,"casnb_notices_read",array("x")); set_transient("casnb_up_abc",1,600); set_transient("casnb_lockout_notice_1",array("m"),300); set_transient("casnb_flash_1",array("msg"=>"x"),300);'
$W eval 'define("WP_UNINSTALL_PLUGIN","country-asn-block/country-asn-block.php"); include WP_PLUGIN_DIR."/country-asn-block/uninstall.php";'
ok "C08 uninstall removes casnb_notices_read user meta" "$($W eval 'echo get_user_meta(1,"casnb_notices_read",true)?"left":"gone";')" gone
ok "C08b uninstall removes the older casnb_notices_seen user meta (QA t16)" "$($W eval 'echo get_user_meta(1,"casnb_notices_seen",true)?"left":"gone";')" gone
ok "C09 uninstall removes casnb_up_* / casnb_lockout_notice_* / casnb_flash_* records" "$($W eval 'global $wpdb; echo (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE \"%transient%casnb_%\"");')" 0
ok "C10 uninstall removes the plugin options" "$($W eval 'global $wpdb; echo (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE \"casnb\\_%\"");')" 0
# restore the test site
$W eval '$b=unserialize(file_get_contents("/tmp/casnb-opt-bak")); foreach($b as $o=>$v){ if(null!==$v){ update_option($o,$v); } }'
mkdir -p "$DD" && cp -a /tmp/casnb-dd-bak/. "$DD" && chown -R www-data:www-data "$DD"
ok "C11 test site restored (blocking on, CN 403 on login)" "$(code -H 'X-Test-Client-IP: 1.0.1.1' http://127.0.0.1/wp-login.php)" 403
echo "RESULT: $PASS passed, $FAIL failed"
