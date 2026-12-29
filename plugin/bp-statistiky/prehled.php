<?php
/** Přehled v administraci: menu Návštěvnost a rámeček na nástěnce. */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', function () {
	add_menu_page( 'Návštěvnost', 'Návštěvnost', 'edit_others_posts', 'bps', 'bps_page', 'dashicons-chart-bar', 3 );
} );

add_action( 'wp_dashboard_setup', function () {
	if ( current_user_can( 'edit_others_posts' ) ) {
		wp_add_dashboard_widget( 'bps', 'Návštěvnost', function () {
			bps_styles();
			echo '<div class="bps">';
			bps_tiles();
			echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=bps' ) ) . '">Celý přehled</a></p></div>';
		} );
	}
} );

/** Datum před $n dny (0 = dnes) v časovém pásmu webu. */
function bps_day( $n = 0 ) {
	return ( new DateTimeImmutable( 'today', wp_timezone() ) )->modify( "-$n days" )->format( 'Y-m-d' );
}

function bps_num( $n ) {
	return number_format( (int) $n, 0, ',', "\u{00A0}" );
}

/** Součet za období: [uživatelé, návštěvy, zobrazení]. */
function bps_sum( $from, $to ) {
	global $wpdb;
	$r = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(uzivatele), SUM(navstevy), SUM(zobrazeni) FROM {$wpdb->prefix}bps_dny WHERE druh = 'celkem' AND den BETWEEN %s AND %s", $from, $to ), ARRAY_N ); // phpcs:ignore WordPress.DB
	return array_map( 'intval', $r ?: array( 0, 0, 0 ) );
}

/** Dlaždice Dnes / Včera / 7 dní / 30 dní. */
function bps_tiles() {
	echo '<div class="bps-tiles">';
	foreach ( array( 'Dnes' => array( 0, 0 ), 'Včera' => array( 1, 1 ), 'Posledních 7 dní' => array( 6, 0 ), 'Posledních 30 dní' => array( 29, 0 ) ) as $label => $r ) {
		$v = bps_sum( bps_day( $r[0] ), bps_day( $r[1] ) );
		echo '<div class="box"><h3>' . esc_html( $label ) . '</h3><p class="big">Uživatelé<b>' . esc_html( bps_num( $v[0] ) ) . '</b></p><p>Návštěvy <b>' . esc_html( bps_num( $v[1] ) ) . '</b></p><p>Zobrazení <b>' . esc_html( bps_num( $v[2] ) ) . '</b></p></div>';
	}
	echo '</div>';
}

/** Žebříček s proužky: řádky [HTML popisek, číslo]. */
function bps_bars( $rows, $total, $share = true ) {
	if ( ! $rows ) {
		echo '<p class="none">Za tohle období zatím nic.</p>';
		return;
	}
	$max = max( 1, max( array_column( $rows, 1 ) ) );
	echo '<ul class="rank">';
	foreach ( $rows as $r ) {
		echo '<li><div class="row"><span>' . $r[0] . '</span><b>' . esc_html( bps_num( $r[1] ) ) . '</b>' . ( $share ? '<small>' . esc_html( round( 100 * $r[1] / max( 1, $total ) ) ) . "\u{00A0}%</small>" : '' ) . '</div><div class="track"><i style="width:' . esc_attr( round( 100 * $r[1] / $max, 1 ) ) . '%"></i></div></li>'; // phpcs:ignore WordPress.Security.EscapeOutput -- popisek escapován při sestavení
	}
	echo '</ul>';
}

/** Tabulka: první sloupec hotové HTML, další čísla. */
function bps_table( $head, $rows, $cols = array( 'Uživatelé', 'Návštěvy', 'Zobrazení' ) ) {
	if ( ! $rows ) {
		echo '<p class="description">Za tohle období zatím nic.</p>';
		return;
	}
	echo '<table class="widefat striped"><thead><tr>';
	foreach ( $head as $h ) {
		echo '<th scope="col">' . esc_html( $h ) . '</th>';
	}
	foreach ( $cols as $h ) {
		echo '<th scope="col" class="n">' . esc_html( $h ) . '</th>';
	}
	echo '</tr></thead><tbody>';
	foreach ( $rows as $r ) {
		echo '<tr><td>' . $r[0] . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escapováno při sestavení
		foreach ( array_slice( $r, 1 ) as $v ) {
			echo '<td class="n">' . esc_html( bps_num( $v ) ) . '</td>';
		}
		echo '</tr>';
	}
	echo '</tbody></table>';
}

function bps_top( $kind, $from, $limit = 20 ) {
	global $wpdb;
	return $wpdb->get_results( $wpdb->prepare( "SELECT nazev, MAX(titulek) AS titulek, SUM(uzivatele) AS u, SUM(navstevy) AS n, SUM(zobrazeni) AS z FROM {$wpdb->prefix}bps_dny WHERE druh = %s AND den >= %s GROUP BY klic, nazev ORDER BY z DESC, u DESC LIMIT %d", $kind, $from, $limit ) ); // phpcs:ignore WordPress.DB
}

function bps_page() {
	global $wpdb;
	$days = isset( $_GET['dni'] ) ? absint( $_GET['dni'] ) : 30; // phpcs:ignore WordPress.Security.NonceVerification
	$days = in_array( $days, array( 7, 30, 90, 365 ), true ) ? $days : 30;
	$from = bps_day( $days - 1 );
	$now  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}bps_lide WHERE druh = 'clovek' AND naposledy >= %d", time() - BPS_VISIT_GAP ) ); // phpcs:ignore WordPress.DB
	$first = $wpdb->get_var( "SELECT MIN(den) FROM {$wpdb->prefix}bps_dny" ); // phpcs:ignore WordPress.DB

	bps_styles();
	echo '<div class="wrap bps"><h1>Návštěvnost</h1>';
	echo '<p>Uživatelé za posledních 30 minut: <strong>' . esc_html( bps_num( $now ) ) . '</strong>. ';
	echo $first ? 'Měří se od ' . esc_html( wp_date( 'j. n. Y', strtotime( $first . ' 12:00 UTC' ) ) ) . '.' : 'Zatím nikdo nepřišel, první čísla se ukážou po první návštěvě.';
	echo '</p>';
	bps_tiles();

	echo '<h2 class="nav-tab-wrapper">';
	foreach ( array( 7 => '7 dní', 30 => '30 dní', 90 => '90 dní', 365 => 'Rok' ) as $d => $l ) {
		printf( '<a class="nav-tab%s" href="%s">%s</a>', $d === $days ? ' nav-tab-active' : '', esc_url( admin_url( 'admin.php?page=bps&dni=' . $d ) ), esc_html( $l ) );
	}
	echo '</h2>';

	$data = $wpdb->get_results( $wpdb->prepare( "SELECT den, uzivatele, navstevy, zobrazeni FROM {$wpdb->prefix}bps_dny WHERE druh = 'celkem' AND den >= %s", $from ), OBJECT_K ); // phpcs:ignore WordPress.DB
	bps_chart( $data, $days );

	$pages = array();
	foreach ( bps_top( 'stranka', $from, 12 ) as $r ) {
		$name    = preg_replace( '/ [–|-] ' . preg_quote( get_bloginfo( 'name' ), '/' ) . '$/u', '', $r->titulek );
		$pages[] = array( '<a href="' . esc_url( bps_page_url( $r->nazev ) ) . '" title="' . esc_attr( $r->nazev ) . '">' . esc_html( $name ?: $r->nazev ) . '</a>', (int) $r->z );
	}
	$groups  = array( 'Vyhledávače' => 0, 'Sociální sítě' => 0, 'Odkazující weby' => 0, 'Přímo' => 0 );
	$sources = array();
	foreach ( bps_top( 'zdroj', $from, 1000 ) as $r ) {
		$groups[ $r->titulek ] = ( $groups[ $r->titulek ] ?? 0 ) + (int) $r->n;
		if ( 'Přímo' !== $r->titulek ) {
			$sources[] = array( esc_html( $r->nazev ), (int) $r->n );
		}
	}
	$total      = array_sum( $groups );
	$group_rows = array();
	foreach ( $groups as $g => $v ) {
		$group_rows[] = array( esc_html( $g ), $v );
	}
	usort( $sources, function ( $a, $b ) {
		return $b[1] <=> $a[1];
	} );
	$devices = array();
	foreach ( bps_top( 'zarizeni', $from ) as $r ) {
		$devices[] = array( esc_html( $r->nazev ), (int) $r->n );
	}
	echo '<div class="bps-two"><div><div class="box"><h3>Odkud lidé přicházejí</h3><p class="sub">návštěvy</p>';
	bps_bars( $total ? $group_rows : array(), $total );
	echo '</div><div class="box"><h3>Mobil, nebo počítač</h3><p class="sub">návštěvy</p>';
	bps_bars( $devices, $total );
	echo '</div></div><div><div class="box"><h3>Konkrétní weby a sítě</h3><p class="sub">návštěvy</p>';
	bps_bars( array_slice( $sources, 0, 10 ), $total );
	echo '</div><div class="box"><h3>Nejčtenější stránky</h3><p class="sub">zobrazení</p>';
	bps_bars( $pages, 0, false );
	echo '</div></div></div>';

	$rows = array();
	for ( $i = 0; $i < $days; $i++ ) {
		$d = bps_day( $i );
		if ( isset( $data[ $d ] ) ) {
			$rows[] = array( esc_html( bps_label( $d ) ), $data[ $d ]->uzivatele, $data[ $d ]->navstevy, $data[ $d ]->zobrazeni );
		}
	}
	echo '<details><summary>Čísla po dnech</summary>';
	bps_table( array( 'Den' ), $rows );
	echo '</details>';

	echo '<h2>Co čísla znamenají</h2><ul class="ul-disc">';
	echo '<li><strong>Uživatelé:</strong> různí lidé za den (přesněji různé prohlížeče). Za delší období je to součet dnů: kdo přijde v pondělí i v úterý, počítá se dvakrát.</li>';
	echo '<li><strong>Návštěvy:</strong> příchody na web. Když se člověk vrátí po víc než 30 minutách, je to nová návštěva.</li>';
	echo '<li><strong>Zobrazení:</strong> kolik stránek si lidé otevřeli.</li>';
	echo '<li>Nepočítají se známí roboti ani prohlížeče, ve kterých se někdo přihlásil do administrace. Čísla proto budou výrazně nižší než ve statistice hostingu.</li>';
	echo '<li>Návštěvníci nedostávají žádné cookies a jejich IP adresa se neukládá.</li></ul></div>';
}

/** Adresa stránky z uložené cesty (funguje i pro web v podsložce). */
function bps_page_url( $path ) {
	$u = wp_parse_url( home_url() );
	return $u['scheme'] . '://' . $u['host'] . ( isset( $u['port'] ) ? ':' . $u['port'] : '' ) . $path;
}

function bps_label( $day ) {
	return wp_date( 'D j. n. Y', strtotime( $day . ' 12:00 UTC' ) );
}

/** Sloupcový graf uživatelů po dnech (rok po týdnech). */
function bps_chart( $data, $days ) {
	$step = 365 === $days ? 7 : 1;
	$bars = array();
	for ( $i = $days - 1; $i >= 0; $i -= $step ) {
		$b = array( 'od' => bps_day( $i ), 'do' => bps_day( max( 0, $i - $step + 1 ) ), 'v' => array( 0, 0, 0 ) );
		for ( $j = $i; $j > $i - $step && $j >= 0; $j-- ) {
			$r = $data[ bps_day( $j ) ] ?? null;
			if ( $r ) {
				$b['v'][0] += $r->uzivatele;
				$b['v'][1] += $r->navstevy;
				$b['v'][2] += $r->zobrazeni;
			}
		}
		$bars[] = $b;
	}
	$max = max( 1, max( array_map( function ( $b ) {
		return $b['v'][0];
	}, $bars ) ) );
	// Hezké zaokrouhlení osy nahoru, tak, aby šla osa půlit.
	$pow = 10 ** floor( log10( $max ) );
	foreach ( array( 1, 2, 4, 6, 8, 10 ) as $m ) {
		if ( $m * $pow >= $max ) {
			$top = max( 2, (int) ( $m * $pow ) );
			break;
		}
	}
	$n     = count( $bars );
	$every = max( 1, (int) ceil( $n / 8 ) );
	echo '<div class="bps-chart box"><h3>' . ( 7 === $step ? 'Uživatelé po týdnech' : 'Uživatelé po dnech' ) . '</h3><div class="plot">';
	foreach ( array( $top, $top / 2, 0 ) as $v ) {
		echo '<div class="grid" style="bottom:' . esc_attr( 100 * $v / $top ) . '%"><span>' . esc_html( bps_num( $v ) ) . '</span></div>';
	}
	echo '<div class="bars">';
	foreach ( $bars as $i => $b ) {
		$when = $b['od'] === $b['do'] ? bps_label( $b['od'] ) : bps_label( $b['od'] ) . ' až ' . bps_label( $b['do'] );
		$tip  = $when . "\nUživatelé: " . bps_num( $b['v'][0] ) . "\nNávštěvy: " . bps_num( $b['v'][1] ) . "\nZobrazení: " . bps_num( $b['v'][2] );
		$side = $i < $n / 2 ? 'l' : 'r';
		echo '<div class="col" tabindex="0" role="img" aria-label="' . esc_attr( str_replace( "\n", ', ', $tip ) ) . '"><i style="height:' . esc_attr( round( 100 * $b['v'][0] / $top, 2 ) ) . '%"></i><span class="tip ' . esc_attr( $side ) . '">' . esc_html( $tip ) . '</span>';
		if ( 0 === ( $n - 1 - $i ) % $every ) {
			echo '<em>' . esc_html( wp_date( 'j. n.', strtotime( $b['do'] . ' 12:00 UTC' ) ) ) . '</em>';
		}
		echo '</div>';
	}
	echo '</div></div></div>';
}

function bps_styles() {
	?>
<style>
.bps{--g:#1f7a3e;max-width:1080px}
.bps .box{background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:16px 18px;box-sizing:border-box;min-width:0}
.bps .box h3{margin:0;font-size:14px;line-height:1.4}
.bps .sub,.bps .none{margin:0;color:#646970}
.bps-tiles{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:16px;margin:16px 0}
.bps-tiles p{margin:4px 0 0;color:#50575e;display:flex;justify-content:space-between}
.bps-tiles p b{color:#1d2327}
.bps-tiles .big{display:block;margin:8px 0 10px}
.bps-tiles .big b{display:block;margin-top:2px;font-size:32px;line-height:1.1;color:#0f3d26}
#bps .bps-tiles{gap:10px;grid-template-columns:repeat(2,minmax(0,1fr));margin:0}
#bps .box{padding:12px}
.bps .nav-tab-wrapper{margin:24px 0 16px}
.bps-two{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;margin:16px 0;align-items:start}
.bps-two .box+.box{margin-top:16px}
.bps .rank{margin:12px 0 0}
.bps .rank li{margin:0 0 10px}
.bps .rank .row{display:flex;gap:10px;align-items:baseline}
.bps .rank .row span{flex:1;min-width:0;overflow-wrap:anywhere}
.bps .rank small{width:40px;text-align:right;color:#646970;font-size:12px}
.bps .rank a{text-decoration:none}
.bps .track{height:6px;border-radius:3px;background:#e8f0ea;margin-top:4px;overflow:hidden}
.bps .track i{display:block;height:100%;background:var(--g);border-radius:3px}
.bps .n{text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap}
.bps details{margin:16px 0}
.bps summary{cursor:pointer;font-weight:600;margin-bottom:8px}
.bps-chart.box{padding-bottom:40px}
.bps-chart .plot{position:relative;height:200px;margin:18px 0 0 40px}
.bps-chart .grid{position:absolute;left:0;right:0;border-top:1px solid #e4e4e7}
.bps-chart .grid span{position:absolute;right:100%;margin-right:8px;transform:translateY(-50%);font-size:12px;color:#646970}
.bps-chart .bars{position:absolute;inset:0;display:flex}
.bps-chart .col{position:relative;flex:1 1 0;min-width:0;display:flex;align-items:flex-end;justify-content:center;outline-offset:-1px}
.bps-chart .col i{display:block;width:calc(100% - 2px);max-width:24px;background:var(--g);border-radius:4px 4px 0 0}
.bps-chart .col:hover,.bps-chart .col:focus{background:rgba(31,122,62,.1)}
.bps-chart .col em{position:absolute;top:100%;margin-top:6px;font-size:12px;font-style:normal;color:#646970;white-space:nowrap}
.bps-chart .tip{display:none;position:absolute;bottom:60%;z-index:5;background:#1d2327;color:#fff;padding:8px 10px;border-radius:4px;font-size:12px;line-height:1.5;white-space:pre;pointer-events:none}
.bps-chart .tip.l{left:100%}
.bps-chart .tip.r{right:100%}
.bps-chart .col:hover .tip,.bps-chart .col:focus .tip{display:block}
@media(max-width:782px){.bps-tiles{grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.bps .box{padding:12px}.bps-chart .col:nth-last-child(even) em{display:none}.bps-two{grid-template-columns:minmax(0,1fr)}}
</style>
	<?php
}
