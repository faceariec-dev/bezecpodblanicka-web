<?php
/**
 * Jednorázový přenos dat z testovacího webu na ostrý web (Forpsi, MySQL).
 *
 * Export (GET /wp-json/bp/v1/prenos/export) běží jen tam, kde je definována
 * konstanta BP_PRENOS_EXPORT (nastavuje ji mu-plugin testovacího webu). Vydává
 * jen obsah webu: závody, ročníky, sponzory, přílohy, pořadí a nastavení.
 * Uživatelé, hesla, klíče a dočasná data se nepřenášejí.
 *
 * Import (POST /wp-json/bp/v1/prenos/import) přijme data jen s tokenem, který
 * se odvodí z hesla k databázi cílového webu. Zná ho tedy jen ten, kdo má
 * přístup k databázi (workflow nasazení na GitHubu).
 */

defined( 'ABSPATH' ) || exit;

/** Tabulky s obsahem (bez prefixu). Uživatelé se nepřenášejí. */
function bp_prenos_tables() {
	return array( 'options', 'posts', 'postmeta', 'terms', 'term_taxonomy', 'term_relationships', 'termmeta', 'bp_poradi' );
}

/** Volby, které patří konkrétní instalaci, ne obsahu. */
function bp_prenos_skip_option( $name ) {
	$exact = array( 'siteurl', 'home', 'active_plugins', 'template', 'stylesheet', 'db_version', 'initial_db_version', 'db_upgraded', 'cron', 'rewrite_rules', 'recently_activated', 'admin_email', 'new_admin_email', 'admin_email_lifespan', 'fresh_site', 'blog_public', 'uninstall_plugins', 'auto_core_update_notified', 'bp_test_setup', 'bp_ostry_setup', 'can_compress_scripts', 'https_detection_errors', 'recovery_keys', 'theme_switched', 'auto_update_core_dev', 'auto_update_core_minor', 'auto_update_core_major', 'mailserver_pass', 'mailserver_login' );
	if ( in_array( $name, $exact, true ) ) {
		return true;
	}
	return (bool) preg_match( '/^(_site)?_transient_|_(key|salt)$|^(auth|secure_auth|logged_in|nonce)_|^widget_recent|^bp_data_fix_lock$/', $name );
}

function bp_prenos_token() {
	return ( defined( 'DB_PASSWORD' ) && '' !== DB_PASSWORD ) ? hash_hmac( 'sha256', 'bp-prenos', DB_PASSWORD ) : '';
}

add_action( 'rest_api_init', function () {
	if ( defined( 'BP_PRENOS_EXPORT' ) && BP_PRENOS_EXPORT ) {
		register_rest_route( 'bp/v1', '/prenos/export', array(
			'methods'             => 'GET',
			'permission_callback' => '__return_true',
			'callback'            => 'bp_prenos_export',
		) );
	}
	register_rest_route( 'bp/v1', '/prenos/import', array(
		'methods'             => 'POST',
		'permission_callback' => function ( WP_REST_Request $r ) {
			$t = bp_prenos_token();
			return '' !== $t && hash_equals( $t, (string) $r->get_header( 'x-bp-token' ) );
		},
		'callback'            => 'bp_prenos_import',
	) );
	register_rest_route( 'bp/v1', '/prenos/galerie', array(
		'methods'             => 'POST',
		'permission_callback' => function ( WP_REST_Request $r ) {
			$t = bp_prenos_token();
			return '' !== $t && hash_equals( $t, (string) $r->get_header( 'x-bp-token' ) );
		},
		'callback'            => 'bp_prenos_galerie',
	) );
} );

/**
 * Doplnění jedné fotky do galerie závodu (chybějící galerie ze starého webu).
 * Tělo: {"zavod":{nazev,datum,typ,klic…},"fotka":{"url":"původní adresa","data":"base64","fotograf":""},"poradi":3}
 * Fotka se stejnou původní adresou se podruhé neuloží.
 */
function bp_prenos_galerie( WP_REST_Request $r ) {
	$b = $r->get_json_params();
	$z = (array) ( $b['zavod'] ?? array() );
	$f = (array) ( $b['fotka'] ?? array() );
	if ( empty( $z['nazev'] ) || empty( $z['datum'] ) || empty( $f['url'] ) || empty( $f['data'] ) ) {
		return new WP_Error( 'bp', 'chybí údaje', array( 'status' => 400 ) );
	}
	unset( $z['fotky'], $z['vysledky_soubory'] );
	$race = bp_import_race( $z );
	if ( is_wp_error( $race ) ) {
		return $race;
	}
	$src = esc_url_raw( $f['url'] );
	if ( $att = bp_import_find_attachment( $src ) ) {
		return array( 'zavod' => $race, 'fotka' => $att, 'nova' => false );
	}
	$name = sanitize_file_name( rawurldecode( basename( (string) wp_parse_url( $src, PHP_URL_PATH ) ) ) ) ?: 'foto.jpg';
	$dir  = trailingslashit( get_temp_dir() ) . 'bp-galerie-' . wp_generate_password( 8, false );
	wp_mkdir_p( $dir );
	$tmp = $dir . '/' . $name;
	file_put_contents( $tmp, base64_decode( (string) $f['data'] ) ); // phpcs:ignore
	$fotograf = sanitize_text_field( $f['fotograf'] ?? '' );
	$sub      = '/zavody/' . substr( $z['datum'], 0, 4 ) . '/' . get_post_field( 'post_name', $race );
	$att      = bp_import_file( array( 'soubor' => $tmp, 'popis' => $z['nazev'] . ' ' . substr( $z['datum'], 0, 4 ) ), $race, $sub, array( '_bp_gallery' => 1, '_bp_fotograf' => $fotograf ), '' );
	@unlink( $tmp ); // phpcs:ignore
	@rmdir( $dir ); // phpcs:ignore
	if ( is_wp_error( $att ) ) {
		return $att;
	}
	update_post_meta( $att, '_bp_import_zdroj', $src );
	wp_update_post( array( 'ID' => $att, 'menu_order' => (int) ( $b['poradi'] ?? 0 ), 'post_excerpt' => $fotograf ? 'Foto: ' . $fotograf : '' ) );
	if ( function_exists( 'bp_cache_flush' ) ) {
		bp_cache_flush();
	}
	return array( 'zavod' => $race, 'fotka' => $att, 'nova' => true );
}

/**
 * ?co=prehled            seznam tabulek s počty řádků a adresa webu
 * ?co=tabulka&t=posts&od=0&po=500   řádky tabulky
 * ?co=soubory            seznam souborů v uploads (relativní cesty)
 */
function bp_prenos_export( WP_REST_Request $r ) {
	global $wpdb;
	$co = (string) $r->get_param( 'co' );
	if ( 'prehled' === $co ) {
		$out = array();
		foreach ( bp_prenos_tables() as $t ) {
			$out[ $t ] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}{$t}" ); // phpcs:ignore WordPress.DB
		}
		return array( 'home' => home_url(), 'tabulky' => $out );
	}
	if ( 'tabulka' === $co ) {
		$t = (string) $r->get_param( 't' );
		if ( ! in_array( $t, bp_prenos_tables(), true ) ) {
			return new WP_Error( 'bp', 'neznámá tabulka', array( 'status' => 400 ) );
		}
		$od   = max( 0, (int) $r->get_param( 'od' ) );
		$po   = min( 2000, max( 1, (int) ( $r->get_param( 'po' ) ?: 500 ) ) );
		$rows = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}{$t} LIMIT $po OFFSET $od", ARRAY_A ); // phpcs:ignore WordPress.DB
		$next = count( $rows ) >= $po ? $od + $po : null;
		if ( 'options' === $t ) {
			$rows = array_values( array_filter( $rows, function ( $row ) {
				return ! bp_prenos_skip_option( $row['option_name'] );
			} ) );
		}
		return array( 'radky' => $rows, 'dalsi' => $next );
	}
	if ( 'soubory' === $co ) {
		$base = wp_upload_dir()['basedir'];
		$out  = array();
		if ( is_dir( $base ) ) {
			$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $base, FilesystemIterator::SKIP_DOTS ) );
			foreach ( $it as $f ) {
				if ( $f->isFile() ) {
					$rel = ltrim( str_replace( '\\', '/', substr( $f->getPathname(), strlen( $base ) ) ), '/' );
					if ( ! preg_match( '#(^|/)\.|\.php$#i', $rel ) ) {
						$out[] = $rel;
					}
				}
			}
		}
		sort( $out );
		return array( 'zaklad' => wp_upload_dir()['baseurl'], 'soubory' => $out );
	}
	return new WP_Error( 'bp', 'co=prehled|tabulka|soubory', array( 'status' => 400 ) );
}

/** Nahradí starou adresu webu novou i v serializovaných datech. */
function bp_prenos_replace( $v, $from, $to ) {
	if ( is_string( $v ) ) {
		if ( is_serialized( $v ) ) {
			$u = @unserialize( $v, array( 'allowed_classes' => false ) ); // phpcs:ignore
			if ( false !== $u || 'b:0;' === $v ) {
				return serialize( bp_prenos_replace( $u, $from, $to ) ); // phpcs:ignore
			}
		}
		return str_replace( $from, $to, $v );
	}
	if ( is_array( $v ) ) {
		foreach ( $v as $k => $x ) {
			$v[ $k ] = bp_prenos_replace( $x, $from, $to );
		}
	}
	return $v;
}

/**
 * Tělo: {"krok":"tabulka","t":"posts","prvni":true,"z":"https://stary/bp","radky":[…]}
 *       {"krok":"hotovo"}
 */
function bp_prenos_import( WP_REST_Request $r ) {
	global $wpdb;
	$b    = $r->get_json_params();
	$krok = $b['krok'] ?? '';
	if ( 'tabulka' === $krok ) {
		$t = (string) ( $b['t'] ?? '' );
		if ( ! in_array( $t, bp_prenos_tables(), true ) ) {
			return new WP_Error( 'bp', 'neznámá tabulka', array( 'status' => 400 ) );
		}
		if ( 'bp_poradi' === $t && function_exists( 'bp_standings_install' ) ) {
			bp_standings_install();
		}
		$table = $wpdb->prefix . $t;
		if ( ! empty( $b['prvni'] ) && 'options' !== $t ) {
			$wpdb->query( "DELETE FROM $table" ); // phpcs:ignore WordPress.DB
		}
		$from  = untrailingslashit( (string) ( $b['z'] ?? '' ) );
		$to    = untrailingslashit( home_url() );
		$cols  = $wpdb->get_col( "SHOW COLUMNS FROM $table" ); // phpcs:ignore WordPress.DB
		$admin = (int) ( get_users( array( 'role' => 'administrator', 'number' => 1, 'orderby' => 'ID', 'fields' => 'ID' ) )[0] ?? 1 );
		$n     = 0;
		foreach ( (array) ( $b['radky'] ?? array() ) as $row ) {
			$row = array_intersect_key( (array) $row, array_flip( $cols ) );
			if ( 'options' === $t && ( empty( $row['option_name'] ) || bp_prenos_skip_option( $row['option_name'] ) ) ) {
				continue;
			}
			if ( $from && $from !== $to ) {
				foreach ( $row as $k => $v ) {
					if ( is_string( $v ) && false !== strpos( $v, $from ) ) {
						$row[ $k ] = bp_prenos_replace( $v, $from, $to );
					}
				}
			}
			if ( 'posts' === $t ) {
				$row['post_author'] = $admin;
			}
			if ( 'options' === $t ) {
				unset( $row['option_id'] );
			}
			$ok = $wpdb->replace( $table, $row );
			$n += $ok ? 1 : 0;
		}
		return array( 'ulozeno' => $n );
	}
	if ( 'hotovo' === $krok ) {
		wp_cache_flush();
		update_option( 'bp_flush_rewrites', 1 );
		if ( function_exists( 'bp_cache_flush' ) ) {
			bp_cache_flush();
		}
		update_option( 'bp_prenos_hotovo', current_time( 'mysql' ) );
		$c = array();
		foreach ( bp_prenos_tables() as $t ) {
			$c[ $t ] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}{$t}" ); // phpcs:ignore WordPress.DB
		}
		return array( 'tabulky' => $c );
	}
	return new WP_Error( 'bp', 'krok=tabulka|hotovo', array( 'status' => 400 ) );
}
