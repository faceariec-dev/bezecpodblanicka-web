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
			global $wpdb;
			return 'příloha nejde vytvořit: ' . ( is_wp_error( $att ) ? $att->get_error_message() : '' ) . ' / ' . $wpdb->last_error . ' / ' . $wpdb->last_query;
		}
		update_post_meta( $season->ID, '_bp_poradi_soubor', $att );
		update_post_meta( $season->ID, '_bp_poradi_stav', 'konečné' );
	}
	$info = bp_standings_import( 2025, $att, $season->ID );
	bp_cache_flush();
	return wp_json_encode( $info, JSON_UNESCAPED_UNICODE );
}

/* Jednorázově: krátké a rychlé, proto přímo při načtení stránky (wp-cron na hostingu nemusí běžet hned). */
add_action( 'init', function () {
	if ( wp_installing() || get_option( 'bp_data_fix' ) === '2' || get_transient( 'bp_data_fix_lock' ) ) {
		return;
	}
	set_transient( 'bp_data_fix_lock', 1, 300 );
	update_option( 'bp_data_fix', '2' );
	bp_link_fix_run();
	update_option( 'bp_data_fix_log', bp_data_fix_standings_2025() );
	delete_transient( 'bp_data_fix_lock' );
}, 30 );

// Dočasně: stav oprav pro kontrolu po nasazení.
add_action( 'rest_api_init', function () {
	register_rest_route( 'bp/v1', '/stav-oprav', array( 'methods' => 'GET', 'permission_callback' => '__return_true', 'callback' => function ( $req ) {
		$run = null;
		if ( $req->get_param( 'spustit' ) ) {
			try {
				bp_link_fix_run();
				$run = bp_data_fix_standings_2025();
				if ( $req->get_param( 'poradi' ) ) {
					bp_standings_reimport_all();
				}
				update_option( 'bp_data_fix', '2' );
				update_option( 'bp_data_fix_log', $run );
				global $wpdb;
				$run .= ' | db: ' . $wpdb->last_error . ' | t: ' . wp_json_encode( update_option( 'bp_test_zapis', (string) time() ) );
			} catch ( Throwable $e ) {
				$run = 'CHYBA: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine();
			}
		}
		$s = bp_get_season( 2025 );
		return array( 'run' => $run, 'lock' => get_transient( 'bp_data_fix_lock' ), 'inst' => wp_installing(), 'fix' => get_option( 'bp_data_fix' ), 'log' => get_option( 'bp_data_fix_log' ), 'att' => $s ? get_post_meta( $s->ID, '_bp_poradi_soubor', true ) : null, 'k2024' => array_map( function ( $p ) { return $p->post_name; }, get_posts( array( 'post_type' => 'bp_zavod', 'posts_per_page' => 5, 's' => 'Konopišťská desítka', 'post_status' => 'any' ) ) ) );
	} ) );
} );

// Dočasně: kontrola a oprava databáze testovacího webu (SQLite hlásí „database disk image is malformed“).
add_action( 'rest_api_init', function () {
	register_rest_route( 'bp/v1', '/stav-db', array( 'methods' => 'GET', 'permission_callback' => '__return_true', 'callback' => function ( $req ) {
		$file = defined( 'FQDB' ) ? FQDB : WP_CONTENT_DIR . '/database/' . ( defined( 'DB_FILE' ) ? DB_FILE : '.ht.sqlite' );
		$out  = array( 'file' => basename( $file ), 'size' => @filesize( $file ) );
		try {
			$pdo = new PDO( 'sqlite:' . $file );
			$pdo->setAttribute( PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION );
			$pdo->exec( 'PRAGMA busy_timeout=20000' );
			if ( 'reindex' === $req->get_param( 'akce' ) ) {
				$out['zaloha'] = copy( $file, $file . '.zaloha-' . gmdate( 'Ymd-His' ) );
				$pdo->exec( 'REINDEX' );
				$out['reindex'] = 'ok';
			}
			if ( 'diag' === $req->get_param( 'akce' ) || 'obnova' === $req->get_param( 'akce' ) ) {
				$tabs = $pdo->query( "SELECT name, sql FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'" )->fetchAll( PDO::FETCH_KEY_PAIR );
				$diag = array();
				foreach ( $tabs as $t => $sql ) {
					try {
						$diag[ $t ] = (int) $pdo->query( 'SELECT COUNT(*) FROM "' . $t . '"' )->fetchColumn();
						$pdo->query( 'SELECT * FROM "' . $t . '"' )->fetchAll();
					} catch ( Throwable $e ) {
						$diag[ $t ] = 'CHYBA ' . $e->getMessage();
					}
				}
				$out['tabulky'] = $diag;
			}
			if ( 'obnova' === $req->get_param( 'akce' ) ) {
				// Nová databáze: schéma + všechny čitelné řádky (po blocích podle rowid, poškozené bloky přeskočí).
				$new = $file . '.nova';
				@unlink( $new );
				try {
					$pdo->exec( "VACUUM INTO '" . str_replace( "'", "''", $new ) . "'" );
					$out['vacuum'] = 'ok';
				} catch ( Throwable $e ) {
					$out['vacuum'] = $e->getMessage();
					@unlink( $new );
				}
				$pdo->exec( "ATTACH DATABASE '" . str_replace( "'", "''", $new ) . "' AS nova" );
				$objs = $pdo->query( "SELECT type, name, tbl_name, sql FROM sqlite_master WHERE sql IS NOT NULL AND name NOT LIKE 'sqlite_%' ORDER BY type='table' DESC" )->fetchAll( PDO::FETCH_ASSOC );
				$lost = array();
				foreach ( 'ok' === $out['vacuum'] ? array() : $objs as $o ) {
					if ( 'table' !== $o['type'] ) {
						continue;
					}
					$pdo->exec( preg_replace( '/^\s*CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?[`"\[]?' . preg_quote( $o['name'], '/' ) . '[`"\]]?/i', 'CREATE TABLE nova."' . $o['name'] . '"', $o['sql'] ) );
					$t = $o['name'];
					try {
						$pdo->exec( 'INSERT INTO nova."' . $t . '" SELECT * FROM main."' . $t . '"' );
					} catch ( Throwable $e ) {
						$max = 0;
						foreach ( array( 'SELECT MAX(rowid) FROM main."' . $t . '"' ) as $q ) {
							try { $max = (int) $pdo->query( $q )->fetchColumn(); } catch ( Throwable $e2 ) { $max = 2000000; }
						}
						$n = 0;
						for ( $a = 0; $a <= $max; $a += 50 ) {
							try {
								$pdo->exec( 'INSERT OR IGNORE INTO nova."' . $t . '" SELECT * FROM main."' . $t . '" WHERE rowid > ' . $a . ' AND rowid <= ' . ( $a + 50 ) );
							} catch ( Throwable $e3 ) {
								for ( $r = $a + 1; $r <= $a + 50; $r++ ) {
									try { $pdo->exec( 'INSERT OR IGNORE INTO nova."' . $t . '" SELECT * FROM main."' . $t . '" WHERE rowid = ' . $r ); } catch ( Throwable $e4 ) { $n++; }
								}
							}
						}
						$lost[ $t ] = $n;
					}
				}
				foreach ( 'ok' === $out['vacuum'] ? array() : $objs as $o ) {
					if ( 'table' === $o['type'] ) {
						continue;
					}
					try {
						$pdo->exec( preg_replace( '/^(\s*CREATE\s+(?:UNIQUE\s+)?(?:INDEX|TRIGGER|VIEW)\s+(?:IF\s+NOT\s+EXISTS\s+)?)[`"\[]?' . preg_quote( $o['name'], '/' ) . '[`"\]]?/i', '${1}nova."' . $o['name'] . '"', $o['sql'] ) );
					} catch ( Throwable $e ) {
						$lost[ 'obj:' . $o['name'] ] = $e->getMessage();
					}
				}
				$out['ztraceno'] = $lost;
				$chk = new PDO( 'sqlite:' . $new );
				$out['nova_check'] = $chk->query( 'PRAGMA integrity_check(5)' )->fetchAll( PDO::FETCH_COLUMN );
				$out['nova_pocty'] = array();
				foreach ( array_keys( $tabs ) as $t ) {
					try { $out['nova_pocty'][ $t ] = (int) $chk->query( 'SELECT COUNT(*) FROM "' . $t . '"' )->fetchColumn(); } catch ( Throwable $e ) { $out['nova_pocty'][ $t ] = 'x'; }
				}
				$chk = null;
				$pdo->exec( 'DETACH DATABASE nova' );
				if ( 'ano' === $req->get_param( 'vymenit' ) && array( 'ok' ) === $out['nova_check'] ) {
					$pdo = null;
					$out['zaloha_stara'] = rename( $file, $file . '.poskozena-' . gmdate( 'Ymd-His' ) );
					@unlink( $file . '-wal' );
					@unlink( $file . '-shm' );
					$out['vymeneno'] = rename( $new, $file );
					return $out;
				}
			}
			$out['check'] = $pdo->query( 'PRAGMA integrity_check(30)' )->fetchAll( PDO::FETCH_COLUMN );
		} catch ( Throwable $e ) {
			$out['chyba'] = $e->getMessage();
		}
		return $out;
	} ) );
} );
