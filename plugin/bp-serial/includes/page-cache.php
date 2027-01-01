<?php
/**
 * Jednoduchá cache celých stránek pro nepřihlášené návštěvníky.
 *
 * Na sdíleném hostingu (zvlášť s databází SQLite) trvá sestavení stránky
 * WordPressem znatelně dlouho. Hotové HTML se proto uloží do souboru
 * ve wp-content/cache/bp/ a dalším návštěvníkům se pošle rovnou.
 *
 * - Platí nejvýš hodinu a jen v rámci dne (příští závod se přepíná podle data).
 * - Smaže se celá při jakékoli změně obsahu (závod, ročník, fotky, nastavení).
 * - Přihlášení uživatelé, formuláře a hledání (adresy s ?) se necachují.
 * - Hlavička Server-Timing ukazuje, jak dlouho stránka trvala (v prohlížeči F12 → Síť).
 *
 * Vypnout jde v wp-config.php: define( 'BP_PAGE_CACHE', false );
 */

defined( 'ABSPATH' ) || exit;

define( 'BP_CACHE_DIR', WP_CONTENT_DIR . '/cache/bp' );
define( 'BP_CACHE_TTL', HOUR_IN_SECONDS );

function bp_cache_enabled() {
	return ! ( defined( 'BP_PAGE_CACHE' ) && ! BP_PAGE_CACHE );
}

/** Lze tento požadavek obsloužit z cache? (bez dotazu do databáze) */
function bp_cache_request_ok() {
	if ( ! bp_cache_enabled() || PHP_SAPI === 'cli' ) {
		return false;
	}
	if ( 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! empty( $_SERVER['QUERY_STRING'] ) ) {
		return false;
	}
	if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return false;
	}
	$uri = (string) ( $_SERVER['REQUEST_URI'] ?? '' );
	if ( preg_match( '#/(wp-admin|wp-login\.php|wp-json|wp-content|wp-includes|xmlrpc\.php|feed)\b|\.ics$|sitemap#', $uri ) ) {
		return false;
	}
	foreach ( array_keys( $_COOKIE ) as $c ) {
		if ( 0 === strpos( $c, 'wordpress_logged_in_' ) || 0 === strpos( $c, 'wp-postpass_' ) || 0 === strpos( $c, 'comment_author_' ) ) {
			return false;
		}
	}
	return true;
}

function bp_cache_file() {
	$host = strtolower( (string) ( $_SERVER['HTTP_HOST'] ?? '' ) );
	$path = (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '/' ), PHP_URL_PATH );
	return BP_CACHE_DIR . '/' . md5( $host . $path ) . '.html';
}

/** Den, ke kterému je stránka platná (bez dotazu do DB: časové pásmo Praha). */
function bp_cache_day() {
	$tz = get_option( 'timezone_string' ) ?: 'Europe/Prague';
	try {
		return ( new DateTime( 'now', new DateTimeZone( $tz ) ) )->format( 'Y-m-d' );
	} catch ( Exception $e ) {
		return gmdate( 'Y-m-d' );
	}
}

/**
 * Otisk nasazení: čas změny souborů pluginu a tématu. Po každém nahrání
 * nové verze se změní, takže se staré stránky z cache přestanou posílat.
 */
function bp_cache_build() {
	static $b = null;
	if ( null === $b ) {
		$theme = WP_CONTENT_DIR . '/themes/' . get_option( 'stylesheet' ) . '/style.css';
		// Všechny soubory pluginu: FTP nahrává jen změněné, hlavní soubor se měnit nemusí.
		$m = (int) @filemtime( BP_FILE ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		foreach ( (array) glob( dirname( BP_FILE ) . '/includes/*.php' ) as $f ) {
			$m = max( $m, (int) @filemtime( $f ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		$t = (int) @filemtime( $theme ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		foreach ( (array) glob( dirname( $theme ) . '/*.php' ) as $f ) {
			$t = max( $t, (int) @filemtime( $f ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		$b = $m . '-' . $t;
	}
	return $b;
}

function bp_cache_marker() {
	return '<!-- bp-cache ' . bp_cache_day() . ' ' . bp_cache_build() . ' -->';
}

/** 1) Co nejdřív: pošli uloženou stránku. */
add_action( 'plugins_loaded', function () {
	if ( ! bp_cache_request_ok() ) {
		return;
	}
	$file = bp_cache_file();
	if ( ! is_readable( $file ) ) {
		return;
	}
	$age = time() - (int) filemtime( $file );
	$fh  = fopen( $file, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	$day = $fh ? trim( (string) fgets( $fh ) ) : '';
	if ( ! $fh || $age > BP_CACHE_TTL || $day !== bp_cache_marker() ) {
		if ( $fh ) {
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		return;
	}
	header( 'Content-Type: text/html; charset=UTF-8' );
	header( 'X-BP-Cache: HIT' );
	header( 'Server-Timing: wp;desc="z cache";dur=' . round( ( microtime( true ) - $_SERVER['REQUEST_TIME_FLOAT'] ) * 1000 ) );
	fpassthru( $fh );
	fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	exit;
}, 0 );

/** 2) Stránka se sestavuje: zachytit HTML a uložit. */
add_action( 'template_redirect', function () {
	if ( ! bp_cache_request_ok() || is_user_logged_in() || is_404() || is_search() || is_preview() || post_password_required() ) {
		if ( ! headers_sent() ) {
			header( 'Server-Timing: wp;desc="bez cache";dur=' . round( ( microtime( true ) - $_SERVER['REQUEST_TIME_FLOAT'] ) * 1000 ) );
		}
		return;
	}
	ob_start( function ( $html ) {
		$ms = round( ( microtime( true ) - $_SERVER['REQUEST_TIME_FLOAT'] ) * 1000 );
		if ( http_response_code() !== 200 || strlen( $html ) < 500 || false === stripos( $html, '</html>' ) ) {
			return $html;
		}
		foreach ( headers_list() as $h ) {
			if ( 0 === stripos( $h, 'content-type:' ) && false === stripos( $h, 'text/html' ) ) {
				return $html;
			}
		}
		if ( wp_mkdir_p( BP_CACHE_DIR ) ) {
			if ( ! file_exists( BP_CACHE_DIR . '/index.php' ) ) {
				file_put_contents( BP_CACHE_DIR . '/index.php', "<?php\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			}
			$tmp = bp_cache_file() . '.' . getmypid() . '.tmp';
			if ( false !== file_put_contents( $tmp, bp_cache_marker() . "\n" . $html ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
				rename( $tmp, bp_cache_file() );
			}
		}
		if ( ! headers_sent() ) {
			header( 'X-BP-Cache: MISS' );
			header( 'Server-Timing: wp;desc="sestaveno";dur=' . $ms );
		}
		return $html;
	} );
}, PHP_INT_MAX );

/** 3) Smazání cache při změně obsahu. */
function bp_cache_flush() {
	foreach ( (array) glob( BP_CACHE_DIR . '/*.html' ) as $f ) {
		@unlink( $f ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	}
}

add_action( 'save_post', function ( $id, $post ) {
	if ( 'revision' !== $post->post_type && 'auto-draft' !== $post->post_status ) {
		bp_cache_flush();
	}
}, 10, 2 );
foreach ( array( 'deleted_post', 'trashed_post', 'untrashed_post', 'add_attachment', 'edit_attachment', 'delete_attachment', 'switch_theme', 'wp_update_nav_menu', 'activated_plugin', 'deactivated_plugin', 'customize_save_after', 'upgrader_process_complete' ) as $hook ) {
	add_action( $hook, 'bp_cache_flush' );
}
add_action( 'updated_option', function ( $name ) {
	if ( 0 === strpos( $name, 'bp_' ) || in_array( $name, array( 'blogname', 'blogdescription', 'site_icon', 'permalink_structure', 'show_on_front', 'page_on_front' ), true ) ) {
		bp_cache_flush();
	}
} );
add_action( 'updated_post_meta', function ( $mid, $post_id ) {
	if ( in_array( get_post_type( $post_id ), array( 'bp_zavod', 'bp_rocnik', 'bp_sponzor' ), true ) ) {
		bp_cache_flush();
	}
}, 10, 2 );

/** Tlačítko v liště pro ruční smazání. */
add_action( 'admin_bar_menu', function ( $bar ) {
	if ( current_user_can( 'edit_others_posts' ) && bp_cache_enabled() ) {
		$bar->add_node( array(
			'id'    => 'bp-cache',
			'title' => 'Smazat cache',
			'href'  => wp_nonce_url( admin_url( 'admin-post.php?action=bp_cache_flush' ), 'bp_cache_flush' ),
		) );
	}
}, 100 );
add_action( 'admin_post_bp_cache_flush', function () {
	check_admin_referer( 'bp_cache_flush' );
	if ( current_user_can( 'edit_others_posts' ) ) {
		bp_cache_flush();
	}
	wp_safe_redirect( wp_get_referer() ?: admin_url() );
	exit;
} );
