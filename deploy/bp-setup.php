<?php
/**
 * Plugin Name: Běžec Podblanicka – nastavení testovacího webu
 * Description: Po instalaci WordPressu sám zapne plugin a téma, nastaví češtinu, Prahu, trvalé odkazy a skryje web před vyhledávači. Nasazuje se jen na testovací web (pension48.cz/bp).
 */

defined( 'ABSPATH' ) || exit;

// Testovací web smí vydat obsah pro přenos na ostrý web (viz plugin, includes/prenos.php).
define( 'BP_PRENOS_EXPORT', true );

add_action( 'init', function () {
	if ( wp_installing() || ! is_blog_installed() || get_option( 'bp_test_setup' ) === '2' ) {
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
	update_option( 'blog_public', 0 ); // testovací web nechceme ve vyhledávačích
	update_option( 'default_comment_status', 'closed' );
	global $wp_rewrite;
	$wp_rewrite->set_permalink_structure( '/%postname%/' );
	update_option( 'bp_flush_rewrites', 1 );
	update_option( 'bp_test_setup', '2' );
}, 1 );

/*
 * Hezké adresy bez „/index.php/“. Hosting mod_rewrite má (viz .htaccess), jen ho
 * WordPress neumí poznat a sám přidá do adres index.php. Pak adresa závodu bez
 * index.php vrací 404 a odkazy vypadají ošklivě.
 */
add_filter( 'got_url_rewrite', '__return_true' );
add_action( 'init', function () {
	if ( wp_installing() || ! is_blog_installed() ) {
		return;
	}
	if ( 0 === strpos( (string) get_option( 'permalink_structure' ), '/index.php' ) ) {
		global $wp_rewrite;
		$wp_rewrite->set_permalink_structure( '/%postname%/' );
		update_option( 'bp_flush_rewrites', 1 );
	}
}, 2 );
