<?php
/**
 * Čtení výsledků závodu z různých zdrojů do jednotné podoby.
 *
 * Každý zdroj (stránka časomíry, PDF, XLSX/CSV, vložený text) se nejdřív
 * převede na „tabulky“: [ 'nazev' => 'Trať 10 km', 'radky' => [ [buňky…], … ] ].
 * Pak se v tabulce najdou sloupce (pořadí, jméno, ročník, kategorie, oddíl, čas)
 * a z řádků se udělají záznamy běžců. Nic z toho nezávisí na konkrétní časomíře,
 * jen na tom, jak výsledky obvykle vypadají.
 */

defined( 'ABSPATH' ) || exit;

/** Role sloupců a jejich české popisky. */
function bp_res_roles() {
	return array(
		''          => '— nepoužít —',
		'poradi'    => 'Pořadí (celkové)',
		'cislo'     => 'Startovní číslo',
		'jmeno_cele'=> 'Příjmení a jméno (v jednom)',
		'prijmeni'  => 'Příjmení',
		'jmeno'     => 'Jméno',
		'rok'       => 'Ročník (rok narození)',
		'pohlavi'   => 'Pohlaví',
		'kategorie' => 'Kategorie pořadatele',
		'oddil'     => 'Oddíl / klub / bydliště',
		'cas'       => 'Čas',
		'trat'      => 'Trať',
	);
}

/** Malá písmena bez diakritiky (i bez WordPressu, kvůli testům). */
function bp_res_norm( $s ) {
	$s = (string) $s;
	if ( function_exists( 'remove_accents' ) ) {
		$s = remove_accents( $s );
	} else {
		$s = iconv( 'UTF-8', 'ASCII//TRANSLIT//IGNORE', $s );
	}
	return strtolower( trim( preg_replace( '/\s+/u', ' ', $s ) ) );
}

/* ------------------------------------------------------------------ */
/* Zdroje → tabulky                                                     */
/* ------------------------------------------------------------------ */

/**
 * Tabulky ze stránky HTML: každé <table> zvlášť a k tomu textové bloky (<pre>),
 * protože některé časomíry (4timing) mají ročník a pohlaví jen v textové verzi.
 */
function bp_res_tables_from_html( $html ) {
	$out = array();
	if ( '' === trim( (string) $html ) ) {
		return $out;
	}
	$prev = libxml_use_internal_errors( true );
	$dom  = new DOMDocument();
	$dom->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR );
	libxml_clear_errors();
	libxml_use_internal_errors( $prev );
	$xp = new DOMXPath( $dom );

	foreach ( $xp->query( '//table' ) as $ti => $table ) {
		// Vnořené tabulky přeskočíme, vezme je ta vnější.
		if ( $xp->query( 'ancestor::table', $table )->length ) {
			continue;
		}
		$rows = array();
		foreach ( $xp->query( './/tr', $table ) as $tr ) {
			$cells = array();
			foreach ( $xp->query( './th|./td', $tr ) as $td ) {
				$t = trim( preg_replace( '/\s+/u', ' ', $td->textContent ) );
				$cells[] = $t;
				$span    = (int) $td->getAttribute( 'colspan' );
				for ( $i = 1; $i < min( $span, 20 ); $i++ ) {
					$cells[] = '';
				}
			}
			if ( array_filter( $cells, 'strlen' ) ) {
				$rows[] = $cells;
			}
		}
		if ( count( $rows ) >= 3 ) {
			$out[] = array( 'nazev' => bp_res_html_caption( $xp, $table, $ti ), 'radky' => $rows );
		}
	}
	foreach ( $xp->query( '//pre' ) as $pi => $pre ) {
		$t = bp_res_tables_from_text( $pre->textContent );
		foreach ( $t as $one ) {
			$one['nazev'] = 'Textová verze' . ( $pi ? ' ' . ( $pi + 1 ) : '' ) . ( $one['nazev'] ? ': ' . $one['nazev'] : '' );
			$out[]        = $one;
		}
	}
	return $out;
}

/** Název tabulky: <caption> nebo nejbližší nadpis před ní. */
function bp_res_html_caption( $xp, $table, $i ) {
	$cap = $xp->query( './caption', $table );
	if ( $cap->length ) {
		return trim( preg_replace( '/\s+/u', ' ', $cap->item( 0 )->textContent ) );
	}
	$h = $xp->query( 'preceding::*[self::h1 or self::h2 or self::h3 or self::h4 or self::strong or self::legend][1]', $table );
	if ( $h->length ) {
		$t = trim( preg_replace( '/\s+/u', ' ', $h->item( 0 )->textContent ) );
		if ( '' !== $t && mb_strlen( $t ) < 80 ) {
			return $t;
		}
	}
	return 'Tabulka ' . ( $i + 1 );
}

/**
 * Tabulky z textu: zkopírovaná tabulka z prohlížeče/Excelu (tabulátory),
 * CSV, nebo text z PDF (sloupce jen mezerami). Text z PDF se rozdělí na
 * části podle nadpisů (trať, kategorie) a řádky se rozeberou podle obsahu.
 */
function bp_res_tables_from_text( $text ) {
	$text  = str_replace( array( "\r\n", "\r", "\xC2\xA0" ), array( "\n", "\n", ' ' ), (string) $text );
	$lines = array_values( array_filter( explode( "\n", $text ), function ( $l ) {
		return '' !== trim( $l );
	} ) );
	if ( ! $lines ) {
		return array();
	}
	$tabs = 0;
	$semi = 0;
	foreach ( array_slice( $lines, 0, 40 ) as $l ) {
		$tabs += substr_count( $l, "\t" ) >= 2 ? 1 : 0;
		$semi += substr_count( $l, ';' ) >= 2 ? 1 : 0;
	}
	$n = min( 40, count( $lines ) );
	if ( $tabs >= $n * 0.5 || $semi >= $n * 0.5 ) {
		$d    = $tabs >= $semi ? "\t" : ';';
		$rows = array();
		foreach ( $lines as $l ) {
			$rows[] = array_map( function ( $c ) {
				return trim( $c, " \"" );
			}, explode( $d, $l ) );
		}
		return array( array( 'nazev' => 'Vložená tabulka', 'radky' => $rows ) );
	}
	return bp_res_split_text_sections( $lines );
}

/**
 * Text bez oddělovačů (PDF): řádky výsledků začínají pořadím („1.“ nebo „1“),
 * ostatní řádky jsou nadpisy. Nadpis před skupinou výsledků = název tratě.
 */
function bp_res_split_text_sections( $lines ) {
	$out     = array();
	$title   = '';
	$current = null;
	$header  = '';
	foreach ( $lines as $l ) {
		$l = trim( preg_replace( '/[ \t]+/u', ' ', $l ) );
		if ( preg_match( '/^\d{1,4}\.?\s+\S/u', $l ) && preg_match( '/\p{L}{2,}\s+\p{L}{2,}/u', $l ) && preg_match( '/\s\d{1,2}:\d{2}|\s(19|20)\d{2}\b/', $l ) && ! preg_match( '/^\d{1,2}\.\s?\d{1,2}\.\s?\d{4}/', $l ) ) {
			if ( null === $current ) {
				$current = array( 'nazev' => $title, 'hlavicka' => $header, 'radky' => array() );
			}
			$current['radky'][] = bp_res_split_line( $l );
			continue;
		}
		// Hlavička sloupců (Poř. Jméno Ročník …) — zapamatujeme, nadpis nemění.
		if ( preg_match( '/\b(por|poradi|jmeno|prijmeni|rocnik|rn|cas|klub|oddil)\b/', bp_res_norm( $l ) ) && preg_match_all( '/\b(por|poradi|jmeno|prijmeni|rocnik|rn|r\.n|nar|cas|klub|oddil|kat|st\.?c)\b/', bp_res_norm( $l ) ) >= 2 ) {
			$header = $l;
			continue;
		}
		if ( $current && count( $current['radky'] ) >= 2 ) {
			$out[] = $current;
		}
		$current = null;
		if ( mb_strlen( $l ) <= 80 ) {
			$title = $l;
		}
	}
	if ( $current && count( $current['radky'] ) >= 2 ) {
		$out[] = $current;
	}
	// Části se stejným názvem (opakovaná hlavička na další stránce) spojíme.
	$merged = array();
	foreach ( $out as $t ) {
		$k = $t['nazev'];
		if ( isset( $merged[ $k ] ) ) {
			$merged[ $k ]['radky'] = array_merge( $merged[ $k ]['radky'], $t['radky'] );
		} else {
			$merged[ $k ] = $t;
		}
	}
	$i = 0;
	foreach ( $merged as &$t ) {
		$i++;
		if ( '' === $t['nazev'] ) {
			$t['nazev'] = 'Část ' . $i;
		}
		$t['text'] = true;
		array_unshift( $t['radky'], array( 'Pořadí', 'Kat. pořadí', 'Kategorie', 'St. číslo', 'Příjmení a jméno', 'Ročník', 'Oddíl', 'Čas' ) );
	}
	return array_values( $merged );
}

/**
 * Rozebere řádek textu z PDF podle obsahu:
 * „1. 1. MA 249 Beránek Šimon 1994 KERTEAM 00:29:41.37 4 …“
 * → [pořadí, pořadí v kat., kategorie, číslo, jméno, ročník, oddíl, čas]
 */
function bp_res_split_line( $l ) {
	$tok   = preg_split( '/\s+/u', trim( $l ) );
	$place = rtrim( array_shift( $tok ), '.' );
	$catpl = '';
	$cat   = '';
	$bib   = '';
	// Před jménem: čísla (pořadí v kategorii, startovní číslo) a kód kategorie.
	while ( $tok ) {
		$t = $tok[0];
		if ( preg_match( '/^\d{1,4}\.$/', $t ) && '' === $catpl ) {
			$catpl = rtrim( $t, '.' );
		} elseif ( preg_match( '/^\d{1,5}$/', $t ) && ! bp_res_is_year( $t ) && '' === $bib ) {
			$bib = $t;
		} elseif ( '' === $cat && bp_res_looks_like_cat( $t ) ) {
			$cat = $t;
		} else {
			break;
		}
		array_shift( $tok );
	}
	// Čas: první token ve tvaru 0:28:01, 28:01, 28:01.3; za ním už jen mezičasy.
	$time_i = -1;
	foreach ( $tok as $i => $t ) {
		if ( preg_match( '/^\d{1,2}:\d{2}(:\d{2})?([.,]\d+)?$/', $t ) ) {
			$time_i = $i;
			break;
		}
	}
	$time = $time_i >= 0 ? $tok[ $time_i ] : '';
	$body = $time_i >= 0 ? array_slice( $tok, 0, $time_i ) : $tok;
	// Kategorie bývá někdy až za ročníkem nebo na konci („muži do 39 let“) — necháme v oddílu.
	$year_i = -1;
	foreach ( $body as $i => $t ) {
		if ( bp_res_is_year( $t ) ) {
			$year_i = $i;
			break;
		}
	}
	if ( $year_i >= 0 ) {
		$name = array_slice( $body, 0, $year_i );
		$rest = array_slice( $body, $year_i + 1 );
		$year = $body[ $year_i ];
	} else {
		// Bez ročníku: jméno jsou první dvě slova (příp. tři u „van“, „de“…).
		$take = 2;
		if ( isset( $body[1] ) && preg_match( '/^(van|von|de|da|di|le|la)$/i', $body[1] ) ) {
			$take = 3;
		}
		$name = array_slice( $body, 0, $take );
		$rest = array_slice( $body, $take );
		$year = '';
	}
	// Pohlaví samostatně za ročníkem („2008 M muži do 39 let …“).
	$sex = '';
	if ( $rest && preg_match( '/^(M|Ž|Z|F|W)$/u', $rest[0] ) ) {
		$sex = array_shift( $rest );
		if ( '' === $cat ) {
			$cat = $sex;
		}
	}
	// Kategorie slovy („muži do 39 let“, „ženy 40-49“) na začátku zbytku.
	if ( $rest && preg_match( '/^(muži|muž|ženy|žena|junioři|juniorky|dorostenci|dorostenky|veteráni|veteránky|chlapci|dívky|žáci|žákyně)$/iu', $rest[0] ) ) {
		$words = array( array_shift( $rest ) );
		while ( $rest && count( $words ) < 5 ) {
			$t = $rest[0];
			if ( preg_match( '/^(do|nad|od|a|let|\d{1,2}(-\d{1,2})?\+?|-|–)$/u', $t ) ) {
				$words[] = array_shift( $rest );
				if ( 'let' === $t ) {
					break;
				}
			} else {
				break;
			}
		}
		$cat = implode( ' ', $words );
	}
	// Na konci oddílu bývá počet kol apod.
	while ( $rest && preg_match( '/^\d{1,3}$|^-$/', end( $rest ) ) ) {
		array_pop( $rest );
	}
	return array( $place, $catpl, $cat, $bib, implode( ' ', $name ), $year, implode( ' ', $rest ), $time );
}

function bp_res_is_year( $t ) {
	if ( ! preg_match( '/^(19|20)\d{2}$/', (string) $t ) ) {
		return false;
	}
	$y = (int) $t;
	return $y >= 1920 && $y <= (int) gmdate( 'Y' );
}

/** Vypadá jako kód kategorie: M40, Z35, ŽA, MA, A, M-40, JUN … */
function bp_res_looks_like_cat( $t ) {
	return (bool) preg_match( '/^(?:[MŽZFWmžzfw][A-Ka-k0-9]{0,3}|[A-K]\d?|[MŽZ]?-?\d{2}(?:-\d{2})?\+?|JUN|JUNIOR|VET|DOR)$/u', $t );
}

/** Tabulky z nahraného souboru (XLSX, CSV, HTML, TXT). PDF se čte v prohlížeči. */
function bp_res_tables_from_file( $path ) {
	$ext = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
	if ( 'xlsx' === $ext ) {
		$out = array();
		foreach ( bp_read_xlsx( $path ) as $name => $rows ) {
			if ( count( $rows ) >= 3 ) {
				$out[] = array( 'nazev' => (string) $name, 'radky' => $rows );
			}
		}
		return $out;
	}
	if ( in_array( $ext, array( 'csv', 'txt' ), true ) ) {
		$text = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! mb_check_encoding( $text, 'UTF-8' ) ) {
			$text = (string) iconv( 'WINDOWS-1250', 'UTF-8//IGNORE', $text );
		}
		if ( 'csv' === $ext ) {
			return array( array( 'nazev' => basename( $path ), 'radky' => bp_read_csv( $path ) ) );
		}
		return bp_res_tables_from_text( $text );
	}
	if ( in_array( $ext, array( 'html', 'htm' ), true ) ) {
		return bp_res_tables_from_html( (string) file_get_contents( $path ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
	if ( 'docx' === $ext && class_exists( 'ZipArchive' ) ) {
		return bp_res_tables_from_docx( $path );
	}
	throw new Exception( 'Soubor .' . $ext . ' neumím přečíst. Otevřete ho, označte celou tabulku, zkopírujte a vložte do pole „Vložit text“.' );
}

/** Tabulky z Wordu (.docx): w:tbl → řádky, jinak text odstavců. */
function bp_res_tables_from_docx( $path ) {
	$zip = new ZipArchive();
	if ( true !== $zip->open( $path ) ) {
		throw new Exception( 'Soubor DOCX je poškozený.' );
	}
	$xml = (string) $zip->getFromName( 'word/document.xml' );
	$zip->close();
	$dom = new DOMDocument();
	$dom->loadXML( $xml, LIBXML_NONET | LIBXML_PARSEHUGE );
	$xp = new DOMXPath( $dom );
	$xp->registerNamespace( 'w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main' );
	$out = array();
	foreach ( $xp->query( '//w:tbl' ) as $i => $tbl ) {
		$rows = array();
		foreach ( $xp->query( './w:tr', $tbl ) as $tr ) {
			$cells = array();
			foreach ( $xp->query( './w:tc', $tr ) as $tc ) {
				$cells[] = trim( $tc->textContent );
			}
			$rows[] = $cells;
		}
		if ( count( $rows ) >= 3 ) {
			$out[] = array( 'nazev' => 'Tabulka ' . ( $i + 1 ), 'radky' => $rows );
		}
	}
	if ( ! $out ) {
		$lines = array();
		foreach ( $xp->query( '//w:p' ) as $p ) {
			$lines[] = $p->textContent;
		}
		$out = bp_res_tables_from_text( implode( "\n", $lines ) );
	}
	return $out;
}

/** Stáhne stránku s výsledky a vrátí tabulky. */
function bp_res_tables_from_url( $url ) {
	$r = wp_remote_get( $url, array(
		'timeout'    => 25,
		'user-agent' => 'Mozilla/5.0 (compatible; BezecPodblanicka/1.0)',
	) );
	if ( is_wp_error( $r ) ) {
		throw new Exception( 'Stránku se nepodařilo stáhnout: ' . $r->get_error_message() );
	}
	$code = wp_remote_retrieve_response_code( $r );
	if ( $code >= 400 ) {
		throw new Exception( 'Stránka vrátila chybu ' . $code . '.' );
	}
	$type = wp_remote_retrieve_header( $r, 'content-type' );
	$body = wp_remote_retrieve_body( $r );
	if ( false !== stripos( (string) $type, 'pdf' ) || 0 === strpos( $body, '%PDF' ) ) {
		return array( 'pdf' => true );
	}
	if ( ! mb_check_encoding( $body, 'UTF-8' ) ) {
		$body = (string) iconv( 'WINDOWS-1250', 'UTF-8//IGNORE', $body );
	}
	$tables = bp_res_tables_from_html( $body );
	if ( ! $tables ) {
		throw new Exception( 'Na stránce jsem nenašel tabulku výsledků (stránka je nejspíš poskládaná JavaScriptem). Otevřete ji v prohlížeči, označte tabulku, zkopírujte a vložte do pole „Vložit text“.' );
	}
	return $tables;
}

/* ------------------------------------------------------------------ */
/* Tabulka → sloupce → záznamy                                          */
/* ------------------------------------------------------------------ */

/**
 * Najde řádek s hlavičkou a určí roli sloupců.
 *
 * @return array [ 'hlavicka' => index řádku nebo -1, 'sloupce' => [ index => role ] ]
 */
function bp_res_detect( $rows ) {
	$hi = -1;
	foreach ( array_slice( $rows, 0, 15 ) as $i => $r ) {
		$n = bp_res_norm( implode( ' | ', $r ) );
		if ( preg_match( '/jmeno|prijmeni|zavodnik|name|zavodnice/', $n ) && count( array_filter( $r, 'strlen' ) ) >= 2 ) {
			$hi = $i;
			break;
		}
	}
	$data  = array_slice( $rows, $hi + 1, 60 );
	$ncols = 0;
	foreach ( $rows as $r ) {
		$ncols = max( $ncols, count( $r ) );
	}
	$map = array();
	// 1) Podle hlavičky.
	if ( $hi >= 0 ) {
		foreach ( $rows[ $hi ] as $ci => $h ) {
			$role = bp_res_role_from_header( $h );
			if ( $role && ! in_array( $role, $map, true ) ) {
				$map[ $ci ] = $role;
			}
		}
	}
	// 2) Podle obsahu, pro sloupce bez rozpoznané hlavičky.
	for ( $ci = 0; $ci < $ncols; $ci++ ) {
		if ( isset( $map[ $ci ] ) ) {
			continue;
		}
		$role = bp_res_role_from_values( array_column( $data, $ci ), $map, $ci );
		if ( $role ) {
			$map[ $ci ] = $role;
		}
	}
	// Jméno v jednom sloupci vs. zvlášť.
	if ( in_array( 'jmeno', $map, true ) && ! in_array( 'prijmeni', $map, true ) && ! in_array( 'jmeno_cele', $map, true ) ) {
		$map[ array_search( 'jmeno', $map, true ) ] = 'jmeno_cele';
	}
	ksort( $map );
	return array( 'hlavicka' => $hi, 'sloupce' => $map );
}

function bp_res_role_from_header( $h ) {
	$n = bp_res_norm( $h );
	$n = trim( preg_replace( '/[^a-z0-9#+ ]/', ' ', $n ) );
	if ( '' === $n ) {
		return '';
	}
	$rules = array(
		'jmeno_cele' => '/^(prijmeni (a )?jmeno|jmeno (a )?prijmeni|zavodnik|zavodnice|zavodnik ce|name|jmeno a prijmeni)$/',
		'prijmeni'   => '/^(prijmeni|surname|last name)$/',
		'jmeno'      => '/^(jmeno|first name|krestni jmeno)$/',
		'rok'        => '/^(r ?n|rocnik|roc|rok( nar(ozeni)?)?|nar(ozen)?|r nar|year|yob|ro)$/',
		'pohlavi'    => '/^(pohl(avi)?|m z|m f|sex|gender|m ž)$/',
		'kategorie'  => '/^(kat(egorie)?|category|cat)$/',
		'oddil'      => '/^(oddil|klub|club|tym|team|oddil klub|klub team|klub tym|mesto|bydliste|obec|oddil mesto|klub mesto)/',
		'cas'        => '/^(cas|vysledny cas|cilovy cas|time|cista|brutto|netto|vysledek)$/',
		'cislo'      => '/^(st ?c(islo)?|start(ovni)? ?c(islo)?|cislo|bib|#|c)$/',
		'poradi'     => '/^(por(adi)?|umisteni|misto|celkove|abs|rank|pos|cel)$/',
		'trat'       => '/^(trat|distance|zavod)$/',
	);
	foreach ( $rules as $role => $re ) {
		if ( preg_match( $re, $n ) ) {
			return $role;
		}
	}
	return '';
}

/** Odhad role sloupce z hodnot. */
function bp_res_role_from_values( $vals, $map, $ci ) {
	$vals = array_values( array_filter( array_map( 'trim', array_map( 'strval', $vals ) ), 'strlen' ) );
	if ( count( $vals ) < 3 ) {
		return '';
	}
	$n     = count( $vals );
	$count = function ( $re ) use ( $vals ) {
		$c = 0;
		foreach ( $vals as $v ) {
			$c += preg_match( $re, $v ) ? 1 : 0;
		}
		return $c;
	};
	$used = array_flip( $map );
	if ( ! isset( $used['cas'] ) && $count( '/^\d{1,2}:\d{2}(:\d{2})?([.,]\d+)?$/' ) >= $n * 0.8 ) {
		return 'cas';
	}
	if ( ! isset( $used['rok'] ) && $count( '/^(19|20)\d{2}$/' ) >= $n * 0.8 ) {
		return 'rok';
	}
	if ( ! isset( $used['pohlavi'] ) && $count( '/^(M|Ž|Z|F|W|muž|žena)$/iu' ) >= $n * 0.9 ) {
		return 'pohlavi';
	}
	if ( ! isset( $used['poradi'] ) && $ci <= 1 && $count( '/^\d{1,4}\.?$/' ) >= $n * 0.9 ) {
		return 'poradi';
	}
	$names = $count( '/^\p{Lu}[\p{L}\'-]+(\s+\p{Lu}[\p{L}\'-]+){1,2}$/u' );
	if ( ! isset( $used['jmeno_cele'] ) && ! isset( $used['prijmeni'] ) && $names >= $n * 0.8 ) {
		return 'jmeno_cele';
	}
	if ( ! isset( $used['kategorie'] ) && $count( '/^.{1,25}$/u' ) >= $n * 0.9 && count( array_unique( $vals ) ) <= max( 3, $n / 4 ) && $count( '/\d|^[MŽZ]|muz|zen|muž|žen/iu' ) >= $n * 0.6 ) {
		return 'kategorie';
	}
	return '';
}

/**
 * Z tabulky a mapy sloupců udělá záznamy:
 * [ poradi, prijmeni, jmeno, rok, pohlavi, kategorie, oddil, cas, trat ]
 */
function bp_res_rows_to_records( $rows, $hi, $map, $trat = '' ) {
	$out  = array();
	$auto = 0;
	foreach ( array_slice( $rows, $hi + 1 ) as $r ) {
		$rec = array( 'poradi' => 0, 'prijmeni' => '', 'jmeno' => '', 'rok' => 0, 'pohlavi' => '', 'kategorie' => '', 'oddil' => '', 'cas' => '', 'trat' => $trat );
		foreach ( $map as $ci => $role ) {
			$v = trim( (string) ( $r[ $ci ] ?? '' ) );
			switch ( $role ) {
				case 'poradi':
					$rec['poradi'] = (int) $v;
					break;
				case 'rok':
					$y = (int) preg_replace( '/\D/', '', $v );
					if ( $y > 0 && $y < 100 ) {
						$y += $y > (int) gmdate( 'y' ) ? 1900 : 2000;
					}
					$rec['rok'] = ( $y >= 1920 && $y <= (int) gmdate( 'Y' ) ) ? $y : 0;
					break;
				case 'pohlavi':
					$rec['pohlavi'] = bp_res_sex_from_text( $v );
					break;
				case 'jmeno_cele':
					list( $rec['prijmeni'], $rec['jmeno'] ) = bp_res_split_name( $v );
					break;
				case 'trat':
					if ( '' !== $v ) {
						$rec['trat'] = $v;
					}
					break;
				case 'prijmeni':
				case 'jmeno':
				case 'kategorie':
				case 'oddil':
				case 'cas':
					$rec[ $role ] = $v;
					break;
			}
		}
		if ( '' === $rec['prijmeni'] || ! preg_match( '/\p{L}/u', $rec['prijmeni'] ) ) {
			continue;
		}
		// Řádek hlavičky opakovaný uprostřed (nová stránka PDF).
		if ( preg_match( '/^(prijmeni|jmeno|zavodnik)/', bp_res_norm( $rec['prijmeni'] ) ) ) {
			continue;
		}
		// DNF/DNS/DSQ: bez času a s textem místo pořadí se nepočítá.
		$status = bp_res_norm( implode( ' ', $r ) );
		if ( preg_match( '/\b(dnf|dns|dsq|dq|nedokoncil|nestartoval|diskval)/', $status ) ) {
			continue;
		}
		if ( ! $rec['poradi'] ) {
			$rec['poradi'] = ++$auto;
		} else {
			$auto = $rec['poradi'];
		}
		$rec['prijmeni'] = bp_res_title_case( $rec['prijmeni'] );
		$rec['jmeno']    = bp_res_title_case( $rec['jmeno'] );
		if ( '' === $rec['pohlavi'] ) {
			$rec['pohlavi'] = bp_res_sex_from_text( $rec['kategorie'] );
		}
		if ( '' === $rec['pohlavi'] ) {
			$rec['pohlavi'] = bp_res_sex_from_name( $rec['prijmeni'], $rec['jmeno'] );
		}
		$out[] = $rec;
	}
	return $out;
}

/** „NOVÁK Jan“ → „Novák“, ale „McDonald“ nechá. */
function bp_res_title_case( $s ) {
	$s = trim( preg_replace( '/\s+/u', ' ', $s ) );
	if ( $s === mb_strtoupper( $s ) || $s === mb_strtolower( $s ) ) {
		$s = mb_convert_case( mb_strtolower( $s ), MB_CASE_TITLE );
	}
	return $s;
}

/**
 * Rozdělí celé jméno na příjmení a jméno. Pořadí se pozná podle seznamu
 * křestních jmen; jinak platí české zvyklosti ve výsledcích: „Příjmení Jméno“.
 */
function bp_res_split_name( $full ) {
	$full = trim( preg_replace( '/\s+/u', ' ', str_replace( ',', ' ', $full ) ) );
	$p    = explode( ' ', $full );
	if ( count( $p ) < 2 ) {
		return array( $full, '' );
	}
	// Příjmení velkými písmeny: „NOVÁK Jan“ nebo „Jan NOVÁK“.
	$upper = array();
	foreach ( $p as $i => $w ) {
		if ( mb_strlen( $w ) > 1 && $w === mb_strtoupper( $w ) && preg_match( '/\p{L}/u', $w ) ) {
			$upper[] = $i;
		}
	}
	if ( $upper && count( $upper ) < count( $p ) ) {
		$sur  = array();
		$rest = array();
		foreach ( $p as $i => $w ) {
			if ( in_array( $i, $upper, true ) ) {
				$sur[] = $w;
			} else {
				$rest[] = $w;
			}
		}
		return array( implode( ' ', $sur ), implode( ' ', $rest ) );
	}
	$first_is_given = bp_res_is_given_name( $p[0] );
	$last_is_given  = bp_res_is_given_name( end( $p ) );
	if ( $first_is_given && ! $last_is_given ) {
		// „Jan Novák“
		return array( implode( ' ', array_slice( $p, 1 ) ), $p[0] );
	}
	// „Novák Jan“ (výchozí)
	return array( implode( ' ', array_slice( $p, 0, -1 ) ), end( $p ) );
}

/** Nejčastější česká a slovenská křestní jména (bez diakritiky) → pohlaví. */
function bp_res_given_names() {
	static $names = null;
	if ( null === $names ) {
		$m = 'adam adolf ales alexandr alois antonin bedrich bohumil bohuslav boris borivoj bretislav bronislav ctibor cyril dalibor daniel david denis dominik dusan eduard emil erik filip frantisek hynek ivan ivo jakub jan jaromir jaroslav jindrich jiri josef kamil karel kristian kristof ladislav leos libor lubomir lubos ludek ludvik lukas marcel marek martin matej matyas michael michal milan milos miloslav miroslav mojmir nikolas norbert ondrej oldrich oliver otakar otto patrik pavel petr premysl radek radim radomir radovan rene richard robert roman rostislav rudolf samuel sebastian simon stanislav stepan svatopluk tadeas tobias tomas vaclav vit vitezslav vladimir vladislav vlastimil vojtech zbynek zdenek bohdan viktor vilem jachym benjamin theodor matous kryst of';
		$f = 'adela adriana agata alena alexandra alice alzbeta amalie andrea aneta anezka anna barbora bara blanka bohdana bozena dagmar dana daniela denisa dominika drahomira dita ela eliska ema emilie eva gabriela hana helena irena iva ivana iveta jana jarmila jaroslava jitka jindriska jirina josefa julie kamila karolina katerina klara kristyna lada lenka libuse lucie ludmila magdalena marcela marie marketa marta martina michaela milada milena miroslava monika nada natalie nela nikola olga pavla pavlina petra radka renata romana ruzena sabina sara silvie simona sona stanislava sarka tereza vanda vendula vera veronika viktorie vladimira vlasta zdenka zdenka zuzana jolana hedvika ilona libena olivie rozalie stela berenika johana nikol adelka';
		$names = array();
		foreach ( explode( ' ', $m ) as $n ) {
			$names[ $n ] = 'M';
		}
		foreach ( explode( ' ', $f ) as $n ) {
			$names[ $n ] = 'Z';
		}
		unset( $names['kryst'], $names['of'] );
		$names['krystof'] = 'M';
	}
	return $names;
}

function bp_res_is_given_name( $w ) {
	$n = bp_res_norm( $w );
	return isset( bp_res_given_names()[ $n ] );
}

/** Pohlaví z textu kategorie nebo sloupce pohlaví: M / Z / ''. */
function bp_res_sex_from_text( $t ) {
	$n = bp_res_norm( $t );
	if ( '' === $n ) {
		return '';
	}
	if ( preg_match( '/^[zfw](\s|-)?\d|^[zfw][a-k]?\d?$|zen[aey]?\b|divk|dorostenk|juniork|veterank|female|^zactvo z/', $n ) ) {
		return 'Z';
	}
	if ( preg_match( '/^m(\s|-)?\d|^m[a-k]?\d?$|\bmuz|chlap|dorostenc|junior(?!k)|veteran(?!k)|\bmale/', $n ) ) {
		return 'M';
	}
	return '';
}

/** Pohlaví podle jména: křestní jméno, jinak koncovka příjmení (-ová, -á). */
function bp_res_sex_from_name( $prijmeni, $jmeno ) {
	$g = bp_res_given_names();
	$n = bp_res_norm( $jmeno );
	if ( isset( $g[ $n ] ) ) {
		return $g[ $n ];
	}
	$s = mb_strtolower( $prijmeni );
	if ( preg_match( '/(ová|á)$/u', $s ) ) {
		return 'Z';
	}
	return '';
}
