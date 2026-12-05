<?php
/**
 * Plugin Name: Běžec Podblanicka – seriál
 * Description: Závody, ročníky, termínovka, fotky (role Fotograf), průběžné pořadí s hledáním, sponzoři a kontaktní formulář pro web bezecpodblanicka.cz.
 * Version: 1.0.0
 * Requires at least: 6.4
 * Requires PHP: 8.0
 * Author: Běžec Podblanicka
 * Text Domain: bp-serial
 * License: GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

define( 'BP_VERSION', '1.1.2' );
define( 'BP_FILE', __FILE__ );
define( 'BP_DIR', plugin_dir_path( __FILE__ ) );
define( 'BP_URL', plugin_dir_url( __FILE__ ) );

require_once BP_DIR . 'includes/helpers.php';
require_once BP_DIR . 'includes/post-types.php';
require_once BP_DIR . 'includes/race-fields.php';
require_once BP_DIR . 'includes/season-fields.php';
require_once BP_DIR . 'includes/admin-tools.php';
require_once BP_DIR . 'includes/photos.php';
require_once BP_DIR . 'includes/standings.php';
require_once BP_DIR . 'includes/ical.php';
require_once BP_DIR . 'includes/contact.php';
require_once BP_DIR . 'includes/settings.php';
require_once BP_DIR . 'includes/sponsors.php';
require_once BP_DIR . 'includes/redirects.php';
require_once BP_DIR . 'includes/page-cache.php';
require_once BP_DIR . 'includes/import.php';
require_once BP_DIR . 'includes/link-fixes.php';

register_activation_hook( __FILE__, 'bp_activate' );
register_deactivation_hook( __FILE__, 'flush_rewrite_rules' );

/**
 * Aktivace: role, tabulka pořadí, stránka Kontakt, přepisovací pravidla.
 */
function bp_activate() {
	bp_register_post_types();
	bp_register_rewrites();
	bp_add_roles();
	bp_standings_install();
	bp_create_default_pages();
	update_option( 'bp_version', BP_VERSION );
	flush_rewrite_rules();
}

add_action( 'plugins_loaded', function () {
	if ( get_option( 'bp_version' ) !== BP_VERSION ) {
		bp_add_roles();
		bp_standings_install();
		update_option( 'bp_version', BP_VERSION );
		update_option( 'bp_flush_rewrites', 1 );
		// Nová verze může číst soubory pořadí jinak (např. kategorie): načíst je znovu na pozadí.
		if ( ! wp_next_scheduled( 'bp_standings_reimport_all' ) ) {
			wp_schedule_single_event( time() + 10, 'bp_standings_reimport_all' );
		}
		// Opravy dat (nové adresy výsledků, doplněné pořadí).
		if ( ! wp_next_scheduled( 'bp_link_fix_run' ) ) {
			wp_schedule_single_event( time() + 20, 'bp_link_fix_run' );
		}
	}
} );

add_action( 'init', function () {
	if ( get_option( 'bp_flush_rewrites' ) ) {
		delete_option( 'bp_flush_rewrites' );
		flush_rewrite_rules();
	}
}, 99 );

function bp_create_default_pages() {
	if ( ! get_page_by_path( 'kontakt' ) ) {
		wp_insert_post( array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => 'Kontakt',
			'post_name'    => 'kontakt',
			'post_content' => "<!-- wp:paragraph -->\n<p>Dotazy k jednotlivým závodům (přihlášky, startovné, výsledky) řeší pořadatel. Kontakt najdete v propozicích závodu.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:shortcode -->\n[bp_kontakt]\n<!-- /wp:shortcode -->",
		) );
	}
}
