<?php
/**
 * Kalendář závodů pro telefon: /terminovka.ics
 */

defined( 'ABSPATH' ) || exit;


function bp_ical_escape( $s ) {
	return addcslashes( preg_replace( '/\R/', ' ', (string) $s ), ',;\\' );
}

add_action( 'template_redirect', function () {
	if ( ! get_query_var( 'bp_ical' ) ) {
		return;
	}
	$year  = (int) wp_date( 'Y' );
	$races = bp_get_races( array( 'from' => ( $year - 1 ) . '-01-01' ) );
	$host  = wp_parse_url( home_url(), PHP_URL_HOST );
	$out   = array( 'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Bezec Podblanicka//Terminovka//CS', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH', 'X-WR-CALNAME:Běžec Podblanicka', 'X-WR-TIMEZONE:Europe/Prague' );
	foreach ( $races as $r ) {
		$d = bp_race_date( $r->ID );
		if ( ! $d ) {
			continue;
		}
		$cas  = bp_meta( $r->ID, 'cas' );
		$out[] = 'BEGIN:VEVENT';
		$out[] = 'UID:zavod-' . $r->ID . '@' . $host;
		$out[] = 'DTSTAMP:' . gmdate( 'Ymd\THis\Z', strtotime( $r->post_modified_gmt ) );
		if ( $cas ) {
			$start = new DateTime( $d . ' ' . $cas, wp_timezone() );
			$out[] = 'DTSTART;TZID=Europe/Prague:' . $start->format( 'Ymd\THis' );
			$start->modify( '+3 hours' );
			$out[] = 'DTEND;TZID=Europe/Prague:' . $start->format( 'Ymd\THis' );
		} else {
			$out[] = 'DTSTART;VALUE=DATE:' . str_replace( '-', '', $d );
			$out[] = 'DTEND;VALUE=DATE:' . gmdate( 'Ymd', strtotime( $d . ' +1 day' ) );
		}
		$n     = bp_race_number( $r->ID );
		$out[] = 'SUMMARY:' . bp_ical_escape( $r->post_title . ( $n ? ' (BP ' . $n . ')' : '' ) );
		if ( $m = bp_meta( $r->ID, 'misto' ) ) {
			$out[] = 'LOCATION:' . bp_ical_escape( $m );
		}
		$out[] = 'DESCRIPTION:' . bp_ical_escape( trim( str_replace( "\n", ', ', (string) bp_meta( $r->ID, 'trate' ) ) . ' ' . get_permalink( $r ) ) );
		$out[] = 'URL:' . get_permalink( $r );
		$out[] = 'END:VEVENT';
	}
	$out[] = 'END:VCALENDAR';
	nocache_headers();
	header( 'Content-Type: text/calendar; charset=utf-8' );
	header( 'Content-Disposition: inline; filename="bezec-podblanicka.ics"' );
	// Řádky delší než 75 bajtů se podle RFC 5545 zalamují.
	foreach ( $out as $line ) {
		$chunks = array();
		while ( strlen( $line ) > 74 ) {
			$cut = 74;
			while ( $cut > 0 && ( ord( $line[ $cut ] ) & 0xC0 ) === 0x80 ) {
				$cut--;
			}
			$chunks[] = substr( $line, 0, $cut );
			$line     = ' ' . substr( $line, $cut );
		}
		$chunks[] = $line;
		echo implode( "\r\n", $chunks ) . "\r\n"; // phpcs:ignore WordPress.Security.EscapeOutput
	}
	exit;
}, 1 ); // dřív než redirect_canonical, který by přidal lomítko
