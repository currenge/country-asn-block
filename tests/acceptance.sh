#!/bin/bash
# Hard acceptance tests against the installed release (WordPress 7.2, nginx -> Apache).
cd /var/www/site
W="wp --allow-root"
pass=0; fail=0
ok(){ if [ "$2" = "$3" ]; then echo "PASS  $1 ($2)"; pass=$((pass+1)); else echo "FAIL  $1 (got $2, want $3)"; fail=$((fail+1)); fi; }
code(){ curl -s -o /dev/null -w "%{http_code}" "$@"; }
en(){ $W eval 'echo Casnb\Settings::get("enabled") ? "on" : "off";'; }
# These checks are for scope "whole site"; the previous scope is restored at the end.
OLDSCOPE=$($W eval 'echo Casnb\Settings::get("scope");'); $W eval 'Casnb\Settings::update(array("scope"=>"all"));'
ok "A1 blocked country (CN) gets 403" "$(code -H 'X-Test-Client-IP: 1.0.1.1' http://127.0.0.1/)" 403
ok "A2 allowed country (GB) gets 200" "$(code -H 'X-Test-Client-IP: 81.2.69.142' http://127.0.0.1/)" 200
ok "A3 forged X-Forwarded-For from CN is ignored" "$(code -H 'X-Test-Client-IP: 1.0.1.1' -H 'X-Forwarded-For: 81.2.69.142' -H 'X-Real-IP-Fake: 81.2.69.142' http://127.0.0.1/)" 403
ok "A4 blocked ASN (Hetzner AS24940) gets 403" "$(code -H 'X-Test-Client-IP: 5.9.0.1' http://127.0.0.1/)" 403
ok "A5 certificate check from CN reaches the folder (404, not blocked)" "$(code -H 'X-Test-Client-IP: 1.0.1.1' http://127.0.0.1/.well-known/acme-challenge/abc)" 404
ok "A6 certificate path + rest_route from CN is blocked" "$(code -H 'X-Test-Client-IP: 1.0.1.1' 'http://127.0.0.1/.well-known/acme-challenge/x?rest_route=/wp/v2/users')" 403
ok "A7 POST to certificate path from CN is blocked" "$(code -X POST -H 'X-Test-Client-IP: 1.0.1.1' http://127.0.0.1/.well-known/acme-challenge/abc)" 403
ok "A8 fake login cookie does not let CN in" "$(code -H 'X-Test-Client-IP: 1.0.1.1' -b "wordpress_logged_in_$(php -r 'echo md5("http://site.test");')=admin|1|2|3" http://127.0.0.1/)" 403
# Pause.
$W eval 'Casnb\Settings::update_state(array("paused_until"=>time()+600));'
ok "A9 paused: CN gets 200" "$(code -H 'X-Test-Client-IP: 1.0.1.1' http://127.0.0.1/)" 200
$W eval 'Casnb\Settings::update_state(array("paused_until"=>0));'
ok "A10 resumed: CN gets 403 again" "$(code -H 'X-Test-Client-IP: 1.0.1.1' http://127.0.0.1/)" 403
# Emergency link (1.2.1): opening it or the old button without a code changes nothing
# (full checks in rescue-link-acceptance.sh).
URL=$($W eval 'echo Casnb\Rescue::generate();' | sed 's#https\?://[^/]*#http://127.0.0.1#')
TOK=${URL##*=}
curl -s -o /dev/null -I -H 'X-Test-Client-IP: 81.2.69.142' "$URL"
curl -s -o /dev/null -H 'X-Test-Client-IP: 81.2.69.142' "$URL"
ok "A11 emergency link opened by a scanner (HEAD+GET): blocking still on" "$(en)" on
curl -s -o /dev/null -H 'X-Test-Client-IP: 81.2.69.142' --data "casnb_rescue=$TOK&casnb_rescue_go=1" "$URL"
ok "A12 old one-click button without a code: blocking still on" "$(en)" on
ok "A13 and not paused" "$($W eval 'echo Casnb\Blocker::paused()?"paused":"no";')" no
$W eval 'Casnb\Settings::update_state(array("rescue"=>array()));'
ok "A14 blocking on" "$(en)" on
# Database files cannot be downloaded from the web.
DD=$($W eval 'echo Casnb\Installer::data_dir();')
REL=${DD#/var/www/site}
if [ "$REL" != "$DD" ]; then ok "A15 database file not downloadable" "$(code -H 'X-Test-Client-IP: 81.2.69.142' "http://127.0.0.1${REL}country.mmdb")" 403; else ok "A15 data folder outside the web root" outside outside; fi
# MaxMind 30-day rule: a 31-day-old MaxMind file is deleted.
$W eval '$st=Casnb\Settings::state(); copy(Casnb\Lookup::path("asn"), "/tmp/asn-backup.mmdb"); $st["db"]["asn"]["source"]="maxmind"; $st["db"]["asn"]["installed_at"]=time()-31*86400; $st["db"]["asn"]["checked"]=time()-31*86400; update_option("casnb_state",$st); Casnb\Settings::flush_cache(); Casnb\Database_Manager::enforce_maxmind_window(Casnb\Settings::all()); clearstatcache(); echo file_exists(Casnb\Lookup::path("asn")) ? "still there" : "deleted";' > /tmp/mm.out 2>&1
ok "A16 MaxMind file 31 days without update is deleted" "$(grep -o "deleted\|still there" /tmp/mm.out | tail -1)" deleted
$W eval 'copy("/tmp/asn-backup.mmdb", Casnb\Lookup::path("asn")); $st=Casnb\Settings::state(); $st["db"]["asn"]["source"]="dbip"; $st["db"]["asn"]["installed_at"]=time(); $st["db"]["asn"]["checked"]=time(); unset($st["maxmind_expired"]); update_option("casnb_state",$st);'
chown www-data:www-data "$DD"asn.mmdb
ok "A17 database restored, Hetzner blocked again" "$(code -H 'X-Test-Client-IP: 5.9.0.1' http://127.0.0.1/)" 403
# Report download cannot escape its folder.
ok "A18 report name with ../ is refused by the name pattern" "$($W eval 'echo preg_match(Casnb\Server_Check::REPORT_RE, "../server-blocks-2026-12-09_12-00.csv") ? "accepted" : "refused";')" refused
# Error log line.
: > wp-content/debug.log; code -H 'X-Test-Client-IP: 5.9.0.1' -H 'Referer: https://ref.example/' -A 'Agent, referer: fake' http://127.0.0.1/x >/dev/null
L=$(grep -c "Country & ASN Block: blocked 5.9.0.1 - reason: blocked network (ASN rule) - country DE (Germany) - network AS24940" wp-content/debug.log)
ok "A19 error log has one clear line with reason, country and ASN" "$L" 1
ok "A20 user agent / referer not written by the plugin" "$(grep -c 'fake\|ref.example' wp-content/debug.log)" 0
$W eval "Casnb\\Settings::update(array(\"scope\"=>\"$OLDSCOPE\"));"
echo "RESULT: $pass passed, $fail failed"
