<?php
/**
 * Zrychlení zadávání: kopie závodu z minulého ročníku a hromadné založení termínovky.
 */

defined( 'ABSPATH' ) || exit;

/** Pole, která se při kopii do nového ročníku nepřenáší. */
function bp_copy_skip_keys() {
	return array( 'datum', 'vysledky_odkazy', 'vysledky_soubory', 'foto_odkaz', 'poznamka' );
}

/**
 * Vytvoří kopii závodu (bez data, výsledků a fotek).
 *
 * @return int ID nového závodu
 */
function bp_copy_race( $from_id, $status = 'draft', $date = '' ) {
	$src = get_post( $from_id );
	if ( ! $src || 'bp_zavod' !== $src->post_type ) {
		return 0;
	}
	$id = wp_insert_post( array(
		'post_type'   => 'bp_zavod',
		'post_status' => $status,
		'post_title'  => $src->post_title,
	) );
	if ( ! $id || is_wp_error( $id ) ) {
		return 0;
	}
	foreach ( array_keys( bp_race_fields() ) as $k ) {
		if ( in_array( $k, bp_copy_skip_keys(), true ) ) {
			continue;
		}
		$v = get_post_meta( $from_id, '_bp_' . $k, true );
		if ( '' !== $v ) {
			update_post_meta( $id, '_bp_' . $k, $v );
		}
	}
	if ( $date ) {
		update_post_meta( $id, '_bp_datum', $date );
		bp_ensure_season( (int) substr( $date, 0, 4 ) );
		wp_update_post( array( 'ID' => $id, 'post_name' => sanitize_title( $src->post_title . '-' . substr( $date, 0, 4 ) ) ) );
	}
	return $id;
}

add_action( 'admin_post_bp_copy_race', function () {
	check_admin_referer( 'bp_copy_race' );
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_die( 'Nemáte oprávnění.' );
	}
	$id = bp_copy_race( isset( $_GET['from'] ) ? absint( $_GET['from'] ) : 0 );
	if ( ! $id ) {
		wp_die( 'Závod se nepodařilo zkopírovat.' );
	}
	wp_safe_redirect( admin_url( 'post.php?action=edit&post=' . $id . '&bp_copied=1' ) );
	exit;
} );

add_action( 'admin_notices', function () {
	if ( isset( $_GET['bp_copied'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		echo '<div class="notice notice-success"><p>Závod je zkopírovaný z minulého ročníku. Doplňte <strong>datum</strong>, zkontrolujte odkazy a uložte.</p></div>';
	}
} );

/** Akce „Nový ročník“ v seznamu závodů. */
add_filter( 'post_row_actions', function ( $actions, $post ) {
	if ( 'bp_zavod' === $post->post_type && current_user_can( 'edit_posts' ) ) {
		$actions['bp_copy'] = '<a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=bp_copy_race&from=' . $post->ID ), 'bp_copy_race' ) ) . '">Zkopírovat do nového ročníku</a>';
	}
	return $actions;
}, 10, 2 );

add_action( 'admin_menu', function () {
	add_submenu_page( 'edit.php?post_type=bp_zavod', 'Termínovka najednou', 'Termínovka najednou', 'edit_others_posts', 'bp-terminovka', 'bp_bulk_page' );
} );

/** „6. 3. 2027“, „6.3.2027“ nebo „2027-03-06“ → Y-m-d. */
function bp_parse_cz_date( $s ) {
	$s = trim( $s );
	if ( preg_match( '/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $s, $m ) ) {
		list( , $y, $mo, $d ) = $m;
	} elseif ( preg_match( '/^(\d{1,2})\.\s*(\d{1,2})\.\s*(\d{4})$/', $s, $m ) ) {
		list( , $d, $mo, $y ) = $m;
	} else {
		return '';
	}
	return checkdate( (int) $mo, (int) $d, (int) $y ) ? sprintf( '%04d-%02d-%02d', $y, $mo, $d ) : '';
}

function bp_bulk_page() {
	$report = get_transient( 'bp_bulk_report_' . get_current_user_id() );
	delete_transient( 'bp_bulk_report_' . get_current_user_id() );
	echo '<div class="wrap"><h1>Termínovka najednou</h1>';
	if ( $report ) {
		echo '<div class="notice notice-info"><p>' . wp_kses( implode( '<br>', $report ), array( 'br' => array(), 'strong' => array(), 'a' => array( 'href' => array() ) ) ) . '</p></div>';
	}
	echo '<p>Na začátku sezóny vložte celou termínovku. Každý řádek: <code>datum; název</code>. Pokud závod se stejným názvem už v minulosti byl, převezmou se z něj místo, tratě, propozice, registrace i ostatní údaje. Zbytek doplníte u jednotlivých závodů.</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'bp_bulk' );
	echo '<input type="hidden" name="action" value="bp_bulk"><textarea name="lines" rows="14" class="large-text code" placeholder="1. 1. 2027; Novoroční Konopiště&#10;6. 3. 2027; Vožický vytrvalostní běh&#10;13. 3. 2027; Konopišťský půlmaraton"></textarea>';
	echo '<p><label><input type="checkbox" name="publish" value="1" checked> Rovnou zveřejnit (jinak se založí jako koncepty)</label></p>';
	submit_button( 'Založit závody' );
	echo '</form></div>';
}

add_action( 'admin_post_bp_bulk', function () {
	check_admin_referer( 'bp_bulk' );
	if ( ! current_user_can( 'edit_others_posts' ) ) {
		wp_die( 'Nemáte oprávnění.' );
	}
	$lines  = preg_split( '/\R/', sanitize_textarea_field( wp_unslash( $_POST['lines'] ?? '' ) ) );
	$status = ! empty( $_POST['publish'] ) ? 'publish' : 'draft';
	$report = array();
	$ok     = 0;
	foreach ( $lines as $line ) {
		$line = trim( $line );
		if ( '' === $line ) {
			continue;
		}
		$parts = array_map( 'trim', preg_split( '/[;\t]/', $line, 2 ) );
		$date  = bp_parse_cz_date( $parts[0] ?? '' );
		$title = $parts[1] ?? '';
		if ( ! $date || '' === $title ) {
			$report[] = 'Přeskočeno (nerozumím řádku): ' . esc_html( $line );
			continue;
		}
		$exists = bp_get_races( array( 'title' => $title, 'year' => (int) substr( $date, 0, 4 ) ) );
		if ( $exists ) {
			$report[] = 'Už existuje: ' . esc_html( $title . ' ' . substr( $date, 0, 4 ) );
			continue;
		}
		$prev = get_posts( array(
			'post_type'      => 'bp_zavod',
			'post_status'    => array( 'publish', 'draft' ),
			'title'          => $title,
			'posts_per_page' => 1,
			'meta_key'       => '_bp_datum',
			'orderby'        => 'meta_value',
			'order'          => 'DESC',
		) );
		if ( $prev ) {
			$id   = bp_copy_race( $prev[0]->ID, $status, $date );
			$from = ' (údaje z ročníku ' . bp_race_year( $prev[0]->ID ) . ')';
		} else {
			$id = wp_insert_post( array( 'post_type' => 'bp_zavod', 'post_status' => 'draft', 'post_title' => $title ) );
			if ( $id && ! is_wp_error( $id ) ) {
				update_post_meta( $id, '_bp_datum', $date );
				bp_ensure_season( (int) substr( $date, 0, 4 ) );
			}
			$from = ' (nový závod, založen jako koncept, doplňte údaje)';
		}
		if ( $id && ! is_wp_error( $id ) ) {
			$ok++;
			$report[] = '<a href="' . esc_url( get_edit_post_link( $id, 'raw' ) ) . '">' . esc_html( bp_fmt_date( $date ) . ' ' . $title ) . '</a>' . esc_html( $from );
		}
	}
	array_unshift( $report, '<strong>Založeno ' . $ok . ' ' . bp_plural( $ok, 'závod', 'závody', 'závodů' ) . '.</strong>' );
	set_transient( 'bp_bulk_report_' . get_current_user_id(), $report, 300 );
	wp_safe_redirect( admin_url( 'edit.php?post_type=bp_zavod&page=bp-terminovka' ) );
	exit;
} );
