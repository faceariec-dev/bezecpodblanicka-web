<?php
/**
 * Výsledky závodů v databázi, kategorie seriálu, párování běžců a výpočet
 * průběžného pořadí.
 *
 * Tabulky:
 * - bp_bezci: běžci seriálu (jméno, ročník, pohlaví), aby se jeden člověk
 *   poznal napříč závody i tam, kde časomíra ročník neuvádí.
 * - bp_vysledky: řádky výsledků po závodech, s kategorií seriálu a běžcem.
 *
 * Spočítané pořadí se zapisuje do stejné tabulky jako nahraný XLSX
 * (bp_poradi), takže hledání na webu funguje beze změny.
 */

defined( 'ABSPATH' ) || exit;

/** Hodnota v mapě tratí: kategorie se v závodě nepočítá. */
const BP_NEPOCITA = '-';

function bp_res_table() {
	global $wpdb;
	return $wpdb->prefix . 'bp_vysledky';
}

function bp_runner_table() {
	global $wpdb;
	return $wpdb->prefix . 'bp_bezci';
}

function bp_res_install() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$c = $wpdb->get_charset_collate();
	$r = bp_runner_table();
	$v = bp_res_table();
	dbDelta( "CREATE TABLE $r (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		prijmeni varchar(100) NOT NULL DEFAULT '',
		jmeno varchar(100) NOT NULL DEFAULT '',
		rok smallint(5) unsigned NOT NULL DEFAULT 0,
		pohlavi char(1) NOT NULL DEFAULT '',
		oddil varchar(150) NOT NULL DEFAULT '',
		klic varchar(200) NOT NULL DEFAULT '',
		PRIMARY KEY  (id),
		KEY klic (klic(100))
	) $c;" );
	dbDelta( "CREATE TABLE $v (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		rocnik smallint(5) unsigned NOT NULL,
		zavod_id bigint(20) unsigned NOT NULL,
		bezec_id bigint(20) unsigned NOT NULL DEFAULT 0,
		trat varchar(100) NOT NULL DEFAULT '',
		poradi int(10) unsigned NOT NULL DEFAULT 0,
		prijmeni varchar(100) NOT NULL DEFAULT '',
		jmeno varchar(100) NOT NULL DEFAULT '',
		rok smallint(5) unsigned NOT NULL DEFAULT 0,
		pohlavi char(1) NOT NULL DEFAULT '',
		kat_porad varchar(60) NOT NULL DEFAULT '',
		oddil varchar(150) NOT NULL DEFAULT '',
		cas varchar(20) NOT NULL DEFAULT '',
		kat varchar(20) NOT NULL DEFAULT '',
		vyrazen tinyint(1) NOT NULL DEFAULT 0,
		PRIMARY KEY  (id),
		KEY zavod (zavod_id),
		KEY rocnik (rocnik),
		KEY bezec (bezec_id)
	) $c;" );
}

/** Klíč pro párování jmen: malá písmena, bez diakritiky, „příjmení jméno“. */
function bp_res_key( $prijmeni, $jmeno ) {
	return trim( bp_res_norm( $prijmeni ) . ' ' . bp_res_norm( $jmeno ) );
}

/* ------------------------------------------------------------------ */
/* Kategorie seriálu                                                    */
/* ------------------------------------------------------------------ */

/**
 * Rozumí textu kategorií ročníku („Muži 40–49 | ročník 1978–1987“) a vrací
 * [ kód => [ 'kod', 'popis', 'pohlavi' => M|Z, 'od' => věk, 'do' => věk ] ].
 * Věk = rok závodu − rok narození. Chybí-li horní hranice, dopočítá se
 * z další kategorie stejného pohlaví.
 */
function bp_series_categories( $year ) {
	static $cache = array();
	if ( isset( $cache[ $year ] ) ) {
		return $cache[ $year ];
	}
	$out = array();
	foreach ( bp_parse_pairs( bp_season_setting( $year, 'kategorie' ) ) as $pair ) {
		$c = bp_parse_category( $pair[0], $pair[1] );
		if ( $c ) {
			$out[ $c['kod'] ] = $c;
		}
	}
	$cache[ $year ] = bp_fill_category_bounds( $out );
	return $cache[ $year ];
}

/** Jedna kategorie z kódu a popisu. Vrací null, když nejde poznat pohlaví. */
function bp_parse_category( $kod, $popis ) {
	$kod = trim( $kod );
	if ( '' === $kod ) {
		return null;
	}
	$sex = bp_res_sex_from_text( $popis );
	if ( '' === $sex ) {
		$sex = bp_res_sex_from_text( $kod );
	}
	list( $od, $do ) = bp_parse_age_range( $popis );
	if ( null === $od && null === $do ) {
		list( $od, $do ) = bp_parse_age_range( $kod );
	}
	return array(
		'kod'     => $kod,
		'popis'   => trim( $popis ),
		'pohlavi' => $sex,
		'od'      => $od,
		'do'      => $do,
	);
}

/**
 * Věkové rozpětí z textu: „40–49“, „do 39“, „nad 60“, „60+“, „od 50“,
 * „M40“ (jen dolní hranice). Vrací [od, do], neznámé = null.
 */
function bp_parse_age_range( $t ) {
	$n = bp_res_norm( str_replace( array( '–', '—' ), '-', (string) $t ) );
	$n = trim( preg_replace( '/\([^)]*\)/', ' ', $n ) ); // „(1988 - 2011)“ jsou roky narození
	if ( preg_match( '/\b(\d{1,2})\s*-\s*(\d{1,2})\b/', $n, $m ) ) {
		return array( (int) $m[1], (int) $m[2] );
	}
	if ( preg_match( '/\bdo\s*(\d{1,2})/', $n, $m ) ) {
		return array( 0, (int) $m[1] );
	}
	if ( preg_match( '/\b(\d{1,2})\s*-?\s*(\+|a (vice|starsi)|let a (vice|starsi))/', $n, $m ) || preg_match( '/\b(nad|od)\s*(\d{1,2})/', $n, $m2 ) ) {
		if ( isset( $m2 ) && $m2 ) {
			$v = (int) $m2[2];
			return array( 'nad' === $m2[1] ? $v + 1 : $v, null );
		}
		return array( (int) $m[1], null );
	}
	if ( preg_match( '/^[a-z]{0,2}\s?-?(\d{2})$/', $n, $m ) ) {
		return array( (int) $m[1], null );
	}
	return array( null, null );
}

/** Doplní chybějící hranice podle sousedních kategorií stejného pohlaví. */
function bp_fill_category_bounds( $cats ) {
	foreach ( array( 'M', 'Z' ) as $sex ) {
		$list = array_filter( $cats, function ( $c ) use ( $sex ) {
			return $c['pohlavi'] === $sex && null !== $c['od'];
		} );
		uasort( $list, function ( $a, $b ) {
			return $a['od'] <=> $b['od'];
		} );
		$keys = array_keys( $list );
		foreach ( $keys as $i => $k ) {
			if ( null === $cats[ $k ]['do'] ) {
				$cats[ $k ]['do'] = isset( $keys[ $i + 1 ] ) ? $cats[ $keys[ $i + 1 ] ]['od'] - 1 : 199;
			}
		}
		// Nejmladší kategorie bez dolní hranice („do 39“) začíná nulou.
	}
	return $cats;
}

/** Kategorie seriálu podle pohlaví a věku. */
function bp_category_for( $cats, $sex, $age ) {
	foreach ( $cats as $c ) {
		if ( $c['pohlavi'] === $sex && null !== $c['od'] && $age >= $c['od'] && $age <= $c['do'] ) {
			return $c['kod'];
		}
	}
	return '';
}

/**
 * Kategorie seriálu podle kategorie pořadatele (když chybí ročník).
 * Nejdřív zapamatované přiřazení, pak odhad: věkové rozpětí pořadatele se
 * musí celé vejít do jedné kategorie seriálu.
 */
function bp_category_from_organizer( $cats, $org, $sex, $map ) {
	$k = bp_res_norm( $org );
	if ( '' === $k ) {
		return '';
	}
	if ( isset( $map[ $k ] ) && isset( $cats[ $map[ $k ] ] ) ) {
		return $map[ $k ];
	}
	foreach ( $cats as $c ) {
		if ( bp_res_norm( $c['kod'] ) === $k ) {
			return $c['kod'];
		}
	}
	$s = bp_res_sex_from_text( $org ) ?: $sex;
	list( $od, $do ) = bp_parse_age_range( $org );
	if ( '' === $s || null === $od ) {
		return '';
	}
	foreach ( $cats as $c ) {
		if ( $c['pohlavi'] === $s && null !== $c['od'] && $od >= $c['od'] && null !== $do && $do <= $c['do'] ) {
			return $c['kod'];
		}
	}
	return '';
}

/** Zapamatovaná přiřazení kategorií pořadatelů → kategorie seriálu (pro ročník). */
function bp_category_map( $year ) {
	$m = get_option( 'bp_kat_map_' . (int) $year, array() );
	return is_array( $m ) ? $m : array();
}

/* ------------------------------------------------------------------ */
/* Body                                                                 */
/* ------------------------------------------------------------------ */

/**
 * Bodovací tabulka z nastavení ročníku. Zápis:
 * „1 | 20“ (nebo „1. místo | 20 bodů“) na řádek, případně „ostatní | 1“,
 * nebo čísla za sebou „20, 18, 16, 15 …“.
 *
 * @return array [ 'mista' => [ 1 => 20, 2 => 18, … ], 'ostatni' => body ]
 */
function bp_points_table( $year ) {
	return bp_parse_points( (string) bp_season_setting( $year, 'body' ) );
}

/**
 * Rozumí zápisu bodů. Buď čísla za sebou („Boduje se prvních 9 míst:
 * 11, 9, 8, 7, 6, 5, 4, 3, 2 a dále 1 bod“), nebo řádky „1. místo | 11 bodů“,
 * „4.–5. místo | 7“, „ostatní | 1“.
 */
function bp_parse_points( $text ) {
	$out = array( 'mista' => array(), 'ostatni' => 0 );
	$n   = bp_res_norm( $text );
	// Řada čísel oddělených čárkami.
	if ( preg_match( '/\d+(?:[.,]5)?(?:\s*[,;]\s*\d+(?:[.,]5)?){2,}/', str_replace( '|', ' ', $n ), $m ) ) {
		foreach ( preg_split( '/\s*[,;]\s*/', $m[0] ) as $i => $v ) {
			$out['mista'][ $i + 1 ] = (float) str_replace( ',', '.', $v );
		}
		if ( preg_match( '/(?:dale|ostatni|dalsi|kazdy dalsi|zbytek)\D{0,20}?(\d+(?:[.,]\d+)?)/', substr( $n, strpos( $n, $m[0] ) + strlen( $m[0] ) ), $o ) ) {
			$out['ostatni'] = (float) str_replace( ',', '.', $o[1] );
		}
		return $out;
	}
	foreach ( bp_parse_pairs( $text ) as $p ) {
		if ( ! preg_match( '/(\d+(?:[.,]\d+)?)/', $p[1], $pts ) ) {
			continue;
		}
		$v = (float) str_replace( ',', '.', $pts[1] );
		$k = bp_res_norm( str_replace( array( '–', '—' ), '-', $p[0] ) );
		if ( preg_match( '/^(\d+)\s*\.?\s*-\s*(\d+)/', $k, $r ) ) {
			for ( $i = (int) $r[1]; $i <= (int) $r[2]; $i++ ) {
				$out['mista'][ $i ] = $v;
			}
		} elseif ( preg_match( '/^(\d+)/', $k, $r ) ) {
			$out['mista'][ (int) $r[1] ] = $v;
		} elseif ( preg_match( '/ostatni|dalsi|dale|kazdy|dokonc/', $k ) ) {
			$out['ostatni'] = $v;
		}
	}
	ksort( $out['mista'] );
	return $out;
}

function bp_points_for( $table, $place ) {
	return $table['mista'][ $place ] ?? $table['ostatni'];
}

/* ------------------------------------------------------------------ */
/* Příprava záznamů ke kontrole                                         */
/* ------------------------------------------------------------------ */

/**
 * Doplní záznamům kategorii seriálu a běžce a označí, co je potřeba zkontrolovat.
 *
 * Každý záznam dostane: kat, kat_zdroj (rok|poradatel|rucne|''), bezec_id,
 * kandidati (možní běžci), kontrola (text důvodu, prázdný = v pořádku).
 */
function bp_res_prepare( $records, $year, $race_year = 0 ) {
	global $wpdb;
	$race_year = $race_year ?: $year;
	$cats      = bp_series_categories( $year );
	$map       = bp_category_map( $year );
	$rt        = bp_runner_table();
	foreach ( $records as &$r ) {
		$r['kontrola']  = array();
		$r['kandidati'] = array();
		$r['mimo']      = '';
		$keys           = array_unique( array( bp_res_key( $r['prijmeni'], $r['jmeno'] ), bp_res_key( $r['jmeno'], $r['prijmeni'] ) ) );
		$in             = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		$cands          = $wpdb->get_results( $wpdb->prepare( "SELECT id, prijmeni, jmeno, rok, pohlavi, oddil FROM $rt WHERE klic IN ($in)", $keys ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		// Ročník: ze záznamu, jinak od jediného známého běžce stejného jména.
		$same = array();
		if ( $r['rok'] ) {
			// Přednost má běžec se stejným ročníkem, pak běžec bez ročníku.
			foreach ( $cands as $c ) {
				if ( (int) $c['rok'] === (int) $r['rok'] ) {
					$same[] = $c;
				}
			}
			if ( ! $same ) {
				foreach ( $cands as $c ) {
					if ( ! (int) $c['rok'] ) {
						$same[] = $c;
					}
				}
			}
		} else {
			$same = $cands;
		}
		if ( ! empty( $r['bezec_id'] ) ) {
			// Už vybraný (uložený nebo zvolený ručně).
			$same = array_values( array_filter( $cands, function ( $c ) use ( $r ) {
				return (int) $c['id'] === (int) $r['bezec_id'];
			} ) ) ?: $same;
		}
		if ( 1 === count( $same ) ) {
			$r['bezec_id'] = (int) $same[0]['id'];
			if ( ! $r['rok'] && (int) $same[0]['rok'] ) {
				$r['rok']      = (int) $same[0]['rok'];
				$r['rok_odkud'] = 'z jiného závodu';
			}
			if ( '' === $r['pohlavi'] ) {
				$r['pohlavi'] = $same[0]['pohlavi'];
			}
		} elseif ( count( $same ) > 1 ) {
			$r['bezec_id']  = 0;
			$r['kandidati'] = $same;
			$r['kontrola'][] = 'více běžců stejného jména';
		} else {
			$r['bezec_id'] = 0;
			if ( $cands && $r['rok'] ) {
				$r['kontrola'][] = 'jmenovec s jiným ročníkem, založí se nový běžec';
				$r['kandidati']  = $cands;
			}
		}
		// Bez ročníku a se jmenovci: nabídnout výběr, i když je běžec už přiřazený.
		if ( ! $r['rok'] && count( $cands ) > 1 ) {
			$r['kandidati'] = $cands;
			if ( ! in_array( 'více běžců stejného jména', $r['kontrola'], true ) ) {
				$r['kontrola'][] = 'více běžců stejného jména';
			}
		}
		// Kategorie seriálu.
		if ( ! empty( $r['kat_rucne'] ) && isset( $cats[ $r['kat'] ] ) ) {
			$r['kat_zdroj'] = 'rucne';
		} elseif ( $r['rok'] && $r['pohlavi'] ) {
			$r['kat']       = bp_category_for( $cats, $r['pohlavi'], $race_year - (int) $r['rok'] );
			$r['kat_zdroj'] = 'rok';
			$r['mimo']      = '' === $r['kat'] ? 'věk ' . ( $race_year - (int) $r['rok'] ) . ', mimo kategorie seriálu' : '';
		} else {
			$r['kat']       = bp_category_from_organizer( $cats, $r['kategorie'], $r['pohlavi'], $map );
			$r['kat_zdroj'] = $r['kat'] ? 'poradatel' : '';
			if ( '' === $r['kat'] ) {
				$why = array();
				if ( ! $r['rok'] ) {
					$why[] = 'chybí ročník';
				}
				if ( ! $r['pohlavi'] ) {
					$why[] = 'nevím pohlaví';
				}
				$r['kontrola'][] = implode( ', ', $why ) . ( $r['kategorie'] ? ' a kategorii „' . $r['kategorie'] . '“ neumím přiřadit' : '' );
			}
		}
		$r['kontrola'] = implode( '; ', $r['kontrola'] );
	}
	unset( $r );
	return $records;
}

/**
 * Na které trati se počítá která kategorie seriálu: [ kategorie => trať ],
 * hodnota BP_NEPOCITA = kategorie se v tomto závodě nepočítá.
 * Ruční volba (uložená u závodu) má přednost; jinak trať, na které běželo
 * nejvíc lidí dané kategorie, a pro kategorie bez běžců nejpočetnější trať.
 */
function bp_res_course_map( $records, $saved = array(), $year = 0 ) {
	$count = array();
	$all   = array();
	foreach ( $records as $r ) {
		$all[ $r['trat'] ] = ( $all[ $r['trat'] ] ?? 0 ) + 1;
		if ( '' !== $r['kat'] && empty( $r['vyrazen'] ) ) {
			$count[ $r['kat'] ][ $r['trat'] ] = ( $count[ $r['kat'] ][ $r['trat'] ] ?? 0 ) + 1;
		}
	}
	if ( ! $all ) {
		return array();
	}
	arsort( $all );
	$main = (string) array_key_first( $all );
	$kats = $year ? array_keys( bp_series_categories( $year ) ) : array_keys( $count );
	$out  = array();
	foreach ( array_unique( array_merge( $kats, array_keys( $count ) ) ) as $kat ) {
		$kat = (string) $kat;
		if ( isset( $saved[ $kat ] ) && ( BP_NEPOCITA === $saved[ $kat ] || isset( $all[ $saved[ $kat ] ] ) ) ) {
			$out[ $kat ] = $saved[ $kat ];
		} elseif ( isset( $count[ $kat ] ) ) {
			$by = $count[ $kat ];
			arsort( $by );
			$out[ $kat ] = (string) array_key_first( $by );
		} else {
			$out[ $kat ] = $main;
		}
	}
	return $out;
}

/* ------------------------------------------------------------------ */
/* Uložení výsledků závodu                                              */
/* ------------------------------------------------------------------ */

/**
 * Uloží zkontrolované záznamy závodu: založí nové běžce, nahradí staré řádky.
 */
function bp_res_save_race( $race_id, $records, $course_map ) {
	global $wpdb;
	$year = bp_race_year( $race_id );
	$rt   = bp_runner_table();
	$vt   = bp_res_table();
	$cats = bp_series_categories( $year );
	$map  = bp_category_map( $year );
	$wpdb->delete( $vt, array( 'zavod_id' => (int) $race_id ), array( '%d' ) );
	$n       = 0;
	$created = array(); // Stejný nový běžec dvakrát v jednom závodě (dvě tratě) = jeden běžec.
	$touched = array();
	foreach ( $records as $r ) {
		$bid  = (int) ( $r['bezec_id'] ?? 0 );
		$klic = bp_res_key( $r['prijmeni'], $r['jmeno'] );
		$touched[ $klic ] = true;
		if ( ! $bid && isset( $created[ $klic . '|' . (int) $r['rok'] ] ) ) {
			$bid = $created[ $klic . '|' . (int) $r['rok'] ];
		}
		if ( $bid && ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $rt WHERE id=%d", $bid ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL
			$bid = 0;
		}
		if ( ! $bid ) {
			$wpdb->insert( $rt, array(
				'prijmeni' => mb_substr( $r['prijmeni'], 0, 100 ),
				'jmeno'    => mb_substr( $r['jmeno'], 0, 100 ),
				'rok'      => (int) $r['rok'],
				'pohlavi'  => (string) $r['pohlavi'],
				'oddil'    => mb_substr( (string) $r['oddil'], 0, 150 ),
				'klic'     => $klic,
			) );
			$bid = (int) $wpdb->insert_id;
			$created[ $klic . '|' . (int) $r['rok'] ] = $bid;
		} else {
			// Doplnit, co běžci chybí (ročník, pohlaví, oddíl).
			$upd = array();
			$cur = $wpdb->get_row( $wpdb->prepare( "SELECT rok, pohlavi, oddil FROM $rt WHERE id=%d", $bid ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
			if ( ! (int) $cur['rok'] && (int) $r['rok'] ) {
				$upd['rok'] = (int) $r['rok'];
			}
			if ( '' === $cur['pohlavi'] && $r['pohlavi'] ) {
				$upd['pohlavi'] = $r['pohlavi'];
			}
			if ( '' !== trim( (string) $r['oddil'] ) ) {
				$upd['oddil'] = mb_substr( (string) $r['oddil'], 0, 150 );
			}
			if ( $upd ) {
				$wpdb->update( $rt, $upd, array( 'id' => $bid ) );
			}
		}
		$kat = isset( $cats[ $r['kat'] ] ) ? $r['kat'] : '';
		$wpdb->insert( $vt, array(
			'rocnik'    => $year,
			'zavod_id'  => (int) $race_id,
			'bezec_id'  => $bid,
			'trat'      => mb_substr( (string) $r['trat'], 0, 100 ),
			'poradi'    => (int) $r['poradi'],
			'prijmeni'  => mb_substr( $r['prijmeni'], 0, 100 ),
			'jmeno'     => mb_substr( $r['jmeno'], 0, 100 ),
			'rok'       => (int) $r['rok'],
			'pohlavi'   => (string) $r['pohlavi'],
			'kat_porad' => mb_substr( (string) $r['kategorie'], 0, 60 ),
			'oddil'     => mb_substr( (string) $r['oddil'], 0, 150 ),
			'cas'       => mb_substr( (string) $r['cas'], 0, 20 ),
			'kat'       => $kat,
			'vyrazen'   => empty( $r['vyrazen'] ) ? 0 : 1,
		) );
		$n++;
		// Ruční přiřazení kategorie pořadatele si zapamatujeme pro další závody.
		if ( ! empty( $r['kat_rucne'] ) && $kat && ! $r['rok'] && '' !== trim( (string) $r['kategorie'] ) ) {
			$map[ bp_res_norm( $r['kategorie'] ) ] = $kat;
		}
	}
	bp_res_merge_runners( array_keys( $touched ) );
	update_option( 'bp_kat_map_' . $year, $map, false );
	update_post_meta( $race_id, '_bp_res_trate', $course_map );
	update_post_meta( $race_id, '_bp_res_ulozeno', array( 'date' => wp_date( 'j. n. Y H:i' ), 'radku' => $n ) );
	return $n;
}

/**
 * Sloučí běžce bez ročníku (ze závodu, kde časomíra ročník neuvádí) s běžcem
 * stejného jména, jehož ročník už známe, pokud je takový jen jeden.
 */
function bp_res_merge_runners( $keys ) {
	global $wpdb;
	$rt = bp_runner_table();
	$vt = bp_res_table();
	foreach ( $keys as $klic ) {
		$list  = $wpdb->get_results( $wpdb->prepare( "SELECT id, rok, pohlavi FROM $rt WHERE klic=%s", $klic ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		$known = array_values( array_filter( $list, function ( $x ) {
			return (int) $x['rok'] > 0;
		} ) );
		if ( 1 === count( $known ) ) {
			foreach ( $list as $x ) {
				if ( ! (int) $x['rok'] && ( '' === $x['pohlavi'] || $x['pohlavi'] === $known[0]['pohlavi'] ) ) {
					$wpdb->update( $vt, array( 'bezec_id' => (int) $known[0]['id'] ), array( 'bezec_id' => (int) $x['id'] ) );
					$wpdb->delete( $rt, array( 'id' => (int) $x['id'] ) );
				}
			}
		}
		// Starší výsledky bez kategorie dostanou kategorii, když už ročník známe.
		foreach ( $known as $k ) {
			if ( '' === $k['pohlavi'] ) {
				continue;
			}
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, rocnik FROM $vt WHERE bezec_id=%d AND kat='' AND vyrazen=0", $k['id'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
			foreach ( $rows as $row ) {
				$kat = bp_category_for( bp_series_categories( (int) $row['rocnik'] ), $k['pohlavi'], (int) $row['rocnik'] - (int) $k['rok'] );
				if ( $kat ) {
					$wpdb->update( $vt, array( 'kat' => $kat, 'rok' => (int) $k['rok'] ), array( 'id' => (int) $row['id'] ) );
				}
			}
		}
	}
}

/** Uložené záznamy závodu ve tvaru pro kontrolu. */
function bp_res_load_race( $race_id ) {
	global $wpdb;
	$vt   = bp_res_table();
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $vt WHERE zavod_id=%d ORDER BY trat, poradi, id", $race_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
	$out  = array();
	foreach ( $rows as $r ) {
		$out[] = array(
			'poradi'    => (int) $r['poradi'],
			'prijmeni'  => $r['prijmeni'],
			'jmeno'     => $r['jmeno'],
			'rok'       => (int) $r['rok'],
			'pohlavi'   => $r['pohlavi'],
			'kategorie' => $r['kat_porad'],
			'oddil'     => $r['oddil'],
			'cas'       => $r['cas'],
			'trat'      => $r['trat'],
			'kat'       => $r['kat'],
			'kat_rucne' => 1,
			'bezec_id'  => (int) $r['bezec_id'],
			'vyrazen'   => (int) $r['vyrazen'],
		);
	}
	return $out;
}

/* ------------------------------------------------------------------ */
/* Výpočet pořadí                                                       */
/* ------------------------------------------------------------------ */

/**
 * Body za jednotlivé závody: v každé kategorii seriálu se běžci seřadí podle
 * pořadí na trati, která se pro ni počítá, a dostanou body podle tabulky.
 *
 * @return array [ zavod_id => [ bezec_id => [ 'kat', 'misto', 'body' ] ] ]
 */
function bp_res_race_points( $year ) {
	global $wpdb;
	$vt     = bp_res_table();
	$table  = bp_points_table( $year );
	$races  = bp_get_races( array( 'year' => $year, 'include_events' => false ) );
	$out    = array();
	foreach ( $races as $race ) {
		if ( '0' === (string) bp_meta( $race->ID, 'bodovany', '1' ) ) {
			continue;
		}
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT bezec_id, kat, trat, poradi FROM $vt WHERE zavod_id=%d AND vyrazen=0 AND kat<>'' ORDER BY poradi, id", $race->ID ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( ! $rows ) {
			continue;
		}
		// Každá kategorie se počítá jen na trati, která je pro ni u závodu zaškrtnutá.
		$courses = (array) get_post_meta( $race->ID, '_bp_res_trate', true );
		$place   = array();
		foreach ( $rows as $r ) {
			if ( isset( $courses[ $r['kat'] ] ) && $courses[ $r['kat'] ] !== $r['trat'] ) {
				continue; // Kategorie se na této trati nepočítá (nebo v závodě vůbec).
			}
			$bid = (int) $r['bezec_id'];
			if ( isset( $out[ $race->ID ][ $bid ] ) ) {
				continue; // Ve výsledcích dvakrát.
			}
			$place[ $r['kat'] ]     = ( $place[ $r['kat'] ] ?? 0 ) + 1;
			$out[ $race->ID ][ $bid ] = array(
				'kat'   => $r['kat'],
				'misto' => $place[ $r['kat'] ],
				'body'  => bp_points_for( $table, $place[ $r['kat'] ] ),
			);
		}
	}
	return $out;
}

/**
 * Průběžné pořadí ročníku.
 *
 * @return array [ kategorie => [ [ bezec, body, zavodu, zavody => [ zavod_id => [body, pocita] ], misto, splnil ] ] ]
 */
function bp_res_standings( $year ) {
	global $wpdb;
	$best   = (int) bp_season_setting( $year, 'nejlepsich', 11 );
	$min    = (int) bp_season_setting( $year, 'minimum', 4 );
	$points = bp_res_race_points( $year );
	$per    = array();
	foreach ( $points as $race_id => $runners ) {
		foreach ( $runners as $bid => $p ) {
			$per[ $bid ]['zavody'][ $race_id ] = $p;
		}
	}
	if ( ! $per ) {
		return array();
	}
	$ids     = implode( ',', array_map( 'intval', array_keys( $per ) ) );
	$rt      = bp_runner_table();
	$runners = array();
	foreach ( $wpdb->get_results( "SELECT * FROM $rt WHERE id IN ($ids)", ARRAY_A ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL
		$runners[ (int) $r['id'] ] = $r;
	}
	$cats = bp_series_categories( $year );
	$out  = array();
	foreach ( $per as $bid => $d ) {
		// Kategorie: v seriálu běžec patří do jedné kategorie (podle ročníku).
		// Kdyby se mezi závody lišila (ruční zásah), vezme se nejčastější.
		$kc = array_count_values( array_column( $d['zavody'], 'kat' ) );
		arsort( $kc );
		$kat = (string) array_key_first( $kc );
		$list = array();
		foreach ( $d['zavody'] as $race_id => $p ) {
			if ( $p['kat'] === $kat ) {
				$list[ $race_id ] = $p['body'];
			}
		}
		arsort( $list );
		$i      = 0;
		$sum    = 0;
		$zavody = array();
		foreach ( $list as $race_id => $b ) {
			$counts             = $best <= 0 || $i < $best;
			$zavody[ $race_id ] = array( 'body' => $b, 'pocita' => $counts, 'misto' => $d['zavody'][ $race_id ]['misto'] );
			$sum               += $counts ? $b : 0;
			$i++;
		}
		$out[ $kat ][] = array(
			'bezec'  => $runners[ $bid ] ?? array( 'id' => $bid, 'prijmeni' => '?', 'jmeno' => '', 'rok' => 0, 'oddil' => '' ),
			'body'   => $sum,
			'zavodu' => count( $list ),
			'zavody' => $zavody,
			'splnil' => count( $list ) >= $min,
		);
	}
	// Seřadit kategorie podle pořadí v nastavení.
	$sorted = array();
	foreach ( array_keys( $cats ) as $k ) {
		if ( isset( $out[ $k ] ) ) {
			$sorted[ $k ] = $out[ $k ];
		}
	}
	foreach ( $sorted as $k => &$list ) {
		$list = bp_res_rank( $list );
	}
	return $sorted;
}

/**
 * Seřadí běžce kategorie: body, při rovnosti vzájemné souboje (kdo byl
 * v kategorii častěji před tím druhým na společných závodech), pak víc závodů.
 * Stejné místo dostanou jen ti, které nejde rozlišit.
 */
function bp_res_rank( $list ) {
	$h2h = function ( $a, $b ) {
		$wa = 0;
		$wb = 0;
		foreach ( $a['zavody'] as $race_id => $pa ) {
			if ( isset( $b['zavody'][ $race_id ] ) ) {
				if ( $pa['misto'] < $b['zavody'][ $race_id ]['misto'] ) {
					$wa++;
				} elseif ( $pa['misto'] > $b['zavody'][ $race_id ]['misto'] ) {
					$wb++;
				}
			}
		}
		return $wb <=> $wa;
	};
	usort( $list, function ( $a, $b ) use ( $h2h ) {
		if ( $a['splnil'] !== $b['splnil'] ) {
			return $a['splnil'] ? -1 : 1; // Kdo nemá minimum závodů, je až za hodnocenými.
		}
		if ( $a['body'] != $b['body'] ) { // phpcs:ignore Universal.Operators.StrictComparisons
			return $b['body'] <=> $a['body'];
		}
		$c = $h2h( $a, $b );
		if ( $c ) {
			return $c;
		}
		return $b['zavodu'] <=> $a['zavodu'] ?: strcoll( $a['bezec']['prijmeni'], $b['bezec']['prijmeni'] );
	} );
	foreach ( $list as $i => &$r ) {
		$prev = $list[ $i - 1 ] ?? null;
		if ( $prev && $prev['splnil'] === $r['splnil'] && $prev['body'] == $r['body'] && 0 === $h2h( $prev, $r ) && $prev['zavodu'] === $r['zavodu'] ) { // phpcs:ignore Universal.Operators.StrictComparisons
			$r['misto'] = $prev['misto'];
		} else {
			$r['misto'] = $i + 1;
		}
	}
	return $list;
}

/**
 * Přepočítá pořadí ročníku a zapíše ho pro hledání na webu a do souboru ke stažení.
 *
 * @return array [ 'bezcu' => n, 'zavodu' => n, 'soubor' => url ]
 */
function bp_res_publish_standings( $year ) {
	global $wpdb;
	$st     = bp_res_standings( $year );
	$races  = array();
	$num    = 0;
	foreach ( bp_get_races( array( 'year' => $year, 'include_events' => false ) ) as $race ) {
		$num++;
		$races[ $race->ID ] = $num;
	}
	$scored = array_keys( bp_res_race_points( $year ) );
	$done   = array_values( array_intersect( array_keys( $races ), $scored ) );
	$min    = (int) bp_season_setting( $year, 'minimum', 4 );
	$heads  = array( 'Pořadí', 'Příjmení', 'Jméno', 'Ročník', 'Oddíl', 'Body', 'Závodů', 'Pozn.' );
	foreach ( $done as $race_id ) {
		$heads[] = $races[ $race_id ] . '.';
	}
	$sheets = array();
	foreach ( $st as $kat => $list ) {
		$rows = array();
		foreach ( $list as $r ) {
			$row = array(
				$r['misto'] . '.',
				$r['bezec']['prijmeni'],
				$r['bezec']['jmeno'],
				(int) $r['bezec']['rok'] ? (string) $r['bezec']['rok'] : '',
				$r['bezec']['oddil'],
				bp_res_fmt_points( $r['body'] ),
				(string) $r['zavodu'],
				$r['splnil'] ? '' : 'zatím méně než ' . $min . ' závody',
			);
			foreach ( $done as $race_id ) {
				$z     = $r['zavody'][ $race_id ] ?? null;
				$row[] = $z ? ( $z['pocita'] ? bp_res_fmt_points( $z['body'] ) : '(' . bp_res_fmt_points( $z['body'] ) . ')' ) : '';
			}
			$rows[] = $row;
		}
		$sheets[ $kat ] = $rows;
	}

	// Do tabulky pro hledání (stejně jako nahraný XLSX).
	bp_standings_clear( $year );
	$i = 0;
	foreach ( $sheets as $kat => $rows ) {
		foreach ( $rows as $row ) {
			$assoc = array_combine( $heads, $row );
			$wpdb->insert( bp_standings_table(), array(
				'rocnik' => (int) $year,
				'radek'  => ++$i,
				'list'   => mb_substr( (string) $kat, 0, 100 ),
				'hledat' => bp_normalize( implode( ' ', $assoc ) . ' ' . $kat ),
				'data'   => wp_json_encode( $assoc, JSON_UNESCAPED_UNICODE ),
			) );
		}
	}

	// Soubor ke stažení.
	$url = '';
	if ( $sheets ) {
		$up  = wp_upload_dir();
		$dir = trailingslashit( $up['basedir'] ) . 'bp-poradi';
		wp_mkdir_p( $dir );
		$name = 'poradi-' . (int) $year . '.xlsx';
		$legend = array( array( 'Body v závodech: číslo sloupce = pořadí závodu v ročníku, (v závorce) = nezapočtený výsledek.' ) );
		$data   = array();
		foreach ( $sheets as $kat => $rows ) {
			$data[ $kat ] = array_merge( array( $heads ), $rows );
		}
		$data['Závody'] = array( array( 'Č.', 'Datum', 'Závod' ) );
		foreach ( $done as $race_id ) {
			$data['Závody'][] = array( $races[ $race_id ] . '.', bp_fmt_date( bp_race_date( $race_id ) ), get_the_title( $race_id ) );
		}
		$data['Závody'] = array_merge( $data['Závody'], array( array( '' ) ), $legend );
		bp_xlsx_write( $dir . '/' . $name, $data );
		$url = trailingslashit( $up['baseurl'] ) . 'bp-poradi/' . $name;
	}
	$season = bp_get_season( $year );
	if ( $season ) {
		$n = count( $done );
		update_post_meta( $season->ID, '_bp_poradi_import', array(
			'file'    => 'spočítáno z výsledků (' . $n . ' ' . bp_plural( $n, 'závod', 'závody', 'závodů' ) . ')',
			'date'    => wp_date( 'j. n. Y H:i' ),
			'headers' => $heads,
			'sheets'  => array_keys( $sheets ),
			'rows'    => $i,
			'url'     => $url,
		) );
		if ( $n && 'konečné' !== bp_season_setting( $year, 'poradi_stav' ) ) {
			update_post_meta( $season->ID, '_bp_poradi_stav', 'po ' . $n . '. závodě' );
		}
	}
	if ( function_exists( 'bp_cache_flush' ) ) {
		bp_cache_flush();
	}
	return array( 'bezcu' => $i, 'zavodu' => count( $done ), 'soubor' => $url );
}

function bp_res_fmt_points( $v ) {
	return floor( $v ) == $v ? (string) (int) $v : str_replace( '.', ',', (string) round( $v, 2 ) ); // phpcs:ignore Universal.Operators.StrictComparisons
}

/** Počítá se pořadí ročníku z výsledků (a ne z nahraného souboru)? */
function bp_res_auto( $year ) {
	return 'vypocet' === bp_season_setting( $year, 'poradi_zdroj', 'soubor' );
}

/* ------------------------------------------------------------------ */
/* Jednoduchý zápis XLSX                                                */
/* ------------------------------------------------------------------ */

/**
 * Zapíše sešit XLSX (listy s textem a čísly) bez knihovny.
 *
 * @param array $sheets název listu => řádky
 */
function bp_xlsx_write( $path, $sheets ) {
	if ( ! class_exists( 'ZipArchive' ) ) {
		return false;
	}
	$esc = function ( $s ) {
		return htmlspecialchars( preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $s ), ENT_XML1 | ENT_QUOTES, 'UTF-8' );
	};
	$zip = new ZipArchive();
	if ( true !== $zip->open( $path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
		return false;
	}
	$names = array();
	$i     = 0;
	$wbs   = '';
	$rels  = '';
	$ct    = '';
	foreach ( $sheets as $name => $rows ) {
		$i++;
		$nm = mb_substr( preg_replace( '#[\[\]\*\?/\\\\:]#', '-', (string) $name ), 0, 31 );
		while ( in_array( $nm, $names, true ) || '' === $nm ) {
			$nm = mb_substr( $nm, 0, 28 ) . $i;
		}
		$names[] = $nm;
		$xml     = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><sheetData>';
		foreach ( array_values( $rows ) as $ri => $row ) {
			$xml .= '<row r="' . ( $ri + 1 ) . '">';
			foreach ( array_values( $row ) as $ci => $v ) {
				$ref = bp_xlsx_ref( $ci ) . ( $ri + 1 );
				$st  = 0 === $ri ? ' s="1"' : '';
				if ( $ri > 0 && is_numeric( $v ) && ! preg_match( '/^0\d/', (string) $v ) ) {
					$xml .= '<c r="' . $ref . '"' . $st . '><v>' . $v . '</v></c>';
				} elseif ( '' !== (string) $v ) {
					$xml .= '<c r="' . $ref . '" t="inlineStr"' . $st . '><is><t>' . $esc( $v ) . '</t></is></c>';
				}
			}
			$xml .= '</row>';
		}
		$xml .= '</sheetData></worksheet>';
		$zip->addFromString( 'xl/worksheets/sheet' . $i . '.xml', $xml );
		$wbs  .= '<sheet name="' . $esc( $nm ) . '" sheetId="' . $i . '" r:id="rId' . $i . '"/>';
		$rels .= '<Relationship Id="rId' . $i . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $i . '.xml"/>';
		$ct   .= '<Override PartName="/xl/worksheets/sheet' . $i . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
	}
	$rels .= '<Relationship Id="rId' . ( $i + 1 ) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
	$zip->addFromString( '[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' . $ct . '</Types>' );
	$zip->addFromString( '_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>' );
	$zip->addFromString( 'xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>' . $wbs . '</sheets></workbook>' );
	$zip->addFromString( 'xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels . '</Relationships>' );
	$zip->addFromString( 'xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="2"><xf/><xf fontId="1" applyFont="1"/></cellXfs></styleSheet>' );
	$zip->close();
	return true;
}

function bp_xlsx_ref( $ci ) {
	$s = '';
	$ci++;
	while ( $ci > 0 ) {
		$m  = ( $ci - 1 ) % 26;
		$s  = chr( 65 + $m ) . $s;
		$ci = intdiv( $ci - $m - 1, 26 );
	}
	return $s;
}
