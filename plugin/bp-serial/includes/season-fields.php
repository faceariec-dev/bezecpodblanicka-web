<?php
/**
 * Ročník: pravidla (text v editoru), nastavení seriálu a soubory pořadí.
 */

defined( 'ABSPATH' ) || exit;

function bp_season_fields() {
	return array(
		'nejlepsich'       => array( 'Počítá se nejlepších výsledků', 'number', '11' ),
		'minimum'          => array( 'Minimum závodů pro hodnocení', 'number', '4' ),
		'ocenovana'        => array( 'Oceňovaná místa v kategorii', 'text', '1.–6.' ),
		'rovnost'          => array( 'Při rovnosti bodů rozhoduje', 'text', 'vzájemné souboje' ),
		'kategorie'        => array( 'Kategorie', 'textarea', '', 'Každá kategorie na řádek: „Zkratka | popis“, např. „M40 | muži 40–49 let“. Vypíše se na stránce Pravidla.' ),
		'body'             => array( 'Body za umístění', 'textarea', '', 'Např. „1. místo | 20 bodů“ na každý řádek, nebo vzorec slovy.' ),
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
		if ( 'textarea' === $type ) {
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
		echo '<br><label><input type="checkbox" name="bp_reimport" value="1"> Načíst soubor pořadí znovu</label> <span class="description">(automaticky se načte, když vyberete jiný soubor)</span></div>';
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
	if ( $year && ( $new_file !== $old_file || ! empty( $_POST['bp_reimport'] ) ) ) {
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
