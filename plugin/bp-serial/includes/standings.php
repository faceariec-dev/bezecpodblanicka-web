<?php
/**
 * Průběžné pořadí: načtení z XLSX/CSV do databáze a hledání podle jména.
 *
 * Celé pořadí (cca 3000 lidí) se na webu nevypisuje. Běžec si najde sebe,
 * případně si stáhne původní soubor.
 */

defined( 'ABSPATH' ) || exit;

/** Věkové rozpětí česky: „16 - 39 let“ → „16–39 let“. */
function bp_age_range( $s ) {
	return preg_replace( '/(\d)\s*[-–]\s*(\d)/u', '$1–$2', trim( (string) $s ) );
}

function bp_standings_table() {
	global $wpdb;
	return $wpdb->prefix . 'bp_poradi';
}

function bp_standings_install() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$t = bp_standings_table();
	$c = $wpdb->get_charset_collate();
	dbDelta( "CREATE TABLE $t (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		rocnik smallint(5) unsigned NOT NULL,
		radek int(10) unsigned NOT NULL,
		list varchar(100) NOT NULL DEFAULT '',
		hledat text NOT NULL,
		data longtext NOT NULL,
		PRIMARY KEY  (id),
		KEY rocnik (rocnik)
	) $c;" );
}

function bp_standings_count( $year ) {
	global $wpdb;
	$t = bp_standings_table();
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE rocnik=%d", $year ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

function bp_standings_clear( $year ) {
	global $wpdb;
	$wpdb->delete( bp_standings_table(), array( 'rocnik' => (int) $year ), array( '%d' ) );
}

/** Text pro hledání: malá písmena bez diakritiky. */
function bp_normalize( $s ) {
	return strtolower( remove_accents( (string) $s ) );
}

/**
 * Načte soubor pořadí do databáze.
 */
function bp_standings_import( $year, $attachment_id, $season_id ) {
	$path = get_attached_file( $attachment_id );
	$info = array( 'file' => $path ? basename( $path ) : '', 'date' => wp_date( 'j. n. Y H:i' ) );
	try {
		if ( ! $path || ! is_readable( $path ) ) {
			throw new Exception( 'Soubor nejde přečíst.' );
		}
		$ext = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		if ( 'xlsx' === $ext ) {
			$sheets = bp_read_xlsx( $path );
		} elseif ( in_array( $ext, array( 'csv', 'txt' ), true ) ) {
			$sheets = array( '' => bp_read_csv( $path ) );
		} else {
			throw new Exception( 'Pro hledání v pořadí nahrajte XLSX nebo CSV (v Excelu Soubor → Uložit jako → Sešit Excelu .xlsx). Soubor .' . $ext . ' se zatím jen nabídne ke stažení.' );
		}
		$tables = array();
		foreach ( $sheets as $name => $rows ) {
			$t = bp_rows_to_table( $rows );
			if ( $t ) {
				$tables[ $name ] = $t;
			}
		}
		if ( ! $tables ) {
			throw new Exception( 'V souboru jsem nenašel tabulku se jménem běžce.' );
		}
		bp_standings_clear( $year );
		global $wpdb;
		$multi   = count( $tables ) > 1;
		$headers = array();
		$i       = 0;
		foreach ( $tables as $sheet => $t ) {
			foreach ( $t['headers'] as $h ) {
				$headers[ $h ] = true;
			}
			foreach ( $t['rows'] as $row ) {
				$assoc = array();
				foreach ( $t['headers'] as $ci => $h ) {
					$assoc[ $h ] = isset( $row[ $ci ] ) ? trim( (string) $row[ $ci ] ) : '';
				}
				$wpdb->insert( bp_standings_table(), array(
					'rocnik' => (int) $year,
					'radek'  => ++$i,
					'list'   => $multi ? mb_substr( (string) $sheet, 0, 100 ) : '',
					'hledat' => bp_normalize( implode( ' ', $assoc ) . ' ' . ( $multi ? $sheet : '' ) ),
					'data'   => wp_json_encode( $assoc, JSON_UNESCAPED_UNICODE ),
				) );
			}
		}
		$info['headers'] = array_keys( $headers );
		$info['sheets']  = $multi ? array_keys( $tables ) : array();
		$info['rows']    = $i;
	} catch ( Exception $e ) {
		$info['error'] = $e->getMessage();
	}
	update_post_meta( $season_id, '_bp_poradi_import', $info );
	return $info;
}

/**
 * Najde řádek s hlavičkou (obsahuje jméno/příjmení) a vrátí hlavičky a datové řádky.
 *
 * Kategorie bývají v excelu jako nadpisové řádky mezi bloky („MUŽI“, „A) 16 - 39 let“).
 * Takové řádky se nezahodí, ale doplní se z nich sloupec Kategorie (např. „Muži A (16 - 39 let)“).
 * Opakovaná hlavička uvnitř listu se přeskočí, sloupce bez dat se vynechají a první sloupec
 * bez nadpisu s čísly se jmenuje Pořadí.
 */
function bp_rows_to_table( $rows ) {
	$rows = array_values( array_filter( $rows, function ( $r ) {
		return count( array_filter( $r, 'strlen' ) ) > 0;
	} ) );
	$hi = -1;
	foreach ( array_slice( $rows, 0, 30 ) as $i => $r ) {
		$norm = bp_normalize( implode( ' ', $r ) );
		if ( preg_match( '/jmeno|prijmeni|zavodnik|name/', $norm ) && count( array_filter( $r, 'strlen' ) ) >= 2 ) {
			$hi = $i;
			break;
		}
	}
	if ( $hi < 0 ) {
		return null;
	}
	$raw_headers = $rows[ $hi ];
	$name_col    = null;
	foreach ( $raw_headers as $ci => $h ) {
		if ( preg_match( '/jmeno|prijmeni|zavodnik|name/', bp_normalize( (string) $h ) ) ) {
			$name_col = $ci;
			break;
		}
	}

	// Řádky: data, nebo nadpis kategorie.
	$cat  = array( 'g' => '', 'c' => '' );
	$read = function ( $r ) use ( &$cat ) {
		$cells = array_values( array_filter( array_map( function ( $v ) {
			return trim( preg_replace( '/\s+/', ' ', (string) $v ) );
		}, $r ), 'strlen' ) );
		if ( ! $cells ) {
			return false;
		}
		$first = $cells[0];
		$norm  = bp_normalize( $first );
		if ( preg_match( '/^(muzi|zeny|muz|zena|zaci|zakyne|dorost\w*|juniori?\w*|veterani?\w*|deti)\b(\s+([a-z])\)?)?$/', $norm, $m ) ) {
			$g        = preg_replace( '/\s+[A-Za-z]\)?$/u', '', $first );
			$cat['g'] = 0 === strpos( $norm, 'muz' ) ? 'Muži' : ( 0 === strpos( $norm, 'zen' ) ? 'Ženy' : mb_convert_case( mb_strtolower( $g ), MB_CASE_TITLE ) );
			$cat['c'] = isset( $m[3] ) ? strtoupper( $m[3] ) . ( isset( $cells[1] ) && preg_match( '/\d/', $cells[1] ) ? ' (' . bp_age_range( $cells[1] ) . ')' : '' ) : '';
		} elseif ( preg_match( '/^([a-z])\)?$/', $norm, $m ) ) {
			$cat['c'] = strtoupper( $m[1] ) . ( isset( $cells[1] ) && preg_match( '/\d/', $cells[1] ) ? ' (' . bp_age_range( $cells[1] ) . ')' : '' );
		} else {
			return false;
		}
		return true;
	};
	foreach ( array_slice( $rows, 0, $hi ) as $r ) {
		$read( $r );
	}
	$data = array();
	$cats = array();
	foreach ( array_slice( $rows, $hi + 1 ) as $r ) {
		$is_header = preg_match( '/jmeno|prijmeni|zavodnik/', bp_normalize( implode( ' ', $r ) ) );
		$no_name   = null !== $name_col && '' === trim( (string) ( $r[ $name_col ] ?? '' ) );
		if ( $is_header || $read( $r ) || $no_name ) {
			continue;
		}
		if ( count( array_filter( $r, 'strlen' ) ) < 2 ) {
			continue;
		}
		$data[] = $r;
		$cats[] = trim( $cat['g'] . ' ' . $cat['c'] );
	}
	if ( ! $data ) {
		return null;
	}

	// Hlavičky: jen sloupce, ve kterých jsou nějaká data.
	$headers = array();
	$width   = max( count( $raw_headers ), max( array_map( 'count', $data ) ) );
	$has_cat = count( array_filter( $cats, 'strlen' ) ) > 0;
	if ( $has_cat ) {
		$headers['kat'] = 'Kategorie';
	}
	for ( $ci = 0; $ci < $width; $ci++ ) {
		$vals = array();
		foreach ( $data as $r ) {
			$v = trim( (string) ( $r[ $ci ] ?? '' ) );
			if ( '' !== $v ) {
				$vals[] = $v;
			}
		}
		if ( ! $vals ) {
			continue;
		}
		$h = trim( preg_replace( '/\s+/', ' ', (string) ( $raw_headers[ $ci ] ?? '' ) ) );
		$h = mb_strtoupper( mb_substr( $h, 0, 1 ) ) . mb_substr( $h, 1 ); // „počet závodů“ → „Počet závodů“
		if ( '' === $h ) {
			$numeric = count( array_filter( $vals, function ( $v ) {
				return (bool) preg_match( '/^\d+\.?\*?$/', $v );
			} ) ) >= 0.8 * count( $vals );
			$small = count( array_filter( $vals, function ( $v ) {
				return is_numeric( $v ) && (int) $v <= 40;
			} ) ) === count( $vals );
			if ( $numeric && ( null === $name_col || $ci < $name_col ) && ! in_array( 'Pořadí', $headers, true ) ) {
				$h = 'Pořadí';
			} elseif ( $small && null !== $name_col && $ci > $name_col && ! in_array( 'Počet závodů', $headers, true ) && in_array( 'Body', $headers, true ) ) {
				$h = 'Počet závodů'; // nepojmenovaný sloupec hned za body = počet závodů
			} else {
				$h = 'Sloupec ' . ( $ci + 1 );
			}
		}
		$base = $h;
		$n    = 2;
		while ( in_array( $h, $headers, true ) ) {
			$h = $base . ' ' . $n++;
		}
		$headers[ $ci ] = $h;
	}
	$out = array();
	foreach ( $data as $k => $r ) {
		$row = array();
		foreach ( $headers as $ci => $h ) {
			$row[ $ci ] = 'kat' === $ci ? $cats[ $k ] : ( $r[ $ci ] ?? '' );
		}
		$out[] = $row;
	}
	return array( 'headers' => $headers, 'rows' => $out );
}

/** Přečte CSV (středník, čárka nebo tabulátor; UTF-8 nebo Windows-1250). */
function bp_read_csv( $path ) {
	$text = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	$text = preg_replace( '/^\xEF\xBB\xBF/', '', $text );
	if ( ! mb_check_encoding( $text, 'UTF-8' ) ) {
		$conv = @iconv( 'WINDOWS-1250', 'UTF-8//IGNORE', $text ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		$text = false !== $conv ? $conv : mb_convert_encoding( $text, 'UTF-8', 'ISO-8859-2' );
	}
	$first = strtok( $text, "\n" );
	$delim = ';';
	$best  = 0;
	foreach ( array( ';', ',', "\t" ) as $d ) {
		$c = substr_count( (string) $first, $d );
		if ( $c > $best ) {
			$best  = $c;
			$delim = $d;
		}
	}
	$rows = array();
	$fh   = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	fwrite( $fh, $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	rewind( $fh );
	while ( ( $r = fgetcsv( $fh, 0, $delim, '"', '' ) ) !== false ) {
		$rows[] = array_map( 'strval', $r );
	}
	fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	return $rows;
}

/**
 * Přečte všechny listy XLSX bez knihovny (ZipArchive + SimpleXML).
 *
 * @return array název listu => řádky
 */
function bp_read_xlsx( $path ) {
	if ( ! class_exists( 'ZipArchive' ) ) {
		throw new Exception( 'Server nemá rozšíření PHP zip, XLSX nejde přečíst. Nahrajte CSV.' );
	}
	$zip = new ZipArchive();
	if ( true !== $zip->open( $path ) ) {
		throw new Exception( 'Soubor XLSX je poškozený.' );
	}
	$strings = array();
	$xml     = $zip->getFromName( 'xl/sharedStrings.xml' );
	if ( $xml ) {
		$sx = simplexml_load_string( $xml, 'SimpleXMLElement', LIBXML_NONET );
		foreach ( $sx->si as $si ) {
			if ( isset( $si->t ) ) {
				$strings[] = (string) $si->t;
			} else {
				$s = '';
				foreach ( $si->r as $r ) {
					$s .= (string) $r->t;
				}
				$strings[] = $s;
			}
		}
	}
	// Formáty buněk, kvůli datům.
	$date_styles = array();
	$styles      = $zip->getFromName( 'xl/styles.xml' );
	if ( $styles ) {
		$st     = simplexml_load_string( $styles, 'SimpleXMLElement', LIBXML_NONET );
		$custom = array();
		if ( isset( $st->numFmts ) ) {
			foreach ( $st->numFmts->numFmt as $f ) {
				$custom[ (int) $f['numFmtId'] ] = (string) $f['formatCode'];
			}
		}
		if ( isset( $st->cellXfs ) ) {
			$i = 0;
			foreach ( $st->cellXfs->xf as $xf ) {
				$id = (int) $xf['numFmtId'];
				if ( ( $id >= 14 && $id <= 22 ) || ( isset( $custom[ $id ] ) && preg_match( '/[dmy]{1,4}[.\/-]/i', preg_replace( '/"[^"]*"/', '', $custom[ $id ] ) ) && ! preg_match( '/^[#0]/', $custom[ $id ] ) ) ) {
					$date_styles[ $i ] = true;
				}
				$i++;
			}
		}
	}
	// Názvy listů a jejich soubory.
	$wb    = simplexml_load_string( $zip->getFromName( 'xl/workbook.xml' ), 'SimpleXMLElement', LIBXML_NONET );
	$rels  = simplexml_load_string( $zip->getFromName( 'xl/_rels/workbook.xml.rels' ), 'SimpleXMLElement', LIBXML_NONET );
	$targets = array();
	foreach ( $rels->Relationship as $rel ) {
		$targets[ (string) $rel['Id'] ] = ltrim( preg_replace( '#^/?xl/#', '', (string) $rel['Target'] ), '/' );
	}
	$out = array();
	$wb->registerXPathNamespace( 'm', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main' );
	foreach ( $wb->sheets->sheet as $sheet ) {
		if ( 'hidden' === (string) $sheet['state'] || 'veryHidden' === (string) $sheet['state'] ) {
			continue;
		}
		$rid    = (string) $sheet->attributes( 'http://schemas.openxmlformats.org/officeDocument/2006/relationships' )['id'];
		$target = $targets[ $rid ] ?? '';
		$sxml   = $target ? $zip->getFromName( 'xl/' . $target ) : false;
		if ( ! $sxml ) {
			continue;
		}
		$sx   = simplexml_load_string( $sxml, 'SimpleXMLElement', LIBXML_NONET | LIBXML_PARSEHUGE );
		$rows = array();
		foreach ( $sx->sheetData->row as $row ) {
			$r = array();
			foreach ( $row->c as $c ) {
				$ref = (string) $c['r'];
				$col = bp_xlsx_col( preg_replace( '/\d+/', '', $ref ) );
				$t   = (string) $c['t'];
				$v   = isset( $c->v ) ? (string) $c->v : '';
				if ( 's' === $t ) {
					$v = $strings[ (int) $v ] ?? '';
				} elseif ( 'inlineStr' === $t ) {
					$v = isset( $c->is->t ) ? (string) $c->is->t : '';
				} elseif ( 'b' === $t ) {
					$v = $v ? 'ano' : 'ne';
				} elseif ( '' !== $v && is_numeric( $v ) ) {
					if ( isset( $date_styles[ (int) $c['s'] ] ) && (float) $v > 1 && (float) $v < 80000 ) {
						$v = gmdate( 'j. n. Y', (int) round( ( (float) $v - 25569 ) * 86400 ) );
					} else {
						$f = (float) $v;
						$v = ( floor( $f ) == $f && abs( $f ) < 1e15 ) ? (string) (int) $f : rtrim( rtrim( number_format( $f, 3, ',', '' ), '0' ), ',' );
					}
				}
				$r[ $col ] = $v;
			}
			if ( $r ) {
				$max = max( array_keys( $r ) );
				$rows[] = array_replace( array_fill( 0, $max + 1, '' ), $r );
			}
		}
		$out[ (string) $sheet['name'] ] = $rows;
	}
	$zip->close();
	return $out;
}

function bp_xlsx_col( $letters ) {
	$n = 0;
	foreach ( str_split( strtoupper( $letters ) ) as $ch ) {
		$n = $n * 26 + ( ord( $ch ) - 64 );
	}
	return $n - 1;
}

/**
 * Hledání v pořadí. Každé slovo dotazu musí být v řádku (bez ohledu na diakritiku).
 *
 * @return array headers, rows, total
 */
function bp_standings_search( $year, $query, $limit = 50 ) {
	global $wpdb;
	$words = array_filter( preg_split( '/\s+/', bp_normalize( trim( $query ) ) ), function ( $w ) {
		return mb_strlen( $w ) >= 2;
	} );
	$res = array( 'headers' => array(), 'rows' => array(), 'total' => 0 );
	if ( ! $words ) {
		return $res;
	}
	$t     = bp_standings_table();
	$where = array( $wpdb->prepare( 'rocnik=%d', $year ) );
	foreach ( array_slice( $words, 0, 5 ) as $w ) {
		$where[] = $wpdb->prepare( 'hledat LIKE %s', '%' . $wpdb->esc_like( $w ) . '%' );
	}
	$sql  = "SELECT list, data FROM $t WHERE " . implode( ' AND ', $where ) . ' ORDER BY radek LIMIT ' . ( (int) $limit + 1 );
	$rows = $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	foreach ( $rows as $r ) {
		$d = json_decode( $r->data, true );
		if ( '' !== $r->list ) {
			$d = array( 'List' => $r->list ) + $d;
		}
		foreach ( array_keys( $d ) as $h ) {
			$res['headers'][ $h ] = true;
		}
		$res['rows'][] = $d;
	}
	$res['total'] = count( $res['rows'] );
	$res['rows']  = array_slice( $res['rows'], 0, $limit );
	return bp_standings_compact( array_keys( $res['headers'] ), $res['rows'] ) + array( 'total' => $res['total'] );
}

/**
 * Zhuštění výsledku hledání: body z jednotlivých závodů (sloupce „1. závod“, „2“…) do jednoho
 * sloupce „Body ze závodů“ (např. „1.: 8 · 3.: 1“), sloupce prázdné u všech nalezených pryč.
 */
function bp_standings_compact( $headers, $rows ) {
	$race = array();
	foreach ( $headers as $h ) {
		if ( preg_match( '/^(\d+)\.?\s*(zavod)?$/', bp_normalize( trim( $h ) ), $m ) ) {
			$race[ $h ] = (int) $m[1];
		}
	}
	$out_rows = array();
	foreach ( $rows as $r ) {
		$o     = array();
		$parts = array();
		foreach ( $r as $h => $v ) {
			if ( isset( $race[ $h ] ) ) {
				if ( '' !== trim( (string) $v ) ) {
					$parts[] = $race[ $h ] . '.: ' . trim( (string) $v );
				}
				continue;
			}
			$o[ $h ] = $v;
		}
		if ( $race ) {
			$o['Body ze závodů'] = implode( ' · ', $parts );
		}
		$out_rows[] = $o;
	}
	$keep = array();
	foreach ( $out_rows as $o ) {
		foreach ( $o as $h => $v ) {
			if ( '' !== trim( (string) $v ) ) {
				$keep[ $h ] = true;
			}
		}
	}
	$headers = array_values( array_filter( array_keys( $out_rows ? $out_rows[0] : array() ), function ( $h ) use ( $keep ) {
		return isset( $keep[ $h ] );
	} ) );
	foreach ( $out_rows as &$o ) {
		$o = array_intersect_key( $o, $keep );
	}
	return array( 'headers' => $headers, 'rows' => $out_rows );
}

/** Odkazy ke stažení pořadí ročníku. */
function bp_standings_downloads( $year ) {
	$out = array();
	foreach ( array( 'poradi_soubor' => 'Průběžné pořadí', 'vyhlaseni_soubor' => 'Pořadí k vyhlášení' ) as $k => $label ) {
		$att = (int) bp_season_setting( $year, $k, 0 );
		$url = $att ? wp_get_attachment_url( $att ) : '';
		if ( $url ) {
			$out[] = array( 'label' => $label, 'url' => $url, 'ext' => bp_ext_label( $url, 'XLS' ) );
		}
	}
	return $out;
}

/** JSON pro živé hledání: /wp-json/bp/v1/poradi?rok=2026&q=novak */
/** Znovu načte soubory pořadí všech ročníků (po aktualizaci pluginu). */
function bp_standings_reimport_all() {
	$seasons = get_posts( array( 'post_type' => 'bp_rocnik', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) );
	foreach ( $seasons as $sid ) {
		$file = (int) get_post_meta( $sid, '_bp_poradi_soubor', true );
		$year = (int) get_post_field( 'post_name', $sid );
		if ( $file && $year ) {
			bp_standings_import( $year, $file, $sid );
		}
	}
	if ( function_exists( 'bp_cache_flush' ) ) {
		bp_cache_flush();
	}
}
add_action( 'bp_standings_reimport_all', 'bp_standings_reimport_all' );

add_action( 'rest_api_init', function () {
	register_rest_route( 'bp/v1', '/poradi', array(
		'methods'             => 'GET',
		'permission_callback' => '__return_true',
		'args'                => array(
			'rok' => array( 'required' => true, 'sanitize_callback' => 'absint' ),
			'q'   => array( 'required' => true, 'sanitize_callback' => 'sanitize_text_field' ),
		),
		'callback'            => function ( WP_REST_Request $r ) {
			return bp_standings_search( $r['rok'], $r['q'] );
		},
	) );
} );
