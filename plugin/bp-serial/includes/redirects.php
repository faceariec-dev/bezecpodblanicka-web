<?php
/**
 * Přesměrování starých adres z Drupalu (seznam v Nastavení → Běžec Podblanicka).
 */

defined( 'ABSPATH' ) || exit;

add_action( 'template_redirect', function () {
	if ( ! is_404() ) {
		return;
	}
	$rules = trim( (string) get_option( 'bp_redirects', '' ) );
	if ( '' === $rules ) {
		return;
	}
	$path = '/' . trim( (string) wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) ), PHP_URL_PATH ), '/' );
	// Web v podsložce (např. /bp) nebo adresy s /index.php: staré adresy jsou vztažené ke kořeni webu.
	$home = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
	if ( $home && 0 === strpos( $path . '/', $home . '/' ) ) {
		$path = '/' . ltrim( substr( $path, strlen( $home ) ), '/' );
	}
	$path = preg_replace( '#^/index\.php(?=/|$)#', '', $path );
	$path = '/' . trim( $path, '/' );
	foreach ( preg_split( '/\R/', $rules ) as $line ) {
		$parts = preg_split( '/\s+/', trim( $line ) );
		if ( count( $parts ) < 2 ) {
			continue;
		}
		$from = '/' . trim( (string) wp_parse_url( $parts[0], PHP_URL_PATH ), '/' );
		if ( $from === $path || rawurldecode( $from ) === rawurldecode( $path ) ) {
			$to = $parts[1];
			if ( 0 === strpos( $to, '/' ) ) {
				$to = home_url( $to );
			}
			wp_redirect( esc_url_raw( $to ), 301 ); // phpcs:ignore WordPress.Security.SafeRedirect
			exit;
		}
	}
}, 1 );
