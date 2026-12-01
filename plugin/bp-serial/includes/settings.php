<?php
/**
 * Nastavení seriálu: kontaktní e-mail, krátký popis, Facebook.
 */

defined( 'ABSPATH' ) || exit;

function bp_settings_defaults() {
	return array(
		'bp_contact_email' => array( 'Kontaktní e-mail', 'email', 'info@bezecpodblanicka.cz', 'Sem chodí zprávy z formuláře a zobrazuje se v patičce.' ),
		'bp_about'         => array( 'Jak seriál funguje (krátce)', 'textarea', 'Body se sbírají na všech bodovaných závodech. Do celkového pořadí se počítá 11 nejlepších výsledků, hodnocen je, kdo má aspoň 4 závody. Oceňuje se 1.–6. místo v každé kategorii.', 'Text na úvodní stránce. Podrobnosti jsou v Pravidlech.' ),
		'bp_facebook'      => array( 'Facebook (odkaz)', 'url', '', '' ),
		'bp_since'         => array( 'Seriál běží od roku', 'number', '2016', '' ),
		'bp_sponzori_nadpis' => array( 'Nadpis pruhu sponzorů', 'text', 'Partneři seriálu', 'Nad logy v patičce. Loga se spravují v menu Sponzoři.' ),
	);
}

add_action( 'admin_menu', function () {
	add_options_page( 'Běžec Podblanicka', 'Běžec Podblanicka', 'manage_options', 'bp-nastaveni', 'bp_settings_page' );
} );

add_action( 'admin_init', function () {
	foreach ( bp_settings_defaults() as $k => $d ) {
		register_setting( 'bp_settings', $k, array(
			'sanitize_callback' => 'email' === $d[1] ? 'sanitize_email' : ( 'url' === $d[1] ? 'esc_url_raw' : ( 'textarea' === $d[1] ? 'sanitize_textarea_field' : 'sanitize_text_field' ) ),
			'default'           => $d[2],
		) );
	}
	register_setting( 'bp_settings', 'bp_redirects', array( 'sanitize_callback' => 'sanitize_textarea_field', 'default' => '' ) );
} );

function bp_setting( $k ) {
	$d = bp_settings_defaults();
	return get_option( $k, $d[ $k ][2] ?? '' );
}

function bp_settings_page() {
	echo '<div class="wrap"><h1>Běžec Podblanicka</h1><form method="post" action="options.php">';
	settings_fields( 'bp_settings' );
	echo '<table class="form-table">';
	foreach ( bp_settings_defaults() as $k => $d ) {
		echo '<tr><th><label for="' . esc_attr( $k ) . '">' . esc_html( $d[0] ) . '</label></th><td>';
		$v = get_option( $k, $d[2] );
		if ( 'textarea' === $d[1] ) {
			echo '<textarea class="large-text" rows="4" id="' . esc_attr( $k ) . '" name="' . esc_attr( $k ) . '">' . esc_textarea( $v ) . '</textarea>';
		} else {
			echo '<input class="regular-text" type="' . esc_attr( $d[1] ) . '" id="' . esc_attr( $k ) . '" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
		}
		if ( $d[3] ) {
			echo '<p class="description">' . esc_html( $d[3] ) . '</p>';
		}
		echo '</td></tr>';
	}
	echo '<tr><th><label for="bp_redirects">Přesměrování starých adres</label></th><td><textarea class="large-text code" rows="10" id="bp_redirects" name="bp_redirects" placeholder="/node/219 /zavod/novorocni-konopiste-2016/&#10;/vysledky-zavodu/2016 /vysledky/2016/">' . esc_textarea( get_option( 'bp_redirects', '' ) ) . '</textarea><p class="description">Každý řádek: stará adresa, mezera, nová adresa. Staré odkazy z Facebooku a Googlu tak dál fungují (trvalé přesměrování 301).</p></td></tr>';
	echo '</table>';
	submit_button();
	echo '</form>';
	echo '<h2>Užitečné odkazy</h2><ul><li>Kalendář pro telefon: <code>' . esc_html( bp_url( 'ical' ) ) . '</code></li><li><a href="' . esc_url( admin_url( 'edit.php?post_type=bp_zavod&page=bp-terminovka' ) ) . '">Termínovka najednou</a></li><li><a href="' . esc_url( admin_url( 'user-new.php' ) ) . '">Přidat fotografa</a> (role Fotograf)</li><li><a href="' . esc_url( admin_url( 'edit.php?post_type=bp_sponzor' ) ) . '">Sponzoři</a> (loga v patičce, do stránky zkratkou <code>[bp_sponzori]</code>)</li></ul></div>';
}
