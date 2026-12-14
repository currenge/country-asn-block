<?php
/**
 * Server check: read-only questions to the server, answered by the owner.
 *
 * WordPress (PHP) cannot see the server's firewall, other web servers or
 * their configuration, and it must never run shell commands itself. So the
 * plugin asks the owner to run ONE command line over SSH, paste the answer
 * back, and then explains in plain words what it found and what it changes:
 *
 *  Step 1  "Read the server": one line, read only. Lists the operating
 *          system, web servers, firewall tools and services, nginx/Apache
 *          proxy settings and the site folders. The plugin parses the answer
 *          (key=value lines between two markers) and:
 *           - suggests (one click) the right IP-detection setting,
 *           - compares nginx's Cloudflare list with Cloudflare's current list,
 *           - names other firewalls that can conflict and what to check,
 *           - recommends the firewall backend for server-level blocking,
 *           - works out where the existing-blocks report is saved: ONE LEVEL
 *             ABOVE the site's public folder, which visitors cannot open.
 *  Step 2  Optional "Existing blocks report": a longer read-only line that
 *          collects every block it can find (nftables, iptables incl.
 *          legacy, ipset, ufw, firewalld, CSF, fail2ban, Imunify360, Plesk,
 *          blackhole routes, hosts.deny, nginx, Apache, .htaccess, XDP) and
 *          saves it as one CSV file named with date, hour and minute. The
 *          plugin offers that file for download when PHP may read it.
 *
 * The commands are shown in full (readable) and as one line for copying.
 * Nothing runs unless the owner runs it. No answer ever leaves the site.
 *
 * Stored in the option casnb_server_check (not autoloaded):
 *   facts    parsed answer of step 1 (key => list of values)
 *   time     when it was pasted
 *   advice   computed advice (see analyse())
 *   paths    report folder table
 *
 * @package Casnb
 */

namespace Casnb;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Server check.
 */
final class Server_Check {

	/** Option name. */
	const OPTION = 'casnb_server_check';

	/** Report file name pattern (date, hour and minute make it unique). */
	const REPORT_RE = '/^server-blocks-\d{4}-\d{2}-\d{2}_\d{2}-\d{2}\.csv$/';

	/**
	 * Step 1 script (read only). __DOCROOT__ is replaced before display.
	 */
	const STEP1 = <<<'SH'
#!/bin/bash
# Country & ASN Block - server check, step 1. READ ONLY: changes nothing.
echo "=== CASNB CHECK 1 BEGIN ==="
. /etc/os-release 2>/dev/null; echo "os=${PRETTY_NAME:-unknown}"
echo "kernel=$(uname -r)"
echo "runner=$(id -un)"
for b in nginx apache2 httpd php nft iptables iptables-legacy ip6tables ipset ufw firewall-cmd csf fail2ban-client imunify360-agent plesk cloudflared; do p=$(command -v "$b" 2>/dev/null); echo "bin.$b=${p:-no}"; done
command -v nginx >/dev/null 2>&1 && echo "nginx.version=$(nginx -v 2>&1 | sed 's#.*/##')"
command -v apache2 >/dev/null 2>&1 && echo "apache.version=$(apache2 -v 2>/dev/null | head -1 | sed 's#.*/##')"
command -v php >/dev/null 2>&1 && echo "php.cli=$(php -r 'echo PHP_VERSION;' 2>/dev/null)"
for s in nginx apache2 httpd ufw firewalld csf lfd fail2ban nftables netfilter-persistent imunify360 psa sw-cp-server cloudflared; do echo "svc.$s=$(systemctl is-active "$s" 2>/dev/null | head -1)"; done
command -v iptables >/dev/null 2>&1 && echo "iptables.mode=$(iptables -V 2>/dev/null)"
command -v nft >/dev/null 2>&1 && nft list tables 2>/dev/null | sed 's/^/nft.table=/'
command -v ipset >/dev/null 2>&1 && ipset list -n 2>/dev/null | sed 's/^/ipset.set=/'
ss -ltnH 2>/dev/null | awk '{print "listen="$4}' | sort -u | head -40
command -v nginx >/dev/null 2>&1 && nginx -T 2>/dev/null | grep -E '^[[:space:]]*(real_ip_header|set_real_ip_from|real_ip_recursive|proxy_set_header[[:space:]]+X-(Real-IP|Forwarded-For)|root[[:space:]]|include[[:space:]]+[^;]*casnb)' | sed -E 's/^[[:space:]]+//; s/^/nginx.conf=/' | sort -u | head -300
grep -RhsE '^[[:space:]]*(RemoteIPHeader|RemoteIPTrustedProxy|RemoteIPInternalProxy|DocumentRoot)[[:space:]]' /etc/apache2 /etc/httpd 2>/dev/null | sed -E 's/^[[:space:]]+//; s/^/apache.conf=/' | sort -u | head -100
D='__DOCROOT__'; P=$(dirname "$D"); echo "site.docroot=$D"; echo "site.parent=$P"
stat -c 'site.parent_stat=%U:%G %a' "$P" 2>/dev/null
echo "web.user=$(ps -eo user=,comm= 2>/dev/null | awk '$2 ~ /(php-fpm|apache2|httpd|lsphp)/ && $1 != "root" {print $1; exit}')"
echo "=== CASNB CHECK 1 END ==="
SH;

	/**
	 * Step 2 script: existing blocks report. __DIR__X__, __WEBUSER__ and
	 * __DOCROOT__ are replaced before display. Read only, except that it
	 * creates the report folder and writes one CSV file into it.
	 */
	const STEP2 = <<<'SH'
#!/bin/bash
# Country & ASN Block - existing blocks report. Reads the firewall and web
# server configuration and writes ONE CSV file. Changes no rule.
OUT='__DIRX__'; WU='__WEBUSER__'; DOC='__DOCROOT__'
TS=$(date +%Y-%m-%d_%H-%M); F="$OUT/server-blocks-$TS.csv"
# Safety: never follow a link and never write into a folder root does not own.
if [ -L "$OUT" ]; then echo "Refusing: $OUT is a symbolic link." >&2; exit 1; fi
if [ -e "$OUT" ] && [ "$(stat -c %U "$OUT")" != root ]; then echo "Refusing: $OUT is not owned by root." >&2; exit 1; fi
[ -d "$OUT" ] || install -d -o root -g "$WU" -m 0750 "$OUT" || exit 1
cd "$OUT" || exit 1
if [ "$(stat -c %U .)" != root ] || [ -L "$OUT" ]; then echo "Refusing: $OUT changed while checking." >&2; exit 1; fi
TMP=$(mktemp ./.report.XXXXXX) || exit 1
q(){ printf '%s' "$1" | tr -d '\r' | tr '\n\t' '  ' | sed -e 's/"/""/g' -e "s/^\([=+@-]\)/'\1/"; }
row(){ printf '"%s","%s","%s","%s","%s"\n' "$(q "$1")" "$(q "$2")" "$(q "$3")" "$(q "$4")" "$(q "$5")"; }
{
echo '"source","where","action","address_or_rule","details"'
row "report" "$(hostname)" "info" "created $(date -u '+%F %T') UTC" "Best effort: this list may be incomplete. Cloud or hosting firewalls outside this server cannot be seen from here."
if command -v nft >/dev/null 2>&1; then
 nft list ruleset 2>/dev/null | awk '/^table /{t=$2" "$3} /^[[:space:]]*chain /{c=$2} /[[:space:]](drop|reject)([[:space:]]|$)/{gsub(/^[[:space:]]+/,"");print t" / "c"\t"$0}' | while IFS=$'\t' read -r w r; do row nftables "$w" "$(printf '%s' "$r" | grep -oE 'drop|reject' | head -1)" "$r" ""; done
 nft list sets 2>/dev/null | awk '/^table /{t=$2" "$3} /^[[:space:]]*set /{s=$2} /elements = /{n=gsub(/,/,",")+1; print t"\t"s"\t"n}' | while IFS=$'\t' read -r t s n; do row nftables-set "$t" "set" "$s" "about $n entries"; done
fi
for T in iptables-save ip6tables-save iptables-legacy-save ip6tables-legacy-save; do
 command -v "$T" >/dev/null 2>&1 || continue
 "$T" 2>/dev/null | awk -v T="$T" '/^\*/{tb=substr($0,2)} /-j (DROP|REJECT|TARPIT)/{print T" "tb"\t"$0}' | while IFS=$'\t' read -r w r; do row iptables "$w" "$(printf '%s' "$r" | grep -oE 'DROP|REJECT|TARPIT' | head -1)" "$r" ""; done
done
if command -v ipset >/dev/null 2>&1; then
 for s in $(ipset list -n 2>/dev/null); do n=$(ipset list "$s" 2>/dev/null | awk '/^Members:/{m=1;next} m&&NF{c++} END{print c+0}'); row ipset "$s" "set" "$s" "$n entries (used by a DROP rule above if it appears there)"; if [ "$n" -le 2000 ]; then ipset list "$s" 2>/dev/null | awk '/^Members:/{m=1;next} m&&NF{print $1}' | while read -r ip; do row ipset "$s" "member" "$ip" ""; done; fi; done
fi
command -v ufw >/dev/null 2>&1 && ufw status 2>/dev/null | grep -E 'DENY|REJECT|LIMIT' | while read -r r; do row ufw "ufw" "$(printf '%s' "$r" | grep -oE 'DENY|REJECT|LIMIT' | head -1)" "$r" ""; done
if command -v firewall-cmd >/dev/null 2>&1; then
 firewall-cmd --list-all-zones 2>/dev/null | awk '/^[a-z]/{z=$1} /rule .*(drop|reject)/{gsub(/^[[:space:]]+/,"");print z"\t"$0}' | while IFS=$'\t' read -r z r; do row firewalld "$z" "rich rule" "$r" ""; done
 for z in drop block; do firewall-cmd --zone=$z --list-sources 2>/dev/null | tr ' ' '\n' | grep . | while read -r ip; do row firewalld "zone $z" "drop" "$ip" ""; done; done
fi
for f in /etc/csf/csf.deny /etc/csf/csf.tempban; do [ -r "$f" ] && grep -vE '^[[:space:]]*(#|$)' "$f" | while read -r r; do row csf "$f" "deny" "$(printf '%s' "$r" | awk '{print $1}' | cut -d'|' -f1)" "$r"; done; done
if command -v fail2ban-client >/dev/null 2>&1; then
 for j in $(fail2ban-client status 2>/dev/null | sed -n 's/.*Jail list:[[:space:]]*//p' | tr ',' ' '); do fail2ban-client status "$j" 2>/dev/null | sed -n 's/.*Banned IP list:[[:space:]]*//p' | tr ' ' '\n' | grep . | while read -r ip; do row fail2ban "jail $j" "ban" "$ip" ""; done; done
fi
command -v imunify360-agent >/dev/null 2>&1 && imunify360-agent blacklist ip list 2>/dev/null | awk 'NR>1{print $1}' | while read -r ip; do row imunify360 "blacklist" "deny" "$ip" ""; done
command -v plesk >/dev/null 2>&1 && plesk bin ip_ban --banned 2>/dev/null | while read -r r; do row plesk "ip_ban" "ban" "$r" ""; done
for v in 4 6; do ip -$v route show table all 2>/dev/null | grep -E '^(blackhole|unreachable|prohibit)' | while read -r r; do row route "IPv$v routing" "$(printf '%s' "$r" | awk '{print $1}')" "$(printf '%s' "$r" | awk '{print $2}')" "$r"; done; done
ip rule show 2>/dev/null | grep -E 'blackhole|prohibit|unreachable' | while read -r r; do row "ip rule" "policy routing" "deny" "$r" ""; done
[ -r /etc/hosts.deny ] && grep -vE '^[[:space:]]*(#|$)' /etc/hosts.deny | while read -r r; do row hosts.deny "/etc/hosts.deny" "deny" "$r" ""; done
command -v nginx >/dev/null 2>&1 && nginx -T 2>/dev/null | grep -E '^[[:space:]]*(deny[[:space:]]|return[[:space:]]+444|geo[[:space:]]|include[[:space:]]+[^;]*casnb)' | sed -E 's/^[[:space:]]+//' | sort | uniq -c | while read -r n r; do row nginx "nginx -T" "deny" "$r" "$n time(s)"; done
grep -RnsE '^[[:space:]]*(Require[[:space:]]+not[[:space:]]+ip|Deny[[:space:]]+from)' /etc/apache2 /etc/httpd 2>/dev/null | head -2000 | while IFS= read -r r; do row apache "${r%%:*}" "deny" "${r#*:}" ""; done
[ -d "$DOC" ] && find "$DOC" -maxdepth 3 -name .htaccess 2>/dev/null | while read -r h; do grep -nsE '^[[:space:]]*(Require[[:space:]]+not[[:space:]]+ip|Deny[[:space:]]+from|RewriteCond[[:space:]]+%\{REMOTE_ADDR\})' "$h" | while IFS= read -r r; do row .htaccess "$h" "deny" "${r#*:}" ""; done; done
ip -d link show 2>/dev/null | grep -qi 'prog/xdp' && row xdp "network card" "unknown" "an XDP program is attached" "XDP can drop traffic before any firewall; check with: ip -d link show"
} > "$TMP"
chgrp "$WU" "$TMP" 2>/dev/null; chmod 0640 "$TMP"; mv -T "$TMP" "server-blocks-$TS.csv"
echo "Report written: $F ($(( $(wc -l < "$F") - 1 )) rows). It may be incomplete."
SH;

	/**
	 * Stored data.
	 *
	 * @return array<string,mixed>
	 */
	public static function data() {
		$o = get_option( self::OPTION, array() );
		return is_array( $o ) ? $o : array();
	}

	/**
	 * Site public folder (document root) as PHP sees it.
	 *
	 * @return string
	 */
	public static function docroot() {
		$doc  = isset( $_SERVER['DOCUMENT_ROOT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['DOCUMENT_ROOT'] ) ) : '';
		$real = '' !== $doc ? realpath( $doc ) : false;
		return untrailingslashit( false !== $real ? $real : ABSPATH );
	}

	/**
	 * The report folder table: docroot, one level above, report folder,
	 * whether it is safe (not inside any public web root seen in step 1).
	 *
	 * @param array<string,string[]> $facts Parsed facts (may be empty).
	 * @return array<string,string>
	 */
	public static function paths( array $facts = array() ) {
		// The pasted answer is not trusted for paths that root will write to:
		// only PHP's own view of the document root is used (security review #3).
		unset( $facts['site.docroot'] );
		$doc = self::docroot();
		if ( ! preg_match( '#^/[A-Za-z0-9._/-]*$#', $doc ) || false !== strpos( $doc, '..' ) ) {
			$doc = '/var/www/html';
		}
		$parent = dirname( $doc );
		$dir    = untrailingslashit( $parent ) . '/casnb-reports';
		$roots  = array( $doc );
		foreach ( array_merge( $facts['nginx.conf'] ?? array(), $facts['apache.conf'] ?? array() ) as $line ) {
			if ( preg_match( '/^(?:root|DocumentRoot)\s+"?([^";\s]+)/', $line, $m ) ) {
				$roots[] = untrailingslashit( $m[1] );
			}
		}
		$safe = '/' !== $parent && '' !== $parent;
		$why  = '';
		foreach ( array_unique( $roots ) as $root ) {
			if ( '' !== $root && ( $dir === $root || 0 === strpos( $dir . '/', $root . '/' ) ) ) {
				$safe = false;
				$why  = $root;
			}
		}
		if ( ! $safe ) {
			$dir = '/var/lib/casnb-reports';
		}
		$web = ! empty( $facts['web.user'][0] ) ? $facts['web.user'][0] : 'www-data';
		return array(
			'docroot' => $doc,
			'parent'  => $parent,
			'dir'     => $dir,
			'safe'    => $safe ? 'yes' : 'no',
			'why'     => $why,
			'webuser' => preg_match( '/^[a-z_][a-z0-9_.-]{0,31}$/i', $web ) ? $web : 'www-data',
		);
	}

	/**
	 * A script with its placeholders filled in.
	 *
	 * @param string $which 'step1' or 'step2'.
	 * @return string
	 */
	public static function script( $which ) {
		$p = self::paths( self::data()['facts'] ?? array() );
		$q = static function ( $v ) {
			// Values go inside single quotes in the script.
			return str_replace( "'", '', (string) $v );
		};
		if ( 'step1' === $which ) {
			return str_replace( '__DOCROOT__', $q( $p['docroot'] ), self::STEP1 );
		}
		return str_replace( array( '__DIRX__', '__WEBUSER__', '__DOCROOT__' ), array( $q( $p['dir'] ), $q( $p['webuser'] ), $q( $p['docroot'] ) ), self::STEP2 );
	}

	/**
	 * The text to copy into the server's terminal: the readable script itself,
	 * run with sudo through a quoted here-document (QA 1.2.1: no encoded
	 * commands; what you paste is exactly what you can read).
	 *
	 * @param string $which 'step1' or 'step2'.
	 * @return string
	 */
	public static function one_liner( $which ) {
		return "sudo bash <<'CASNB_SCRIPT_END'\n" . rtrim( self::script( $which ) ) . "\nCASNB_SCRIPT_END";
	}

	/**
	 * Parse a pasted answer. Pure function (tested).
	 *
	 * @param string $text Pasted text.
	 * @return array<string,string[]> key => values ([] when the markers are missing)
	 */
	public static function parse( $text ) {
		$text = str_replace( "\r", '', (string) $text );
		$a    = strpos( $text, '=== CASNB CHECK 1 BEGIN ===' );
		$b    = strpos( $text, '=== CASNB CHECK 1 END ===' );
		if ( false === $a || false === $b || $b < $a ) {
			return array();
		}
		$out = array();
		foreach ( explode( "\n", substr( $text, $a, $b - $a ) ) as $line ) {
			if ( ! preg_match( '/^([a-z0-9_.-]{2,40})=(.*)$/i', trim( $line ), $m ) ) {
				continue;
			}
			$key = strtolower( $m[1] );
			if ( count( $out[ $key ] ?? array() ) >= 300 ) {
				continue;
			}
			$out[ $key ][] = mb_substr( sanitize_text_field( $m[2] ), 0, 300 );
		}
		return $out;
	}

	/**
	 * Is a binary present / a service active, according to the facts?
	 *
	 * @param array<string,string[]> $f   Facts.
	 * @param string                 $key Key.
	 * @return bool
	 */
	private static function yes( array $f, $key ) {
		$v = $f[ $key ][0] ?? '';
		return '' !== $v && 'no' !== $v && 'inactive' !== $v && 'unknown' !== $v && 'failed' !== $v;
	}

	/**
	 * Advice from the facts. Pure function apart from Cloudflare::ranges()
	 * (tested). Every item: level ok|info|warn|bad, title, text, and an
	 * optional action (proxy preset to apply).
	 *
	 * @param array<string,string[]> $f Facts.
	 * @return array<int,array<string,string>>
	 */
	public static function analyse( array $f ) {
		$adv = array();
		// systemctl may be missing (containers): then an installed program counts.
		$no_systemd = '' === ( $f['svc.nginx'][0] ?? '' ) && '' === ( $f['svc.apache2'][0] ?? '' );
		$nginx      = self::yes( $f, 'svc.nginx' ) || ( $no_systemd && self::yes( $f, 'bin.nginx' ) );
		$apa        = self::yes( $f, 'svc.apache2' ) || self::yes( $f, 'svc.httpd' ) || ( $no_systemd && ( self::yes( $f, 'bin.apache2' ) || self::yes( $f, 'bin.httpd' ) ) );
		$conf       = $f['nginx.conf'] ?? array();
		$cf_ip      = preg_grep( '/^set_real_ip_from\s/i', $conf );
		$cf_hd      = preg_grep( '/^real_ip_header\s+CF-Connecting-IP/i', $conf );
		$xreal      = preg_grep( '/^proxy_set_header\s+X-Real-IP\s+\$remote_addr/i', $conf );

		// 1. Web servers and IP detection.
		if ( $nginx && $apa ) {
			$adv[] = array(
				'level'  => $xreal ? 'ok' : 'warn',
				'title'  => __( 'nginx in front of Apache', 'country-asn-block' ),
				'text'   => $xreal
					? __( 'nginx passes the visitor address to Apache in the X-Real-IP header. The plugin should read that header and trust only 127.0.0.1 and ::1. Click the button to set this up.', 'country-asn-block' )
					: __( 'nginx forwards to Apache, but no "proxy_set_header X-Real-IP $remote_addr;" line was found. Add it to the nginx location that proxies to Apache (see the Help tab), reload nginx, then use the button.', 'country-asn-block' ),
				'action' => 'nginx',
			);
		} elseif ( $nginx ) {
			$adv[] = array(
				'level' => 'info',
				'title' => __( 'nginx with PHP-FPM (no Apache)', 'country-asn-block' ),
				'text'  => __( 'PHP receives the connection address directly from nginx. Keep "No proxy" unless Cloudflare or a load balancer is in front.', 'country-asn-block' ),
			);
		} elseif ( $apa ) {
			$adv[] = array(
				'level' => 'info',
				'title' => __( 'Apache only', 'country-asn-block' ),
				'text'  => __( 'Apache faces the internet. Keep "No proxy" unless Cloudflare or a load balancer is in front.', 'country-asn-block' ),
			);
		}

		// 2. Cloudflare in nginx: the CF header, or trusted ranges that are Cloudflare's.
		$listed = array();
		foreach ( $cf_ip as $line ) {
			if ( preg_match( '/^set_real_ip_from\s+([0-9a-f:.\/]+)/i', $line, $m ) ) {
				$listed[] = (string) Ip_Utils::normalize_cidr( $m[1] );
			}
		}
		if ( $cf_hd || array_intersect( $listed, Cloudflare::ranges() ) ) {
			$missing = array_values( array_diff( Cloudflare::ranges(), $listed ) );
			$adv[]   = array(
				'level'  => $missing ? 'warn' : 'ok',
				'title'  => __( 'Cloudflare is handled by nginx (real_ip)', 'country-asn-block' ),
				'text'   => ( $missing
					/* translators: %s: list of ranges */
					? sprintf( __( 'nginx turns the Cloudflare address into the real visitor address. Your nginx list is missing these Cloudflare ranges: %s. Visitors through them would all look like Cloudflare. Copy the current list from the IP detection tab into nginx.', 'country-asn-block' ), implode( ', ', $missing ) )
					: __( 'Your nginx list contains every Cloudflare range the plugin knows.', 'country-asn-block' ) )
					. ' ' . __( 'Because nginx already does the work, the plugin must read X-Real-IP (the "nginx" setting), not the Cloudflare header. The plugin will also keep its Cloudflare list fresh every day so this check stays accurate.', 'country-asn-block' ),
				'action' => 'nginx_cf',
			);
		}

		// 3. Other firewalls.
		$fw = array();
		foreach ( array(
			'svc.ufw'        => 'ufw',
			'svc.firewalld'  => 'firewalld',
			'svc.csf'        => 'CSF / LFD',
			'svc.fail2ban'   => 'fail2ban',
			'svc.imunify360' => 'Imunify360',
			'svc.psa'        => 'Plesk',
		) as $key => $name ) {
			if ( self::yes( $f, $key ) ) {
				$fw[] = $name;
			}
		}
		if ( $fw ) {
			$adv[] = array(
				'level' => 'warn',
				/* translators: %s: list of firewalls */
				'title' => sprintf( __( 'Other firewall tools are running: %s', 'country-asn-block' ), implode( ', ', $fw ) ),
				'text'  => __( 'They can work together with the plugin, but read "Conflicts with other firewalls" on the Help tab first. In short: a visitor is blocked if ANY firewall blocks it, and the plugin\'s allow list cannot open what another firewall closes. CSF and some panels rebuild iptables when they restart; use the "nft" backend (separate table) or add the plugin\'s rule to their custom hooks.', 'country-asn-block' ),
			);
		} else {
			$adv[] = array(
				'level' => 'ok',
				'title' => __( 'No other firewall service is running', 'country-asn-block' ),
				'text'  => __( 'Server-level blocking can be added without conflicts. Rules set by your hosting company outside the server cannot be seen from here.', 'country-asn-block' ),
			);
		}

		// 4. Recommended backend for server-level blocking.
		$mode    = implode( ' ', $f['iptables.mode'] ?? array() );
		$has_nft = self::yes( $f, 'bin.nft' );
		$legacy  = false !== stripos( $mode, 'legacy' );
		if ( in_array( 'CSF / LFD', $fw, true ) || ( $legacy && ! $has_nft ) ) {
			$backend = 'ipset';
		} elseif ( $has_nft ) {
			$backend = 'nft';
		} else {
			$backend = self::yes( $f, 'bin.ipset' ) ? 'ipset' : 'none';
		}
		$adv[] = array(
			'level'   => 'info',
			/* translators: %s: backend name */
			'title'   => sprintf( __( 'Server level: recommended firewall backend "%s"', 'country-asn-block' ), $backend ),
			'text'    => 'none' === $backend
				? __( 'Neither nftables nor ipset is installed. Use nginx-only blocking (CASNB_FW=none) or install nftables with: apt install nftables', 'country-asn-block' )
				/* translators: %s: backend name */
				: sprintf( __( 'Use CASNB_FW=%s in the systemd unit of the server kit (Server level tab). The plugin\'s rules live in their own table or chain and only filter web ports.', 'country-asn-block' ), $backend ),
			'backend' => $backend,
		);
		return $adv;
	}

	/**
	 * Report files that PHP can see in the report folder (newest first).
	 *
	 * @return string[] File names.
	 */
	public static function reports() {
		$p   = self::paths( self::data()['facts'] ?? array() );
		$dir = $p['dir'];
		// open_basedir may forbid looking there; then the owner downloads by SFTP.
		if ( ! self::may_read( $dir ) || ! is_dir( $dir ) || ! is_readable( $dir ) ) {
			return array();
		}
		$out = array();
		foreach ( (array) scandir( $dir ) as $name ) {
			if ( preg_match( self::REPORT_RE, (string) $name ) ) {
				$out[] = (string) $name;
			}
		}
		rsort( $out );
		return $out;
	}

	/**
	 * Does open_basedir allow this path?
	 *
	 * @param string $path Path.
	 * @return bool
	 */
	private static function may_read( $path ) {
		$base = (string) ini_get( 'open_basedir' );
		if ( '' === $base ) {
			return true;
		}
		foreach ( explode( PATH_SEPARATOR, $base ) as $allowed ) {
			$allowed = rtrim( $allowed, '/' );
			if ( '' !== $allowed && 0 === strpos( $path . '/', $allowed . '/' ) ) {
				return true;
			}
		}
		return false;
	}

	// ---------------------------------------------------------------------
	// Admin screen and actions.
	// ---------------------------------------------------------------------

	/**
	 * Server commands are a whole-server matter: network admins only on multisite.
	 *
	 * @return bool
	 */
	private static function allowed() {
		return ! is_multisite() || current_user_can( 'manage_network_options' );
	}

	/**
	 * Register the admin-post handlers.
	 *
	 * @return void
	 */
	public static function init() {
		foreach ( array( 'check_parse', 'check_reset', 'check_apply', 'check_report' ) as $a ) {
			add_action( 'admin_post_casnb_' . $a, array( __CLASS__, 'handle_' . substr( $a, 6 ) ) );
		}
	}

	/**
	 * Render the tab.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! self::allowed() ) {
			echo '<p>' . esc_html__( 'On a multisite network only network administrators can use the Server check.', 'country-asn-block' ) . '</p>';
			return;
		}
		$data  = self::data();
		$facts = $data['facts'] ?? array();
		$p     = self::paths( $facts );

		echo '<div class="casnb-plainbig">';
		echo '<h2>' . esc_html__( 'Check your server before you block at server level', 'country-asn-block' ) . '</h2>';
		echo '<p>' . esc_html__( 'WordPress cannot look at your server\'s firewall or web server settings by itself. Here you copy one command, run it on the server over SSH, and paste the answer back. The plugin then explains what it found and sets itself up to match your server. The command only reads information; it changes nothing.', 'country-asn-block' ) . '</p>';
		echo '<p>' . esc_html__( 'No SSH access? You can skip this page: blocking inside WordPress works without it.', 'country-asn-block' ) . '</p>';
		echo '</div>';

		// Step 1.
		echo '<section class="casnb-card casnb-plainbig"><h2>' . esc_html__( 'Step 1: read the server (read only)', 'country-asn-block' ) . '</h2>';
		echo '<p>' . esc_html__( '1. Connect to the server with SSH as a user that may use sudo. 2. Click "Copy", paste the text into the terminal and press Enter (it is the readable script shown below, run with sudo). 3. Copy everything it prints (from "=== CASNB CHECK 1 BEGIN ===" to "END ===") and paste it into the box below.', 'country-asn-block' ) . '</p>';
		Admin::copy_line( self::one_liner( 'step1' ) );
		echo '<details class="casnb-details"><summary>' . esc_html__( 'Show exactly what this command runs', 'country-asn-block' ) . '</summary><pre class="casnb-pre" dir="ltr">' . esc_html( self::script( 'step1' ) ) . '</pre></details>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="casnb_check_parse">';
		wp_nonce_field( 'casnb_check_parse' );
		echo '<p><label for="casnb-check-answer">' . esc_html__( 'Paste the answer here:', 'country-asn-block' ) . '</label><br><textarea id="casnb-check-answer" name="answer" rows="8" class="large-text code" dir="ltr" required></textarea></p>';
		submit_button( __( 'Read the answer', 'country-asn-block' ), 'primary', 'submit', false );
		echo '</form></section>';

		// Results.
		if ( $facts ) {
			echo '<section class="casnb-card casnb-plainbig"><h2>' . esc_html__( 'What the plugin found', 'country-asn-block' ) . '</h2>';
			/* translators: 1: operating system, 2: date */
			echo '<p>' . esc_html( sprintf( __( 'Server: %1$s. Answer pasted on %2$s.', 'country-asn-block' ), $facts['os'][0] ?? '?', wp_date( 'Y-m-d H:i', (int) ( $data['time'] ?? 0 ) ) ) ) . '</p>';
			foreach ( self::analyse( $facts ) as $item ) {
				echo '<div class="casnb-advice casnb-advice-' . esc_attr( $item['level'] ) . '"><h3>' . esc_html( $item['title'] ) . '</h3><p>' . esc_html( $item['text'] ) . '</p>';
				if ( ! empty( $item['action'] ) ) {
					Admin::action_button( 'check_apply', 'nginx_cf' === $item['action'] ? __( 'Use the nginx setting and keep the Cloudflare list fresh', 'country-asn-block' ) : __( 'Use the nginx setting (X-Real-IP from 127.0.0.1)', 'country-asn-block' ), 'button button-primary', array( 'what' => $item['action'] ) );
				}
				echo '</div>';
			}
			Admin::action_button( 'check_reset', __( 'Forget this answer', 'country-asn-block' ), 'button' );
			echo '</section>';
		}

		// Step 2: existing blocks report (hidden until the owner opens it).
		echo '<section class="casnb-card casnb-plainbig"><h2>' . esc_html__( 'Step 2 (optional): list every block that already exists on the server', 'country-asn-block' ) . '</h2>';
		echo '<p>' . esc_html__( 'This collects the blocks of every firewall and web server tool it knows into one CSV file you can open in a spreadsheet. It is a best effort: the list may be incomplete or partly wrong, and firewalls of your hosting company outside the server cannot be seen.', 'country-asn-block' ) . '</p>';
		echo '<details class="casnb-details"><summary>' . esc_html__( 'Show the command for the existing-blocks report', 'country-asn-block' ) . '</summary>';
		echo '<h3>' . esc_html__( 'Where the report is saved', 'country-asn-block' ) . '</h3>';
		echo '<table class="widefat striped casnb-table"><tbody>';
		echo '<tr><th>' . esc_html__( 'Public folder of this site (what visitors can open)', 'country-asn-block' ) . '</th><td><code dir="ltr">' . esc_html( $p['docroot'] ) . '</code></td></tr>';
		echo '<tr><th>' . esc_html__( 'One level above it', 'country-asn-block' ) . '</th><td><code dir="ltr">' . esc_html( $p['parent'] ) . '</code></td></tr>';
		echo '<tr><th>' . esc_html__( 'Report folder', 'country-asn-block' ) . '</th><td><code dir="ltr">' . esc_html( $p['dir'] ) . '</code></td></tr>';
		echo '<tr><th>' . esc_html__( 'File name', 'country-asn-block' ) . '</th><td><code dir="ltr">server-blocks-YYYY-MM-DD_HH-MM.csv</code> ' . esc_html__( '(date, hour and minute, so every report has its own name)', 'country-asn-block' ) . '</td></tr>';
		echo '<tr><th>' . esc_html__( 'Readable by', 'country-asn-block' ) . '</th><td>' . esc_html( sprintf( /* translators: %s: user */ __( 'root and the web server group "%s" (file mode 0640), so the plugin can offer it for download.', 'country-asn-block' ), $p['webuser'] ) ) . '</td></tr>';
		echo '</tbody></table>';
		if ( 'yes' === $p['safe'] ) {
			echo '<p class="casnb-good">' . esc_html__( 'This folder is outside the public folder, so nobody can open the report from the internet.', 'country-asn-block' ) . '</p>';
		} else {
			/* translators: %s: path */
			echo '<p class="casnb-error">' . esc_html( sprintf( __( 'The folder one level above the site is itself public (%s is a web root), so the report goes to /var/lib/casnb-reports instead, which no web server publishes.', 'country-asn-block' ), '' !== $p['why'] ? $p['why'] : '/' ) ) . '</p>';
		}
		if ( ! $facts ) {
			echo '<p class="description">' . esc_html__( 'Tip: do step 1 first. Its answer tells the plugin the real folders and the web server user, and the table above is updated from it.', 'country-asn-block' ) . '</p>';
		}
		Admin::copy_line( self::one_liner( 'step2' ) );
		echo '<details class="casnb-details"><summary>' . esc_html__( 'Show exactly what this command runs', 'country-asn-block' ) . '</summary><pre class="casnb-pre" dir="ltr">' . esc_html( self::script( 'step2' ) ) . '</pre></details>';
		$reports = self::reports();
		if ( $reports ) {
			echo '<h3>' . esc_html__( 'Reports found', 'country-asn-block' ) . '</h3><ul>';
			foreach ( array_slice( $reports, 0, 10 ) as $name ) {
				echo '<li><code>' . esc_html( $name ) . '</code> ';
				Admin::action_button( 'check_report', __( 'Download CSV', 'country-asn-block' ), 'button button-small', array( 'file' => $name ) );
				echo '</li>';
			}
			echo '</ul>';
		} else {
			echo '<p class="description">' . esc_html__( 'No report found yet in that folder (or PHP is not allowed to look there, for example because of open_basedir). You can always download the file with SFTP.', 'country-asn-block' ) . '</p>';
		}
		echo '</details></section>';
	}

	/**
	 * Parse the pasted answer.
	 *
	 * @return void
	 */
	public static function handle_parse() {
		Admin::require_cap();
		if ( ! self::allowed() ) {
			Admin::back( 'check', __( 'Only network administrators can do this on a multisite network.', 'country-asn-block' ), false );
		}
		check_admin_referer( 'casnb_check_parse' );
		$raw   = isset( $_POST['answer'] ) ? sanitize_textarea_field( wp_unslash( $_POST['answer'] ) ) : '';
		$facts = self::parse( $raw );
		if ( ! $facts ) {
			Admin::back( 'check', __( 'The answer was not recognised. Copy everything from "=== CASNB CHECK 1 BEGIN ===" to "=== CASNB CHECK 1 END ===" and try again.', 'country-asn-block' ), false );
		}
		update_option(
			self::OPTION,
			array(
				'facts' => $facts,
				'time'  => time(),
			),
			false
		);
		Admin::back( 'check', __( 'Answer read. The results are below.', 'country-asn-block' ) );
	}

	/**
	 * Forget the answer.
	 *
	 * @return void
	 */
	public static function handle_reset() {
		Admin::require_cap();
		if ( ! self::allowed() ) {
			Admin::back( 'check', __( 'Only network administrators can do this on a multisite network.', 'country-asn-block' ), false );
		}
		check_admin_referer( 'casnb_check_reset' );
		delete_option( self::OPTION );
		Admin::back( 'check', __( 'The answer was removed.', 'country-asn-block' ) );
	}

	/**
	 * Apply a recommendation (IP detection set-up).
	 *
	 * @return void
	 */
	public static function handle_apply() {
		Admin::require_cap();
		if ( ! self::allowed() ) {
			Admin::back( 'check', __( 'Only network administrators can do this on a multisite network.', 'country-asn-block' ), false );
		}
		check_admin_referer( 'casnb_check_apply' );
		$what    = isset( $_POST['what'] ) ? sanitize_key( wp_unslash( $_POST['what'] ) ) : '';
		$changes = array(
			'ip_header'       => 'x_real_ip',
			'trusted_proxies' => array( '127.0.0.1/32', '::1/128' ),
		);
		if ( 'nginx_cf' === $what ) {
			$changes['cf_refresh'] = true;
		}
		$new = Settings::sanitize( array_merge( Settings::all(), $changes ) );
		if ( $new['enabled'] && ! Admin_Setup::ip_verified( $new ) ) {
			$changes['enabled'] = false; // Detection changed: confirm again (Setup step 1).
		}
		Settings::update( $changes );
		Cloudflare::sync_schedule();
		if ( 'nginx_cf' === $what ) {
			Cloudflare::refresh( true );
		}
		Admin::back( 'setup', __( 'IP detection now reads X-Real-IP from nginx on this server. Check the address shown in step 1 and confirm it.', 'country-asn-block' ) );
	}

	/**
	 * Download a report file.
	 *
	 * @return void
	 */
	public static function handle_report() {
		Admin::require_cap();
		if ( ! self::allowed() ) {
			Admin::back( 'check', __( 'Only network administrators can do this on a multisite network.', 'country-asn-block' ), false );
		}
		check_admin_referer( 'casnb_check_report' );
		$name = isset( $_POST['file'] ) ? sanitize_file_name( wp_unslash( $_POST['file'] ) ) : '';
		if ( ! preg_match( self::REPORT_RE, $name ) || ! in_array( $name, self::reports(), true ) ) {
			Admin::back( 'check', __( 'Report not found.', 'country-asn-block' ), false );
		}
		$path = self::paths( self::data()['facts'] ?? array() )['dir'] . '/' . $name;
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- streaming a validated report file.
		exit;
	}
}
