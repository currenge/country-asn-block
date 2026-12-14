#!/bin/bash
# 1.2.1 P-03: "login only" covers a login page moved by a login-hiding plugin.
# Needs the test mu-plugin zz-hide-login-sim.php (serves wp-login.php at /my-secret-login/).
cd /var/www/site; W="wp --allow-root"; PASS=0; FAIL=0
ok(){ if [ "$2" = "$3" ]; then echo "PASS $1"; PASS=$((PASS+1)); else echo "FAIL $1 (got '$2', want '$3')"; FAIL=$((FAIL+1)); fi; }
code(){ curl -s -o /dev/null -w '%{http_code}' "$@"; }
OLD=$($W eval 'echo Casnb\Settings::get("scope");')
$W option update zz_hide_login 1 >/dev/null
$W eval '$s=Casnb\Settings::all(); $s["scope"]="login"; update_option("casnb_settings",$s);'
CN='X-Test-Client-IP: 1.0.1.1'; US='X-Test-Client-IP: 8.8.8.8'; U=http://127.0.0.1/my-secret-login/
ok "L01 login only, moved login page: China GET 403" "$(code -H "$CN" $U)" 403
ok "L02 China GET: no login form" "$(curl -s -H "$CN" $U | grep -c 'name=\"pwd\"')" 0
ok "L03 China POST password: 403" "$(code -H "$CN" --data 'log=admin&pwd=wrong' $U)" 403
ok "L04 China POST: WordPress did not check the password" "$(curl -s -H "$CN" --data 'log=admin&pwd=wrong' $U | grep -c 'login_error\|incorrect')" 0
ok "L05 USA GET moved login page: 200" "$(code -H "$US" $U)" 200
ok "L06 USA sees the form" "$(curl -s -H "$US" $U | grep -c 'name=\"pwd\"')" 1
ok "L07 login only: China still reads the site" "$(code -H "$CN" http://127.0.0.1/)" 200
ok "L08 wp-login.php itself: China 403" "$(code -H "$CN" http://127.0.0.1/wp-login.php)" 403
ok "L09 block page is the plugin's, and shows no reference (2.0.2)" "$(curl -s -H "$CN" $U | grep -c 'Access blocked')|$(curl -s -H "$CN" $U | grep -c 'CAB-')" "1|0"
$W eval 'Casnb\Settings::update_state(array("paused_until"=>time()+600));'
ok "L10 paused: China gets the moved login page" "$(code -H "$CN" $U)" 200
$W eval 'Casnb\Settings::update_state(array("paused_until"=>0));'
$W eval '$s=Casnb\Settings::all(); $s["scope"]="all"; update_option("casnb_settings",$s);'
ok "L11 whole site: moved login page 403 for China (as before)" "$(code -H "$CN" $U)" 403
ok "L12 whole site: USA 200" "$(code -H "$US" $U)" 200
$W eval "\$s=Casnb\\Settings::all(); \$s['scope']='$OLD'; update_option('casnb_settings',\$s);"
$W option delete zz_hide_login >/dev/null
echo "RESULT: $PASS passed, $FAIL failed"
