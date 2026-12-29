<?php
/** Měření: skript ve stránce a příjem zpráv z prohlížeče. */

defined( 'ABSPATH' ) || exit;

function bps_sign( $data ) {
	return hash_hmac( 'md5', $data, (string) get_option( 'bps_klic' ) );
}

/**
 * Skript na konci stránky. Cesta i titulek jsou podepsané, takže nejdou podvrhnout
 * adresy, které na webu nejsou. Obsah je pro všechny stejný, smí tedy do cache.
 * Pošle se, až když je stránka opravdu vidět (ne při přednačtení na pozadí).
 */
add_action( 'wp_footer', function () {
	if ( is_user_logged_in() || is_404() || is_preview() || is_customize_preview() ) {
		return;
	}
	$path = (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '/' ), PHP_URL_PATH ); // phpcs:ignore WordPress.Security
	$path = mb_substr( wp_check_invalid_utf8( rawurldecode( $path ), true ), 0, 190 );
	$data = base64_encode( (string) wp_json_encode( array( $path ?: '/', mb_substr( html_entity_decode( wp_get_document_title(), ENT_QUOTES, 'UTF-8' ), 0, 190 ) ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	?>
<script>
(function(d,n){
var hotovo=0;
function posli(){
	if(hotovo||d.visibilityState!=='visible'||n.webdriver)return;
	hotovo=1;
	var r='',t='',nav=(performance.getEntriesByType&&performance.getEntriesByType('navigation')[0])||{};
	try{r=d.referrer?new URL(d.referrer).hostname:'';t=new URLSearchParams(location.search).get('utm_source')||(/[?&]fbclid=/.test(location.search)?'facebook':'');}catch(e){}
	if(nav.type==='reload'||nav.type==='back_forward'){r=location.hostname;t='';}
	var f=new FormData();
	f.append('d',<?php echo wp_json_encode( $data ); ?>);f.append('p',<?php echo wp_json_encode( bps_sign( $data ) ); ?>);f.append('r',r);f.append('t',t);
	var u=<?php echo wp_json_encode( rest_url( 'bp-web/v1/z' ) ); ?>;
	if(!(n.sendBeacon&&n.sendBeacon(u,f))&&window.fetch)fetch(u,{method:'POST',body:f,keepalive:true}).catch(function(){});
}
setTimeout(posli,800);
d.addEventListener('visibilitychange',function(){setTimeout(posli,800);});
})(document,navigator);
</script>
	<?php
}, 100 );

/** Kdo se přihlašuje do administrace, toho prohlížeč se nepočítá ani po odhlášení. */
function bps_mark_browser() {
	if ( is_user_logged_in() && empty( $_COOKIE[ BPS_COOKIE ] ) && ! wp_doing_ajax() && ! headers_sent() ) {
		setcookie( BPS_COOKIE, '1', array(
			'expires'  => time() + YEAR_IN_SECONDS,
			'path'     => COOKIEPATH ?: '/',
			'domain'   => (string) COOKIE_DOMAIN,
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		) );
	}
}
add_action( 'admin_init', 'bps_mark_browser' );

add_action( 'rest_api_init', function () {
	register_rest_route( 'bp-web/v1', '/z', array(
		'methods'             => 'POST',
		'permission_callback' => '__return_true',
		'callback'            => 'bps_receive',
	) );
} );

function bps_is_bot( $ua ) {
	return strlen( $ua ) < 20 || preg_match( '/(?<!cu)bot\b|bot[\/;_-]|crawl|spider|slurp|facebookexternalhit|headless|lighthouse|pagespeed|gtmetrix|pingdom|uptime|monitor|scan|curl|wget|python|java\/|okhttp|go-http|phantom|selenium|puppeteer|playwright/i', $ua );
}

/** IP jen pro výpočet otisku. Za proxy hostingu je skutečná adresa v X-Forwarded-For. */
function bps_ip() {
	$fwd = trim( explode( ',', (string) ( $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '' ) )[0] ); // phpcs:ignore WordPress.Security
	return filter_var( $fwd, FILTER_VALIDATE_IP ) ? $fwd : (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ); // phpcs:ignore WordPress.Security
}

/** Náhodná sůl na dnešek. Přepsáním včerejší soli přestane jít otisky zpětně spočítat. */
function bps_salt( $day ) {
	global $wpdb;
	$s = get_option( 'bps_sul' );
	if ( ! is_array( $s ) || $s[0] !== $day ) {
		$s = array( $day, bin2hex( random_bytes( 16 ) ) );
		update_option( 'bps_sul', $s );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}bps_lide WHERE den < %s", $day ) ); // phpcs:ignore WordPress.DB
	}
	return $s[1];
}

/** Odkud člověk přišel: [název zdroje, druh zdroje]. */
function bps_source( $ref, $utm ) {
	$utm    = mb_strtolower( trim( $utm ) );
	$src    = '' !== $utm ? $utm : preg_replace( '/^www\./', '', strtolower( trim( $ref ) ) );
	$direct = array( 'Přímo nebo neznámo', 'Přímo' );
	// Vlastní web jako zdroj = návrat po delší pauze nebo obnovení stránky.
	if ( '' === $src || ( '' === $utm && preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) === $src ) ) {
		return $direct;
	}
	$known = array(
		'Odkazující weby' => array(
			'E-mail' => '/^(e?mail|newsletter)$|^(e?mail|outlook|webmail)\.|android\.gm$/',
		),
		'Sociální sítě'   => array(
			'Facebook'  => '/^(fb|facebook)$|(^|\.)(facebook\.com|fb\.me|fb\.com)$|facebook\.(katana|lite)/',
			'Messenger' => '/^messenger$|(^|\.)messenger\.com$|facebook\.orca/',
			'Instagram' => '/^(ig|instagram)$|(^|\.)instagram\.com$|instagram\.android/',
			'WhatsApp'  => '/^whatsapp$|(^|\.)(whatsapp\.com|wa\.me)$/',
			'X (Twitter)' => '/^twitter$|(^|\.)(t\.co|twitter\.com|x\.com)$/',
			'YouTube'   => '/^youtube$|(^|\.)(youtube\.com|youtu\.be)$/',
			'Strava'    => '/^strava$|(^|\.)strava\.com$/',
			'TikTok'    => '/^tiktok$|(^|\.)tiktok\.com$/',
			'LinkedIn'  => '/^linkedin$|(^|\.)(linkedin\.com|lnkd\.in)$/',
		),
		'Vyhledávače'     => array(
			'Google'     => '/^google$|^google\.[a-z.]{2,6}$|googlequicksearchbox/',
			'Seznam'     => '/^seznam$|^(search\.)?seznam\.cz$/',
			'Bing'       => '/(^|\.)bing\.com$/',
			'DuckDuckGo' => '/(^|\.)duckduckgo\.com$/',
			'Yahoo'      => '/(^|\.)search\.yahoo\.com$/',
			'Ecosia'     => '/(^|\.)ecosia\.org$/',
			'Centrum'    => '/^search\.centrum\.cz$/',
		),
	);
	foreach ( $known as $group => $list ) {
		foreach ( $list as $name => $re ) {
			if ( preg_match( $re, $src ) ) {
				return array( $name, $group );
			}
		}
	}
	return array( preg_match( '/^[\p{L}\p{N}._ -]{1,80}$/u', $src ) ? $src : 'Ostatní', 'Odkazující weby' );
}

/** Přičte k dennímu součtu. */
function bps_add( $day, $kind, $name, $title, $user, $visit ) {
	global $wpdb;
	$wpdb->query( $wpdb->prepare( // phpcs:ignore WordPress.DB
		"INSERT INTO {$wpdb->prefix}bps_dny (den, druh, klic, nazev, titulek, uzivatele, navstevy, zobrazeni) VALUES (%s, %s, %s, %s, %s, %d, %d, 1)
		ON DUPLICATE KEY UPDATE titulek = VALUES(titulek), uzivatele = uzivatele + VALUES(uzivatele), navstevy = navstevy + VALUES(navstevy), zobrazeni = zobrazeni + 1",
		$day, $kind, md5( $name ), $name, $title, $user, $visit
	) );
}

function bps_receive( WP_REST_Request $req ) {
	global $wpdb;
	$done = new WP_REST_Response( null, 204 );
	$done->header( 'Cache-Control', 'no-store' );

	$get  = function ( $k ) use ( $req ) {
		$v = $req->get_param( $k );
		return is_string( $v ) ? $v : '';
	};
	$data = $get( 'd' );
	if ( '' === $data || ! hash_equals( bps_sign( $data ), $get( 'p' ) ) ) {
		return new WP_REST_Response( null, 400 );
	}
	$ua = (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' ); // phpcs:ignore WordPress.Security
	if ( ! empty( $_COOKIE[ BPS_COOKIE ] ) || bps_is_bot( $ua ) ) {
		return $done;
	}
	foreach ( array_keys( $_COOKIE ) as $c ) {
		if ( 0 === strpos( (string) $c, 'wordpress_logged_in_' ) ) {
			return $done;
		}
	}
	list( $path, $title ) = json_decode( base64_decode( $data ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions

	$day  = wp_date( 'Y-m-d' );
	$now  = time();
	$who  = bps_ip() . '|' . $ua;
	$salt = bps_salt( $day );
	$hash = hash_hmac( 'md5', $who, $salt );
	$t    = $wpdb->prefix . 'bps_lide';

	// phpcs:disable WordPress.DB
	$user  = (int) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO $t (otisk, den, druh, naposledy, pocet) VALUES (%s, %s, 'clovek', %d, 1)", $hash, $day, $now ) );
	$visit = $user;
	if ( ! $user ) {
		// Víc než 500 zobrazení za den z jednoho prohlížeče není člověk.
		if ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT pocet FROM $t WHERE otisk = %s", $hash ) ) >= 500 ) {
			return $done;
		}
		$visit = (int) $wpdb->query( $wpdb->prepare( "UPDATE $t SET naposledy = %d, pocet = pocet + 1 WHERE otisk = %s AND naposledy < %d", $now, $hash, $now - BPS_VISIT_GAP ) );
		if ( ! $visit ) {
			$wpdb->query( $wpdb->prepare( "UPDATE $t SET naposledy = %d, pocet = pocet + 1 WHERE otisk = %s", $now, $hash ) );
		}
	}
	$page_user = (int) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO $t (otisk, den, druh, naposledy, pocet) VALUES (%s, %s, 'stranka', %d, 1)", hash_hmac( 'md5', $who . '|' . $path, $salt ), $day, $now ) );

	bps_add( $day, 'celkem', '', '', $user, $visit );
	bps_add( $day, 'stranka', $path, $title, $page_user, $visit );
	if ( $visit ) {
		// Zdroj a zařízení patří k návštěvě, ne ke každému zobrazení.
		list( $src, $group ) = bps_source( $get( 'r' ), $get( 't' ) );
		if ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}bps_dny WHERE den = %s AND druh = 'zdroj'", $day ) ) >= 200 ) {
			list( $src, $group ) = array( 'Ostatní', 'Odkazující weby' );
		}
		bps_add( $day, 'zdroj', $src, $group, $user, 1 );
		bps_add( $day, 'zarizeni', preg_match( '/Mobi|Android|iPhone|iPad|Tablet/i', $ua ) ? 'Mobil a tablet' : 'Počítač', '', $user, 1 );
	}
	// phpcs:enable
	return $done;
}
