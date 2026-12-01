<?php
/**
 * Typy obsahu: Závod (bp_zavod) a Ročník (bp_rocnik), adresy stránek.
 *
 * Adresy:
 *   /zavod/kacovsky-beh-2026/   stránka závodu
 *   /vysledky/ a /vysledky/2026/   výsledky a fotky ročníku
 *   /poradi/ a /poradi/2026/       průběžné pořadí
 *   /pravidla/ a /pravidla/2026/   pravidla ročníku
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', 'bp_register_post_types' );
add_action( 'init', 'bp_register_rewrites' );

function bp_register_post_types() {
	register_post_type( 'bp_zavod', array(
		'labels'          => array(
			'name'               => 'Závody',
			'singular_name'      => 'Závod',
			'add_new'            => 'Přidat závod',
			'add_new_item'       => 'Přidat závod',
			'edit_item'          => 'Upravit závod',
			'new_item'           => 'Nový závod',
			'view_item'          => 'Zobrazit závod',
			'search_items'       => 'Hledat závody',
			'not_found'          => 'Žádné závody',
			'not_found_in_trash' => 'V koši nejsou žádné závody',
			'all_items'          => 'Všechny závody',
			'menu_name'          => 'Závody',
		),
		'public'          => true,
		'show_in_rest'    => false, // klasický formulář, žádné bloky
		'menu_position'   => 5,
		'menu_icon'       => 'dashicons-flag',
		'supports'        => array( 'title', 'thumbnail' ),
		'has_archive'     => false,
		'rewrite'         => array( 'slug' => 'zavod', 'with_front' => false ),
		'capability_type' => 'post',
	) );

	register_post_type( 'bp_rocnik', array(
		'labels'          => array(
			'name'          => 'Ročníky',
			'singular_name' => 'Ročník',
			'add_new'       => 'Přidat ročník',
			'add_new_item'  => 'Přidat ročník',
			'edit_item'     => 'Upravit ročník',
			'all_items'     => 'Ročníky a pořadí',
			'menu_name'     => 'Ročníky',
		),
		'public'          => true,
		'show_in_rest'    => true, // text pravidel v blokovém editoru
		'menu_position'   => 6,
		'menu_icon'       => 'dashicons-awards',
		'supports'        => array( 'title', 'editor' ),
		'has_archive'     => false,
		'rewrite'         => array( 'slug' => 'vysledky', 'with_front' => false ),
		'capability_type' => 'page',
	) );
}

function bp_register_rewrites() {
	add_rewrite_tag( '%bp_ical%', '1' );
	add_rewrite_rule( '^terminovka\.ics$', 'index.php?bp_ical=1', 'top' );
	add_rewrite_tag( '%bp_view%', '(vysledky|poradi|pravidla)' );
	foreach ( array( 'vysledky', 'poradi', 'pravidla' ) as $view ) {
		add_rewrite_rule( '^' . $view . '/([0-9]{4})/?$', 'index.php?bp_rocnik=$matches[1]&post_type=bp_rocnik&name=$matches[1]&bp_view=' . $view, 'top' );
		add_rewrite_rule( '^' . $view . '/?$', 'index.php?bp_view=' . $view, 'top' );
	}
}

/** Vrací aktuální pohled ročníku (vysledky, poradi, pravidla). */
function bp_current_view() {
	$v = get_query_var( 'bp_view' );
	return in_array( $v, array( 'vysledky', 'poradi', 'pravidla' ), true ) ? $v : 'vysledky';
}

/**
 * /vysledky/, /poradi/ a /pravidla/ bez roku přesměrují na správný ročník.
 */
add_action( 'template_redirect', function () {
	$view = get_query_var( 'bp_view' );
	if ( ! $view || is_singular( 'bp_rocnik' ) ) {
		return;
	}
	$years = bp_season_years();
	$year  = 0;
	$today = (int) wp_date( 'Y' );
	foreach ( $years as $y ) {
		if ( 'poradi' === $view && bp_standings_count( $y ) ) {
			$year = $y;
			break;
		}
		if ( 'pravidla' === $view ) {
			$s = bp_get_season( $y );
			if ( $s && trim( $s->post_content ) ) {
				$year = $y;
				break;
			}
		}
		if ( 'vysledky' === $view && $y <= $today ) {
			$year = $y;
			break;
		}
	}
	if ( ! $year ) {
		$year = $years ? $years[0] : $today;
	}
	if ( ! bp_get_season( $year ) ) {
		bp_ensure_season( $year );
	}
	wp_safe_redirect( bp_url( $view, $year ), 302 );
	exit;
} );

/** Rok ročníku nemá na webu jiný slug než rok. */
add_filter( 'wp_insert_post_data', function ( $data ) {
	if ( 'bp_rocnik' === $data['post_type'] && preg_match( '/^\s*(\d{4})/', $data['post_title'], $m ) ) {
		$data['post_name'] = $m[1];
	}
	return $data;
} );

/** Založí ročník, pokud chybí (např. při uložení závodu nového roku). */
function bp_ensure_season( $year ) {
	$year = (int) $year;
	if ( $year < 2000 || bp_get_season( $year ) ) {
		return;
	}
	$prev = bp_get_season( $year - 1 );
	$id   = wp_insert_post( array(
		'post_type'   => 'bp_rocnik',
		'post_status' => 'publish',
		'post_title'  => (string) $year,
		'post_name'   => (string) $year,
	) );
	if ( $id && ! is_wp_error( $id ) && $prev ) {
		foreach ( array( 'nejlepsich', 'minimum', 'ocenovana', 'rovnost', 'kategorie', 'body', 'poradi_zdroj' ) as $k ) {
			$v = get_post_meta( $prev->ID, '_bp_' . $k, true );
			if ( '' !== $v ) {
				update_post_meta( $id, '_bp_' . $k, $v );
			}
		}
	}
}

/** Výchozí řazení závodů v administraci podle data, nejnovější nahoře. */
add_action( 'pre_get_posts', function ( $q ) {
	if ( ! is_admin() || ! $q->is_main_query() ) {
		return;
	}
	$pt = $q->get( 'post_type' );
	if ( 'bp_zavod' === $pt ) {
		if ( ! $q->get( 'orderby' ) || 'datum' === $q->get( 'orderby' ) ) {
			$q->set( 'meta_key', '_bp_datum' );
			$q->set( 'orderby', 'meta_value' );
			if ( ! $q->get( 'order' ) ) {
				$q->set( 'order', 'DESC' );
			}
		}
		$rok = isset( $_GET['bp_rok'] ) ? (int) $_GET['bp_rok'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
		if ( $rok ) {
			$q->set( 'meta_query', array( array( 'key' => '_bp_datum', 'value' => array( $rok . '-01-01', $rok . '-12-31' ), 'compare' => 'BETWEEN' ) ) );
		}
	}
	if ( 'bp_rocnik' === $pt && ! $q->get( 'orderby' ) ) {
		$q->set( 'orderby', 'name' );
		$q->set( 'order', 'DESC' );
	}
} );

/** Filtr ročníku v seznamu závodů. */
add_action( 'restrict_manage_posts', function ( $pt ) {
	if ( 'bp_zavod' !== $pt ) {
		return;
	}
	$cur = isset( $_GET['bp_rok'] ) ? (int) $_GET['bp_rok'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
	echo '<select name="bp_rok"><option value="">Všechny ročníky</option>';
	foreach ( bp_season_years() as $y ) {
		printf( '<option value="%1$d"%2$s>%1$d</option>', (int) $y, selected( $cur, $y, false ) );
	}
	echo '</select>';
} );

add_filter( 'manage_bp_zavod_posts_columns', function ( $cols ) {
	$new = array();
	foreach ( $cols as $k => $v ) {
		if ( 'date' === $k ) {
			continue;
		}
		$new[ $k ] = $v;
		if ( 'title' === $k ) {
			$new['bp_datum']    = 'Datum závodu';
			$new['bp_cislo']    = 'Č.';
			$new['bp_vysledky'] = 'Výsledky';
			$new['bp_fotky']    = 'Fotky';
		}
	}
	return $new;
} );

add_action( 'manage_bp_zavod_posts_custom_column', function ( $col, $id ) {
	switch ( $col ) {
		case 'bp_datum':
			echo esc_html( bp_race_when( $id ) );
			if ( bp_is_event( $id ) ) {
				echo '<br><em>vyhodnocení / akce</em>';
			} elseif ( ! bp_meta( $id, 'bodovany', '1' ) ) {
				echo '<br><em>nebodovaný</em>';
			}
			break;
		case 'bp_cislo':
			$n = bp_race_number( $id );
			echo $n ? (int) $n : '–';
			break;
		case 'bp_vysledky':
			$n = count( bp_results_links( $id ) );
			echo $n ? '✔ ' . (int) $n : ( bp_is_past( $id ) && ! bp_is_event( $id ) ? '<span style="color:#b54708">chybí</span>' : '–' );
			break;
		case 'bp_fotky':
			$n = bp_gallery_count( $id );
			echo $n ? (int) $n : ( bp_meta( $id, 'foto_odkaz' ) ? 'odkaz' : '–' );
			break;
	}
}, 10, 2 );

add_filter( 'manage_edit-bp_zavod_sortable_columns', function ( $c ) {
	$c['bp_datum'] = 'datum';
	return $c;
} );
