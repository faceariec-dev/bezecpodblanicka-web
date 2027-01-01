<?php
/**
 * Oprava odkazů na výsledky: časomíry SportBase a Irontime přesunuly výsledky
 * na nové adresy. Odkazy na internetový archiv (web.archive.org) na webu nechceme.
 * Spouští se jednou (při prvním načtení stránky po nasazení).
 */

defined( 'ABSPATH' ) || exit;

/** Nové adresy výsledků podle závodu (slug => adresa). Ověřeno podle názvu a data závodu. */
function bp_link_fix_map() {
	return array(
		'benesovska-desitka-2017'     => 'https://sport-base.eu/competitions/benesovska-desitka-2017/results',
		'benesovska-desitka-2019'     => 'https://sport-base.eu/competitions/benesovska-desitka-2019/results',
		'benesovska-desitka-2021'     => 'https://sport-base.eu/competitions/benesovska-desitka-2021/results',
		'konopistska-desitka-2017'    => 'https://sport-base.eu/competitions/konopistska-desitka-21-rocnik-2017/results',
		'konopistska-desitka-2020'    => 'https://sport-base.eu/competitions/konopistska-desitka-24-rocnik-2020/results',
		'konopistska-desitka-2021'    => 'https://sport-base.eu/competitions/konopistska-desitka-25-rocnik-2021/results',
		'konopistska-desitka-2022'    => 'https://sport-base.eu/competitions/konopistska-desitka-26-rocnik-2022/results',
		'konopistska-desitka-2023'    => 'https://sport-base.eu/competitions/konopistska-desitka-27-rocnik-2023/results',
		'konopistska-desitka-2024'    => 'https://sport-base.eu/competitions/konopistska-desitka-28-rocnik-2024/results',
		'konopistska-desitka-2025'    => 'https://sport-base.eu/competitions/konopistska-desitka-29-rocnik-2025/results',
		'konopistsky-pulmaraton-2023' => 'https://sport-base.eu/competitions/konopistsky-pulmaraton-k21-2023/results',
		'konopistsky-pulmaraton-2024' => 'https://sport-base.eu/competitions/konopistsky-pulmaraton-2024/results',
		'konopistsky-pulmaraton-2025' => 'https://sport-base.eu/competitions/konopistsky-pulmaraton-2025/results',
		'konopistsky-pulmaraton-2026' => 'https://sport-base.eu/competitions/konopiste21-26/results',
		'novorocni-konopiste-2020'    => 'https://sport-base.eu/competitions/novorocni-beh-20-rocnik-bezeckeho-zavodu-2020/results',
		'novorocni-konopiste-2022'    => 'https://sport-base.eu/competitions/novorocni-beh-21-rocnik-bezeckeho-zavodu-2022/results',
		'novorocni-konopiste-2023'    => 'https://sport-base.eu/competitions/novorocni-beh-22-rocnik-bezeckeho-zavodu-2023/results',
		'novorocni-konopiste-2024'    => 'https://sport-base.eu/competitions/novorocni-beh-23-rocnik-bezeckeho-zavodu-2024/results',
		'novorocni-konopiste-2025'    => 'https://sport-base.eu/competitions/novorocni-beh-24-rocnik-2025/results',
		'novorocni-konopiste-2026'    => 'https://sport-base.eu/competitions/novorocnibeh-26/results',
		'podzimni-beh-lyzaru-2016'    => 'https://irontime.cz/vysledky215/',
		'vlasimska-desitka-2016'      => 'https://irontime.cz/vysledky134/',
		'zimni-beh-na-blanik-2016'    => 'https://irontime.cz/vysledky118/',
		// Odkazy poslal Leoš 24. 12. 2026.
		'zimni-beh-na-blanik-2017'    => 'https://irontime.cz/vysledky211/',
		'vlasimska-desitka-2017'      => 'https://irontime.cz/vysledky237/',
		'velisskej-prespolnak-2017'   => 'https://irontime.cz/vysledky1157/',
		'podzimni-beh-lyzaru-2017'    => 'https://irontime.cz/vysledky1189/',
		'zimni-beh-na-blanik-2018'    => 'https://irontime.cz/vysledky1197/',
		'zrucsky-majovy-beh-2018'     => 'https://irontime.cz/vysledky1242/',
		'velisskej-prespolnak-2018'   => 'https://irontime.cz/vysledky1267/',
	);
}

/** Mrtvý nebo archivní odkaz, který se má nahradit novou adresou (nebo odebrat). */
function bp_link_fix_is_dead( $url ) {
	return (bool) preg_match( '#web\.archive\.org|//(www\.)?sport-base\.cz/|//vysledky\.irontime\.cz#i', $url );
}

/** Projde všechny závody a opraví odkazy na výsledky. */
function bp_link_fix_run() {
	$map = bp_link_fix_map();
	$ids = get_posts( array( 'post_type' => 'bp_zavod', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) );
	foreach ( $ids as $id ) {
		$text = (string) get_post_meta( $id, '_bp_vysledky_odkazy', true );
		$new  = $map[ get_post_field( 'post_name', $id ) ] ?? '';
		if ( ! bp_link_fix_is_dead( $text ) && ( ! $new || false !== strpos( $text, $new ) ) ) {
			continue;
		}
		$out = array();
		foreach ( preg_split( '/\R/', $text ) as $line ) {
			if ( '' !== trim( $line ) && ! bp_link_fix_is_dead( $line ) ) {
				$out[] = $line;
			}
		}
		if ( $new && false === strpos( implode( "\n", $out ), $new ) ) {
			array_unshift( $out, $new );
		}
		update_post_meta( $id, '_bp_vysledky_odkazy', implode( "\n", $out ) );
	}
	bp_cache_flush();
}
add_action( 'bp_link_fix_run', 'bp_link_fix_run' );

/**
 * Konečné pořadí 2025 (na starém webu chybělo, poslal ho pořadatel).
 * Nahraje se k ročníku 2025, jen když tam žádný soubor pořadí ještě není.
 */
function bp_data_fix_standings_2025() {
	$file = BP_DIR . 'data/konecne-poradi-2025.xlsx';
	if ( ! is_readable( $file ) ) {
		return 'soubor chybí';
	}
	bp_ensure_season( 2025 );
	$season = bp_get_season( 2025 );
	if ( ! $season ) {
		return 'ročník 2025 nejde založit';
	}
	$att = (int) get_post_meta( $season->ID, '_bp_poradi_soubor', true );
	if ( ! $att || ! get_attached_file( $att ) ) {
		// Přímé uložení do médií (bez kontroly typu nahrávaného souboru, soubor je náš).
		$up  = wp_upload_dir();
		$dir = trailingslashit( $up['basedir'] ) . 'rocniky/2025';
		wp_mkdir_p( $dir );
		$dest = $dir . '/konecne-poradi-2025.xlsx';
		if ( ! copy( $file, $dest ) ) {
			return 'kopie se nepovedla: ' . $dest;
		}
		$att = wp_insert_attachment(
			array(
				'post_title'     => 'Konečné pořadí 2025',
				'post_mime_type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
				'post_status'    => 'inherit',
			),
			$dest,
			$season->ID
		);
		if ( ! $att || is_wp_error( $att ) ) {
			return 'příloha nejde vytvořit';
		}
		update_post_meta( $season->ID, '_bp_poradi_soubor', $att );
		update_post_meta( $season->ID, '_bp_poradi_stav', 'konečné' );
	}
	$info = bp_standings_import( 2025, $att, $season->ID );
	bp_cache_flush();
	return wp_json_encode( $info, JSON_UNESCAPED_UNICODE );
}

/**
 * Údaje závodů převzaté ze starého webu: oprava chyb převodu a češtiny
 * (trať „závodu“, místo „A“ nebo „z“, odkaz na mapu v místě, „zámeckýpark“, příliš dlouhé věty).
 */
function bp_data_fix_race_texts() {
	$misto = array(
		'Přírodní divadlo - zámeckýpark Konopiště'         => 'Přírodní divadlo, zámecký park Konopiště',
		'Přírodní divadlo - park Konopiště'                => 'Přírodní divadlo, zámecký park Konopiště',
		'SENOHRABY – ,,Vávrův palouk“ 49.8905664N, 14.7214503E' => 'Senohraby, Vávrův palouk',
		'Zámecká 1 Rataje nad Sázavou 285 07. Startujeme přímo na nádvoří zámku.' => 'Nádvoří zámku, Rataje nad Sázavou',
		'Hvězdonice - osada Merida, cca 500 m. proti proudu od lávky pro pěší na pravém břehu řeky Sázavy' => 'Hvězdonice, osada Merida (pravý břeh Sázavy, asi 500 m od lávky)',
		'Masarykovo nám., Benešov u Prahy'                 => 'Masarykovo náměstí, Benešov',
		'Čechtice - koupaliště U Vojtěcha - přístup z Vlašimské ulice' => 'Čechtice, koupaliště U Vojtěcha (vstup z Vlašimské ulice)',
		'náměstí v Louňovicích pod Blaníkem před zámkem'   => 'Náměstí před zámkem, Louňovice pod Blaníkem',
		'Vlašim – sportovní areál ZŠ Vorlina'              => 'Vlašim, sportovní areál ZŠ Vorlina',
		'obec Veliš, okres Benešov'                        => 'Veliš u Benešova',
		'svah Karlova v Benešově'                          => 'Svah Karlova, Benešov',
		'zámek ve Zruči nad Sázavou'                       => 'Zámek, Zruč nad Sázavou',
		'Mladá Vožice, město a okolí, okr. Tábor, Jihočeský kraj (cca 20km z Tábora, Pacova, Vlašimi, Votic)' => 'Mladá Vožice',
	);
	$ids  = get_posts( array( 'post_type' => 'bp_zavod', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) );
	$good = array(); // dobré místo podle názvu závodu (z jiného ročníku)
	foreach ( $ids as $id ) {
		$m = trim( (string) get_post_meta( $id, '_bp_misto', true ) );
		$m = $misto[ $m ] ?? $m;
		if ( mb_strlen( $m ) > 2 ) {
			$good[ get_the_title( $id ) ] = $m;
		}
	}
	foreach ( $ids as $id ) {
		$m = trim( (string) get_post_meta( $id, '_bp_misto', true ) );
		if ( preg_match( '#^(.*?)\s*[-–]\s*(https?://\S+)$#u', $m, $x ) ) {
			$m = $x[1];
			if ( ! get_post_meta( $id, '_bp_mapy_url', true ) ) {
				update_post_meta( $id, '_bp_mapy_url', esc_url_raw( $x[2] ) );
			}
		}
		$m = $misto[ $m ] ?? $m;
		if ( '' !== $m && mb_strlen( $m ) <= 2 ) {
			$m = $good[ get_the_title( $id ) ] ?? '';
		}
		if ( $m !== (string) get_post_meta( $id, '_bp_misto', true ) ) {
			'' === $m ? delete_post_meta( $id, '_bp_misto' ) : update_post_meta( $id, '_bp_misto', $m );
		}
		$t = trim( (string) get_post_meta( $id, '_bp_trate', true ) );
		if ( preg_match( '/^z[aá]vodu?$/iu', $t ) ) {
			delete_post_meta( $id, '_bp_trate' );
		} elseif ( preg_match( '/^(\d+(?:,\d+)?\s*km)\s*\((do seriálu.*)\)\.?$/iu', $t, $x ) ) {
			update_post_meta( $id, '_bp_trate', $x[1] );
			if ( ! get_post_meta( $id, '_bp_kategorie_trate', true ) ) {
				update_post_meta( $id, '_bp_kategorie_trate', 'Do seriálu se ženám 55+ a mužům 70+ počítá trať 5 km, ostatním 15 km.' );
			}
		}
	}
	bp_cache_flush();
}

/* Jednorázově: krátké a rychlé, proto přímo při načtení stránky (wp-cron na hostingu nemusí běžet hned). */
add_action( 'init', function () {
	$done = (int) get_option( 'bp_data_fix', 0 );
	if ( wp_installing() || $done >= 8 || get_transient( 'bp_data_fix_lock' ) ) {
		return;
	}
	set_transient( 'bp_data_fix_lock', 1, 300 );
	update_option( 'bp_data_fix', '8' );
	if ( $done < 2 ) {
		bp_link_fix_run();
		update_option( 'bp_data_fix_log', bp_data_fix_standings_2025() );
	}
	if ( $done < 3 ) {
		bp_data_fix_race_texts();
	}
	if ( $done < 4 ) {
		update_option( 'bp_data_fix_log4', bp_data_fix_novorocni_2027() );
	}
	if ( $done < 5 ) {
		update_option( 'bp_data_fix_log5', bp_data_fix_pulmaraton_2027() );
	}
	if ( $done < 6 ) {
		bp_link_fix_run();
	}
	if ( $done < 8 ) {
		update_option( 'bp_data_fix_log8', bp_data_fix_vysledky_novorocni_2027() );
	}
	// Ukázková loga sponzorů pryč (Leoš 25. 12. 2026: nejsou aktuální).
	update_option( 'bp_sponzori_demo', '0' );
	delete_transient( 'bp_data_fix_lock' );
}, 30 );



/**
 * Výsledky Novoročního Konopiště 2027 (od Leoše, 1. 1. 2027).
 */
function bp_data_fix_vysledky_novorocni_2027() {
	$q = get_posts( array(
		'post_type'      => 'bp_zavod',
		'post_status'    => 'any',
		'posts_per_page' => 1,
		'meta_key'       => '_bp_datum', // phpcs:ignore WordPress.DB.SlowDBQuery
		'meta_value'     => '2027-01-01', // phpcs:ignore WordPress.DB.SlowDBQuery
	) );
	if ( ! $q ) {
		return 'závod 1. 1. 2027 nenalezen';
	}
	$id  = $q[0]->ID;
	$url = 'https://sport-base.eu/competitions/novorocni-beh-2027/results?track=5-4-km';
	$old = (string) get_post_meta( $id, '_bp_vysledky_odkazy', true );
	if ( false === strpos( $old, 'novorocni-beh-2027/results' ) ) {
		update_post_meta( $id, '_bp_vysledky_odkazy', trim( $old . "\nVýsledky (SportBase) | " . $url ) );
	}
	bp_cache_flush();
	return 'výsledky doplněny k závodu ' . $id;
}

/**
 * Propozice Novoročního Konopiště 2027 (od Leoše, 6. 12. 2026).
 */
function bp_data_fix_novorocni_2027() {
	$q = get_posts( array(
		'post_type'      => 'bp_zavod',
		'post_status'    => 'any',
		'posts_per_page' => 1,
		'meta_key'       => '_bp_datum', // phpcs:ignore WordPress.DB.SlowDBQuery
		'meta_value'     => '2027-01-01', // phpcs:ignore WordPress.DB.SlowDBQuery
	) );
	if ( ! $q ) {
		return 'závod 1. 1. 2027 nenalezen';
	}
	$id     = $q[0]->ID;
	$fields = array(
		'cas'             => '14:00',
		'misto'           => 'Přírodní divadlo, zámecký park Konopiště',
		'trate'           => "2,7 km, 1 okruh kolem Konopišťského rybníka, start ve 14:00\n5,4 km, 2 okruhy, start ve 14:30",
		'kategorie_trate' => "2,7 km: děti, mládež a dospělí\n5,4 km: dospělí\nVyhlášení v 15:15",
		'reg_online'      => 'https://sport-base.eu/competitions/novorocni-beh-2027/register',
		'reg_misto'       => 'v den závodu od 12:30, nejpozději 30 minut před startem',
		'startovne'       => 'dospělí 150 Kč online, 200 Kč na místě; děti a mládež 50 Kč online, 100 Kč na místě. Online přihlášky do 29. 12. 2026, platí jen se startovným zaplaceným na účet do 31. 12.',
		'poradatel'       => 'Sportovní klub Benešov žije sportem ve spolupráci s Benešovským běžeckým klubem; informace: Zdeněk Rada, 602 347 224, info@benesov-beh.cz',
		'reg_email'       => '',
		'reg_telefon'     => '',
		'poradatel_web'   => 'https://www.benesov-beh.cz',
		'poznamka'        => 'Pozor, tombola!',
	);
	foreach ( $fields as $k => $v ) {
		update_post_meta( $id, '_bp_' . $k, $v );
	}
	$file = BP_DIR . 'data/propozice-novorocni-konopiste-2027.jpg';
	if ( file_exists( $file ) ) {
		$up  = wp_upload_dir();
		$dir = trailingslashit( $up['basedir'] ) . 'zavody/2027';
		wp_mkdir_p( $dir );
		$dest = $dir . '/propozice-novorocni-konopiste-2027.jpg';
		if ( copy( $file, $dest ) ) {
			$att = wp_insert_attachment( array( 'post_title' => 'Propozice Novoroční Konopiště 2027', 'post_mime_type' => 'image/jpeg', 'post_status' => 'inherit' ), $dest, $id );
			if ( $att && ! is_wp_error( $att ) ) {
				update_post_meta( $id, '_bp_propozice_soubor', $att );
			}
		}
	}
	if ( function_exists( 'bp_cache_flush' ) ) {
		bp_cache_flush();
	}
	return 'ok ' . $id;
}

/** Uloží propozice (soubor z data/) k závodu jako přílohu. */
function bp_data_fix_attach_propozice( $id, $name, $title, $mime ) {
	$file = BP_DIR . 'data/' . $name;
	if ( ! file_exists( $file ) ) {
		return;
	}
	$up  = wp_upload_dir();
	$dir = trailingslashit( $up['basedir'] ) . 'zavody/2027';
	wp_mkdir_p( $dir );
	$dest = $dir . '/' . $name;
	if ( copy( $file, $dest ) ) {
		$att = wp_insert_attachment( array( 'post_title' => $title, 'post_mime_type' => $mime, 'post_status' => 'inherit' ), $dest, $id );
		if ( $att && ! is_wp_error( $att ) ) {
			update_post_meta( $id, '_bp_propozice_soubor', $att );
		}
	}
}

/**
 * Propozice Konopišťského půlmaratonu 2027 (od Leoše, 23. 12. 2026).
 */
function bp_data_fix_pulmaraton_2027() {
	$q = get_posts( array(
		'post_type'      => 'bp_zavod',
		'post_status'    => 'any',
		'posts_per_page' => 1,
		'meta_key'       => '_bp_datum', // phpcs:ignore WordPress.DB.SlowDBQuery
		'meta_value'     => '2027-03-13', // phpcs:ignore WordPress.DB.SlowDBQuery
	) );
	if ( ! $q ) {
		return 'závod 13. 3. 2027 nenalezen';
	}
	$id     = $q[0]->ID;
	$fields = array(
		'cas'             => '10:00',
		'misto'           => 'Přírodní divadlo, zámecký park Konopiště',
		'mapy_url'        => 'https://mapy.cz/zakladni?dim=640f548c3fc57cfbc26c4ad5&x=14.6357082&y=49.7708311&z=15',
		'trate'           => "K21: 21,1 km, jeden okruh (Konopišťský park, rybník, Chlum, Kožlí, Chvojen), start v 10:00\nŠtafety 3 × 7 km na trati K21, start v 10:00\nHOBBY běh K7: 7 km, jeden okruh kolem rybníka, start v 10:15\nPovrch: lesní cesty 75 %, asfalt 25 %",
		'kategorie_trate' => "Do seriálu Běžec Podblanicka se počítá jen K21.\nK21: kategorie A–I podle věku (muži 16–39, 40–49, 50–59, 60–69, 70+; ženy 16–34, 35–44, 45–54, 55+)\nK7: muži a ženy bez rozdílu věku\nŠtafety: muži a ženy bez rozdílu věku\nBěžci K21 s očekávaným časem 2:30–3:00 h startují už v 9:30, trať se zavírá ve 12:30.\nVyhlášení výsledků 12:30–13:00",
		'reg_online'      => 'https://sport-base.eu/competitions/konopistsky-pulmaraton-2027/register',
		'reg_misto'       => 'vyzvednutí startovního balíčku nejpozději 30 minut před startem (do 9:30, u K7 do 9:45)',
		'reg_email'       => '',
		'reg_telefon'     => '',
		'startovne'       => 'K21 / K7 / štafeta: do 31. 12. 2026 400 / 300 / 850 Kč; od 1. 1. do 26. 2. 2027 450 / 350 / 900 Kč; do 12. 3. 2027 550 / 400 / 1 000 Kč; v den závodu 700 / 450 / 1 100 Kč. Online přihláška platí jen se startovným zaplaceným na účet do 12. 3.',
		'poradatel'       => 'Sportovní klub Benešov žije sportem ve spolupráci s Benešovským běžeckým klubem; informace: 602 347 224, info@benesov-beh.cz',
		'poradatel_web'   => 'https://www.benesov-beh.cz',
		'poznamka'        => 'Medaile pro všechny, kdo doběhnou. Parkování zdarma na centrálním parkovišti v Konopišti.',
	);
	foreach ( $fields as $k => $v ) {
		update_post_meta( $id, '_bp_' . $k, $v );
	}
	bp_data_fix_attach_propozice( $id, 'propozice-konopistsky-pulmaraton-2027.pdf', 'Propozice Konopišťský půlmaraton 2027', 'application/pdf' );
	if ( function_exists( 'bp_cache_flush' ) ) {
		bp_cache_flush();
	}
	return 'ok ' . $id;
}
