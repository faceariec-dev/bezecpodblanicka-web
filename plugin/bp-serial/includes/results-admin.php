<?php
/**
 * Administrace: Závody → Výsledky do pořadí.
 *
 * 1. Přehled závodů ročníku: které mají načtené výsledky a kolik řádků čeká na kontrolu.
 * 2. Načtení výsledků závodu: z odkazu (stránka časomíry nebo PDF), ze souboru
 *    u závodu (XLSX, CSV, DOCX, PDF) nebo vložením zkopírované tabulky.
 *    PDF se čte přímo v prohlížeči (pdf.js), na hostingu není potřeba nic instalovat.
 * 3. Kontrola: sloupce, tratě, kategorie seriálu a běžci. Co web neví jistě, je označené.
 * 4. Uložení → pořadí se přepočítá samo.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', function () {
	add_submenu_page( 'edit.php?post_type=bp_zavod', 'Výsledky do pořadí', 'Výsledky do pořadí', 'edit_others_posts', 'bp-vysledky', 'bp_res_page' );
} );

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( false === strpos( $hook, 'bp-vysledky' ) ) {
		return;
	}
	wp_enqueue_style( 'bp-admin', BP_URL . 'assets/admin.css', array(), BP_VERSION );
	$pdfjs = apply_filters( 'bp_pdfjs_url', 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/' );
	wp_enqueue_script( 'pdfjs', $pdfjs . 'pdf.min.js', array(), '3.11.174', true );
	wp_enqueue_script( 'bp-results', BP_URL . 'assets/results.js', array( 'pdfjs' ), BP_VERSION, true );
	$race = absint( $_GET['zavod'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification
	$year = $race ? bp_race_year( $race ) : 0;
	$cats = array();
	if ( $year ) {
		foreach ( bp_series_categories( $year ) as $c ) {
			$cats[] = array( 'kod' => $c['kod'], 'popis' => $c['popis'] );
		}
	}
	wp_localize_script( 'bp-results', 'bpRes', array(
		'ajax'   => admin_url( 'admin-ajax.php' ),
		'nonce'  => wp_create_nonce( 'bp_res' ),
		'zavod'  => $race,
		'roles'  => bp_res_roles(),
		'kat'    => $cats,
		'worker' => $pdfjs . 'pdf.worker.min.js',
		'back'   => admin_url( 'edit.php?post_type=bp_zavod&page=bp-vysledky&rok=' . $year ),
	) );
} );

function bp_res_page() {
	$race = absint( $_GET['zavod'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification
	if ( $race && 'bp_zavod' === get_post_type( $race ) ) {
		bp_res_race_page( $race );
		return;
	}
	bp_res_overview_page();
}

/** Přehled ročníku: nastavení bodování a stav závodů. */
function bp_res_overview_page() {
	global $wpdb;
	$years = bp_season_years();
	$year  = absint( $_GET['rok'] ?? 0 ) ?: bp_current_year(); // phpcs:ignore WordPress.Security.NonceVerification
	$season = bp_get_season( $year );
	echo '<div class="wrap bp-res"><h1>Výsledky do pořadí ' . (int) $year . '</h1>';
	if ( isset( $_GET['prepocitano'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		echo '<div class="notice notice-success is-dismissible"><p>Pořadí je přepočítané.</p></div>';
	}
	echo '<form method="get" class="bp-res-year"><input type="hidden" name="post_type" value="bp_zavod"><input type="hidden" name="page" value="bp-vysledky"><label>Ročník <select name="rok" onchange="this.form.submit()">';
	foreach ( $years as $y ) {
		printf( '<option%s>%d</option>', selected( $y, $year, false ), (int) $y );
	}
	echo '</select></label></form>';

	// Nastavení bodování, jak mu web rozumí.
	$cats   = bp_series_categories( $year );
	$points = bp_points_table( $year );
	$edit   = $season ? get_edit_post_link( $season->ID ) : '';
	echo '<div class="bp-res-box"><h2>Pravidla, podle kterých se počítá</h2>';
	if ( ! bp_res_auto( $year ) ) {
		echo '<p class="bp-warn">Na webu se teď ukazuje <strong>nahraný soubor pořadí</strong>. Až budou výsledky načtené, přepněte u ročníku „Průběžné pořadí“ na <em>počítat z výsledků závodů</em>' . ( $edit ? ' (<a href="' . esc_url( $edit ) . '">upravit ročník</a>)' : '' ) . '. Do té doby si můžete spočítané pořadí jen prohlédnout.</p>';
	}
	echo '<table class="widefat striped bp-res-rules"><tbody>';
	echo '<tr><th>Počítá se</th><td>' . (int) bp_season_setting( $year, 'nejlepsich', 11 ) . ' nejlepších výsledků, hodnocen je, kdo má aspoň ' . (int) bp_season_setting( $year, 'minimum', 4 ) . ' závody</td></tr>';
	echo '<tr><th>Kategorie</th><td>';
	if ( $cats ) {
		$parts = array();
		foreach ( $cats as $c ) {
			$sex     = 'M' === $c['pohlavi'] ? 'muži' : ( 'Z' === $c['pohlavi'] ? 'ženy' : '<span class="bp-err">pohlaví?</span>' );
			$age     = null === $c['od'] ? '<span class="bp-err">věk?</span>' : ( $c['do'] >= 199 ? $c['od'] . '+ let' : $c['od'] . '–' . $c['do'] . ' let' );
			$parts[] = '<strong>' . esc_html( $c['kod'] ) . '</strong> ' . $sex . ' ' . $age;
		}
		echo implode( ', ', $parts ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<br><span class="description">Věk = rok závodu − rok narození. Když něco nesedí, opravte text kategorií u ročníku (např. „Muži 40–49 | ročník 1978–1987“).</span>';
	} else {
		echo '<span class="bp-err">Ročník nemá vyplněné kategorie.</span> Vyplňte je u ročníku, každou na řádek: „Muži 40–49 | ročník 1978–1987“.';
	}
	echo '</td></tr><tr><th>Body</th><td>';
	if ( $points['mista'] ) {
		$parts = array();
		foreach ( $points['mista'] as $m => $b ) {
			$parts[] = $m . '. ' . bp_res_fmt_points( $b );
		}
		echo esc_html( implode( ', ', $parts ) . ( $points['ostatni'] ? ', ostatní ' . bp_res_fmt_points( $points['ostatni'] ) : ', ostatní 0' ) );
	} else {
		echo '<span class="bp-err">Ročník nemá vyplněné body.</span> Vyplňte je u ročníku: „1. místo | 11 bodů“ na každý řádek a nakonec „Další | 1 bod“.';
	}
	echo '</td></tr></tbody></table>';
	if ( $edit ) {
		echo '<p><a href="' . esc_url( $edit ) . '">Upravit nastavení ročníku</a></p>';
	}
	echo '</div>';

	// Závody.
	$races = bp_get_races( array( 'year' => $year, 'include_events' => false ) );
	$vt    = bp_res_table();
	$stats = array();
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT zavod_id, COUNT(*) n, SUM(kat='' AND vyrazen=0) bez FROM $vt WHERE rocnik=%d GROUP BY zavod_id", $year ), ARRAY_A ) as $s ) { // phpcs:ignore WordPress.DB.PreparedSQL
		$stats[ (int) $s['zavod_id'] ] = $s;
	}
	echo '<h2>Závody</h2><table class="widefat striped bp-res-races"><thead><tr><th>Č.</th><th>Datum</th><th>Závod</th><th>Výsledky do pořadí</th><th></th></tr></thead><tbody>';
	$n = 0;
	foreach ( $races as $r ) {
		$n++;
		$s      = $stats[ $r->ID ] ?? null;
		$url    = admin_url( 'edit.php?post_type=bp_zavod&page=bp-vysledky&zavod=' . $r->ID );
		$scored = '0' !== (string) bp_meta( $r->ID, 'bodovany', '1' );
		echo '<tr><td>' . (int) $n . '.</td><td>' . esc_html( bp_fmt_date( bp_race_date( $r->ID ) ) ) . '</td><td><a href="' . esc_url( get_edit_post_link( $r->ID ) ) . '">' . esc_html( get_the_title( $r ) ) . '</a>' . ( $scored ? '' : ' <span class="description">(nebodovaný)</span>' ) . '</td><td>';
		if ( $s ) {
			echo (int) $s['n'] . ' ' . esc_html( bp_plural( (int) $s['n'], 'běžec', 'běžci', 'běžců' ) );
			if ( (int) $s['bez'] ) {
				echo ', <span class="bp-err">' . (int) $s['bez'] . ' bez kategorie</span>';
			}
		} elseif ( bp_is_past( $r->ID ) ) {
			echo '<span class="description">nenačteno</span>';
		} else {
			echo '<span class="description">ještě neproběhl</span>';
		}
		echo '</td><td><a class="button' . ( $s ? '' : ' button-primary' ) . '" href="' . esc_url( $url ) . '">' . ( $s ? 'Zkontrolovat' : 'Načíst výsledky' ) . '</a></td></tr>';
	}
	if ( ! $races ) {
		echo '<tr><td colspan="5">Ročník nemá žádné závody.</td></tr>';
	}
	echo '</tbody></table>';

	// Přepočet a náhled.
	$info = $season ? get_post_meta( $season->ID, '_bp_poradi_import', true ) : array();
	echo '<div class="bp-res-box"><h2>Pořadí</h2>';
	if ( is_array( $info ) && ! empty( $info['url'] ) ) {
		echo '<p>Naposledy spočítáno ' . esc_html( $info['date'] ?? '' ) . ': ' . esc_html( $info['file'] ?? '' ) . ', ' . (int) ( $info['rows'] ?? 0 ) . ' běžců. <a href="' . esc_url( $info['url'] ) . '">Stáhnout XLSX</a></p>';
	}
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'bp_res_recalc' );
	echo '<input type="hidden" name="action" value="bp_res_recalc"><input type="hidden" name="rok" value="' . (int) $year . '">';
	submit_button( 'Přepočítat pořadí', 'secondary', 'submit', false );
	echo ' <span class="description">Přepočítá se samo po uložení výsledků závodu i po změně nastavení ročníku.</span></form>';
	bp_res_preview( $year );
	echo '</div></div>';
}

/** Náhled pořadí: prvních 6 v každé kategorii. */
function bp_res_preview( $year ) {
	$st = bp_res_standings( $year );
	if ( ! $st ) {
		return;
	}
	echo '<h3>Náhled: prvních 6 v kategorii</h3><div class="bp-res-preview">';
	foreach ( $st as $kat => $list ) {
		echo '<table class="widefat"><thead><tr><th colspan="4">' . esc_html( $kat ) . ' <span class="description">(' . count( $list ) . ')</span></th></tr></thead><tbody>';
		foreach ( array_slice( $list, 0, 6 ) as $r ) {
			echo '<tr' . ( $r['splnil'] ? '' : ' class="bp-dim" title="Nesplňuje minimum závodů"' ) . '><td>' . (int) $r['misto'] . '.</td><td>' . esc_html( $r['bezec']['prijmeni'] . ' ' . $r['bezec']['jmeno'] ) . '</td><td>' . esc_html( bp_res_fmt_points( $r['body'] ) ) . '</td><td>' . (int) $r['zavodu'] . '×</td></tr>';
		}
		echo '</tbody></table>';
	}
	echo '</div>';
}

add_action( 'admin_post_bp_res_recalc', function () {
	if ( ! current_user_can( 'edit_others_posts' ) ) {
		wp_die( 'Nemáte oprávnění.' );
	}
	check_admin_referer( 'bp_res_recalc' );
	$year = absint( $_POST['rok'] ?? 0 );
	if ( $year && bp_res_auto( $year ) ) {
		bp_res_publish_standings( $year );
	}
	wp_safe_redirect( admin_url( 'edit.php?post_type=bp_zavod&page=bp-vysledky&rok=' . $year . '&prepocitano=1' ) );
	exit;
} );

/** Stránka jednoho závodu: zdroje výsledků a kontrola (vykresluje results.js). */
function bp_res_race_page( $race ) {
	$year  = bp_race_year( $race );
	$saved = get_post_meta( $race, '_bp_res_ulozeno', true );
	echo '<div class="wrap bp-res"><h1>' . esc_html( get_the_title( $race ) ) . ' ' . (int) $year . ' <span class="description">' . esc_html( bp_fmt_date( bp_race_date( $race ) ) ) . '</span></h1>';
	echo '<p><a href="' . esc_url( admin_url( 'edit.php?post_type=bp_zavod&page=bp-vysledky&rok=' . $year ) ) . '">← Všechny závody ' . (int) $year . '</a></p>';
	if ( is_array( $saved ) && $saved ) {
		echo '<p class="bp-ok">Výsledky jsou uložené (' . (int) $saved['radku'] . ' řádků, ' . esc_html( $saved['date'] ) . '). Níže je můžete zkontrolovat a opravit, nebo načíst znovu.</p>';
	}
	if ( ! bp_series_categories( $year ) ) {
		echo '<div class="notice notice-warning"><p>Ročník ' . (int) $year . ' nemá vyplněné kategorie, web nemá kam běžce zařadit. <a href="' . esc_url( (string) get_edit_post_link( bp_get_season( $year )->ID ?? 0 ) ) . '">Vyplnit u ročníku</a></p></div>';
	}

	echo '<div class="bp-res-box" id="bp-res-src"><h2>1. Odkud načíst výsledky</h2><div class="bp-res-sources">';
	$any = false;
	foreach ( bp_results_links( $race ) as $l ) {
		if ( 'soubor ke stažení' === $l['note'] && 0 !== strpos( $l['url'], 'http' ) ) {
			continue;
		}
		if ( in_array( $l['url'], array_map( 'wp_get_attachment_url', (array) bp_meta( $race, 'vysledky_soubory', array() ) ), true ) ) {
			continue;
		}
		$any = true;
		printf( '<button type="button" class="button" data-src="url" data-value="%s">Odkaz: %s</button> ', esc_attr( $l['url'] ), esc_html( (string) wp_parse_url( $l['url'], PHP_URL_HOST ) . ( 'Výsledky' !== substr( $l['label'], 0, 9 ) ? ' – ' . $l['label'] : '' ) ) );
	}
	foreach ( (array) bp_meta( $race, 'vysledky_soubory', array() ) as $att ) {
		$u = wp_get_attachment_url( $att );
		if ( $u ) {
			$any = true;
			printf( '<button type="button" class="button" data-src="file" data-value="%d">Soubor: %s</button> ', (int) $att, esc_html( basename( $u ) ) );
		}
	}
	if ( ! $any ) {
		echo '<p class="description">U závodu nejsou vyplněné odkazy ani soubory s výsledky. Doplňte je u závodu, nebo použijte možnosti níže.</p>';
	}
	echo '</div>';
	echo '<p><label>Jiný odkaz: <input type="url" id="bp-res-url" class="regular-text" placeholder="https://…"></label> <button type="button" class="button" id="bp-res-url-go">Načíst</button></p>';
	echo '<p><label>PDF z počítače: <input type="file" id="bp-res-pdf" accept="application/pdf,.pdf"></label></p>';
	echo '<details><summary>Vložit zkopírovaný text</summary><p class="description">Na stránce s výsledky nebo v PDF označte celou tabulku (Ctrl+A), zkopírujte (Ctrl+C) a vložte sem. Funguje i z Excelu a Wordu.</p><textarea id="bp-res-text" rows="8" class="large-text code"></textarea><p><button type="button" class="button" id="bp-res-text-go">Načíst vložený text</button></p></details>';
	echo '<p id="bp-res-msg" class="bp-res-msg" aria-live="polite"></p></div>';

	echo '<div class="bp-res-box" id="bp-res-tables" hidden><h2>2. Tabulky a sloupce</h2><p class="description">Zaškrtněte tabulky s výsledky (každá trať zvlášť) a zkontrolujte, co je ve kterém sloupci. Ukázka prvních řádků.</p><div id="bp-res-tables-list"></div><p><button type="button" class="button button-primary" id="bp-res-prepare">Pokračovat ke kontrole běžců</button></p></div>';

	echo '<div class="bp-res-box" id="bp-res-review" hidden><h2>3. Kontrola běžců</h2><div id="bp-res-courses"></div><div class="bp-res-filter"><label><input type="checkbox" id="bp-res-only" checked> jen řádky ke kontrole</label> <span id="bp-res-count"></span></div><div class="bp-res-scroll"><table class="widefat bp-res-grid"><thead><tr><th>Trať</th><th>Poř.</th><th>Příjmení</th><th>Jméno</th><th>Ročník</th><th>Pohl.</th><th>Kat. pořadatele</th><th>Kategorie seriálu</th><th>Běžec</th><th>Nepočítat</th><th>Pozn.</th></tr></thead><tbody></tbody></table></div><p><button type="button" class="button button-primary" id="bp-res-save">Uložit výsledky a přepočítat pořadí</button> <span id="bp-res-save-msg"></span></p></div>';
	echo '<script type="application/json" id="bp-res-saved">' . wp_json_encode( bp_res_saved_for_review( $race ) ) . '</script>';
	echo '</div>';
}

/** Uložené výsledky připravené ke kontrole (nebo null). */
function bp_res_saved_for_review( $race ) {
	$rows = bp_res_load_race( $race );
	if ( ! $rows ) {
		return null;
	}
	$year = bp_race_year( $race );
	$recs = bp_res_prepare( $rows, $year );
	return array(
		'records' => $recs,
		'trate'   => bp_res_course_map( $recs, bp_res_saved_courses( $race ), $year ),
	);
}

/**
 * Uložené nastavení tratí závodu; když ještě není, vezme se z minulého
 * ročníku stejného závodu (tratě se obvykle nemění).
 */
function bp_res_saved_courses( $race ) {
	$m = get_post_meta( $race, '_bp_res_trate', true );
	if ( is_array( $m ) && $m ) {
		return $m;
	}
	$prev = bp_previous_edition( $race );
	$m    = $prev ? get_post_meta( $prev->ID, '_bp_res_trate', true ) : array();
	return is_array( $m ) ? $m : array();
}

/* ------------------------------------------------------------------ */
/* AJAX                                                                 */
/* ------------------------------------------------------------------ */

function bp_res_ajax_check() {
	check_ajax_referer( 'bp_res', 'nonce' );
	if ( ! current_user_can( 'edit_others_posts' ) ) {
		wp_send_json_error( 'Nemáte oprávnění.', 403 );
	}
	$race = absint( $_POST['zavod'] ?? 0 );
	if ( 'bp_zavod' !== get_post_type( $race ) ) {
		wp_send_json_error( 'Neznámý závod.' );
	}
	wp_raise_memory_limit( 'admin' );
	return $race;
}

/** Tabulky s návrhem sloupců pro prohlížeč. */
function bp_res_tables_payload( $tables ) {
	$out = array();
	foreach ( $tables as $t ) {
		$d     = bp_res_detect( $t['radky'] );
		$out[] = array(
			'nazev'    => (string) $t['nazev'],
			'radky'    => array_values( $t['radky'] ),
			'hlavicka' => $d['hlavicka'],
			'sloupce'  => (object) $d['sloupce'],
			'pouzit'   => in_array( 'jmeno_cele', $d['sloupce'], true ) || in_array( 'prijmeni', $d['sloupce'], true ),
		);
	}
	return $out;
}

add_action( 'wp_ajax_bp_res_source', function () {
	bp_res_ajax_check();
	$src   = sanitize_key( $_POST['src'] ?? '' );
	$value = wp_unslash( $_POST['value'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	try {
		if ( 'url' === $src ) {
			$url = esc_url_raw( trim( $value ) );
			if ( ! $url ) {
				throw new Exception( 'Neplatný odkaz.' );
			}
			$t = bp_res_tables_from_url( $url );
			if ( ! empty( $t['pdf'] ) ) {
				// PDF přečte prohlížeč; stáhneme ho přes server (kvůli CORS).
				$r = wp_remote_get( $url, array( 'timeout' => 30 ) );
				wp_send_json_success( array( 'pdf' => base64_encode( wp_remote_retrieve_body( $r ) ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
			}
			wp_send_json_success( array( 'tables' => bp_res_tables_payload( $t ) ) );
		}
		if ( 'file' === $src ) {
			$path = get_attached_file( absint( $value ) );
			if ( ! $path || ! is_readable( $path ) ) {
				throw new Exception( 'Soubor nejde přečíst.' );
			}
			$ext = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
			if ( 'pdf' === $ext ) {
				wp_send_json_success( array( 'pdf' => base64_encode( (string) file_get_contents( $path ) ) ) ); // phpcs:ignore
			}
			if ( in_array( $ext, array( 'jpg', 'jpeg', 'png', 'gif', 'webp' ), true ) ) {
				throw new Exception( 'Výsledky jsou jen jako obrázek, ten neumím přečíst. Přepište je do Excelu a vložte, nebo požádejte pořadatele o PDF/XLS.' );
			}
			if ( 'xls' === $ext || 'doc' === $ext ) {
				throw new Exception( 'Starý formát .' . $ext . ' neumím. Otevřete ho, označte tabulku, zkopírujte a vložte do pole „Vložit zkopírovaný text“.' );
			}
			wp_send_json_success( array( 'tables' => bp_res_tables_payload( bp_res_tables_from_file( $path ) ) ) );
		}
		if ( 'text' === $src ) {
			$t = bp_res_tables_from_text( $value );
			if ( ! $t ) {
				throw new Exception( 'V textu jsem nenašel řádky s výsledky.' );
			}
			wp_send_json_success( array( 'tables' => bp_res_tables_payload( $t ) ) );
		}
	} catch ( Exception $e ) {
		wp_send_json_error( $e->getMessage() );
	}
	wp_send_json_error( 'Neznámý zdroj.' );
} );

add_action( 'wp_ajax_bp_res_prepare', function () {
	$race   = bp_res_ajax_check();
	$tables = json_decode( wp_unslash( $_POST['tables'] ?? '' ), true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	if ( ! is_array( $tables ) ) {
		wp_send_json_error( 'Chybí tabulky.' );
	}
	$roles   = bp_res_roles();
	$records = array();
	foreach ( $tables as $t ) {
		$map = array();
		foreach ( (array) ( $t['sloupce'] ?? array() ) as $ci => $role ) {
			if ( isset( $roles[ $role ] ) && '' !== $role ) {
				$map[ (int) $ci ] = $role;
			}
		}
		if ( ! in_array( 'jmeno_cele', $map, true ) && ! in_array( 'prijmeni', $map, true ) ) {
			wp_send_json_error( 'U tabulky „' . sanitize_text_field( $t['nazev'] ?? '' ) . '“ chybí sloupec se jménem.' );
		}
		$rows    = array_map( function ( $r ) {
			return array_map( 'sanitize_text_field', array_map( 'strval', (array) $r ) );
		}, (array) ( $t['radky'] ?? array() ) );
		$records = array_merge( $records, bp_res_rows_to_records( $rows, (int) ( $t['hlavicka'] ?? -1 ), $map, sanitize_text_field( $t['trat'] ?? '' ) ) );
	}
	if ( ! $records ) {
		wp_send_json_error( 'Ve vybraných tabulkách nejsou žádní běžci.' );
	}
	$year = bp_race_year( $race );
	$recs = bp_res_prepare( $records, $year );
	wp_send_json_success( array(
		'records' => $recs,
		'trate'   => bp_res_course_map( $recs, bp_res_saved_courses( $race ), $year ),
	) );
} );

/** Znovu zařadí upravené řádky (ruční změna ročníku, pohlaví, kategorie, běžce). */
add_action( 'wp_ajax_bp_res_recheck', function () {
	$race    = bp_res_ajax_check();
	$records = bp_res_clean_records( json_decode( wp_unslash( $_POST['records'] ?? '' ), true ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	wp_send_json_success( array( 'records' => bp_res_prepare( $records, bp_race_year( $race ) ) ) );
} );

add_action( 'wp_ajax_bp_res_save', function () {
	$race    = bp_res_ajax_check();
	$records = bp_res_clean_records( json_decode( wp_unslash( $_POST['records'] ?? '' ), true ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$trate   = json_decode( wp_unslash( $_POST['trate'] ?? '' ), true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$trate   = is_array( $trate ) ? array_map( 'sanitize_text_field', $trate ) : array();
	if ( ! $records ) {
		wp_send_json_error( 'Nic k uložení.' );
	}
	$year = bp_race_year( $race );
	$n    = bp_res_save_race( $race, $records, $trate );
	$msg  = 'Uloženo ' . $n . ' řádků.';
	if ( bp_res_auto( $year ) ) {
		$p    = bp_res_publish_standings( $year );
		$msg .= ' Pořadí je přepočítané (' . $p['zavodu'] . ' ' . bp_plural( $p['zavodu'], 'závod', 'závody', 'závodů' ) . ').';
	} else {
		$msg .= ' Na webu je zatím nahraný soubor pořadí; spočítané pořadí uvidíte v přehledu.';
	}
	wp_send_json_success( array( 'msg' => $msg ) );
} );

/** Očistí záznamy poslané z prohlížeče. */
function bp_res_clean_records( $in ) {
	$out = array();
	foreach ( (array) $in as $r ) {
		if ( ! is_array( $r ) ) {
			continue;
		}
		$rok   = absint( $r['rok'] ?? 0 );
		$out[] = array(
			'poradi'    => absint( $r['poradi'] ?? 0 ),
			'prijmeni'  => sanitize_text_field( $r['prijmeni'] ?? '' ),
			'jmeno'     => sanitize_text_field( $r['jmeno'] ?? '' ),
			'rok'       => ( $rok >= 1920 && $rok <= (int) gmdate( 'Y' ) ) ? $rok : 0,
			'pohlavi'   => in_array( $r['pohlavi'] ?? '', array( 'M', 'Z' ), true ) ? $r['pohlavi'] : '',
			'kategorie' => sanitize_text_field( $r['kategorie'] ?? '' ),
			'oddil'     => sanitize_text_field( $r['oddil'] ?? '' ),
			'cas'       => sanitize_text_field( $r['cas'] ?? '' ),
			'trat'      => sanitize_text_field( $r['trat'] ?? '' ),
			'kat'       => sanitize_text_field( $r['kat'] ?? '' ),
			'kat_rucne' => empty( $r['kat_rucne'] ) ? 0 : 1,
			'bezec_id'  => absint( $r['bezec_id'] ?? 0 ),
			'vyrazen'   => empty( $r['vyrazen'] ) ? 0 : 1,
		);
	}
	return $out;
}
