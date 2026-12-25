<?php
/**
 * Plugin Name: Běžec Podblanicka – nastavení ostrého webu
 * Description: Po instalaci WordPressu sám zapne plugin a téma, nastaví češtinu, Prahu a trvalé odkazy. Nasazuje se na ostrý web (Forpsi).
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', function () {
	if ( wp_installing() || ! is_blog_installed() || get_option( 'bp_ostry_setup' ) === '1' ) {
		return;
	}
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	if ( ! is_plugin_active( 'bp-serial/bp-serial.php' ) && file_exists( WP_PLUGIN_DIR . '/bp-serial/bp-serial.php' ) ) {
		activate_plugin( 'bp-serial/bp-serial.php' );
	}
	if ( get_stylesheet() !== 'bezecpodblanicka' && wp_get_theme( 'bezecpodblanicka' )->exists() ) {
		switch_theme( 'bezecpodblanicka' );
	}
	update_option( 'timezone_string', 'Europe/Prague' );
	update_option( 'date_format', 'j. n. Y' );
	update_option( 'time_format', 'G:i' );
	update_option( 'start_of_week', 1 );
	update_option( 'default_comment_status', 'closed' );
	global $wp_rewrite;
	$wp_rewrite->set_permalink_structure( '/%postname%/' );
	update_option( 'bp_flush_rewrites', 1 );
	update_option( 'bp_ostry_setup', '1' );
}, 1 );

// Po přenosu dat z testovacího webu: plugin a téma musí zůstat zapnuté.
add_action( 'init', function () {
	if ( wp_installing() || ! is_blog_installed() ) {
		return;
	}
	if ( get_stylesheet() !== 'bezecpodblanicka' && wp_get_theme( 'bezecpodblanicka' )->exists() ) {
		switch_theme( 'bezecpodblanicka' );
	}
}, 2 );
