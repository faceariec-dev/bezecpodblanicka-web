<?php
/**
 * Ukázkový obsah pro vyzkoušení webu (NE pro ostrý web).
 * Spuštění: wp eval-file dev/ukazkovy-obsah.php /cesta/k/poradi.xlsx /cesta/k/fotce.jpg
 */

$args  = $args ?? array();
$xlsx  = $args[0] ?? '';
$photo = $args[1] ?? '';

$R = array(
	array( '2026-01-01', 'Novoroční Konopiště', 'Konopiště, zámek', "10 km" ),
	array( '2026-03-07', 'Vožický vytrvalostní běh', 'Mladá Vožice', "8 km\n4 km" ),
	array( '2026-03-14', 'Konopišťský půlmaraton', 'Konopiště', "21 km" ),
	array( '2026-03-21', 'Čerčanský Chlum', 'Čerčany', "9 km, kros" ),
	array( '2026-04-11', 'Štěpánovský trhák', 'Štěpánov', "7 km" ),
	array( '2026-05-16', 'Zručský májový běh', 'Zruč nad Sázavou', "10 km" ),
	array( '2026-06-07', 'Konopišťská desítka', 'Konopiště', "10 km" ),
	array( '2026-08-29', 'Kácovský běh', 'Kácov, náměstí kněžny Toskánské', "21 km\n10 km" ),
	array( '2026-09-20', 'Benešovská desítka', 'Benešov', "10 km" ),
	array( '2026-10-28', 'Sokolský běh Louňovice', 'Louňovice pod Blaníkem', "8 km" ),
	array( '2026-11-29', 'Podzimní běh lyžařů', 'Velký Blaník', "6 km, trail" ),
	array( '2027-01-01', 'Novoroční Konopiště', 'Konopiště, zámek', "10 km" ),
	array( '2027-03-06', 'Vožický vytrvalostní běh', 'Mladá Vožice', "8 km\n4 km" ),
	array( '2025-08-30', 'Kácovský běh', 'Kácov, náměstí kněžny Toskánské', "21 km\n10 km" ),
	array( '2025-11-30', 'Podzimní běh lyžařů', 'Velký Blaník', "6 km, trail" ),
	array( '2025-01-01', 'Novoroční Konopiště', 'Konopiště, zámek', "10 km" ),
);
$ids = array();
foreach ( $R as $r ) {
	$id = wp_insert_post( array( 'post_type' => 'bp_zavod', 'post_status' => 'publish', 'post_title' => $r[1], 'post_name' => sanitize_title( $r[1] . '-' . substr( $r[0], 0, 4 ) ) ) );
	update_post_meta( $id, '_bp_datum', $r[0] );
	update_post_meta( $id, '_bp_cas', '10:30' );
	update_post_meta( $id, '_bp_misto', $r[2] );
	update_post_meta( $id, '_bp_trate', $r[3] );
	update_post_meta( $id, '_bp_kategorie_trate', 'Delší trať: muži do 69 let · kratší trať: ženy a muži 70+' );
	update_post_meta( $id, '_bp_bodovany', '1' );
	update_post_meta( $id, '_bp_propozice_url', 'https://example.com/propozice' );
	update_post_meta( $id, '_bp_reg_online', 'https://example.com/registrace' );
	update_post_meta( $id, '_bp_reg_misto', 'v den závodu 8:30–9:45' );
	if ( $r[0] < wp_date( 'Y-m-d' ) ) {
		update_post_meta( $id, '_bp_vysledky_odkazy', "Výsledky | https://www.sportbase.cz/ukazka\nhttps://example.com/vysledky.pdf" );
	}
	bp_ensure_season( (int) substr( $r[0], 0, 4 ) );
	$ids[ $r[1] . substr( $r[0], 0, 4 ) ] = $id;
}
$ev = wp_insert_post( array( 'post_type' => 'bp_zavod', 'post_status' => 'publish', 'post_title' => 'Vyhodnocení seriálu', 'post_name' => 'vyhodnoceni-serialu-2026' ) );
update_post_meta( $ev, '_bp_datum', '2026-12-06' );
update_post_meta( $ev, '_bp_cas', '16:00' );
update_post_meta( $ev, '_bp_typ', 'vyhodnoceni' );
update_post_meta( $ev, '_bp_misto', 'Benešov, restaurace Zimák' );

// Fotky do galerie Kácovského běhu 2025 a 2026.
if ( $photo && file_exists( $photo ) ) {
	require_once ABSPATH . 'wp-admin/includes/image.php';
	foreach ( array( 'Kácovský běh2025', 'Kácovský běh2026', 'Novoroční Konopiště2025' ) as $key ) {
		for ( $i = 0; $i < 4; $i++ ) {
			$up = wp_upload_bits( 'foto-' . $key . '-' . $i . '.jpg', null, file_get_contents( $photo ) );
			$a  = wp_insert_attachment( array( 'post_mime_type' => 'image/jpeg', 'post_title' => $key, 'post_status' => 'inherit', 'meta_input' => array( '_bp_gallery' => 1, '_bp_fotograf' => 'Jan Fotograf' ) ), $up['file'], $ids[ $key ] );
			wp_update_attachment_metadata( $a, wp_generate_attachment_metadata( $a, $up['file'] ) );
		}
	}
}

// Sponzoři: smyšlená zástupná loga z dev/sponzori (první dva jako hlavní partneři).
require_once ABSPATH . 'wp-admin/includes/image.php';
$sp_dir = __DIR__ . '/sponzori';
$sp     = array( 'alfa-stavby' => 'Alfa Stavby', 'pivovar-beta' => 'Pivovar Beta', 'gama-sport' => 'Gama Sport', 'obec-delta' => 'Obec Delta', 'autoservis-epsilon' => 'Autoservis Epsilon', 'pekarna-zeta' => 'Pekárna Zéta' );
$i      = 0;
foreach ( $sp as $slug => $name ) {
	if ( ! file_exists( "$sp_dir/$slug.png" ) || get_posts( array( 'post_type' => 'bp_sponzor', 'title' => $name, 'post_status' => 'any', 'fields' => 'ids' ) ) ) {
		continue;
	}
	$pid = wp_insert_post( array( 'post_type' => 'bp_sponzor', 'post_status' => 'publish', 'post_title' => $name, 'menu_order' => $i * 10, 'meta_input' => array( '_bp_sp_url' => 'https://example.com/' . $slug, '_bp_sp_hlavni' => $i < 2 ? '1' : '0' ) ) );
	$up  = wp_upload_bits( "$slug.png", null, file_get_contents( "$sp_dir/$slug.png" ) );
	$a   = wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => $name, 'post_status' => 'inherit' ), $up['file'], $pid );
	wp_update_attachment_metadata( $a, wp_generate_attachment_metadata( $a, $up['file'] ) );
	set_post_thumbnail( $pid, $a );
	$i++;
}

// Ročník 2026: pravidla a pořadí.
$s = bp_get_season( 2026 );
wp_update_post( array( 'ID' => $s->ID, 'post_content' => "<!-- wp:paragraph -->\n<p>Ukázkový text pravidel. Skutečný text doplní správce.</p>\n<!-- /wp:paragraph -->" ) );
update_post_meta( $s->ID, '_bp_nejlepsich', '11' );
update_post_meta( $s->ID, '_bp_minimum', '4' );
update_post_meta( $s->ID, '_bp_ocenovana', '1.–6.' );
update_post_meta( $s->ID, '_bp_rovnost', 'vzájemné souboje' );
update_post_meta( $s->ID, '_bp_kategorie', "M18 | muži 18–39 let\nM40 | muži 40–49 let\nŽ18 | ženy 18–34 let" );
update_post_meta( $s->ID, '_bp_poradi_stav', 'po 21. závodě' );
if ( $xlsx && file_exists( $xlsx ) ) {
	$up  = wp_upload_bits( 'poradi-2026.xlsx', null, file_get_contents( $xlsx ) );
	$att = wp_insert_attachment( array( 'post_mime_type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'post_title' => 'Pořadí 2026', 'post_status' => 'inherit' ), $up['file'] );
	update_post_meta( $s->ID, '_bp_poradi_soubor', $att );
	$info = bp_standings_import( 2026, $att, $s->ID );
	WP_CLI::log( 'Import pořadí: ' . wp_json_encode( $info, JSON_UNESCAPED_UNICODE ) );
}
WP_CLI::success( 'Hotovo: ' . count( $ids ) . ' závodů.' );
