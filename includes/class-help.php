<?php
/**
 * Reference tables shown on the Help tab (and copied into the README / manual):
 *  - who needs to reach the site (or is reached by it), with networks and
 *    countries, so owners do not block something they need;
 *  - possible conflicts with other firewalls.
 *
 * The networks and countries were checked on 2026-12-09 from public sources
 * and the plugin's own database. They change over time and may be incomplete
 * or wrong for a given server; the tables say so.
 *
 * @package Casnb
 */

namespace Casnb;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Help tables.
 */
final class Help {

	/**
	 * Services, direction and where they come from.
	 * Columns: service, direction (in|out), what happens if blocked, ASNs, countries.
	 *
	 * @return array<int,array<int,string>>
	 */
	public static function who_needs() {
		$out = __( 'Not affected: your server starts this connection (outgoing).', 'country-asn-block' );
		return array(
			array( __( 'WordPress core updates, translations', 'country-asn-block' ), 'out', $out, 'AS2635 (Automattic, wordpress.org)', 'US (anycast, also served from other countries)' ),
			array( __( 'Plugins and themes from WordPress.org', 'country-asn-block' ), 'out', $out, 'AS2635', 'US (anycast)' ),
			array( __( 'Premium plugin / theme updates (other vendors)', 'country-asn-block' ), 'out', $out, __( 'Varies, often Cloudflare AS13335 or Amazon AS16509', 'country-asn-block' ), __( 'Varies', 'country-asn-block' ) ),
			array( __( 'Ubuntu packages (apt), incl. Apache and PHP from Ubuntu', 'country-asn-block' ), 'out', $out, 'AS41231 (Canonical); country mirrors use local networks', 'GB, US + your country mirror' ),
			array( __( 'PHP / Apache / nginx from the ondrej PPA (Launchpad)', 'country-asn-block' ), 'out', $out, 'AS41231 (Canonical)', 'GB, US' ),
			array( __( 'nginx.org, packages.sury.org, Plesk (autoinstall.plesk.com) repositories', 'country-asn-block' ), 'out', $out, __( 'Served through CDNs; changes often', 'country-asn-block' ), __( 'Varies', 'country-asn-block' ) ),
			array( __( 'Let\'s Encrypt certificate checks (HTTP-01)', 'country-asn-block' ), 'in', __( 'Certificate renewal fails. Keep "Never block SSL certificate checks" on.', 'country-asn-block' ), __( 'ISRG data centres (ASN not published) + Amazon AWS AS16509', 'country-asn-block' ), 'US, SE, SG (and more, changes without notice)' ),
			array( __( 'ZeroSSL / Sectigo / DigiCert / Google Trust Services checks', 'country-asn-block' ), 'in', __( 'Certificate issue or renewal fails. Same setting.', 'country-asn-block' ), __( 'Several clouds, no published list (multi-perspective checks)', 'country-asn-block' ), 'GB, US, EU, Asia' ),
			array( __( 'Jetpack, WordPress.com, Akismet callbacks', 'country-asn-block' ), 'in', __( 'Jetpack disconnects, backups and stats stop.', 'country-asn-block' ), 'AS2635 (Automattic)', 'US' ),
			array( __( 'Payment confirmations (PayPal IPN, Stripe webhooks)', 'country-asn-block' ), 'in', __( 'Orders stay "pending".', 'country-asn-block' ), 'PayPal AS17012; Stripe on Amazon AS16509', 'US' ),
			array( __( 'Google search (Googlebot), Google-Extended, Gemini fetchers', 'country-asn-block' ), 'in', __( 'Pages drop out of Google and Gemini answers.', 'country-asn-block' ), 'AS15169 (Google)', 'US (mostly)' ),
			array( __( 'Bing / Copilot (Bingbot)', 'country-asn-block' ), 'in', __( 'Pages drop out of Bing, DuckDuckGo and Copilot.', 'country-asn-block' ), 'AS8075 (Microsoft)', 'US' ),
			array( __( 'Apple (Applebot, Siri / Spotlight)', 'country-asn-block' ), 'in', __( 'No Apple search results.', 'country-asn-block' ), 'AS714 (Apple)', 'US' ),
			array( __( 'Facebook / Instagram / WhatsApp link previews', 'country-asn-block' ), 'in', __( 'Shared links show no title or picture.', 'country-asn-block' ), 'AS32934 (Meta)', 'US, IE' ),
			array( __( 'LinkedIn link previews', 'country-asn-block' ), 'in', __( 'Shared links show no preview.', 'country-asn-block' ), 'AS14413 (LinkedIn)', 'US' ),
			array( __( 'X / Twitter link previews', 'country-asn-block' ), 'in', __( 'Shared links show no card.', 'country-asn-block' ), 'AS13414 (X Corp.)', 'US' ),
			array( 'ChatGPT (GPTBot, OAI-SearchBot, ChatGPT-User)', 'in', __( 'Not used for ChatGPT answers / training (your choice).', 'country-asn-block' ), __( 'Microsoft Azure AS8075; OpenAI publishes exact ranges (openai.com/gptbot.json)', 'country-asn-block' ), 'US' ),
			array( 'Claude (ClaudeBot, Claude-User, Claude-SearchBot)', 'in', __( 'Not used for Claude answers / training (your choice).', 'country-asn-block' ), __( 'Anthropic publishes its ranges (claude.com/crawling/bots.json)', 'country-asn-block' ), 'US' ),
			array( 'Gemini', 'in', __( 'Follows Google: blocking Google\'s network also removes you from Google Search.', 'country-asn-block' ), 'AS15169 (Google)', 'US' ),
			array( 'Perplexity (PerplexityBot, Perplexity-User)', 'in', __( 'Not used in Perplexity answers.', 'country-asn-block' ), __( 'Published ranges (perplexity.com/perplexitybot.json), mostly on Amazon AS16509', 'country-asn-block' ), 'US' ),
			array( 'Grok (xAI)', 'in', __( 'Unclear: xAI publishes no crawler list and is reported to use ordinary browser identities.', 'country-asn-block' ), __( 'xAI AS63179 reported; often cloud networks', 'country-asn-block' ), 'US' ),
			array( __( 'Uptime monitors, external cron, backup services', 'country-asn-block' ), 'in', __( 'False "site down" alerts, missed backups.', 'country-asn-block' ), __( 'Usually Amazon, Google, Hetzner, DigitalOcean', 'country-asn-block' ), __( 'Many', 'country-asn-block' ) ),
		);
	}

	/**
	 * Other firewalls: what can collide, what it means, what to check.
	 *
	 * @return array<int,array<int,string>>
	 */
	public static function conflicts() {
		return array(
			array( 'ufw', __( 'Both rule sets run. A visitor is blocked when either blocks it; the plugin\'s allow list cannot open a port that ufw closes.', 'country-asn-block' ), 'sudo ufw status verbose' ),
			array( 'firewalld', __( 'Both run. Some firewalld versions rebuild the whole nftables rule set on reload, which removes the plugin\'s table until the next run of casnb-apply (the systemd timer re-applies it).', 'country-asn-block' ), 'sudo firewall-cmd --list-all; sudo nft list tables' ),
			array( 'CSF / LFD', __( 'CSF rebuilds iptables on every restart and removes foreign chains (the plugin\'s "ipset" backend). CSF can also block countries itself (CC_DENY), which then applies twice. Prefer the "nft" backend, or call casnb-apply from /usr/local/csf/bin/csfpost.sh.', 'country-asn-block' ), 'sudo csf -l | head; grep -E "^CC_(DENY|ALLOW)" /etc/csf/csf.conf' ),
			array( 'fail2ban', __( 'No conflict: fail2ban adds its own chains for bad logins. Both apply.', 'country-asn-block' ), 'sudo fail2ban-client status' ),
			array( 'Imunify360', __( 'Uses its own ipsets and white/black lists. Its white list does not cancel the plugin\'s server-level drops, and the other way round.', 'country-asn-block' ), 'imunify360-agent whitelist ip list' ),
			array( 'Plesk Firewall / Plesk nginx', __( 'Plesk rewrites iptables when you apply firewall changes, and rewrites nginx files from templates. Put the plugin\'s nginx include in a custom template or /etc/nginx/conf.d, and use the "nft" backend.', 'country-asn-block' ), 'plesk bin ip_ban --info' ),
			array( 'iptables-legacy + nftables at the same time', __( 'Two separate rule sets are active and "iptables -L" shows only one of them. Hard to debug; the Server check report lists both.', 'country-asn-block' ), 'sudo iptables-legacy-save | head; sudo nft list ruleset | head' ),
			array( 'Docker', __( 'Containers with published ports bypass the INPUT chain (they use FORWARD), so server-level blocking does not protect a site that runs inside Docker. Site-level (WordPress) blocking still works.', 'country-asn-block' ), 'sudo iptables -L DOCKER-USER -n' ),
			array( __( 'Other WordPress security plugins (Wordfence, Solid Security, All-In-One WP Security)', 'country-asn-block' ), __( 'Their country blocking runs too; a visitor allowed here can be blocked there. Their login limits and this plugin do not interfere.', 'country-asn-block' ), __( 'Check their "country blocking" pages', 'country-asn-block' ) ),
			array( __( 'Cloudflare WAF, hosting or cloud firewalls', 'country-asn-block' ), __( 'They run before the visitor reaches the server and cannot be seen from here. A block there looks like the site is down for that visitor.', 'country-asn-block' ), __( 'Check your Cloudflare / hosting panel', 'country-asn-block' ) ),
		);
	}

	/**
	 * Render both tables (Help tab).
	 *
	 * @return void
	 */
	public static function render() {
		echo '<section class="casnb-card" id="casnb-who-needs"><h2>' . esc_html__( 'Who needs to reach your site, and what blocking can break', 'country-asn-block' ) . '</h2>';
		echo '<p>' . esc_html__( 'This plugin blocks INCOMING connections only (visits to your website). Everything your server downloads itself (updates, packages, e-mail sending) is outgoing and keeps working. The rows marked "in" are services that must reach your site; blocking their network or country breaks the feature named.', 'country-asn-block' ) . '</p>';
		echo '<p class="casnb-error">' . esc_html__( 'Checked on 2026-12-09. Networks and countries change and may be incomplete or wrong for your server. Test any address on the Overview tab before you block a whole network.', 'country-asn-block' ) . '</p>';
		echo '<div class="casnb-scroll"><table class="widefat striped casnb-table"><thead><tr><th>' . esc_html__( 'Service', 'country-asn-block' ) . '</th><th>' . esc_html__( 'Direction', 'country-asn-block' ) . '</th><th>' . esc_html__( 'If blocked', 'country-asn-block' ) . '</th><th>' . esc_html__( 'Network (ASN)', 'country-asn-block' ) . '</th><th>' . esc_html__( 'Countries', 'country-asn-block' ) . '</th></tr></thead><tbody>';
		foreach ( self::who_needs() as $r ) {
			echo '<tr><td>' . esc_html( $r[0] ) . '</td><td>' . esc_html( 'in' === $r[1] ? __( 'in (can be blocked)', 'country-asn-block' ) : __( 'out (never blocked)', 'country-asn-block' ) ) . '</td><td>' . esc_html( $r[2] ) . '</td><td>' . esc_html( $r[3] ) . '</td><td>' . esc_html( $r[4] ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
		echo '<p>' . esc_html__( 'To keep blocking on while something must get through: add its network to "Always allow these ASNs" (Blocking rules tab, ready-made lists for search engines and social networks), add its addresses to the allow list, or use "Pause blocking" on the Overview tab for a few hours.', 'country-asn-block' ) . '</p></section>';

		echo '<section class="casnb-card" id="casnb-conflicts"><h2>' . esc_html__( 'Conflicts with other firewalls (server level)', 'country-asn-block' ) . '</h2>';
		echo '<p>' . esc_html__( 'Site-level blocking (inside WordPress) does not touch any firewall. The optional server-level part adds its own nftables table (or iptables chain with ipset sets) that drops web traffic (port 443, and port 80 if you choose) from blocked networks. It never touches SSH, other ports or outgoing traffic. Other firewalls keep running next to it:', 'country-asn-block' ) . '</p>';
		echo '<div class="casnb-scroll"><table class="widefat striped casnb-table"><thead><tr><th>' . esc_html__( 'Tool', 'country-asn-block' ) . '</th><th>' . esc_html__( 'What can happen and what it means', 'country-asn-block' ) . '</th><th>' . esc_html__( 'Check before (read only)', 'country-asn-block' ) . '</th></tr></thead><tbody>';
		foreach ( self::conflicts() as $r ) {
			echo '<tr><td>' . esc_html( $r[0] ) . '</td><td>' . esc_html( $r[1] ) . '</td><td><code dir="ltr">' . esc_html( $r[2] ) . '</code></td></tr>';
		}
		echo '</tbody></table></div>';
		echo '<p>' . esc_html__( 'Before installing the server part: run the read-only "Server check" (step 1 and the existing-blocks report), and save a copy of the current rules: sudo nft list ruleset > ~/firewall-before.txt; sudo iptables-save > ~/iptables-before.txt. To undo the plugin\'s server rules at any time: sudo casnb-apply --remove.', 'country-asn-block' ) . '</p></section>';
	}
}
