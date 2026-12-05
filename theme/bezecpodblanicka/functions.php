<?php
/**
 * Téma Běžec Podblanicka. Obsah (závody, ročníky, pořadí) řeší plugin bp-serial,
 * téma jen vykresluje stránky podle schváleného náhledu.
 */

defined( 'ABSPATH' ) || exit;

define( 'BPT_VERSION', '1.2.0' );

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
	$cur      = bp_current_year();
	$on_year  = is_singular( 'bp_rocnik' ) ? (int) get_post_field( 'post_name', get_queried_object_id() ) : 0;
	$terminy  = is_singular( 'bp_rocnik' ) && 'vysledky' === bp_current_view() && $on_year === $cur && bpt_season_has_future( $cur );
	$items = array(
		array( 'Termínovka', bpt_season_has_future( $cur ) ? bp_url( 'vysledky', $cur ) : home_url( '/' ), $terminy || is_singular( 'bp_zavod' ) && ! bp_is_past( get_queried_object_id() ) ),
		array( 'Pořadí', bp_url( 'poradi' ), is_singular( 'bp_rocnik' ) && 'poradi' === bp_current_view() ),
		array( 'Výsledky a foto', bp_url( 'vysledky' ), ( is_singular( 'bp_rocnik' ) && 'vysledky' === bp_current_view() && ! $terminy ) || ( is_singular( 'bp_zavod' ) && bp_is_past( get_queried_object_id() ) ) ),
		array( 'Pravidla', bp_url( 'pravidla' ), is_singular( 'bp_rocnik' ) && 'pravidla' === bp_current_view() ),
		array( 'Kontakt', bp_url( 'kontakt' ), is_page( 'kontakt' ) ),
	);
	echo '<ul>';
	foreach ( $items as $i ) {
		printf( '<li><a href="%s"%s>%s</a></li>', esc_url( $i[1] ), $i[2] ? ' aria-current="page"' : '', esc_html( $i[0] ) );
	}
	echo '</ul>';
}

/** Má ročník ještě nějaký závod před sebou? (Pak je jeho stránka hlavně termínovka.) */
function bpt_season_has_future( $year ) {
	return (bool) bp_get_races( array( 'year' => $year, 'from' => bp_today(), 'limit' => 1 ) );
}

/** Titulek stránek ročníku. */
add_filter( 'document_title_parts', function ( $parts ) {
	if ( bpt_plugin_ok() && is_singular( 'bp_rocnik' ) ) {
		$names          = array( 'vysledky' => bpt_season_has_future( (int) get_the_title() ) ? 'Termínovka a výsledky' : 'Výsledky a fotky', 'poradi' => 'Průběžné pořadí', 'pravidla' => 'Pravidla' );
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

/** Čipy výsledků pro řádek závodu: vždy „Výsledky“, formát souboru jen jako drobný doplněk. */
function bpt_result_chips( $id ) {
	foreach ( bp_results_links( $id ) as $l ) {
		$web = '↗' === $l['ext'];
		printf(
			'<a class="chip" href="%s"%s>Výsledky%s</a>',
			esc_url( $l['url'] ),
			$web ? ' rel="noopener" target="_blank"' : '',
			$web ? ' ↗' : ' <small>' . esc_html( $l['ext'] ) . '</small>'
		);
	}
}

/** Místo zkrácené pro seznam: bez odkazů a dlouhých upřesnění v závorkách. */
function bpt_short_place( $m ) {
	$m = preg_replace( '#\s*[-–,]?\s*https?://\S+#u', '', (string) $m );
	$m = preg_replace( '/\s*\(.*?\)/u', '', $m );
	$m = trim( $m, " \t\n-–," );
	if ( mb_strlen( $m ) > 48 ) {
		$m = mb_substr( $m, 0, strrpos( mb_substr( $m, 0, 48 ), ',' ) ?: 46 ) . '…';
	}
	return $m;
}

/** Karta proběhlého závodu na úvodu: fotka, datum, název, výsledky a fotky. */
function bpt_result_tile( $race ) {
	$id  = $race->ID;
	$d   = bp_race_date( $id );
	$ph  = bp_gallery_ids( $id, 1 );
	$img = $ph ? wp_get_attachment_image_url( $ph[0], 'bp-tile' ) : ( has_post_thumbnail( $id ) ? get_the_post_thumbnail_url( $id, 'bp-tile' ) : '' );
	$url = get_permalink( $id );
	?>
	<div class="tile rt">
		<a class="img" href="<?php echo esc_url( $url ); ?>" style="background-image:url('<?php echo esc_url( $img ?: bpt_img( 'hero.jpg' ) ); ?>')" tabindex="-1" aria-hidden="true"><div class="date"><b><?php echo esc_html( gmdate( 'j', strtotime( $d ) ) ); ?></b><span><?php echo esc_html( bp_month_short( $d ) . ' ' . substr( $d, 0, 4 ) ); ?></span></div></a>
		<div class="bd">
			<h3><a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( get_the_title( $id ) ); ?></a></h3>
			<div class="chips"><?php
			if ( bp_results_links( $id ) ) {
				bpt_result_chips( $id );
			} else {
				echo '<span class="muted small">Výsledky doplníme</span>';
			}
			bpt_photo_chip( $id );
			?></div>
		</div>
	</div>
	<?php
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
		echo '<p class="muted">Nikoho takového jsme nenašli. Zkuste zadat jen příjmení, diakritiku psát nemusíte.</p>';
		return;
	}
	echo '<div class="tbl stack"><table><thead><tr>';
	foreach ( $res['headers'] as $h ) {
		echo '<th>' . esc_html( $h ) . '</th>';
	}
	echo '</tr></thead><tbody>';
	foreach ( $res['rows'] as $row ) {
		echo '<tr>';
		foreach ( $res['headers'] as $h ) {
			$v = $row[ $h ] ?? '';
			echo '<td data-l="' . esc_attr( $h ) . '"' . ( is_numeric( str_replace( array( ',', '.' ), '', $v ) ) && '' !== $v ? ' class="n"' : '' ) . '>' . esc_html( $v ) . '</td>';
		}
		echo '</tr>';
	}
	echo '</tbody></table></div>';
	if ( $res['total'] > count( $res['rows'] ) ) {
		echo '<p class="muted small">Zobrazeno prvních ' . count( $res['rows'] ) . ' shod. Upřesněte hledání.</p>';
	}
}

/**
 * Česká typografie v textu stránky: nezlomitelná mezera za jednopísmennými
 * předložkami a spojkami (v, k, s, z, o, u, a, i), v datech („1. 1. 2027“)
 * a mezi číslem a jednotkou („10 km“); spojovník s mezerami se mění na pomlčku. Mění jen text mezi značkami, ne atributy,
 * skripty ani styly. Běží uvnitř cache stránek, takže se počítá jen jednou.
 */
function bpt_cz_typo( $html ) {
	$parts = preg_split( '#(<script\b.*?</script>|<style\b.*?</style>|<textarea\b.*?</textarea>|<pre\b.*?</pre>|<[^>]+>)#is', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
	foreach ( $parts as $i => $p ) {
		if ( '' === $p || '<' === $p[0] ) {
			continue;
		}
		$p = preg_replace( '/(?<=^|[\s(„>])([vkszouaiVKSZOUAI]) (?=\S)/u', '$1&nbsp;', $p );
		$p = str_replace( ' - ', '&nbsp;– ', $p );
		$p = preg_replace( '/(?<=\d\.) (?=\d)/u', '&nbsp;', $p );
		$p = preg_replace( '/(?<=\d) (?=(km|m|let|Kč|min|h|%|x)\b)/u', '&nbsp;', $p );
		$parts[ $i ] = $p;
	}
	return implode( '', $parts );
}
add_action( 'template_redirect', function () {
	if ( is_feed() || is_admin() ) {
		return;
	}
	ob_start( 'bpt_cz_typo' );
}, 20 );
