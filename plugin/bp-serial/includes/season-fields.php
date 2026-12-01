<?php
/**
 * Ročník: pravidla (text v editoru), nastavení seriálu a soubory pořadí.
 */

defined( 'ABSPATH' ) || exit;

function bp_season_fields() {
	return array(
		'nejlepsich'       => array( 'Počítá se nejlepších výsledků', 'number', '12', 'Těsná nadpoloviční většina závodů (23 závodů → 12).' ),
		'minimum'          => array( 'Minimum závodů pro hodnocení', 'number', '4' ),
		'ocenovana'        => array( 'Oceňovaná místa v kategorii', 'text', '1.–6.' ),
		'rovnost'          => array( 'Při rovnosti bodů rozhoduje', 'text', 'vzájemné souboje' ),
		'kategorie'        => array( 'Kategorie', 'textarea', "Muži 16–39\nMuži 40–49\nMuži 50–59\nMuži 60–69\nMuži 70+\nŽeny 16–34\nŽeny 35–44\nŽeny 45–54\nŽeny 55+", 'Každá kategorie na řádek: „Název | popis“, např. „Muži 40–49 | ročník 1978–1987“ nebo „Ženy 55+ | ročník 1972 a starší“. Podle popisu web řadí běžce do kategorií (pohlaví a věk = rok závodu − rok narození). Vypíše se na stránce Pravidla.' ),
		'body'             => array( 'Body za umístění', 'textarea', "1. místo | 11 bodů\n2. místo | 9 bodů\n3. místo | 8 bodů\n4. místo | 7 bodů\n5. místo | 6 bodů\n6. místo | 5 bodů\n7. místo | 4 body\n8. místo | 3 body\n9. místo | 2 body\nDalší | 1 bod", 'Na každý řádek „1. místo | 11 bodů“ a nakonec „Další | 1 bod“ (nebo čísla za sebou: „11, 9, 8, 7, 6, 5, 4, 3, 2 a dále 1 bod“). Podle toho web počítá pořadí. Vypíše se na stránce Pravidla.' ),
		'poradi_zdroj'     => array( 'Průběžné pořadí', 'select', 'soubor', 'Počítat z výsledků = web sečte body z výsledků načtených v Závody → Výsledky do pořadí a přepočítá pořadí po každém závodě.', array( 'soubor' => 'nahrávat hotový soubor (XLSX/CSV)', 'vypocet' => 'počítat z výsledků závodů' ) ),
		'terminovka_pdf'   => array( 'Termínovka PDF', 'file', '', 'Nepovinné, nabídne se ke stažení u termínovky.' ),
		'poradi_soubor'    => array( 'Průběžné pořadí (XLSX nebo CSV)', 'file', '', 'Soubor, ze kterého web načte pořadí pro hledání. Stejný soubor si mohou běžci stáhnout. Starý formát .xls uložte v Excelu jako .xlsx.' ),
		'poradi_stav'      => array( 'Stav pořadí', 'text', '', 'Např. „po 18. závodě“ nebo „konečné“. Zobrazí se nad hledáním.' ),
		'vyhlaseni_soubor' => array( 'Pořadí k vyhlášení (PDF/XLS)', 'file', '', 'Nepovinné.' ),
	);
}

add_action( 'add_meta_boxes_bp_rocnik', function () {
	add_meta_box( 'bp_season', 'Nastavení ročníku a pořadí', 'bp_season_metabox', 'bp_rocnik', 'normal', 'high' );
} );

add_filter( 'enter_title_here', function ( $t, $post ) {
	return 'bp_rocnik' === $post->post_type ? 'Rok, např. 2027' : $t;
}, 10, 2 );

/** Nápověda nad editorem pravidel. */
add_action( 'edit_form_after_title', function ( $post ) {
	if ( 'bp_rocnik' === $post->post_type ) {
		echo '<p class="description" style="margin:8px 0">Text níže je <strong>stránka Pravidla</strong> tohoto ročníku. Tabulka základních pravidel a kategorií se nad textem vypíše sama z nastavení dole.</p>';
	}
} );

function bp_season_metabox( $post ) {
	wp_nonce_field( 'bp_season_save', 'bp_season_nonce' );
	echo '<div class="bp-fields">';
	foreach ( bp_season_fields() as $k => $def ) {
		$label = $def[0];
		$type  = $def[1];
		$value = get_post_meta( $post->ID, '_bp_' . $k, true );
		if ( '' === $value && 'auto-draft' === $post->post_status ) {
			$value = $def[2];
		}
		$wide = in_array( $type, array( 'textarea', 'file' ), true ) ? ' bp-wide' : '';
		echo '<div class="bp-field' . esc_attr( $wide ) . '"><label for="bp-' . esc_attr( $k ) . '">' . esc_html( $label ) . '</label>';
		if ( 'select' === $type ) {
			if ( '' === $value ) {
				$value = $def[2];
			}
			echo '<select id="bp-' . esc_attr( $k ) . '" name="bp[' . esc_attr( $k ) . ']">';
			foreach ( $def[4] as $v => $l ) {
				printf( '<option value="%s"%s>%s</option>', esc_attr( $v ), selected( (string) $value, (string) $v, false ), esc_html( $l ) );
			}
			echo '</select>';
		} elseif ( 'textarea' === $type ) {
			printf( '<textarea id="bp-%s" name="bp[%s]" rows="5">%s</textarea>', esc_attr( $k ), esc_attr( $k ), esc_textarea( $value ) );
		} elseif ( 'file' === $type ) {
			$url = $value ? wp_get_attachment_url( $value ) : '';
			echo '<div class="bp-file" data-multiple="0">';
			printf( '<input type="hidden" name="bp[%s]" value="%s">', esc_attr( $k ), esc_attr( $value ) );
			echo '<span class="bp-file-list">' . ( $url ? '<a href="' . esc_url( $url ) . '" target="_blank">' . esc_html( basename( $url ) ) . '</a>' : '' ) . '</span> ';
			echo '<button type="button" class="button bp-file-pick">Vybrat soubor</button> <button type="button" class="button-link bp-file-clear"' . ( $url ? '' : ' hidden' ) . '>Odebrat</button></div>';
		} else {
			printf( '<input type="%s" id="bp-%s" name="bp[%s]" value="%s">', esc_attr( $type ), esc_attr( $k ), esc_attr( $k ), esc_attr( $value ) );
		}
		if ( ! empty( $def[3] ) ) {
			echo '<p class="description">' . esc_html( $def[3] ) . '</p>';
		}
		echo '</div>';
	}
	echo '</div>';

	$year = (int) $post->post_name;
	if ( $year ) {
		$n    = bp_standings_count( $year );
		$info = get_post_meta( $post->ID, '_bp_poradi_import', true );
		echo '<div class="bp-import-info"><strong>Načtené pořadí:</strong> ';
		if ( $n ) {
			echo (int) $n . ' řádků';
			if ( is_array( $info ) ) {
				echo ' ze souboru ' . esc_html( $info['file'] ?? '' ) . ', ' . esc_html( $info['date'] ?? '' );
				if ( ! empty( $info['headers'] ) ) {
					echo '<br>Sloupce: ' . esc_html( implode( ', ', $info['headers'] ) );
				}
			}
		} else {
			echo 'zatím nic.';
		}
		if ( is_array( $info ) && ! empty( $info['error'] ) ) {
			echo '<br><span class="bp-err">' . esc_html( $info['error'] ) . '</span>';
		}
		if ( bp_res_auto( $year ) ) {
			echo '<br>Pořadí se počítá z výsledků závodů: <a href="' . esc_url( admin_url( 'edit.php?post_type=bp_zavod&page=bp-vysledky&rok=' . $year ) ) . '">Výsledky do pořadí</a></div>';
		} else {
			echo '<br><label><input type="checkbox" name="bp_reimport" value="1"> Načíst soubor pořadí znovu</label> <span class="description">(automaticky se načte, když vyberete jiný soubor)</span></div>';
		}
	}
}

add_action( 'save_post_bp_rocnik', function ( $post_id ) {
	if ( ! isset( $_POST['bp_season_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['bp_season_nonce'] ), 'bp_season_save' ) ) {
		return;
	}
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}
	$in       = isset( $_POST['bp'] ) && is_array( $_POST['bp'] ) ? wp_unslash( $_POST['bp'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$old_file = (int) get_post_meta( $post_id, '_bp_poradi_soubor', true );
	$old_src  = (string) get_post_meta( $post_id, '_bp_poradi_zdroj', true );
	foreach ( bp_season_fields() as $k => $def ) {
		$raw = $in[ $k ] ?? '';
		switch ( $def[1] ) {
			case 'number':
				$val = '' === $raw ? '' : (string) absint( $raw );
				break;
			case 'file':
				$val = absint( $raw ) ?: '';
				break;
			case 'textarea':
				$val = sanitize_textarea_field( $raw );
				break;
			case 'select':
				$val = array_key_exists( $raw, $def[4] ) ? $raw : $def[2];
				break;
			default:
				$val = sanitize_text_field( $raw );
		}
		if ( '' === $val ) {
			delete_post_meta( $post_id, '_bp_' . $k );
		} else {
			update_post_meta( $post_id, '_bp_' . $k, $val );
		}
	}
	$new_file = (int) get_post_meta( $post_id, '_bp_poradi_soubor', true );
	$year     = (int) get_post_field( 'post_name', $post_id );
	if ( $year && bp_res_auto( $year ) ) {
		// Pořadí se počítá z výsledků: po změně nastavení (body, kategorie) přepočítat.
		bp_res_publish_standings( $year );
	} elseif ( $year && 'vypocet' === $old_src && ! $new_file ) {
		bp_standings_clear( $year );
		delete_post_meta( $post_id, '_bp_poradi_import' );
	} elseif ( $year && ( $new_file !== $old_file || ! empty( $_POST['bp_reimport'] ) || ( $new_file && 'vypocet' === $old_src ) ) ) {
		if ( $new_file ) {
			bp_standings_import( $year, $new_file, $post_id );
		} else {
			bp_standings_clear( $year );
			delete_post_meta( $post_id, '_bp_poradi_import' );
		}
	}
}, 20 );

/** Řádky „klíč | hodnota“ z textového pole. */
function bp_parse_pairs( $text ) {
	$out = array();
	foreach ( preg_split( '/\R/', (string) $text ) as $line ) {
		$line = trim( $line );
		if ( '' === $line ) {
			continue;
		}
		$parts = array_map( 'trim', explode( '|', $line, 2 ) );
		$out[] = array( $parts[0], $parts[1] ?? '' );
	}
	return $out;
}
