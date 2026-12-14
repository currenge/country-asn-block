#!/bin/bash
# 1.2.2: two bundled starter databases (DB-IP Lite country and DB-IP Lite ASN, both full IPv4+IPv6 files): live tests.
cd /var/www/site; W="wp --allow-root"; PASS=0; FAIL=0
ok(){ if [ "$2" = "$3" ]; then echo "PASS $1"; PASS=$((PASS+1)); else echo "FAIL $1 (got '$2', want '$3')"; FAIL=$((FAIL+1)); fi; }
code(){ curl -s -o /dev/null -w '%{http_code}' "$@"; }
SD=wp-content/plugins/country-asn-block/data/starter
PC=$SD/dbip-country-lite-2026-12.mmdb; PA=$SD/dbip-asn-lite-2026-12.mmdb
SC=83d74f5ddede7aa8a842e4025318f5428e06db969593a9210b92c80b17c09c1d; SA=c9d3c3f57a9dc394e754094f5ff8d596857066efd4a5a862afe817bc97b98f66
D=$($W eval 'echo dirname(Casnb\Lookup::path("asn"));'); H=$(mktemp -d)
OLDSCOPE=$($W eval 'echo Casnb\Settings::get("scope");'); $W eval 'Casnb\Settings::update(array("scope"=>"all"));'
ok "S1 both starter files are in the plugin" "$([ -s $PC ] && [ -s $PA ] && echo yes)" yes
ok "S2 country starter: the owner's file, MD5 as published by DB-IP" "$(md5sum $PC | cut -c1-32)" 7e1ded689363cdb717d68a6fa678accb
ok "S3 country starter sha256 matches README" "$(sha256sum $PC | cut -c1-64)" $SC
ok "S4a ASN starter: the owner's file, MD5 as published by DB-IP" "$(md5sum $PA | cut -c1-32)" 983d8fd3a2f05b0fb691fd7a08c5426a
ok "S4 ASN starter sha256 matches README" "$(sha256sum $PA | cut -c1-64)" $SA
EXTRA=$($W eval 'echo json_encode(Casnb\Settings::get("extra_sources"));')
$W eval '$s=Casnb\Settings::all(); $s["extra_sources"]=array(); update_option("casnb_settings",$s);'
mv $D/*.mmdb $H/ 2>/dev/null
ok "S5 nothing downloaded: both starters in use" "$($W eval 'echo (Casnb\Lookup::using_starter("country")&&Casnb\Lookup::using_starter("asn"))?"yes":"no";')" yes
ok "S6 IPv4 country (1.0.1.1 = CN)" "$($W eval 'echo Casnb\Lookup::ip("1.0.1.1")["country"];')" CN
ok "S7 IPv6 country (Google Frankfurt = DE)" "$($W eval 'echo Casnb\Lookup::ip("2a00:1450:4001::1")["country"];')" DE
ok "S8 IPv4 network from the ASN starter (5.9.0.1 = AS24940)" "$($W eval 'echo Casnb\Lookup::ip("5.9.0.1")["asn"];')" 24940
ok "S9 IPv6 network from the ASN starter (2a01:4f8::1 = Hetzner AS24940, QA 1.2.1 N-03)" "$($W eval 'echo (int)(Casnb\Lookup::ip("2a01:4f8::1")["asn"]??0);')" 24940
ok "S9b IPv6 Hetzner blocked by the network rule with starters only" "$(code -H 'X-Test-Client-IP: 2a01:4f8::1' http://127.0.0.1/)" 403
ok "S10 has_asn() true with the starter" "$($W eval 'echo Casnb\Lookup::has_asn()?"yes":"no";')" yes
ok "S11 blocked country blocked with starters only" "$(code -H 'X-Test-Client-IP: 1.0.1.1' http://127.0.0.1/)" 403
ok "S12 blocked network (Hetzner AS24940) blocked with starters only" "$(code -H 'X-Test-Client-IP: 5.9.0.1' http://127.0.0.1/)" 403
ok "S13 allowed country passes" "$(code -H 'X-Test-Client-IP: 81.2.69.142' http://127.0.0.1/)" 200
ok "S14 no credit on the block page (2.0.2: only 'blocked')" "$(curl -s -H 'X-Test-Client-IP: 1.0.1.1' http://127.0.0.1/ | grep -c 'IP Geolocation by DB-IP')" 0
ok "S14b the DB-IP credit is in the footer of a normal page (credit: footer)" "$(curl -s -H 'X-Test-Client-IP: 81.2.69.142' http://127.0.0.1/ | grep -c 'IP Geolocation by DB-IP')" 1
ok "S15 a download installs into the data folder, never the plugin" "$($W eval 'echo strpos(Casnb\Lookup::path("country"),"/plugins/")===false?"data":"plugin";')" data
mv $H/*.mmdb $D/
$W eval "\$s=Casnb\\Settings::all(); \$s['extra_sources']=json_decode('$EXTRA',true); update_option('casnb_settings',\$s);"
ok "S16 after download: starters no longer used" "$($W eval 'echo (Casnb\Lookup::using_starter("country")||Casnb\Lookup::using_starter("asn"))?"yes":"no";')" no
ok "S17 starter files never changed" "$(sha256sum $PC $PA | cut -c1-64 | tr '\n' ' ')" "$SC $SA "
$W eval "Casnb\\Settings::update(array(\"scope\"=>\"$OLDSCOPE\"));"
echo "RESULT: $PASS passed, $FAIL failed"
