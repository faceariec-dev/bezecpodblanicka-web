<?php
/**
 * Téma Běžec Podblanicka. Obsah (závody, ročníky, pořadí) řeší plugin bp-serial,
 * téma jen vykresluje stránky podle schváleného náhledu.
 */

defined( 'ABSPATH' ) || exit;

define( 'BPT_VERSION', '1.0.4' );

add_action( 'after_setup_theme', function () {
	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'html5', array( 'search-form', 'gallery', 'caption', 'style', 'script' ) );
	add_theme_support( 'responsive-embeds' );
	register_nav_menus( array( 'hlavni' => 'Hlavní menu' ) );
	add_image_size( 'bp-tile', 640, 360, true );
} );

add_action( 'wp_enqueue_scripts', function () {
	wp_enqueue_style( 'bpt', get_stylesheet_uri(), array(), BPT_VERSION );
	wp_enqueue_script( 'bpt', get_theme_file_uri( 'assets/js/site.js' ), array(), BPT_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
	wp_localize_script( 'bpt', 'BPT', array( 'rest' => esc_url_raw( rest_url( 'bp/v1/poradi' ) ) ) );
	// Bloková knihovna není potřeba nikde kromě obsahu pravidel a kontaktu.
	if ( ! is_singular( array( 'page', 'bp_rocnik' ) ) ) {
		wp_dequeue_style( 'wp-block-library' );
		wp_dequeue_style( 'global-styles' );
		wp_dequeue_style( 'classic-theme-styles' );
	}
} );

/** Favicon z malé značky, pokud není nastavená ikona webu. */
add_action( 'wp_head', function () {
	if ( ! has_site_icon() ) {
		echo '<link rel="icon" href="' . esc_url( get_theme_file_uri( 'assets/img/mark.png' ) ) . '">' . "\n";
	}
	echo '<meta name="theme-color" content="#0f3d26">' . "\n";
} );

function bpt_img( $file ) {
	return get_theme_file_uri( 'assets/img/' . $file );
}

function bpt_plugin_ok() {
	return function_exists( 'bp_get_races' );
}

/** Menu, když v administraci žádné není. */
function bpt_default_menu() {
	if ( ! bpt_plugin_ok() ) {
		return;
	}
	$items = array(
		array( 'Termínovka', home_url( '/' ), is_front_page() || is_singular( 'bp_zavod' ) && ! bp_is_past( get_queried_object_id() ) ),
		array( 'Pořadí', bp_url( 'poradi' ), is_singular( 'bp_rocnik' ) && 'poradi' === bp_current_view() ),
		array( 'Výsledky a foto', bp_url( 'vysledky' ), ( is_singular( 'bp_rocnik' ) && 'vysledky' === bp_current_view() ) || ( is_singular( 'bp_zavod' ) && bp_is_past( get_queried_object_id() ) ) ),
		array( 'Pravidla', bp_url( 'pravidla' ), is_singular( 'bp_rocnik' ) && 'pravidla' === bp_current_view() ),
		array( 'Kontakt', bp_url( 'kontakt' ), is_page( 'kontakt' ) ),
	);
	echo '<ul>';
	foreach ( $items as $i ) {
		printf( '<li><a href="%s"%s>%s</a></li>', esc_url( $i[1] ), $i[2] ? ' aria-current="page"' : '', esc_html( $i[0] ) );
	}
	echo '</ul>';
}

/** Titulek stránek ročníku. */
add_filter( 'document_title_parts', function ( $parts ) {
	if ( bpt_plugin_ok() && is_singular( 'bp_rocnik' ) ) {
		$names          = array( 'vysledky' => 'Výsledky a fotky', 'poradi' => 'Průběžné pořadí', 'pravidla' => 'Pravidla' );
		$parts['title'] = $names[ bp_current_view() ] . ' ' . get_the_title();
	}
	if ( bpt_plugin_ok() && is_singular( 'bp_zavod' ) ) {
		$parts['title'] = get_the_title() . ' ' . bp_race_year( get_queried_object_id() );
	}
	return $parts;
} );

/** Popis pro vyhledávače a sdílení na Facebooku. */
add_action( 'wp_head', function () {
	if ( ! bpt_plugin_ok() ) {
		return;
	}
	$desc  = 'Seriál běžeckých závodů na Podblanicku. Termínovka, výsledky, fotky a průběžné pořadí.';
	$image = bpt_img( 'hero.jpg' );
	if ( is_singular( 'bp_zavod' ) ) {
		$id    = get_queried_object_id();
		$desc  = bp_race_when( $id ) . ', ' . bp_meta( $id, 'misto' ) . '. ' . str_replace( "\n", ', ', (string) bp_meta( $id, 'trate' ) );
		$image = bp_race_image_url( $id ) ?: $image;
	}
	printf( '<meta name="description" content="%s">' . "\n", esc_attr( $desc ) );
	printf( '<meta property="og:title" content="%s">' . "\n", esc_attr( wp_get_document_title() ) );
	printf( '<meta property="og:description" content="%s">' . "\n", esc_attr( $desc ) );
	printf( '<meta property="og:image" content="%s">' . "\n", esc_url( $image ) );
	echo '<meta property="og:type" content="website">' . "\n";
}, 5 );

/** Dlaždice závodu (úvod). */
function bpt_tile( $race, $is_next = false ) {
	$id   = $race->ID;
	$d    = bp_race_date( $id );
	$img  = bp_race_image_url( $id, 'bp-tile' ) ?: bpt_img( 'hero.jpg' );
	$info = array_filter( array( bp_meta( $id, 'misto' ), str_replace( "\n", ', ', (string) bp_meta( $id, 'trate' ) ) ) );
	?>
	<a class="tile<?php echo $is_next ? ' nx' : ''; ?>" href="<?php echo esc_url( get_permalink( $id ) ); ?>">
		<div class="img" style="background-image:url('<?php echo esc_url( $img ); ?>')"><div class="date"><b><?php echo esc_html( gmdate( 'j', strtotime( $d ) ) ); ?></b><span><?php echo esc_html( bp_month_short( $d ) . ' ' . substr( $d, 0, 4 ) ); ?></span></div></div>
		<div class="bd">
			<h3><?php echo esc_html( get_the_title( $id ) ); ?></h3>
			<span class="muted small"><?php echo esc_html( $info ? implode( ' · ', $info ) : 'místo a tratě v propozicích' ); ?></span>
			<?php if ( $p = bp_meta( $id, 'poznamka' ) ) : ?><span class="alert small"><?php echo esc_html( $p ); ?></span><?php endif; ?>
			<span class="cd"><?php echo esc_html( bp_until( $d ) . ( $is_next ? ' · příští' : '' ) ); ?></span>
		</div>
	</a>
	<?php
}

/** Čipy výsledků (odkaz / PDF / XLS) a fotek pro řádek závodu. */
function bpt_result_chips( $id ) {
	foreach ( bp_results_links( $id ) as $l ) {
		printf( '<a class="chip%s" href="%s"%s>%s</a>', 'PDF' === $l['ext'] ? ' w' : '', esc_url( $l['url'] ), '↗' === $l['ext'] ? ' rel="noopener" target="_blank"' : '', esc_html( '↗' === $l['ext'] ? 'Výsledky ↗' : $l['ext'] ) );
	}
}

function bpt_photo_chip( $id ) {
	$n = bp_gallery_count( $id );
	if ( $n ) {
		printf( '<a class="chip" href="%s#fotky">Fotky (%d)</a>', esc_url( get_permalink( $id ) ), (int) $n );
	} elseif ( $u = bp_meta( $id, 'foto_odkaz' ) ) {
		printf( '<a class="chip" href="%s" rel="noopener" target="_blank">Fotky ↗</a>', esc_url( $u ) );
	}
}

/** Tabulka výsledků hledání (stejné HTML vykresluje i JS). */
function bpt_standings_table( $res, $q ) {
	if ( ! $res['rows'] ) {
		echo '<p class="muted">Nikoho takového jsme nenašli. Zkuste jen příjmení, bez diakritiky to funguje taky.</p>';
		return;
	}
	echo '<div class="tbl"><table><thead><tr>';
	foreach ( $res['headers'] as $h ) {
		echo '<th>' . esc_html( $h ) . '</th>';
	}
	echo '</tr></thead><tbody>';
	foreach ( $res['rows'] as $row ) {
		echo '<tr>';
		foreach ( $res['headers'] as $h ) {
			$v = $row[ $h ] ?? '';
			echo '<td' . ( is_numeric( str_replace( array( ',', '.' ), '', $v ) ) && '' !== $v ? ' class="n"' : '' ) . '>' . esc_html( $v ) . '</td>';
		}
		echo '</tr>';
	}
	echo '</tbody></table></div>';
	if ( $res['total'] > count( $res['rows'] ) ) {
		echo '<p class="muted small">Zobrazeno prvních ' . count( $res['rows'] ) . ' shod, upřesněte hledání.</p>';
	}
}
