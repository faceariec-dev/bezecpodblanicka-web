<?php
/**
 * Formulář závodu v administraci (vlastní metabox, bez ACF).
 */

defined( 'ABSPATH' ) || exit;

/** Definice polí: klíč => [popisek, typ, povinné, nápověda]. */
function bp_race_fields() {
	return array(
		'typ'              => array( 'Druh', 'select', true, '', array( 'zavod' => 'Závod seriálu', 'vyhodnoceni' => 'Vyhodnocení / jiná akce (nemá číslo, výsledky ani body)' ) ),
		'bodovany'         => array( 'Bodovaný závod', 'select', true, 'Nebodovaný závod se v termínovce zobrazí, ale nepočítá se do pořadí.', array( '1' => 'Ano', '0' => 'Ne (nebodovaný)' ) ),
		'datum'            => array( 'Datum', 'date', true, 'Podle data se závod sám objeví jako příští a po něm se přesune do výsledků.' ),
		'cas'              => array( 'Čas startu', 'time', false, 'Hlavní start, ostatní je v propozicích.' ),
		'misto'            => array( 'Místo', 'text', true, 'Obec a upřesnění, např. „Kácov, náměstí kněžny Toskánské“.' ),
		'mapy_url'         => array( 'Odkaz na mapu', 'url', false, 'Např. sdílený odkaz z Mapy.cz.' ),
		'trate'            => array( 'Tratě', 'textarea', true, 'Každá trať na nový řádek, např. „10 km, silnice“.' ),
		'kategorie_trate'  => array( 'Která kategorie běží kterou trať', 'textarea', true, 'Rozhoduje pořadatel, na body to nemá vliv. Např. „4 km: ženy a muži 70+“.' ),
		'propozice_url'    => array( 'Propozice: odkaz', 'url', false, 'Odkaz na web pořadatele. Vyplňte odkaz, nebo nahrajte soubor.' ),
		'propozice_soubor' => array( 'Propozice: soubor PDF/DOC', 'file', false, 'Má přednost před odkazem.' ),
		'reg_online'       => array( 'Registrace online (odkaz)', 'url', false, '' ),
		'reg_email'        => array( 'Registrace e-mailem', 'text', false, 'E-mailová adresa.' ),
		'reg_telefon'      => array( 'Registrace telefonicky', 'text', false, 'Telefonní číslo.' ),
		'reg_misto'        => array( 'Registrace na místě', 'text', false, 'Např. „v den závodu 8:30–9:45 v sokolovně“.' ),
		'poradatel'        => array( 'Pořadatel', 'text', false, 'Nepovinné, kontakt je v propozicích.' ),
		'poradatel_web'    => array( 'Web pořadatele', 'url', false, '' ),
		'startovne'        => array( 'Startovné (orientačně)', 'text', false, 'Závazné je v propozicích.' ),
		'poznamka'         => array( 'Upozornění', 'text', false, 'Zobrazí se zvýrazněně, např. „Závod je zrušen“ nebo „Změna trasy“.' ),
		'vysledky_odkazy'  => array( 'Výsledky: odkazy', 'textarea', false, 'Po závodě. Každý odkaz na nový řádek, volitelně s popisem: „Výsledky 10 km | https://…“. Např. SportBase, 4timing.' ),
		'vysledky_soubory' => array( 'Výsledky: soubory', 'files', false, 'PDF, XLS nebo DOC od pořadatele. Doporučujeme nahrát kopii i u online výsledků, odkazy časem mizí.' ),
		'foto_odkaz'       => array( 'Fotky: odkaz na cizí galerii', 'url', false, 'Jen pokud fotky nejsou nahrané přímo na web (Zonerama, Rajče…).' ),
	);
}

add_action( 'add_meta_boxes_bp_zavod', function () {
	add_meta_box( 'bp_race', 'Údaje o závodu', 'bp_race_metabox', 'bp_zavod', 'normal', 'high' );
	add_meta_box( 'bp_race_photos', 'Fotky', 'bp_race_photos_metabox', 'bp_zavod', 'side' );
	remove_meta_box( 'postimagediv', 'bp_zavod', 'side' );
	add_meta_box( 'postimagediv', 'Úvodní fotka', 'post_thumbnail_meta_box', 'bp_zavod', 'side', 'low' );
} );

add_filter( 'enter_title_here', function ( $t, $post ) {
	return 'bp_zavod' === $post->post_type ? 'Název závodu (stejný každý rok, bez roku)' : $t;
}, 10, 2 );

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	$screen = get_current_screen();
	if ( ! $screen ) {
		return;
	}
	if ( in_array( $screen->post_type, array( 'bp_zavod', 'bp_rocnik' ), true ) || false !== strpos( $hook, 'bp-' ) ) {
		wp_enqueue_media();
		wp_enqueue_style( 'bp-admin', BP_URL . 'assets/admin.css', array(), BP_VERSION );
		wp_enqueue_script( 'bp-admin', BP_URL . 'assets/admin.js', array( 'jquery' ), BP_VERSION, true );
	}
} );

function bp_race_metabox( $post ) {
	wp_nonce_field( 'bp_race_save', 'bp_race_nonce' );
	$fields = bp_race_fields();

	if ( 'auto-draft' === $post->post_status ) {
		$last = bp_get_races( array( 'from' => ( (int) wp_date( 'Y' ) - 1 ) . '-01-01', 'order' => 'DESC' ) );
		$seen = array();
		echo '<div class="bp-copy"><label for="bp-copy-from"><strong>Zkopírovat z minulého ročníku:</strong></label> <select id="bp-copy-from"><option value="">— vyberte závod —</option>';
		foreach ( $last as $r ) {
			if ( isset( $seen[ $r->post_title ] ) ) {
				continue;
			}
			$seen[ $r->post_title ] = true;
			printf( '<option value="%s">%s (%s)</option>', esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=bp_copy_race&from=' . $r->ID ), 'bp_copy_race' ) ), esc_html( $r->post_title ), esc_html( bp_fmt_date( bp_race_date( $r->ID ) ) ) );
		}
		echo '</select> <button type="button" class="button" id="bp-copy-go">Zkopírovat</button><p class="description">Vyplní vše kromě data, výsledků a fotek.</p></div>';
	}

	$groups = array(
		'Základ'                 => array( 'typ', 'bodovany', 'datum', 'cas', 'misto', 'mapy_url' ),
		'Tratě'                  => array( 'trate', 'kategorie_trate' ),
		'Propozice a registrace' => array( 'propozice_url', 'propozice_soubor', 'reg_online', 'reg_email', 'reg_telefon', 'reg_misto' ),
		'Nepovinné'              => array( 'poradatel', 'poradatel_web', 'startovne', 'poznamka' ),
		'Po závodě'              => array( 'vysledky_odkazy', 'vysledky_soubory', 'foto_odkaz' ),
	);
	foreach ( $groups as $gname => $keys ) {
		echo '<fieldset class="bp-group"><legend>' . esc_html( $gname ) . '</legend><div class="bp-fields">';
		foreach ( $keys as $k ) {
			bp_render_field( $post->ID, $k, $fields[ $k ] );
		}
		echo '</div></fieldset>';
	}
	echo '<p class="description"><span class="bp-req">*</span> povinné. Bez data se závod nezveřejní. Kontakty, harmonogram a ceny patří do propozic pořadatele.</p>';
}

function bp_render_field( $post_id, $k, $def ) {
	list( $label, $type, $req, $help ) = $def;
	$name  = 'bp[' . $k . ']';
	$id    = 'bp-' . $k;
	$value = get_post_meta( $post_id, '_bp_' . $k, true );
	$wide  = in_array( $type, array( 'textarea', 'files' ), true ) || 'typ' === $k ? ' bp-wide' : '';
	echo '<div class="bp-field' . esc_attr( $wide ) . '"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . ( $req ? ' <span class="bp-req">*</span>' : '' ) . '</label>';
	switch ( $type ) {
		case 'select':
			if ( '' === $value ) {
				$value = array_key_first( $def[4] );
			}
			echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">';
			foreach ( $def[4] as $v => $l ) {
				printf( '<option value="%s"%s>%s</option>', esc_attr( $v ), selected( (string) $value, (string) $v, false ), esc_html( $l ) );
			}
			echo '</select>';
			break;
		case 'textarea':
			printf( '<textarea id="%s" name="%s" rows="3">%s</textarea>', esc_attr( $id ), esc_attr( $name ), esc_textarea( $value ) );
			break;
		case 'file':
			$url = $value ? wp_get_attachment_url( $value ) : '';
			echo '<div class="bp-file" data-multiple="0">';
			printf( '<input type="hidden" name="%s" value="%s">', esc_attr( $name ), esc_attr( $value ) );
			echo '<span class="bp-file-list">' . ( $url ? '<a href="' . esc_url( $url ) . '" target="_blank">' . esc_html( basename( $url ) ) . '</a>' : '' ) . '</span> ';
			echo '<button type="button" class="button bp-file-pick">Vybrat soubor</button> <button type="button" class="button-link bp-file-clear"' . ( $url ? '' : ' hidden' ) . '>Odebrat</button></div>';
			break;
		case 'files':
			$ids = array_filter( array_map( 'intval', (array) $value ) );
			echo '<div class="bp-file" data-multiple="1">';
			printf( '<input type="hidden" name="%s" value="%s">', esc_attr( $name ), esc_attr( implode( ',', $ids ) ) );
			echo '<span class="bp-file-list">';
			foreach ( $ids as $a ) {
				$u = wp_get_attachment_url( $a );
				if ( $u ) {
					echo '<a href="' . esc_url( $u ) . '" target="_blank">' . esc_html( basename( $u ) ) . '</a> ';
				}
			}
			echo '</span> <button type="button" class="button bp-file-pick">Vybrat soubory</button> <button type="button" class="button-link bp-file-clear"' . ( $ids ? '' : ' hidden' ) . '>Odebrat vše</button></div>';
			break;
		default:
			printf( '<input type="%s" id="%s" name="%s" value="%s"%s>', esc_attr( $type ), esc_attr( $id ), esc_attr( $name ), esc_attr( $value ), 'url' === $type ? ' placeholder="https://"' : '' );
	}
	if ( $help ) {
		echo '<p class="description">' . esc_html( $help ) . '</p>';
	}
	echo '</div>';
}

function bp_race_photos_metabox( $post ) {
	$n = bp_gallery_count( $post->ID );
	echo '<p>' . ( $n ? 'V galerii je <strong>' . (int) $n . '</strong> ' . esc_html( bp_plural( $n, 'fotka', 'fotky', 'fotek' ) ) . '.' : 'Zatím bez fotek.' ) . '</p>';
	if ( $post->ID && 'auto-draft' !== $post->post_status ) {
		echo '<p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=bp-fotky&zavod=' . $post->ID ) ) . '">Nahrát nebo spravovat fotky</a></p>';
	}
}

add_action( 'save_post_bp_zavod', 'bp_save_race', 10, 2 );

function bp_save_race( $post_id, $post ) {
	if ( ! isset( $_POST['bp_race_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['bp_race_nonce'] ), 'bp_race_save' ) ) {
		return;
	}
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}
	$in = isset( $_POST['bp'] ) && is_array( $_POST['bp'] ) ? wp_unslash( $_POST['bp'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	foreach ( bp_race_fields() as $k => $def ) {
		$type = $def[1];
		$raw  = $in[ $k ] ?? '';
		switch ( $type ) {
			case 'url':
				$val = esc_url_raw( trim( $raw ) );
				break;
			case 'textarea':
				$val = sanitize_textarea_field( $raw );
				break;
			case 'date':
				$val = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw ) ? $raw : '';
				break;
			case 'time':
				$val = preg_match( '/^\d{1,2}:\d{2}$/', $raw ) ? $raw : '';
				break;
			case 'file':
				$val = absint( $raw ) ?: '';
				break;
			case 'files':
				$val = array_values( array_filter( array_map( 'absint', explode( ',', (string) $raw ) ) ) );
				break;
			case 'select':
				$val = array_key_exists( $raw, $def[4] ) ? $raw : array_key_first( $def[4] );
				break;
			default:
				$val = sanitize_text_field( $raw );
		}
		if ( '' === $val || array() === $val ) {
			delete_post_meta( $post_id, '_bp_' . $k );
		} else {
			update_post_meta( $post_id, '_bp_' . $k, $val );
		}
	}

	$datum = bp_meta( $post_id, 'datum' );
	if ( $datum ) {
		bp_ensure_season( (int) substr( $datum, 0, 4 ) );
	}

	// Slug „nazev-rok“, aby se ročníky stejného závodu nepletly.
	if ( $datum && $post->post_title && 'publish' === $post->post_status ) {
		$want = sanitize_title( $post->post_title . '-' . substr( $datum, 0, 4 ) );
		if ( 0 !== strpos( $post->post_name, $want ) ) {
			remove_action( 'save_post_bp_zavod', 'bp_save_race', 10 );
			wp_update_post( array( 'ID' => $post_id, 'post_name' => $want ) );
			add_action( 'save_post_bp_zavod', 'bp_save_race', 10, 2 );
		}
	}

	// Chybějící povinná pole.
	$missing = array();
	$fields  = bp_race_fields();
	$is_race = 'vyhodnoceni' !== bp_meta( $post_id, 'typ', 'zavod' );
	foreach ( array( 'datum', 'misto' ) as $k ) {
		if ( ! bp_meta( $post_id, $k ) ) {
			$missing[] = $fields[ $k ][0];
		}
	}
	if ( $is_race ) {
		foreach ( array( 'trate', 'kategorie_trate' ) as $k ) {
			if ( ! bp_meta( $post_id, $k ) ) {
				$missing[] = $fields[ $k ][0];
			}
		}
		if ( ! bp_propozice_url( $post_id ) ) {
			$missing[] = 'Propozice (odkaz nebo soubor)';
		}
	}
	if ( ! $datum && 'publish' === $post->post_status ) {
		remove_action( 'save_post_bp_zavod', 'bp_save_race', 10 );
		wp_update_post( array( 'ID' => $post_id, 'post_status' => 'draft' ) );
		add_action( 'save_post_bp_zavod', 'bp_save_race', 10, 2 );
	}
	if ( $missing ) {
		set_transient( 'bp_missing_' . get_current_user_id(), $missing, 60 );
	}
}

add_action( 'admin_notices', function () {
	$key     = 'bp_missing_' . get_current_user_id();
	$missing = get_transient( $key );
	if ( ! $missing ) {
		return;
	}
	delete_transient( $key );
	echo '<div class="notice notice-warning"><p><strong>Závod je uložený, ale chybí:</strong> ' . esc_html( implode( ', ', $missing ) ) . '.' . ( in_array( 'Datum', $missing, true ) ? ' Bez data zůstává jako koncept.' : '' ) . '</p></div>';
} );
