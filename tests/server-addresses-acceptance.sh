#!/bin/bash
# 1.2.1 P-06: permanent, merge-only list of this server's addresses.
cd /var/www/site; W="wp --allow-root"; PASS=0; FAIL=0
ok(){ if [ "$2" = "$3" ]; then echo "PASS $1"; PASS=$((PASS+1)); else echo "FAIL $1 (got '$2', want '$3')"; FAIL=$((FAIL+1)); fi; }
$W eval 'Casnb\Protection::refresh_server_ips();' >/dev/null 2>&1
ok "S01 network interfaces are a source" "$($W eval '$n=0; foreach(Casnb\Protection::known_server_ips() as $r){ if(in_array("network interface",$r["sources"],true)) $n++; } echo $n>0?"yes":"no";')" yes
ok "S02 private and public, IPv4 kept with dates" "$($W eval '$k=Casnb\Protection::known_server_ips(); $r=reset($k); echo isset($r["first"],$r["last"],$r["sources"])?"yes":"no";')" yes
ok "S03 IPv6 interface addresses collected when present" "$($W eval '$v6=0; foreach(net_get_interfaces() as $i){ foreach((array)($i["unicast"]??array()) as $u){ if(strpos((string)($u["address"]??""),":")!==false) $v6++; } } $k=0; foreach(array_keys(Casnb\Protection::known_server_ips()) as $ip){ if(strpos($ip,":")!==false) $k++; } echo ($v6===0||$k>0)?"ok":"missing";')" ok
$W eval '$_SERVER["SERVER_ADDR"]="5.6.7.8"; Casnb\Settings::update_state(array("server_known_written"=>0)); Casnb\Protection::learn_request_address();'
ok "S04 request at a new server address: stored at once" "$($W eval 'echo isset(Casnb\Protection::known_server_ips()["5.6.7.8"])?"yes":"no";')" yes
$W eval '$_SERVER["SERVER_ADDR"]="5.6.7.9"; Casnb\Settings::update_state(array("server_known_written"=>0)); Casnb\Protection::learn_request_address();'
ok "S05 server move: old address A still kept" "$($W eval 'echo isset(Casnb\Protection::known_server_ips()["5.6.7.8"])?"yes":"no";')" yes
ok "S06 server move: new address B added" "$($W eval 'echo isset(Casnb\Protection::known_server_ips()["5.6.7.9"])?"yes":"no";')" yes
$W eval '$_SERVER["SERVER_ADDR"]="5.6.7.10"; Casnb\Protection::learn_request_address();'
ok "S07 writes at most once per 10 minutes (new address still allowed for this request)" "$($W eval '$_SERVER["SERVER_ADDR"]="5.6.7.10"; echo (isset(Casnb\Protection::known_server_ips()["5.6.7.10"])?"stored":"not-stored")."/".(in_array("5.6.7.10",Casnb\Protection::server_ips(),true)?"allowed":"no");')" "not-stored/allowed"
$W eval 'Casnb\Protection::refresh_server_ips();' >/dev/null 2>&1
ok "S08 a full refresh never removes A or B" "$($W eval '$k=Casnb\Protection::known_server_ips(); echo (isset($k["5.6.7.8"])&&isset($k["5.6.7.9"]))?"kept":"lost";')" kept
ok "S09 allowed even with the old switch off in the database" "$($W eval '$s=Casnb\Settings::all(); $s["auto_whitelist_server"]=false; $a=Casnb\Protection::allowed_cidrs($s); echo ($a["5.6.7.8/32"]??"")==="server"?"allowed":"no";')" allowed
ok "S10 a blocked range over the server address does not block it" "$($W eval '$s=Casnb\Settings::all(); $s["blocked_cidrs"]=array("5.6.0.0/16"); echo Casnb\Blocker::decide("5.6.7.8",$s)["action"];')" allow
AJ=$(mktemp); curl -s -c $AJ -b $AJ -o /dev/null -H 'X-Test-Client-IP: 82.80.0.1' http://127.0.0.1/wp-login.php; curl -s -c $AJ -b $AJ -o /dev/null -H 'X-Test-Client-IP: 82.80.0.1' --data 'log=admin&pwd=admin&wp-submit=Log+In&testcookie=1' http://127.0.0.1/wp-login.php
PG=$(curl -s -b $AJ -H 'X-Test-Client-IP: 82.80.0.1' 'http://127.0.0.1/wp-admin/admin.php?page=country-asn-block&tab=safety')
ok "S11 no switch to turn the protection off" "$(echo "$PG" | grep -c 'name="auto_whitelist_server"')" 0
ok "S12 read-only table with the addresses" "$(echo "$PG" | grep -q "<code dir=\"ltr\">5.6.7.8</code>" && echo yes)" yes
$W eval '$s=Casnb\Settings::state(); Casnb\Settings::update_state(array("version"=>"1.1.0","server_ips_checked"=>1));'
$W eval 'Casnb\Installer::maybe_upgrade();' >/dev/null 2>&1
ok "S13 a version update re-collects at once (no wait for the daily job)" "$($W eval 'echo (int)Casnb\Settings::state()["server_ips_checked"]>time()-120?"yes":"no";')" yes
ok "S14 wp casnb status lists the server addresses" "$($W casnb status 2>/dev/null | grep -c '5.6.7.8')" 1
PG=$(curl -s -b $AJ -H 'X-Test-Client-IP: 127.0.0.1' 'http://127.0.0.1/wp-admin/')
ok "S15 red warning when the admin is detected as the server's own address" "$(echo "$PG" | grep -c '[Nn]othing is really blocked')" 1
# restore the state (keep test addresses out)
$W eval '$k=Casnb\Protection::known_server_ips(); foreach(array("5.6.7.8","5.6.7.9","5.6.7.10") as $x){unset($k[$x]);} Casnb\Settings::update_state(array("server_known_ips"=>$k,"server_ips"=>array_keys($k),"version"=>CASNB_VERSION));'
echo "RESULT: $PASS passed, $FAIL failed"
