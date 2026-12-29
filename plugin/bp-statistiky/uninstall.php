<?php
/** Smazání pluginu v administraci: pryč jdou i naměřená data. */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}bps_dny" ); // phpcs:ignore WordPress.DB
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}bps_lide" ); // phpcs:ignore WordPress.DB
delete_option( 'bps_verze' );
delete_option( 'bps_sul' );
delete_option( 'bps_klic' );
