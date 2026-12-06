<?php
/**
 * Pomocné funkce, které používá i téma.
 */

defined( 'ABSPATH' ) || exit;

/** Dnešní datum (Y-m-d) v časovém pásmu webu. */
function bp_today() {
	return apply_filters( 'bp_today', wp_date( 'Y-m-d' ) ); // filtr pro testování
}

/** Hodnota pole závodu. */
function bp_meta( $post_id, $key, $default = '' ) {
	$v = get_post_meta( $post_id, '_bp_' . $key, true );
	return ( '' === $v || null === $v ) ? $default : $v;
}

function bp_race_date( $post_id ) {
	return (string) bp_meta( $post_id, 'datum' );
}

function bp_race_year( $post_id ) {
	$d = bp_race_date( $post_id );
	return $d ? (int) substr( $d, 0, 4 ) : 0;
}

function bp_is_past( $post_id ) {
	$d = bp_race_date( $post_id );
	return $d && $d < bp_today();
}

function bp_is_event( $post_id ) {
	return 'vyhodnoceni' === bp_meta( $post_id, 'typ', 'zavod' );
}

const BP_DAYS   = array( 'ne', 'po', 'út', 'st', 'čt', 'pá', 'so' );
const BP_MONTHS = array( 'led', 'úno', 'bře', 'dub', 'kvě', 'čvn', 'čvc', 'srp', 'zář', 'říj', 'lis', 'pro' );

/** „29. 8.“ nebo „29. 8. 2026“. */
function bp_fmt_date( $ymd, $with_year = true ) {
	if ( ! $ymd ) {
		return '';
	}
	$t = strtotime( $ymd . ' 12:00' );
	return (int) gmdate( 'j', $t ) . '. ' . (int) gmdate( 'n', $t ) . '.' . ( $with_year ? ' ' . gmdate( 'Y', $t ) : '' );
}

function bp_day_name( $ymd ) {
	return $ymd ? BP_DAYS[ (int) gmdate( 'w', strtotime( $ymd . ' 12:00' ) ) ] : '';
}

function bp_month_short( $ymd ) {
	return $ymd ? BP_MONTHS[ (int) gmdate( 'n', strtotime( $ymd . ' 12:00' ) ) - 1 ] : '';
}

/** „Dnes“, „Zítra“, „Za 12 dní“, „Před 3 dny“. */
function bp_until( $ymd ) {
	if ( ! $ymd ) {
		return '';
	}
	$n = (int) round( ( strtotime( $ymd . ' 12:00' ) - strtotime( bp_today() . ' 12:00' ) ) / DAY_IN_SECONDS );
	if ( 0 === $n ) {
		return 'Dnes';
	}
	if ( 1 === $n ) {
		return 'Zítra';
	}
	if ( $n > 1 ) {
		return 'Za ' . $n . ' ' . bp_plural( $n, 'den', 'dny', 'dní' );
	}
	return 'Proběhl';
}

function bp_plural( $n, $one, $few, $many ) {
	$n = abs( (int) $n );
	if ( 1 === $n ) {
		return $one;
	}
	return ( $n >= 2 && $n <= 4 ) ? $few : $many;
}

/** Datum a čas startu jako text: „so 29. 8. 2026, 10:30“. */
function bp_race_when( $post_id ) {
	$d = bp_race_date( $post_id );
	if ( ! $d ) {
		return 'termín bude upřesněn';
	}
	$cas = bp_meta( $post_id, 'cas' );
	return bp_day_name( $d ) . ' ' . bp_fmt_date( $d ) . ( $cas ? ', ' . $cas : '' );
}

/**
 * Závody seřazené podle data.
 *
 * @param array $args year (int), from (Y-m-d, včetně), before (Y-m-d, mimo), limit, order, include_events.
 * @return WP_Post[]
 */
function bp_get_races( $args = array() ) {
	$args = wp_parse_args( $args, array(
		'year'           => 0,
		'from'           => '',
		'before'         => '',
		'limit'          => -1,
		'order'          => 'ASC',
		'include_events' => true,
		'title'          => '',
		'exclude'        => array(),
	) );
	$mq = array( 'relation' => 'AND', 'datum' => array( 'key' => '_bp_datum', 'compare' => 'EXISTS' ) );
	if ( $args['year'] ) {
		$mq[] = array( 'key' => '_bp_datum', 'value' => array( $args['year'] . '-01-01', $args['year'] . '-12-31' ), 'compare' => 'BETWEEN' );
	}
	if ( $args['from'] ) {
		$mq[] = array( 'key' => '_bp_datum', 'value' => $args['from'], 'compare' => '>=' );
	}
	if ( $args['before'] ) {
		$mq[] = array( 'key' => '_bp_datum', 'value' => $args['before'], 'compare' => '<' );
	}
	if ( ! $args['include_events'] ) {
		$mq[] = array(
			'relation' => 'OR',
			array( 'key' => '_bp_typ', 'compare' => 'NOT EXISTS' ),
			array( 'key' => '_bp_typ', 'value' => 'vyhodnoceni', 'compare' => '!=' ),
		);
	}
	$q = array(
		'post_type'      => 'bp_zavod',
		'post_status'    => 'publish',
		'posts_per_page' => $args['limit'],
		'meta_query'     => $mq,
		'orderby'        => array( 'datum' => $args['order'], 'title' => 'ASC' ),
		'no_found_rows'  => true,
		'post__not_in'   => $args['exclude'],
	);
	if ( $args['title'] ) {
		$q['title'] = $args['title'];
	}
	return get_posts( $q );
}

/** Příští závod nebo akce (dnes nebo později). */
function bp_next_race() {
	$r = bp_get_races( array( 'from' => bp_today(), 'limit' => 1 ) );
	return $r ? $r[0] : null;
}

/** Pořadové číslo závodu v ročníku (bez vyhodnocení). */
function bp_race_number( $post_id ) {
	if ( bp_is_event( $post_id ) ) {
		return 0;
	}
	static $cache = array();
	$y = bp_race_year( $post_id );
	if ( ! isset( $cache[ $y ] ) ) {
		$cache[ $y ] = wp_list_pluck( bp_get_races( array( 'year' => $y, 'include_events' => false ) ), 'ID' );
	}
	$i = array_search( (int) $post_id, array_map( 'intval', $cache[ $y ] ), true );
	return false === $i ? 0 : $i + 1;
}

function bp_count_races( $year ) {
	return count( bp_get_races( array( 'year' => $year, 'include_events' => false ) ) );
}

/** Stejný závod v jiných ročnících (podle názvu). */
function bp_race_history( $post_id ) {
	$races = bp_get_races( array( 'title' => get_the_title( $post_id ), 'order' => 'DESC' ) );
	return $races;
}

/** Stejný závod v předchozím ročníku. */
function bp_previous_edition( $post_id ) {
	foreach ( bp_race_history( $post_id ) as $r ) {
		if ( bp_race_date( $r->ID ) < bp_race_date( $post_id ) ) {
			return $r;
		}
	}
	return null;
}

/** ID fotek v galerii závodu. */
function bp_gallery_ids( $post_id, $limit = -1 ) {
	return get_posts( array(
		'post_type'      => 'attachment',
		'post_parent'    => $post_id,
		'post_mime_type' => 'image',
		'post_status'    => 'inherit',
		'posts_per_page' => $limit,
		'orderby'        => array( 'menu_order' => 'ASC', 'ID' => 'ASC' ),
		'fields'         => 'ids',
		'meta_key'       => '_bp_gallery',
	) );
}

function bp_gallery_count( $post_id ) {
	return count( bp_gallery_ids( $post_id ) );
}

/** Jména fotografů galerie. */
function bp_gallery_authors( $post_id ) {
	$names = array();
	foreach ( bp_gallery_ids( $post_id ) as $id ) {
		$n = get_post_meta( $id, '_bp_fotograf', true );
		if ( $n ) {
			$names[ $n ] = true;
		}
	}
	return array_keys( $names );
}

/**
 * URL obrázku pro závod: úvodní fotka, jinak fotka z galerie, jinak z minulého ročníku.
 */
function bp_race_image_url( $post_id, $size = 'large' ) {
	if ( has_post_thumbnail( $post_id ) ) {
		return get_the_post_thumbnail_url( $post_id, $size );
	}
	$ids = bp_gallery_ids( $post_id, 1 );
	if ( ! $ids ) {
		$prev = bp_previous_edition( $post_id );
		if ( $prev ) {
			if ( has_post_thumbnail( $prev->ID ) ) {
				return get_the_post_thumbnail_url( $prev->ID, $size );
			}
			$ids = bp_gallery_ids( $prev->ID, 1 );
		}
	}
	return $ids ? wp_get_attachment_image_url( $ids[0], $size ) : '';
}

/** Fotky pro pozadí úvodu: z minulého ročníku příštího závodu. */
function bp_hero_images( $post_id, $max = 3 ) {
	$urls = array();
	$sources = array( $post_id );
	$prev = bp_previous_edition( $post_id );
	if ( $prev ) {
		$sources[] = $prev->ID;
	}
	foreach ( $sources as $sid ) {
		foreach ( bp_gallery_ids( $sid, 12 ) as $id ) {
			$urls[] = wp_get_attachment_image_url( $id, 'large' );
		}
		if ( count( $urls ) >= $max ) {
			break;
		}
	}
	if ( ! $urls && ( $u = bp_race_image_url( $post_id ) ) ) {
		$urls[] = $u;
	}
	if ( count( $urls ) > $max ) {
		shuffle( $urls );
	}
	return array_slice( array_filter( $urls ), 0, $max );
}

/**
 * Odkazy na výsledky závodu.
 *
 * @return array[] label, url, ext (PDF, XLS, DOC, ↗)
 */
function bp_results_links( $post_id ) {
	$out = array();
	$lines = preg_split( '/\R/', (string) bp_meta( $post_id, 'vysledky_odkazy' ) );
	foreach ( $lines as $line ) {
		$line = trim( $line );
		if ( ! $line ) {
			continue;
		}
		$label = '';
		$url   = $line;
		if ( false !== strpos( $line, '|' ) ) {
			list( $label, $url ) = array_map( 'trim', explode( '|', $line, 2 ) );
		}
		if ( ! preg_match( '#^(https?://[^\s]+|/[^\s]*)$#i', $url ) || false !== stripos( $url, 'web.archive.org' ) ) {
			continue;
		}
		$ext = bp_ext_label( $url, '↗' );
		if ( ! $label ) {
			$host  = preg_replace( '/^www\./', '', (string) wp_parse_url( $url, PHP_URL_HOST ) );
			$label = '↗' === $ext ? 'Výsledky' . ( $host ? ' (' . $host . ')' : '' ) : 'Výsledky (' . $ext . ')';
		}
		$out[] = array( 'label' => $label, 'url' => $url, 'ext' => $ext, 'note' => '↗' === $ext ? 'online výsledky' : 'soubor ke stažení' );
	}
	foreach ( (array) bp_meta( $post_id, 'vysledky_soubory', array() ) as $att ) {
		$url = wp_get_attachment_url( $att );
		if ( $url ) {
			$out[] = array( 'label' => get_the_title( $att ) ?: 'Výsledky', 'url' => $url, 'ext' => bp_ext_label( $url ), 'note' => 'soubor ke stažení' );
		}
	}
	return $out;
}

function bp_ext_label( $url, $fallback = 'Web' ) {
	$ext = strtolower( pathinfo( (string) wp_parse_url( $url, PHP_URL_PATH ), PATHINFO_EXTENSION ) );
	$map = array( 'pdf' => 'PDF', 'xls' => 'XLS', 'xlsx' => 'XLS', 'doc' => 'DOC', 'docx' => 'DOC', 'csv' => 'CSV', 'jpg' => 'JPG', 'jpeg' => 'JPG', 'png' => 'PNG', 'htm' => $fallback, 'html' => $fallback );
	return $map[ $ext ] ?? $fallback;
}

/** Odkaz na propozice (soubor má přednost). */
function bp_propozice_url( $post_id ) {
	$att = (int) bp_meta( $post_id, 'propozice_soubor', 0 );
	if ( $att && ( $u = wp_get_attachment_url( $att ) ) ) {
		return $u;
	}
	return (string) bp_meta( $post_id, 'propozice_url' );
}

/**
 * Způsoby registrace.
 *
 * @return array[] label, value, url
 */
function bp_registration( $post_id ) {
	$out = array();
	if ( $u = bp_meta( $post_id, 'reg_online' ) ) {
		$out[] = array( 'label' => 'Online', 'value' => preg_replace( '#^https?://(www\.)?#', '', rtrim( $u, '/' ) ), 'url' => $u );
	}
	if ( $m = bp_meta( $post_id, 'reg_email' ) ) {
		$out[] = array( 'label' => 'E-mailem', 'value' => $m, 'url' => 'mailto:' . $m );
	}
	if ( $t = bp_meta( $post_id, 'reg_telefon' ) ) {
		$out[] = array( 'label' => 'Telefonicky', 'value' => $t, 'url' => 'tel:' . preg_replace( '/[^0-9+]/', '', $t ) );
	}
	if ( $p = bp_meta( $post_id, 'reg_misto' ) ) {
		$out[] = array( 'label' => 'Na místě', 'value' => $p, 'url' => '' );
	}
	return $out;
}

/** Ročník (příspěvek bp_rocnik) podle roku. */
function bp_get_season( $year ) {
	$p = get_posts( array(
		'post_type'      => 'bp_rocnik',
		'name'           => (string) (int) $year,
		'post_status'    => 'publish',
		'posts_per_page' => 1,
	) );
	return $p ? $p[0] : null;
}

/** Seznam let, pro která existuje ročník nebo závod (sestupně). */
function bp_season_years() {
	global $wpdb;
	$years = $wpdb->get_col( "SELECT DISTINCT LEFT(pm.meta_value,4) FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID=pm.post_id WHERE pm.meta_key='_bp_datum' AND p.post_type='bp_zavod' AND p.post_status='publish' AND pm.meta_value<>''" );
	foreach ( get_posts( array( 'post_type' => 'bp_rocnik', 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $id ) {
		$years[] = get_post_field( 'post_name', $id );
	}
	$years = array_unique( array_filter( array_map( 'intval', $years ) ) );
	rsort( $years );
	return $years;
}

/** Aktuální ročník: rok příštího závodu, jinak letošek. */
function bp_current_year() {
	$next = bp_next_race();
	if ( $next && ! bp_is_event( $next->ID ) && bp_race_year( $next->ID ) > (int) wp_date( 'Y' ) ) {
		// Mezi vyhlášením a prvním závodem nového roku ukazujeme už nový ročník.
		return bp_race_year( $next->ID );
	}
	return (int) wp_date( 'Y' );
}

function bp_season_setting( $year, $key, $default = '' ) {
	$s = bp_get_season( $year );
	if ( ! $s ) {
		return $default;
	}
	$v = get_post_meta( $s->ID, '_bp_' . $key, true );
	return ( '' === $v || null === $v ) ? $default : $v;
}

/** URL stránek ročníku. */
function bp_url( $what, $year = 0 ) {
	$year = $year ? (int) $year : '';
	switch ( $what ) {
		case 'vysledky':
			return home_url( user_trailingslashit( 'vysledky' . ( $year ? '/' . $year : '' ) ) );
		case 'poradi':
			return home_url( user_trailingslashit( 'poradi' . ( $year ? '/' . $year : '' ) ) );
		case 'pravidla':
			return home_url( user_trailingslashit( 'pravidla' . ( $year ? '/' . $year : '' ) ) );
		case 'ical':
			return home_url( '/terminovka.ics' );
		case 'kontakt':
			$p = get_page_by_path( 'kontakt' );
			return $p ? get_permalink( $p ) : home_url( '/kontakt/' );
	}
	return home_url( '/' );
}

/** Kontaktní e-mail seriálu. */
function bp_contact_email() {
	return get_option( 'bp_contact_email', 'info@bezecpodblanicka.cz' );
}
