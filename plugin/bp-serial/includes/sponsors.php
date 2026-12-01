<?php
/**
 * Sponzoři a partneři seriálu (bp_sponzor).
 *
 * Správa: menu Sponzoři. Každý sponzor má název, logo (obrázek příspěvku),
 * odkaz, úroveň (hlavní partner / partner) a pořadí. Kdo nemá být vidět
 * (např. skončil), stačí přepnout na koncept nebo dát do koše.
 *
 * Na webu se loga ukazují v úzkém pásku pod hlavičkou, v pruhu nad patičkou,
 * nebo v obou (Nastavení → Běžec Podblanicka; téma volá bp_sponsors_html()).
 * Do libovolné stránky je jde vložit zkratkou [bp_sponzori].
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', function () {
	register_post_type( 'bp_sponzor', array(
		'labels'          => array(
			'name'                  => 'Sponzoři',
			'singular_name'         => 'Sponzor',
			'add_new'               => 'Přidat sponzora',
			'add_new_item'          => 'Přidat sponzora',
			'edit_item'             => 'Upravit sponzora',
			'new_item'              => 'Nový sponzor',
			'search_items'          => 'Hledat sponzory',
			'not_found'             => 'Žádní sponzoři',
			'not_found_in_trash'    => 'V koši nejsou žádní sponzoři',
			'all_items'             => 'Všichni sponzoři',
			'menu_name'             => 'Sponzoři',
			'featured_image'        => 'Logo',
			'set_featured_image'    => 'Nahrát logo',
			'remove_featured_image' => 'Odebrat logo',
			'use_featured_image'    => 'Použít jako logo',
		),
		'public'          => false,
		'show_ui'         => true,
		'show_in_rest'    => false,
		'menu_position'   => 7,
		'menu_icon'       => 'dashicons-heart',
		'supports'        => array( 'title', 'thumbnail', 'page-attributes' ),
		'capability_type' => 'page',
	) );
} );

add_filter( 'enter_title_here', function ( $t, $post ) {
	return 'bp_sponzor' === $post->post_type ? 'Název sponzora (popisek loga)' : $t;
}, 10, 2 );

add_action( 'add_meta_boxes_bp_sponzor', function () {
	remove_meta_box( 'postimagediv', 'bp_sponzor', 'side' );
	remove_meta_box( 'pageparentdiv', 'bp_sponzor', 'side' );
	remove_meta_box( 'slugdiv', 'bp_sponzor', 'normal' );
	add_meta_box( 'postimagediv', 'Logo', 'post_thumbnail_meta_box', 'bp_sponzor', 'normal', 'high' );
	add_meta_box( 'bp_sponsor', 'Odkaz a umístění', 'bp_sponsor_metabox', 'bp_sponzor', 'normal', 'high' );
} );

function bp_sponsor_metabox( $post ) {
	wp_nonce_field( 'bp_sponsor_save', 'bp_sponsor_nonce' );
	$url  = get_post_meta( $post->ID, '_bp_sp_url', true );
	$main = get_post_meta( $post->ID, '_bp_sp_hlavni', true );
	echo '<table class="form-table" role="presentation">';
	echo '<tr><th><label for="bp-sp-url">Odkaz na web sponzora</label></th><td><input class="large-text" type="url" id="bp-sp-url" name="bp_sp_url" placeholder="https://" value="' . esc_attr( $url ) . '"><p class="description">Nepovinné. Logo se otevře v novém okně.</p></td></tr>';
	echo '<tr><th>Úroveň</th><td><label><input type="checkbox" name="bp_sp_hlavni" value="1"' . checked( $main, '1', false ) . '> Hlavní partner</label><p class="description">Hlavní partneři mají větší logo a jsou v pruhu první.</p></td></tr>';
	echo '<tr><th><label for="bp-sp-order">Pořadí</label></th><td><input class="small-text" type="number" id="bp-sp-order" name="menu_order" value="' . esc_attr( (int) $post->menu_order ) . '"><p class="description">Menší číslo je dřív. Stejná čísla se řadí podle abecedy.</p></td></tr>';
	echo '</table>';
	echo '<p class="description">Logo nejlépe PNG s průhledným pozadím nebo na bílém, aspoň 400 px na šířku. Zobrazuje se na bílém podkladu. Když sponzor skončí, přepněte ho na koncept, nebo ho dejte do koše.</p>';
}

add_action( 'save_post_bp_sponzor', function ( $id ) {
	if ( ! isset( $_POST['bp_sponsor_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['bp_sponsor_nonce'] ), 'bp_sponsor_save' ) ) {
		return;
	}
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE || ! current_user_can( 'edit_post', $id ) ) {
		return;
	}
	update_post_meta( $id, '_bp_sp_url', esc_url_raw( wp_unslash( $_POST['bp_sp_url'] ?? '' ) ) );
	update_post_meta( $id, '_bp_sp_hlavni', empty( $_POST['bp_sp_hlavni'] ) ? '0' : '1' );
} );

/* Seznam v administraci: logo, odkaz, úroveň, pořadí; řazení podle pořadí. */
add_filter( 'manage_bp_sponzor_posts_columns', function ( $cols ) {
	return array(
		'cb'        => $cols['cb'],
		'bp_logo'   => 'Logo',
		'title'     => 'Sponzor',
		'bp_url'    => 'Odkaz',
		'bp_level'  => 'Úroveň',
		'bp_order'  => 'Pořadí',
	);
} );

add_action( 'manage_bp_sponzor_posts_custom_column', function ( $col, $id ) {
	switch ( $col ) {
		case 'bp_logo':
			echo has_post_thumbnail( $id ) ? get_the_post_thumbnail( $id, 'thumbnail', array( 'style' => 'max-width:120px;max-height:48px;width:auto;height:auto;background:#fff' ) ) : '<span class="bp-err">chybí logo</span>';
			break;
		case 'bp_url':
			$u = get_post_meta( $id, '_bp_sp_url', true );
			echo $u ? '<a href="' . esc_url( $u ) . '" target="_blank" rel="noopener">' . esc_html( preg_replace( '#^https?://(www\.)?#', '', untrailingslashit( $u ) ) ) . '</a>' : '—';
			break;
		case 'bp_level':
			echo '1' === get_post_meta( $id, '_bp_sp_hlavni', true ) ? '<strong>Hlavní partner</strong>' : 'Partner';
			break;
		case 'bp_order':
			echo (int) get_post_field( 'menu_order', $id );
			break;
	}
}, 10, 2 );

add_filter( 'manage_edit-bp_sponzor_sortable_columns', function ( $c ) {
	$c['bp_order'] = 'menu_order';
	return $c;
} );

add_action( 'pre_get_posts', function ( $q ) {
	if ( is_admin() && $q->is_main_query() && 'bp_sponzor' === $q->get( 'post_type' ) && ! $q->get( 'orderby' ) ) {
		$q->set( 'orderby', array( 'menu_order' => 'ASC', 'title' => 'ASC' ) );
	}
} );

/**
 * Zveřejnění sponzoři: hlavní partneři první, pak podle pořadí a názvu.
 *
 * @return array<int, array{name:string,url:string,logo:int,main:bool}>
 */
function bp_get_sponsors() {
	$posts = get_posts( array(
		'post_type'      => 'bp_sponzor',
		'post_status'    => 'publish',
		'posts_per_page' => 100,
		'orderby'        => array( 'menu_order' => 'ASC', 'title' => 'ASC' ),
		'no_found_rows'  => true,
	) );
	$out = array();
	foreach ( $posts as $p ) {
		$out[] = array(
			'name' => $p->post_title,
			'url'  => (string) get_post_meta( $p->ID, '_bp_sp_url', true ),
			'logo' => (int) get_post_thumbnail_id( $p ),
			'main' => '1' === get_post_meta( $p->ID, '_bp_sp_hlavni', true ),
		);
	}
	usort( $out, function ( $a, $b ) {
		return (int) $b['main'] - (int) $a['main']; // usort je od PHP 8 stabilní, pořadí uvnitř skupiny zůstane
	} );
	return $out;
}

/**
 * Ukázková loga smyšlených firem (assets/demo-sponzori), dokud nejsou zadaní
 * skuteční sponzoři. Bez odkazů, aby nikoho nikam neposílala.
 */
function bp_sponsor_placeholders() {
	$names = array(
		'alfa-stavby'        => 'Alfa Stavby',
		'pivovar-beta'       => 'Pivovar Beta',
		'gama-sport'         => 'Gama Sport',
		'obec-delta'         => 'Obec Delta',
		'autoservis-epsilon' => 'Autoservis Epsilon',
		'pekarna-zeta'       => 'Pekárna Zéta',
	);
	$out = array();
	$i   = 0;
	foreach ( $names as $slug => $name ) {
		$out[] = array( 'name' => $name, 'url' => '', 'logo' => 0, 'src' => BP_URL . 'assets/demo-sponzori/' . $slug . '.png', 'main' => $i++ < 2, 'demo' => true );
	}
	return $out;
}

/** Kde se loga ukazují: hlavicka, paticka, nebo obe. */
function bp_sponsors_place( $where ) {
	$v = bp_setting( 'bp_sponzori_misto' );
	return 'obe' === $v || $where === $v;
}

/**
 * Loga sponzorů.
 *
 * Bez zadaných sponzorů se ukážou ukázková loga (jde vypnout v nastavení),
 * jinak nic. Přihlášený správce u ukázky vidí poznámku s odkazem do administrace.
 *
 * @param array $args variant: 'pruh' (nad patičkou, dlaždice) nebo 'pasek' (úzký pásek
 *                    pod hlavičkou); title: nadpis (výchozí z nastavení); class: další třída.
 */
function bp_sponsors_html( $args = array() ) {
	$list = bp_get_sponsors();
	$demo = false;
	if ( ! $list ) {
		if ( '1' !== (string) bp_setting( 'bp_sponzori_demo' ) && ! current_user_can( 'edit_pages' ) ) {
			return '';
		}
		$list = bp_sponsor_placeholders();
		$demo = true;
	}
	$strip = 'pasek' === ( $args['variant'] ?? 'pruh' );
	$title = $args['title'] ?? bp_setting( 'bp_sponzori_nadpis' );
	$class = trim( ( $strip ? 'sp-strip' : 'sponsors' ) . ' ' . ( $args['class'] ?? '' ) );
	$note  = $demo && current_user_can( 'edit_pages' )
		? '<p class="sp-demo">Ukázková loga, dokud nezadáte skutečné sponzory. <a href="' . esc_url( admin_url( 'post-new.php?post_type=bp_sponzor' ) ) . '">Přidat sponzora</a> · <a href="' . esc_url( admin_url( 'options-general.php?page=bp-nastaveni' ) ) . '">Nastavení</a></p>'
		: '';

	$items = '';
	foreach ( $list as $s ) {
		if ( $s['logo'] ) {
			$inner = wp_get_attachment_image( $s['logo'], 'medium', false, array( 'alt' => $s['name'], 'loading' => $strip ? 'eager' : 'lazy', 'decoding' => 'async' ) );
		} elseif ( ! empty( $s['src'] ) ) {
			$inner = '<img src="' . esc_url( $s['src'] ) . '" alt="' . esc_attr( $s['name'] ) . '" decoding="async"' . ( $strip ? '' : ' loading="lazy"' ) . '>';
		} else {
			$inner = '<span class="sp-name">' . esc_html( $s['name'] ) . '</span>';
		}
		$tag    = $s['url']
			? '<a href="' . esc_url( $s['url'] ) . '" target="_blank" rel="sponsored noopener" title="' . esc_attr( $s['name'] ) . '">' . $inner . '</a>'
			: '<span title="' . esc_attr( $s['name'] ) . '">' . $inner . '</span>';
		$items .= '<li' . ( $s['main'] ? ' class="main"' : '' ) . '>' . $tag . '</li>';
	}

	$label = $title ?: 'Sponzoři';
	if ( $strip ) {
		return '<aside class="' . esc_attr( $class ) . '" aria-label="' . esc_attr( $label ) . '"><div class="wrap">'
			. ( $title ? '<span class="sp-lbl">' . esc_html( $title ) . '</span>' : '' )
			. '<ul>' . $items . '</ul></div>' . $note . '</aside>';
	}
	return '<section class="' . esc_attr( $class ) . '" aria-label="' . esc_attr( $label ) . '"><div class="wrap">'
		. ( $title ? '<h2>' . esc_html( $title ) . '</h2>' : '' ) . $note
		. '<ul>' . $items . '</ul></div></section>';
}

add_shortcode( 'bp_sponzori', function ( $atts ) {
	$atts = shortcode_atts( array( 'nadpis' => null ), $atts, 'bp_sponzori' );
	$args = array( 'class' => 'in-content' );
	if ( null !== $atts['nadpis'] ) {
		$args['title'] = $atts['nadpis'];
	}
	return bp_sponsors_html( $args );
} );
