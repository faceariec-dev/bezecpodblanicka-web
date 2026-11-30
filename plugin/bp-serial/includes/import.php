<?php
/**
 * Import archivu ze starého webu (Drupal) podle souboru import.json.
 *
 * Soubor import.json popisuje závody a ročníky; soubory (výsledky, fotky, pořadí)
 * jsou v něm jako adresy URL (stáhnou se přímo ze starého webu) nebo jako cesty
 * relativní k import.json. Import jde spustit opakovaně: co už na webu je, se
 * nezdvojí (závod se pozná podle staré adresy, soubor podle zdrojové adresy).
 *
 * Spuštění:
 *   wp bp import /cesta/import.json [--bez-fotek] [--prepsat] [--jen=2019]
 *   nebo v administraci Závody → Import ze starého webu (běží po dávkách).
 *
 * Formát:
 * {
 *   "zavody": [ {
 *     "klic": "/kacovsky-beh-2019",          stará adresa, podle ní se závod páruje
 *     "nazev": "Kácovský běh", "datum": "2019-08-31",
 *     "cas", "misto", "trate", "kategorie_trate", "propozice_url", "poradatel",
 *     "poradatel_web", "startovne", "poznamka", "foto_odkaz", "typ", "bodovany",
 *     "propozice_soubor": { "url": "https://…/propozice.pdf" },
 *     "stare_adresy": ["/node/219"],
 *     "vysledky_odkazy": [ { "popis": "Výsledky 10 km", "url": "https://…" } ],
 *     "vysledky_soubory": [ { "popis": "…", "url": "https://…/vysledky.pdf" } ],
 *     "fotky": [ { "url": "https://…/foto.jpg", "fotograf": "Jan Novák" } ]
 *   } ],
 *   "rocniky": [ { "rok": 2019, "pravidla_html": "…", "poradi_stav": "konečné",
 *     "poradi_soubor": { "url": "…" }, "vyhlaseni_soubor": { "url": "…" },
 *     "stare_adresy": ["/vysledky-zavodu/2019"] } ]
 * }
 */

defined( 'ABSPATH' ) || exit;

/** Textová pole závodu, která import přebírá. */
function bp_import_text_keys() {
	return array( 'cas', 'misto', 'mapy_url', 'trate', 'kategorie_trate', 'propozice_url', 'reg_online', 'reg_email', 'reg_telefon', 'reg_misto', 'poradatel', 'poradatel_web', 'startovne', 'poznamka', 'foto_odkaz' );
}

/** Načte a zkontroluje import.json. */
function bp_import_load( $path ) {
	if ( ! is_readable( $path ) ) {
		return new WP_Error( 'bp_import', 'Soubor ' . $path . ' nejde přečíst.' );
	}
	$data = json_decode( (string) file_get_contents( $path ), true );
	if ( ! is_array( $data ) || ( empty( $data['zavody'] ) && empty( $data['rocniky'] ) ) ) {
		return new WP_Error( 'bp_import', 'Soubor není import.json (chybí „zavody“ nebo „rocniky“).' );
	}
	$data['zavody']  = array_values( array_filter( (array) ( $data['zavody'] ?? array() ), function ( $z ) {
		return ! empty( $z['nazev'] ) && ! empty( $z['datum'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $z['datum'] );
	} ) );
	$data['rocniky'] = array_values( (array) ( $data['rocniky'] ?? array() ) );
	$data['_dir']    = dirname( $path );
	return $data;
}

/** Klíč závodu: stará adresa, jinak název + datum. */
function bp_import_key( $z ) {
	return ! empty( $z['klic'] ) ? '/' . trim( (string) $z['klic'], '/' ) : sanitize_title( $z['nazev'] ) . '@' . $z['datum'];
}

/** Najde už importovaný závod, případně ručně založený závod stejného názvu a data. */
function bp_import_find_race( $z ) {
	$found = get_posts( array( 'post_type' => 'bp_zavod', 'post_status' => 'any', 'posts_per_page' => 1, 'fields' => 'ids', 'meta_key' => '_bp_import_klic', 'meta_value' => bp_import_key( $z ) ) );
	if ( $found ) {
		return (int) $found[0];
	}
	foreach ( get_posts( array( 'post_type' => 'bp_zavod', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids', 'meta_key' => '_bp_datum', 'meta_value' => $z['datum'] ) ) as $id ) {
		if ( bp_normalize( get_the_title( $id ) ) === bp_normalize( $z['nazev'] ) ) {
			return (int) $id;
		}
	}
	return 0;
}

/**
 * Založí nebo doplní závod (bez souborů).
 *
 * @return int|WP_Error ID závodu.
 */
function bp_import_race( $z, $overwrite = false ) {
	$id = bp_import_find_race( $z );
	if ( ! $id ) {
		$id = wp_insert_post( array(
			'post_type'   => 'bp_zavod',
			'post_status' => 'publish',
			'post_title'  => wp_strip_all_tags( $z['nazev'] ),
			'post_name'   => sanitize_title( $z['nazev'] . '-' . substr( $z['datum'], 0, 4 ) ),
			'post_date'   => $z['datum'] . ' 00:00:00',
		), true );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
	}
	update_post_meta( $id, '_bp_import_klic', bp_import_key( $z ) );
	$set = function ( $k, $v ) use ( $id, $overwrite ) {
		if ( '' === $v || null === $v ) {
			return;
		}
		if ( $overwrite || '' === (string) get_post_meta( $id, '_bp_' . $k, true ) ) {
			update_post_meta( $id, '_bp_' . $k, $v );
		}
	};
	$set( 'datum', $z['datum'] );
	$set( 'typ', ( $z['typ'] ?? '' ) === 'vyhodnoceni' ? 'vyhodnoceni' : 'zavod' );
	$set( 'bodovany', isset( $z['bodovany'] ) && ! $z['bodovany'] ? '0' : '1' );
	foreach ( bp_import_text_keys() as $k ) {
		if ( isset( $z[ $k ] ) && is_scalar( $z[ $k ] ) ) {
			$v = trim( (string) $z[ $k ] );
			$set( $k, preg_match( '/_(url|web|online)$|^foto_odkaz$/', $k ) ? esc_url_raw( $v ) : sanitize_textarea_field( $v ) );
		}
	}

	// Odkazy na výsledky: doplní chybějící řádky, existující nechá.
	$lines = array_filter( preg_split( '/\R/', (string) get_post_meta( $id, '_bp_vysledky_odkazy', true ) ) );
	$have  = implode( "\n", $lines );
	foreach ( (array) ( $z['vysledky_odkazy'] ?? array() ) as $o ) {
		$url = esc_url_raw( trim( (string) ( $o['url'] ?? '' ) ) );
		if ( ! $url || false !== strpos( $have, $url ) ) {
			continue;
		}
		$popis   = trim( str_replace( '|', '/', sanitize_text_field( $o['popis'] ?? '' ) ) );
		$lines[] = $popis ? $popis . ' | ' . $url : $url;
	}
	if ( $lines ) {
		update_post_meta( $id, '_bp_vysledky_odkazy', implode( "\n", $lines ) );
	}

	bp_ensure_season( (int) substr( $z['datum'], 0, 4 ) );
	return (int) $id;
}

/** Už importovaná příloha podle zdrojové adresy. */
function bp_import_find_attachment( $src ) {
	$found = get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'posts_per_page' => 1, 'fields' => 'ids', 'meta_key' => '_bp_import_zdroj', 'meta_value' => $src ) );
	return $found ? (int) $found[0] : 0;
}

/**
 * Stáhne (nebo vezme z disku) soubor a uloží ho jako přílohu.
 *
 * @param array  $file   url nebo soubor, popis.
 * @param int    $parent ID závodu/ročníku.
 * @param string $subdir Podsložka v uploads, např. /zavody/2019/kacovsky-beh-2019.
 * @param array  $meta   Meta přílohy.
 * @return int|WP_Error
 */
function bp_import_file( $file, $parent, $subdir, $meta, $base_dir ) {
	$src = trim( (string) ( $file['url'] ?? $file['soubor'] ?? '' ) );
	if ( '' === $src ) {
		return new WP_Error( 'bp_import', 'Chybí adresa souboru.' );
	}
	$existing = bp_import_find_attachment( $src );
	if ( $existing ) {
		return $existing;
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';

	$name = sanitize_file_name( rawurldecode( basename( (string) wp_parse_url( $src, PHP_URL_PATH ) ) ) );
	if ( preg_match( '#^https?://#i', $src ) ) {
		$tmp = download_url( $src, 120 );
		if ( is_wp_error( $tmp ) ) {
			return new WP_Error( 'bp_import', $src . ': ' . $tmp->get_error_message() );
		}
	} else {
		$path = path_is_absolute( $src ) ? $src : trailingslashit( $base_dir ) . ltrim( $src, '/' );
		if ( ! is_readable( $path ) ) {
			return new WP_Error( 'bp_import', 'Soubor nenalezen: ' . $path );
		}
		$tmp = wp_tempnam( $name );
		copy( $path, $tmp );
	}

	// Náhledy PDF při importu nevytvářet (zdržuje a na hostingu chybí Ghostscript).
	add_filter( 'fallback_intermediate_image_sizes', '__return_empty_array', 99 );
	$dir = function ( $d ) use ( $subdir ) {
		$d['subdir'] = $subdir;
		$d['path']   = $d['basedir'] . $subdir;
		$d['url']    = $d['baseurl'] . $subdir;
		return $d;
	};
	add_filter( 'upload_dir', $dir );
	$title = trim( (string) ( $file['popis'] ?? '' ) );
	$id    = media_handle_sideload( array( 'name' => $name, 'tmp_name' => $tmp ), $parent, $title ?: null, array( 'meta_input' => $meta ) );
	remove_filter( 'upload_dir', $dir );
	remove_filter( 'fallback_intermediate_image_sizes', '__return_empty_array', 99 );
	if ( file_exists( $tmp ) ) {
		wp_delete_file( $tmp );
	}
	if ( is_wp_error( $id ) ) {
		return new WP_Error( 'bp_import', $src . ': ' . $id->get_error_message() );
	}
	foreach ( $meta as $k => $v ) {
		update_post_meta( $id, $k, $v );
	}
	update_post_meta( $id, '_bp_import_zdroj', $src );
	return (int) $id;
}

/**
 * Soubory výsledků závodu.
 *
 * @return string[] chyby.
 */
function bp_import_result_files( $race_id, $z, $base_dir ) {
	$errors = array();
	$ids    = array_map( 'intval', (array) get_post_meta( $race_id, '_bp_vysledky_soubory', true ) );
	$sub    = '/zavody/' . substr( $z['datum'], 0, 4 ) . '/' . get_post_field( 'post_name', $race_id );
	foreach ( (array) ( $z['vysledky_soubory'] ?? array() ) as $f ) {
		$att = bp_import_file( $f, $race_id, $sub, array(), $base_dir );
		if ( is_wp_error( $att ) ) {
			$errors[] = $att->get_error_message();
		} elseif ( ! in_array( $att, $ids, true ) ) {
			$ids[] = $att;
		}
	}
	$ids = array_values( array_filter( $ids ) );
	if ( $ids ) {
		update_post_meta( $race_id, '_bp_vysledky_soubory', $ids );
	}
	// Propozice uložené na starém webu: zkopírovat jako soubor.
	if ( ! empty( $z['propozice_soubor'] ) && ! get_post_meta( $race_id, '_bp_propozice_soubor', true ) ) {
		$f   = is_array( $z['propozice_soubor'] ) ? $z['propozice_soubor'] : array( 'url' => $z['propozice_soubor'] );
		$att = bp_import_file( $f, $race_id, $sub, array(), $base_dir );
		if ( is_wp_error( $att ) ) {
			$errors[] = $att->get_error_message();
		} else {
			update_post_meta( $race_id, '_bp_propozice_soubor', $att );
		}
	}
	return $errors;
}

/**
 * Fotky závodu od pořadí $offset, nejvýš do $deadline (unix čas).
 *
 * @return array next (další offset, nebo null když hotovo), done, errors.
 */
function bp_import_photos( $race_id, $z, $base_dir, $offset = 0, $deadline = 0 ) {
	$photos = array_values( (array) ( $z['fotky'] ?? array() ) );
	$sub    = '/zavody/' . substr( $z['datum'], 0, 4 ) . '/' . get_post_field( 'post_name', $race_id );
	$done   = 0;
	$errors = array();
	for ( $i = $offset, $n = count( $photos ); $i < $n; $i++ ) {
		if ( $deadline && time() >= $deadline ) {
			return array( 'next' => $i, 'done' => $done, 'errors' => $errors );
		}
		$p    = $photos[ $i ];
		$meta = array( '_bp_gallery' => 1, '_bp_fotograf' => sanitize_text_field( $p['fotograf'] ?? '' ) );
		$f    = array( 'url' => $p['url'] ?? ( $p['soubor'] ?? '' ), 'popis' => $z['nazev'] . ' ' . substr( $z['datum'], 0, 4 ) );
		$att  = bp_import_file( $f, $race_id, $sub, $meta, $base_dir );
		if ( is_wp_error( $att ) ) {
			$errors[] = $att->get_error_message();
			continue;
		}
		wp_update_post( array( 'ID' => $att, 'menu_order' => $i, 'post_excerpt' => $meta['_bp_fotograf'] ? 'Foto: ' . $meta['_bp_fotograf'] : '' ) );
		++$done;
	}
	return array( 'next' => null, 'done' => $done, 'errors' => $errors );
}

/** Ročník: pravidla, soubory pořadí. */
function bp_import_season( $r, $base_dir, $overwrite = false ) {
	$year = (int) ( $r['rok'] ?? 0 );
	if ( $year < 2000 ) {
		return array( 'Neplatný ročník.' );
	}
	bp_ensure_season( $year );
	$season = bp_get_season( $year );
	if ( ! $season ) {
		return array( 'Ročník ' . $year . ' nejde založit.' );
	}
	$errors = array();
	if ( ! empty( $r['pravidla_html'] ) && ( $overwrite || '' === trim( $season->post_content ) ) ) {
		wp_update_post( array( 'ID' => $season->ID, 'post_content' => wp_kses_post( $r['pravidla_html'] ) ) );
	}
	if ( ! empty( $r['poradi_stav'] ) && ( $overwrite || ! get_post_meta( $season->ID, '_bp_poradi_stav', true ) ) ) {
		update_post_meta( $season->ID, '_bp_poradi_stav', sanitize_text_field( $r['poradi_stav'] ) );
	}
	foreach ( array( 'poradi_soubor', 'vyhlaseni_soubor', 'terminovka_pdf' ) as $k ) {
		if ( empty( $r[ $k ] ) || ( ! $overwrite && get_post_meta( $season->ID, '_bp_' . $k, true ) ) ) {
			continue;
		}
		$f   = is_array( $r[ $k ] ) ? $r[ $k ] : array( 'url' => $r[ $k ] );
		$att = bp_import_file( $f, $season->ID, '/rocniky/' . $year, array(), $base_dir );
		if ( is_wp_error( $att ) ) {
			$errors[] = $att->get_error_message();
			continue;
		}
		update_post_meta( $season->ID, '_bp_' . $k, $att );
		if ( 'poradi_soubor' === $k && preg_match( '/\.(xlsx|csv)$/i', (string) get_attached_file( $att ) ) ) {
			bp_standings_import( $year, $att, $season->ID );
		}
	}
	return $errors;
}

/** Přidá přesměrování starých adres (bez duplicit). */
function bp_import_add_redirects( $map ) {
	$text  = trim( (string) get_option( 'bp_redirects', '' ) );
	$known = array();
	foreach ( preg_split( '/\R/', $text ) as $line ) {
		$parts = preg_split( '/\s+/', trim( $line ) );
		if ( $parts[0] ) {
			$known[ '/' . trim( $parts[0], '/' ) ] = true;
		}
	}
	$add = array();
	foreach ( $map as $from => $to ) {
		$from = '/' . trim( (string) wp_parse_url( $from, PHP_URL_PATH ), '/' );
		if ( '/' === $from || isset( $known[ $from ] ) ) {
			continue;
		}
		$known[ $from ] = true;
		$add[]          = $from . ' ' . $to;
	}
	if ( $add ) {
		update_option( 'bp_redirects', ltrim( $text . "\n" . implode( "\n", $add ) ) );
	}
	return count( $add );
}

/** Relativní adresa stránky na novém webu. */
function bp_import_rel( $url ) {
	$path = (string) wp_parse_url( $url, PHP_URL_PATH );
	$home = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
	return '/' . ltrim( substr( $path, strlen( rtrim( $home, '/' ) ) ), '/' );
}

/**
 * Jeden krok importu. Krok je závod (index) nebo ročník; u fotek se vrací offset.
 *
 * @param array $data   import.json.
 * @param array $cursor kind (zavod|rocnik|hotovo), i, foto.
 * @param array $opt    fotky (bool), prepsat (bool), jen (rok), deadline.
 * @return array cursor (další), log (řádky), errors.
 */
function bp_import_step( $data, $cursor, $opt ) {
	$kind = $cursor['kind'] ?? 'zavod';
	$i    = (int) ( $cursor['i'] ?? 0 );
	$log  = array();
	$err  = array();
	$jen  = (int) ( $opt['jen'] ?? 0 );

	if ( 'zavod' === $kind ) {
		while ( $i < count( $data['zavody'] ) && $jen && (int) substr( $data['zavody'][ $i ]['datum'], 0, 4 ) !== $jen ) {
			++$i;
		}
		if ( $i >= count( $data['zavody'] ) ) {
			return array( 'cursor' => array( 'kind' => 'rocnik', 'i' => 0 ), 'log' => $log, 'errors' => $err );
		}
		$z  = $data['zavody'][ $i ];
		$id = bp_import_race( $z, ! empty( $opt['prepsat'] ) );
		if ( is_wp_error( $id ) ) {
			return array( 'cursor' => array( 'kind' => 'zavod', 'i' => $i + 1 ), 'log' => $log, 'errors' => array( $z['nazev'] . ': ' . $id->get_error_message() ) );
		}
		$label = $z['nazev'] . ' ' . bp_fmt_date( $z['datum'] );
		$foto  = (int) ( $cursor['foto'] ?? 0 );
		if ( 0 === $foto ) {
			$err = bp_import_result_files( $id, $z, $data['_dir'] );
			// Klíč s # (závod bez vlastní stránky na starém webu) není adresa, nepřesměrovává se.
			$old = array_filter( array_merge( array( $z['klic'] ?? '' ), (array) ( $z['stare_adresy'] ?? array() ) ), function ( $a ) {
				return $a && false === strpos( $a, '#' );
			} );
			if ( $old ) {
				bp_import_add_redirects( array_fill_keys( $old, bp_import_rel( get_permalink( $id ) ) ) );
			}
		}
		if ( ! empty( $opt['fotky'] ) && ! empty( $z['fotky'] ) ) {
			$res = bp_import_photos( $id, $z, $data['_dir'], $foto, (int) ( $opt['deadline'] ?? 0 ) );
			$err = array_merge( $err, $res['errors'] );
			if ( null !== $res['next'] ) {
				$log[] = $label . ': fotky ' . $res['next'] . ' z ' . count( $z['fotky'] ) . '…';
				return array( 'cursor' => array( 'kind' => 'zavod', 'i' => $i, 'foto' => $res['next'] ), 'log' => $log, 'errors' => $err );
			}
		}
		$log[] = $label . ': hotovo (výsledky ' . count( bp_results_links( $id ) ) . ', fotky ' . bp_gallery_count( $id ) . ')';
		return array( 'cursor' => array( 'kind' => 'zavod', 'i' => $i + 1 ), 'log' => $log, 'errors' => $err );
	}

	if ( 'rocnik' === $kind ) {
		while ( $i < count( $data['rocniky'] ) && $jen && (int) ( $data['rocniky'][ $i ]['rok'] ?? 0 ) !== $jen ) {
			++$i;
		}
		if ( $i >= count( $data['rocniky'] ) ) {
			flush_rewrite_rules( false );
			return array( 'cursor' => array( 'kind' => 'hotovo' ), 'log' => array( 'Import dokončen.' ), 'errors' => $err );
		}
		$r   = $data['rocniky'][ $i ];
		$err = bp_import_season( $r, $data['_dir'], ! empty( $opt['prepsat'] ) );
		$old = (array) ( $r['stare_adresy'] ?? array() );
		if ( $old ) {
			bp_import_add_redirects( array_fill_keys( $old, bp_import_rel( bp_url( 'vysledky', (int) $r['rok'] ) ) ) );
		}
		$log[] = 'Ročník ' . (int) $r['rok'] . ': hotovo';
		return array( 'cursor' => array( 'kind' => 'rocnik', 'i' => $i + 1 ), 'log' => $log, 'errors' => $err );
	}

	return array( 'cursor' => array( 'kind' => 'hotovo' ), 'log' => array(), 'errors' => array() );
}

/* ---------- WP-CLI ---------- */

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	/**
	 * Import archivu ze starého webu.
	 *
	 * ## OPTIONS
	 *
	 * <soubor>
	 * : Cesta k import.json.
	 *
	 * [--bez-fotek]
	 * : Fotky nestahovat (jen závody, výsledky a ročníky).
	 *
	 * [--prepsat]
	 * : Přepsat i vyplněná pole (jinak se doplní jen prázdná).
	 *
	 * [--jen=<rok>]
	 * : Importovat jen jeden ročník.
	 */
	WP_CLI::add_command( 'bp import', function ( $args, $assoc ) {
		$data = bp_import_load( $args[0] );
		if ( is_wp_error( $data ) ) {
			WP_CLI::error( $data->get_error_message() );
		}
		$opt    = array( 'fotky' => empty( $assoc['bez-fotek'] ), 'prepsat' => ! empty( $assoc['prepsat'] ), 'jen' => (int) ( $assoc['jen'] ?? 0 ) );
		$cursor = array( 'kind' => 'zavod', 'i' => 0 );
		$errors = 0;
		while ( 'hotovo' !== $cursor['kind'] ) {
			$res    = bp_import_step( $data, $cursor, $opt );
			$cursor = $res['cursor'];
			foreach ( $res['log'] as $l ) {
				WP_CLI::log( $l );
			}
			foreach ( $res['errors'] as $e ) {
				WP_CLI::warning( $e );
				++$errors;
			}
		}
		WP_CLI::success( 'Hotovo' . ( $errors ? ', chyb: ' . $errors : '' ) . '.' );
	} );
}

/* ---------- Administrace: Závody → Import ze starého webu ---------- */

/** Cesta k nahranému import.json. */
function bp_import_manifest_path() {
	$u = wp_upload_dir( null, false );
	return trailingslashit( $u['basedir'] ) . 'bp-import/import.json';
}

add_action( 'admin_menu', function () {
	add_submenu_page( 'edit.php?post_type=bp_zavod', 'Import ze starého webu', 'Import ze starého webu', 'manage_options', 'bp-import', 'bp_import_page' );
} );

function bp_import_page() {
	$path = bp_import_manifest_path();
	$data = file_exists( $path ) ? bp_import_load( $path ) : null;
	echo '<div class="wrap"><h1>Import ze starého webu</h1>';
	echo '<p>Nahrajte soubor <code>import.json</code> (připravený ze starého webu). Import založí závody a ročníky, doplní odkazy a soubory výsledků, stáhne fotky ze starého webu a přidá přesměrování starých adres. Spustit jde opakovaně, nic se nezdvojí; vyplněná pole se nepřepisují.</p>';
	echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'bp_import_upload' );
	echo '<input type="hidden" name="action" value="bp_import_upload"><input type="file" name="manifest" accept=".json,application/json"> ';
	submit_button( 'Nahrát import.json', 'secondary', 'submit', false );
	echo '</form>';

	if ( is_wp_error( $data ) ) {
		echo '<div class="notice notice-error"><p>' . esc_html( $data->get_error_message() ) . '</p></div>';
	} elseif ( $data ) {
		$years  = array();
		$photos = 0;
		foreach ( $data['zavody'] as $z ) {
			$y           = (int) substr( $z['datum'], 0, 4 );
			$years[ $y ] = ( $years[ $y ] ?? 0 ) + 1;
			$photos     += count( (array) ( $z['fotky'] ?? array() ) );
		}
		krsort( $years );
		echo '<h2>Nahraný soubor</h2><p>Závodů: <strong>' . count( $data['zavody'] ) . '</strong>, ročníků: <strong>' . count( $data['rocniky'] ) . '</strong>, fotek: <strong>' . (int) $photos . '</strong>.<br>';
		$parts = array();
		foreach ( $years as $y => $n ) {
			$parts[] = $y . ' (' . $n . ')';
		}
		echo esc_html( implode( ', ', $parts ) ) . '</p>';
		echo '<p><label>Ročník: <select id="bp-imp-jen"><option value="">všechny</option>';
		foreach ( array_keys( $years ) as $y ) {
			echo '<option>' . (int) $y . '</option>';
		}
		echo '</select></label> <label><input type="checkbox" id="bp-imp-fotky" checked> stáhnout fotky</label> <label><input type="checkbox" id="bp-imp-prepsat"> přepsat vyplněná pole</label></p>';
		echo '<p><button class="button button-primary" id="bp-imp-go" data-nonce="' . esc_attr( wp_create_nonce( 'bp_import_run' ) ) . '">Spustit import</button> <span id="bp-imp-status"></span></p>';
		echo '<p class="description">Nechte stránku otevřenou, import běží po malých dávkách. Když se přeruší, spusťte ho znovu, naváže.</p>';
		echo '<pre id="bp-imp-log" style="max-height:420px;overflow:auto;background:#fff;border:1px solid #ccd0d4;padding:8px;white-space:pre-wrap"></pre>';
		?>
		<script>
		(function () {
			var go = document.getElementById('bp-imp-go'), log = document.getElementById('bp-imp-log'), st = document.getElementById('bp-imp-status'), errs = 0;
			function line(t, bad) { log.textContent += (bad ? '⚠ ' : '') + t + '\n'; log.scrollTop = log.scrollHeight; }
			function step(cursor, tries) {
				var fd = new FormData();
				fd.append('action', 'bp_import_step'); fd.append('nonce', go.dataset.nonce);
				fd.append('cursor', JSON.stringify(cursor)); fd.append('jen', document.getElementById('bp-imp-jen').value);
				fd.append('fotky', document.getElementById('bp-imp-fotky').checked ? 1 : 0); fd.append('prepsat', document.getElementById('bp-imp-prepsat').checked ? 1 : 0);
				fetch(ajaxurl, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
					if (!j.success) { throw new Error(j.data || 'chyba'); }
					j.data.log.forEach(function (t) { line(t); });
					j.data.errors.forEach(function (t) { line(t, true); errs++; });
					if (j.data.cursor.kind === 'hotovo') { st.textContent = 'Hotovo' + (errs ? ', chyb: ' + errs : '') + '.'; go.disabled = false; return; }
					st.textContent = 'Běží…'; step(j.data.cursor, 0);
				}).catch(function (e) {
					if (tries < 3) { line('Opakuji (' + e.message + ')', true); setTimeout(function () { step(cursor, tries + 1); }, 3000); }
					else { st.textContent = 'Přerušeno: ' + e.message + '. Spusťte znovu, naváže.'; go.disabled = false; }
				});
			}
			go.addEventListener('click', function () { go.disabled = true; errs = 0; log.textContent = ''; step({ kind: 'zavod', i: 0 }, 0); });
		})();
		</script>
		<?php
	}
	echo '</div>';
}

add_action( 'admin_post_bp_import_upload', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Nemáte oprávnění.' );
	}
	check_admin_referer( 'bp_import_upload' );
	$tmp = $_FILES['manifest']['tmp_name'] ?? ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	if ( $tmp && is_uploaded_file( $tmp ) && is_array( json_decode( (string) file_get_contents( $tmp ), true ) ) ) {
		$path = bp_import_manifest_path();
		wp_mkdir_p( dirname( $path ) );
		move_uploaded_file( $tmp, $path );
		file_put_contents( dirname( $path ) . '/.htaccess', "Require all denied\n" );
	}
	wp_safe_redirect( admin_url( 'edit.php?post_type=bp_zavod&page=bp-import' ) );
	exit;
} );

add_action( 'wp_ajax_bp_import_step', function () {
	check_ajax_referer( 'bp_import_run', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( 'Nemáte oprávnění.', 403 );
	}
	$data = bp_import_load( bp_import_manifest_path() );
	if ( is_wp_error( $data ) ) {
		wp_send_json_error( $data->get_error_message() );
	}
	wp_raise_memory_limit( 'admin' );
	set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	$cursor = json_decode( wp_unslash( $_POST['cursor'] ?? '' ), true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$opt    = array(
		'fotky'    => ! empty( $_POST['fotky'] ),
		'prepsat'  => ! empty( $_POST['prepsat'] ),
		'jen'      => absint( $_POST['jen'] ?? 0 ),
		'deadline' => time() + 20,
	);
	wp_send_json_success( bp_import_step( $data, is_array( $cursor ) ? $cursor : array(), $opt ) );
} );
