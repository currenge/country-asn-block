#!/bin/bash
# shellcheck disable=SC2015,SC2016 # intentional: A && B || true patterns, literal nginx $variables.
# ---------------------------------------------------------------------------
# Country & ASN Block - root apply script for server-level blocking.
#
# Install once (as root):   install -m 0750 -o root -g root casnb-apply.sh /usr/local/sbin/casnb-apply
# Run by the systemd timer in server/systemd/ (or by hand: sudo casnb-apply).
#
# Security model (see docs/kb/server-level.md):
#   * WordPress/PHP (www-data) only writes a PLAIN LIST of CIDRs. It never
#     writes web-server or firewall configuration, and never gets sudo.
#   * This script reads that list WITH www-data RIGHTS (defeats symlink tricks),
#     accepts only lines that are valid IPv4/IPv6 CIDRs, and renders its own
#     root-owned files. A compromised WordPress can at worst change which IPs
#     are blocked - and never this server's own addresses or the root-owned
#     allow list /etc/casnb/allow.list.
#   * nginx / Apache changes are tested (nginx -t / apachectl configtest) and
#     rolled back on failure. Firewall changes are one atomic transaction.
#   * Only web ports are filtered: TCP 443 + UDP 443 (HTTP/3), and TCP 80 only
#     when the plugin's list says "# PORTS 80,443" (by default port 80 stays
#     open for certificate checks). SSH and all other ports are never touched.
#     Outgoing connections of this server are never filtered.
#
# Settings (environment, e.g. in the systemd unit):
#   CASNB_SRC     path of casnb-blocklist.txt (shown on the plugin's Server level tab)
#   CASNB_NGINX   yes|no   render /etc/nginx/casnb/casnb-geo.conf and reload nginx (default yes if nginx exists)
#   CASNB_APACHE  yes|no   render /etc/apache2/casnb/casnb-require.conf and reload Apache (default no)
#   CASNB_FW      nft|ipset|none   firewall backend (default nft; use none behind a CDN)
#
# Undo everything:   sudo casnb-apply --remove
#
# Provided AS IS, without warranty. Test on a staging server first.
# ---------------------------------------------------------------------------
set -euo pipefail
umask 077

SRC="${CASNB_SRC:-}"
ALLOW=/etc/casnb/allow.list
NGX_DIR=/etc/nginx/casnb
NGX="$NGX_DIR/casnb-geo.conf"
APA_DIR=/etc/apache2/casnb
APA="$APA_DIR/casnb-require.conf"
FW="${CASNB_FW:-nft}"
WANT_NGINX="${CASNB_NGINX:-auto}"
WANT_APACHE="${CASNB_APACHE:-no}"

log() { printf '%s casnb: %s\n' "$(date '+%F %T')" "$*"; }
die() { log "ERROR: $*" >&2; exit 1; }

[ "$(id -u)" -eq 0 ] || die "run as root (sudo)."

reload_nginx() {
	if command -v systemctl >/dev/null 2>&1 && systemctl is-active --quiet nginx 2>/dev/null; then
		systemctl reload nginx
	else
		nginx -s reload
	fi
}
reload_apache() {
	if command -v systemctl >/dev/null 2>&1 && systemctl is-active --quiet apache2 2>/dev/null; then
		systemctl reload apache2
	else
		apachectl graceful
	fi
}

# ------------------------------------------------------------------ remove
if [ "${1:-}" = "--remove" ]; then
	command -v nft >/dev/null 2>&1 && nft delete table inet casnb 2>/dev/null || true
	for ipt in iptables ip6tables; do
		command -v "$ipt" >/dev/null 2>&1 || continue
		"$ipt" -w -D INPUT -j CASNB 2>/dev/null || true
		"$ipt" -w -F CASNB 2>/dev/null || true
		"$ipt" -w -X CASNB 2>/dev/null || true
	done
	if command -v ipset >/dev/null 2>&1; then
		for s in casnb_block4 casnb_block6 casnb_allow4 casnb_allow6; do ipset destroy "$s" 2>/dev/null || true; done
	fi
	if [ -d "$NGX_DIR" ]; then
		echo 'geo $casnb_blocked { default 0; }' > "$NGX"
		chmod 0644 "$NGX"
		nginx -t -q 2>/dev/null && reload_nginx || true
	fi
	if [ -f "$APA" ]; then
		printf '# Country & ASN Block: no rules.\n' > "$APA"
		chmod 0644 "$APA"
		apachectl configtest >/dev/null 2>&1 && reload_apache || true
	fi
	log "server-level blocking removed (nginx map emptied, firewall rules deleted)."
	exit 0
fi

[ -n "$SRC" ] || die "set CASNB_SRC to the path of casnb-blocklist.txt"
case "$FW" in nft|ipset|none) ;; *) die "CASNB_FW must be nft, ipset or none";; esac

exec 9>/run/casnb-apply.lock
flock -n 9 || { log "another run is in progress"; exit 0; }
W=$(mktemp -d /run/casnb.XXXXXX)
trap 'rm -rf "$W"' EXIT

V4='^((25[0-5]|2[0-4][0-9]|1[0-9]{2}|[1-9]?[0-9])\.){3}(25[0-5]|2[0-4][0-9]|1[0-9]{2}|[1-9]?[0-9])/([0-9]|[12][0-9]|3[0-2])$'
V6='^[0-9a-f:]{2,39}/([0-9]|[1-9][0-9]|1[01][0-9]|12[0-8])$'

# 1. Read the list with the web server's rights (symlinks to root files fail),
#    max 60 MB and 1.5 million lines, and require the completeness trailer the plugin writes last.
READ_AS="${CASNB_READ_AS:-www-data}"
if command -v setpriv >/dev/null 2>&1; then
	setpriv --reuid="$READ_AS" --regid="$READ_AS" --clear-groups -- head -c 62914560 -- "$SRC" > "$W/in" || die "cannot read $SRC as $READ_AS"
else
	runuser -u "$READ_AS" -- head -c 62914560 -- "$SRC" > "$W/in" || die "cannot read $SRC as $READ_AS"
fi
grep -q '^# END ' "$W/in" || die "the list is incomplete (no END line); keeping the current rules"
grep -Ev '^(#|$)' "$W/in" > "$W/body" || true
BAD=$(grep -Evc -e "$V4" -e "$V6" "$W/body" || true)
[ "$BAD" -eq 0 ] || die "$BAD invalid line(s) in the list (not shown); keeping the current rules"
if grep -Eqx '0\.0\.0\.0/0|::/0' "$W/body"; then die "refusing to block the whole internet"; fi
# Nothing wider than /8 (IPv4) or /16 (IPv6), whatever the spelling (0::/0, 0.0.0.0/1 ...),
# and a sane size, so a hacked WordPress cannot close the web ports for everybody
# or exhaust the server's memory (security review 2026-12-09, #4).
if [ "${CASNB_ALLOW_WIDE:-0}" != 1 ] && awk -F/ '($1 ~ /:/ && $2+0 < 16) || ($1 !~ /:/ && $2+0 < 8) {bad=1} END {exit !bad}' "$W/body"; then die "refusing ranges wider than /8 (IPv4) or /16 (IPv6); keeping the current rules. Allow-only country mode needs wide ranges: set CASNB_ALLOW_WIDE=1 in the systemd unit if that is what you use"; fi
MAXL="${CASNB_MAX_LINES:-1500000}"
[ "$(wc -l < "$W/body")" -le "$MAXL" ] || die "the list has more than $MAXL lines; keeping the current rules (raise CASNB_MAX_LINES if this is intended)"
# An empty list is applied only when the plugin marked it as intended.
if [ ! -s "$W/body" ] && ! grep -qx '# EMPTY intended' "$W/in"; then die "the list is empty but not marked as intended; keeping the current rules"; fi
TCP_PORTS="443"
if grep -qx '# PORTS 80,443' "$W/in"; then TCP_PORTS="80, 443"; fi
grep -E "$V4" "$W/body" > "$W/b4" || true
grep -E "$V6" "$W/body" > "$W/b6" || true

# 2. Root-side allow list: /etc/casnb/allow.list + every address of this host.
{
	[ -r "$ALLOW" ] && grep -Ev '^(#|$)' "$ALLOW" | awk '{print $1}'
	ip -o addr show 2>/dev/null | awk '{print $4}' | sed 's#/.*##'
	echo 127.0.0.0/8
	echo ::1/128
} | tr 'A-F' 'a-f' | sed -E 's#^([0-9.]+)$#\1/32#; s#^([0-9a-f:]+)$#\1/128#' > "$W/al" || true
grep -E "$V4" "$W/al" | sort -u > "$W/a4" || true
grep -E "$V6" "$W/al" | sort -u > "$W/a6" || true

# 3. nginx geo map (longest prefix wins, so an allow entry "0" beats a covering block).
if [ "$WANT_NGINX" = "yes" ] || { [ "$WANT_NGINX" = "auto" ] && command -v nginx >/dev/null 2>&1; }; then
	install -d -m 0755 -o root -g root "$NGX_DIR"
	{
		echo "# Written by casnb-apply on $(date -u '+%F %T') UTC. Do not edit."
		echo 'geo $casnb_blocked {'
		echo '    default 0;'
		sed 's/.*/    & 1;/' "$W/b4" "$W/b6"
		sed 's/.*/    & 0;/' "$W/a4" "$W/a6"
		echo '}'
	} > "$W/geo"
	[ -f "$NGX" ] && cp -p "$NGX" "$W/geo.bak" || echo 'geo $casnb_blocked { default 0; }' > "$W/geo.bak"
	install -m 0644 -o root -g root "$W/geo" "$NGX"
	if nginx -t -q 2>/dev/null; then
		reload_nginx
	else
		install -m 0644 -o root -g root "$W/geo.bak" "$NGX"
		die "nginx -t failed with the new map; the previous map was restored"
	fi
fi

# 4. Apache Require list (fallback when nginx does not face the internet).
if [ "$WANT_APACHE" = "yes" ]; then
	install -d -m 0755 -o root -g root "$APA_DIR"
	{
		echo "# Written by casnb-apply on $(date -u '+%F %T') UTC. Do not edit."
		echo '<RequireAny>'
		# The plugin's secret emergency sign-in link reaches WordPress from
		# blocked addresses too (WordPress checks the secret itself).
		echo '    Require expr "%{THE_REQUEST} =~ m#^(GET|HEAD|POST) /([A-Za-z0-9._~-]+/)*[?]casnb_door=[A-Za-z0-9]{48} HTTP/#"'
		echo '    <RequireAll>'
		echo '        Require all granted'
		cat "$W/b4" "$W/b6" | paste -d' ' - - - - - - - - - - - - - - - - - - - - 2>/dev/null | sed -E 's/ +$//; s/^/        Require not ip /'
		echo '    </RequireAll>'
		echo '</RequireAny>'
	} > "$W/req"
	[ -f "$APA" ] && cp -p "$APA" "$W/req.bak" || printf '# none\n' > "$W/req.bak"
	install -m 0644 -o root -g root "$W/req" "$APA"
	if apachectl configtest >/dev/null 2>&1; then
		reload_apache
	else
		install -m 0644 -o root -g root "$W/req.bak" "$APA"
		die "apachectl configtest failed; the previous Apache rules were restored"
	fi
fi

# 5. Firewall: TCP $TCP_PORTS and UDP 443 only, incoming only.
case "$FW" in
nft)
	command -v nft >/dev/null 2>&1 || die "nft not found (apt install nftables) or use CASNB_FW=ipset"
	{
		echo 'table inet casnb {}'
		echo 'delete table inet casnb'
		echo 'table inet casnb {'
		for s in a4:ipv4_addr a6:ipv6_addr b4:ipv4_addr b6:ipv6_addr; do
			n=${s%%:*}; t=${s#*:}
			echo " set $n { type $t; flags interval; auto-merge;"
			if [ -s "$W/$n" ]; then printf '  elements = { '; paste -sd, "$W/$n"; echo ' }'; fi
			echo ' }'
		done
		echo ' chain input { type filter hook input priority filter - 10; policy accept;'
		echo '  ip saddr @a4 return'
		echo '  ip6 saddr @a6 return'
		echo "  tcp dport { $TCP_PORTS } ip saddr @b4 drop"
		echo "  tcp dport { $TCP_PORTS } ip6 saddr @b6 drop"
		echo '  udp dport 443 ip saddr @b4 drop'
		echo '  udp dport 443 ip6 saddr @b6 drop'
		echo ' }'
		echo '}'
	} > "$W/casnb.nft"
	nft -c -f "$W/casnb.nft" && nft -f "$W/casnb.nft" || die "nft rejected the rules; nothing was changed"
	;;
ipset)
	command -v ipset >/dev/null 2>&1 || die "ipset not found (apt install ipset)"
	{
		for v in 4 6; do
			f=inet; [ "$v" = 6 ] && f=inet6
			for k in block allow; do
				s=casnb_$k$v; src=$W/${k:0:1}$v
				echo "create $s hash:net family $f hashsize 4096 maxelem 4194304 -exist"
				echo "create ${s}_t hash:net family $f hashsize 4096 maxelem 4194304 -exist"
				echo "flush ${s}_t"
				sed "s/^/add ${s}_t /" "$src"
				echo "swap ${s}_t $s"
				echo "destroy ${s}_t"
			done
		done
	} > "$W/restore"
	if ! ipset restore -file "$W/restore"; then
		for s in casnb_block4_t casnb_allow4_t casnb_block6_t casnb_allow6_t; do ipset destroy "$s" 2>/dev/null || true; done
		die "ipset restore failed; live sets unchanged"
	fi
	for v in 4 6; do
		ipt=iptables; [ "$v" = 6 ] && ipt=ip6tables
		command -v "$ipt" >/dev/null 2>&1 || continue
		"$ipt" -w -N CASNB 2>/dev/null || true
		"$ipt" -w -F CASNB
		"$ipt" -w -A CASNB -m set --match-set "casnb_allow$v" src -j RETURN
		"$ipt" -w -A CASNB -p tcp -m multiport --dports "${TCP_PORTS// /}" -m set --match-set "casnb_block$v" src -j DROP
		"$ipt" -w -A CASNB -p udp --dport 443 -m set --match-set "casnb_block$v" src -j DROP
		"$ipt" -w -C INPUT -j CASNB 2>/dev/null || "$ipt" -w -I INPUT 1 -j CASNB
	done
	;;
none) ;;
esac

log "applied $(wc -l < "$W/b4") IPv4 / $(wc -l < "$W/b6") IPv6 networks; allowed $(wc -l < "$W/a4") / $(wc -l < "$W/a6") (firewall: $FW)."

# 7. Receipt for the plugin (1.2.4): when and what was applied, from which path,
#    written next to the list with the web server's rights (never as root), so
#    the Server level tab can show "Last applied by the server" and warn when
#    the server reads another path than the one the plugin writes.
RECEIPT="$(dirname -- "$SRC")/casnb-applied.txt"
{
	printf 'applied %s\n' "$(date -u '+%Y-%m-%dT%H:%M:%SZ')"
	printf 'source %s\n' "$SRC"
	grep -m1 '^# END ' "$W/in"
} > "$W/receipt"
if command -v setpriv >/dev/null 2>&1; then
	setpriv --reuid="$READ_AS" --regid="$READ_AS" --clear-groups -- sh -c 'cat > "$1.tmp" && mv -f -- "$1.tmp" "$1"' sh "$RECEIPT" < "$W/receipt" 2>/dev/null || log "note: could not write the receipt $RECEIPT"
else
	runuser -u "$READ_AS" -- sh -c 'cat > "$1.tmp" && mv -f -- "$1.tmp" "$1"' sh "$RECEIPT" < "$W/receipt" 2>/dev/null || log "note: could not write the receipt $RECEIPT"
fi
