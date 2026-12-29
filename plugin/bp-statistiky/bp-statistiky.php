<?php
/**
 * Plugin Name: Běžec Podblanicka – návštěvnost
 * Description: Lehké měření skutečné návštěvnosti: uživatelé, návštěvy a zobrazení přímo v administraci. Bez cookies pro návštěvníky, bez cizích služeb, bez robotů.
 * Version: 1.0.0
 * Requires at least: 6.4
 * Requires PHP: 8.0
 * Author: Běžec Podblanicka
 * License: GPL-2.0-or-later
 *
 * Jak to funguje:
 * - Stránka po načtení pošle z prohlížeče krátkou zprávu na web. Počítá se tedy
 *   i stránka z cache a naopak se nepočítá robot, který jen stahuje HTML.
 * - Uživatel = otisk (IP + prohlížeč + náhodná sůl platná jeden den). IP adresa
 *   se nikam neukládá, otisky se do dvou dnů mažou, zůstávají jen denní součty.
 * - Návštěva = příchod uživatele; po 30 minutách klidu se počítá nová.
 * - Přihlášení uživatelé webu a jejich prohlížeče se nepočítají.
 */

defined( 'ABSPATH' ) || exit;

define( 'BPS_VERSION', '1.0.0' );
define( 'BPS_VISIT_GAP', 30 * MINUTE_IN_SECONDS );
define( 'BPS_COOKIE', 'bps_nepocitat' );

require_once __DIR__ . '/mereni.php';
if ( is_admin() ) {
	require_once __DIR__ . '/prehled.php';
}

register_activation_hook( __FILE__, 'bps_install' );

add_action( 'plugins_loaded', function () {
	if ( get_option( 'bps_verze' ) !== BPS_VERSION ) {
		bps_install();
	}
} );

/** Dvě malé tabulky: denní součty (natrvalo) a denní otisky (mažou se). */
function bps_install() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$c = $wpdb->get_charset_collate();
	dbDelta( "CREATE TABLE {$wpdb->prefix}bps_dny (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  den date NOT NULL,
  druh varchar(10) NOT NULL,
  klic char(32) NOT NULL,
  nazev varchar(190) NOT NULL DEFAULT '',
  titulek varchar(190) NOT NULL DEFAULT '',
  uzivatele int(10) unsigned NOT NULL DEFAULT 0,
  navstevy int(10) unsigned NOT NULL DEFAULT 0,
  zobrazeni int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY den_druh_klic (den,druh,klic)
) $c;" );
	dbDelta( "CREATE TABLE {$wpdb->prefix}bps_lide (
  otisk char(32) NOT NULL,
  den date NOT NULL,
  druh varchar(10) NOT NULL,
  naposledy int(10) unsigned NOT NULL DEFAULT 0,
  pocet int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (otisk),
  KEY den (den),
  KEY druh_naposledy (druh,naposledy)
) $c;" );
	if ( ! get_option( 'bps_klic' ) ) {
		add_option( 'bps_klic', bin2hex( random_bytes( 16 ) ) );
	}
	update_option( 'bps_verze', BPS_VERSION );
}
