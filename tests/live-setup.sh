#!/bin/bash
# Puts the test site into the state the live acceptance tests expect:
# blocking on (whole site), China blocked, Hetzner (AS24940) blocked, credit on
# the block page, no 10-minute trial, client address from X-Real-IP (nginx
# in front of Apache), full DB-IP databases installed from
# a data folder (default /home/claude/dl/data, see fetch-test-data.sh).
# Run it once after a fresh install of the release ZIP.
DATA="${1:-/home/claude/dl/data}"
# The sandbox can stop long-running services between sessions: start them if needed.
service apache2 status >/dev/null 2>&1 || service apache2 start >/dev/null 2>&1
service nginx status >/dev/null 2>&1 || service nginx start >/dev/null 2>&1
cd /var/www/site || exit 1
W="wp --allow-root"
for role in country asn; do
	T=$($W eval "echo Casnb\\Installer::data_dir().'tmp-setup-$role';")
	cp "$DATA/dbip-$role.mmdb" "$T" && chown www-data:www-data "$T"
	$W eval "echo Casnb\\Database_Manager::install_file('$T','$role','dbip','dbip-$role.mmdb'), PHP_EOL;"
done
$W eval 'Casnb\Settings::update(array("enabled"=>true,"scope"=>"all","country_mode"=>"block","countries"=>array("CN"),"blocked_asns"=>array(24940),"attribution_mode"=>"footer","trial_mode"=>false,"ip_header"=>"x_real_ip")); Casnb\Settings::update_state(array("trial"=>array(),"paused_until"=>0)); echo "settings set", PHP_EOL;'
chown -R www-data:www-data "$($W eval 'echo Casnb\Installer::data_dir();')"
echo "CN: $(curl -s -o /dev/null -w '%{http_code}' -H 'X-Test-Client-IP: 1.0.1.1' http://127.0.0.1/)  GB: $(curl -s -o /dev/null -w '%{http_code}' -H 'X-Test-Client-IP: 81.2.69.142' http://127.0.0.1/)  Hetzner: $(curl -s -o /dev/null -w '%{http_code}' -H 'X-Test-Client-IP: 5.9.0.1' http://127.0.0.1/)"
