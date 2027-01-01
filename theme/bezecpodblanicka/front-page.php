<?php
/**
 * Úvod: příští závod, poslední výsledky, krátká termínovka, hledání v pořadí, jak seriál funguje.
 *
 * Řídí se sezónou, ne kalendářním rokem: výsledky a pořadí jsou z ročníku posledního
 * proběhlého závodu, dokud se nový ročník nerozběhne.
 */

get_header();
if ( ! bpt_plugin_ok() ) {
	get_footer();
	return;
}
$today = bp_today();
$next  = bp_next_race();
// Dnešní závod, který už má výsledky, patří mezi proběhlé (Leoš 1. 1. 2027).
$done_today = ( $next && bp_race_date( $next->ID ) === $today && bp_results_links( $next->ID ) ) ? $next : null;
if ( $done_today ) {
	$after = bp_get_races( array( 'from' => $today, 'limit' => 1, 'exclude' => array( $done_today->ID ) ) );
	$next  = $after ? $after[0] : null;
}
$year  = (int) wp_date( 'Y' );
$hero  = $next ? bp_hero_images( $next->ID ) : array();
if ( ! $hero ) {
	$hero = array( bpt_img( 'hero.jpg' ) );
}
// Poslední proběhlé závody (bez vyhodnocení) a jejich ročník = sezóna pro výsledky.
$last   = bp_get_races( array( 'before' => $today, 'order' => 'DESC', 'include_events' => false, 'limit' => $done_today ? 2 : 3 ) );
if ( $done_today ) {
	array_unshift( $last, $done_today );
}
$season = $last ? bp_race_year( $last[0]->ID ) : $year;
// Pořadí: nejnovější ročník, který má načtený soubor.
$p_year = 0;
foreach ( bp_season_years() as $y ) {
	if ( bp_standings_count( $y ) || bp_standings_downloads( $y ) ) {
		$p_year = $y;
		break;
	}
}
?>
<div class="hero">
	<div class="slides" id="slides">
		<?php foreach ( $hero as $i => $u ) : ?>
			<div<?php echo 0 === $i ? ' class="on"' : ''; ?> style="background-image:url('<?php echo esc_url( $u ); ?>')"></div>
		<?php endforeach; ?>
	</div>
	<div class="wrap">
		<article class="bib">
			<?php if ( $next ) :
				$id   = $next->ID;
				$d    = bp_race_date( $id );
				$ry   = bp_race_year( $id );
				$num  = bp_race_number( $id );
				if ( bp_is_event( $id ) ) {
					$ord = 'Konec sezóny ' . ( $ry > $year ? $year : $ry );
				} elseif ( 1 === $num && $ry > $year ) {
					$ord = '1. závod ročníku ' . $ry;
				} else {
					$ord = 'Příští závod' . ( $num ? ' · ' . $num . '. z ' . bp_count_races( $ry ) : '' );
				}
				if ( ! bp_meta( $id, 'bodovany', '1' ) && ! bp_is_event( $id ) ) {
					$ord .= ' · nebodovaný';
				}
				$prev = bp_previous_edition( $id );
				$reg  = bp_registration( $id );
				?>
				<div class="eyebrow"><?php echo esc_html( $ord ); ?></div>
				<h1><a href="<?php echo esc_url( get_permalink( $id ) ); ?>"><?php echo esc_html( get_the_title( $id ) ); ?></a></h1>
				<div class="facts">
					<span><b><?php echo esc_html( bp_race_when( $id ) ); ?></b></span>
					<?php if ( $m = bp_meta( $id, 'misto' ) ) : ?><span><?php echo esc_html( $m ); ?></span><?php endif; ?>
					<?php if ( $t = bp_meta( $id, 'trate' ) ) : ?><span><?php echo esc_html( str_replace( "\n", ', ', $t ) ); ?></span><?php endif; ?>
				</div>
				<?php if ( $p = bp_meta( $id, 'poznamka' ) ) : ?><div class="alert"><?php echo esc_html( $p ); ?></div><br><?php endif; ?>
				<div class="count"><?php echo esc_html( bp_until( $d ) ); ?></div>
				<div class="btns">
					<?php if ( bp_is_event( $id ) ) : ?>
						<a class="btn dk" href="<?php echo esc_url( get_permalink( $id ) ); ?>">Podrobnosti</a>
						<?php if ( $p_year ) : ?><a class="btn sec" href="<?php echo esc_url( bp_url( 'poradi', $p_year ) ); ?>">Pořadí <?php echo (int) $p_year; ?></a><?php endif; ?>
					<?php else : ?>
						<?php if ( $u = bp_propozice_url( $id ) ) : ?><a class="btn dk" href="<?php echo esc_url( $u ); ?>">Propozice</a><?php else : ?><a class="btn dk" href="<?php echo esc_url( get_permalink( $id ) ); ?>">Podrobnosti</a><?php endif; ?>
						<?php if ( $reg && $reg[0]['url'] && 'Online' === $reg[0]['label'] ) : ?><a class="btn sec" href="<?php echo esc_url( $reg[0]['url'] ); ?>" rel="noopener">Registrace ↗</a><?php endif; ?>
					<?php endif; ?>
					<?php if ( $prev && bp_gallery_count( $prev->ID ) ) : ?><a class="btn sec" href="<?php echo esc_url( get_permalink( $prev->ID ) ); ?>#fotky">Fotky z loňska</a><?php endif; ?>
				</div>
			<?php else : ?>
				<div class="eyebrow">Termínovka</div>
				<h1>Další ročník se připravuje</h1>
				<p>Termíny závodů zveřejníme, jakmile je pořadatelé potvrdí.</p>
			<?php endif; ?>
		</article>
		<div class="heroside">
			<?php
			$soon = $next ? bp_get_races( array( 'from' => $today, 'limit' => 2, 'exclude' => array( $next->ID ) ) ) : array();
			if ( $soon ) :
				?>
				<div class="hcard soon"><h2>Další závody</h2>
					<ul>
					<?php foreach ( $soon as $r ) :
						$sd = bp_race_date( $r->ID );
						$sn = bp_race_number( $r->ID );
						?>
						<li><a href="<?php echo esc_url( get_permalink( $r ) ); ?>">
							<span class="sd"><b><?php echo esc_html( wp_date( 'j', strtotime( $sd ) ) ); ?></b><?php echo esc_html( bp_month_short( $sd ) ); ?></span>
							<span class="st"><b><?php echo esc_html( get_the_title( $r ) ); ?></b><small><?php echo esc_html( ( $sn ? $sn . '. závod · ' : '' ) . ( $sn ? mb_strtolower( mb_substr( bp_until( $sd ), 0, 1 ) ) . mb_substr( bp_until( $sd ), 1 ) : bp_until( $sd ) ) ); ?></small></span>
						</a></li>
					<?php endforeach; ?>
					</ul>
				</div>
			<?php endif; ?>
			<?php if ( $p_year ) :
				$stav    = (string) bp_season_setting( $p_year, 'poradi_stav' );
				$konecne = false !== stripos( $stav, 'konečn' );
				$can     = bp_standings_count( $p_year ) > 0;
				?>
				<div class="hcard"><h2><?php echo esc_html( ( $konecne ? 'Konečné pořadí ' : 'Průběžné pořadí ' ) . $p_year ); ?></h2>
					<?php if ( $stav && ! $konecne ) : ?><p><?php echo esc_html( ucfirst( $stav ) . '.' ); ?></p><?php endif; ?>
					<?php if ( $can ) : ?>
						<form class="hsearch" method="get" action="<?php echo esc_url( bp_url( 'poradi', $p_year ) ); ?>" role="search">
							<label class="screen-reader-text" for="hfind">Jméno běžce</label>
							<input type="search" id="hfind" name="hledat" placeholder="Najděte se podle jména" minlength="2" required>
							<button class="btn pri" type="submit">Najít</button>
						</form>
					<?php else : ?>
						<div class="btns" style="margin-top:10px"><a class="btn pri" href="<?php echo esc_url( bp_url( 'poradi', $p_year ) ); ?>">Pořadí ke stažení</a></div>
					<?php endif; ?>
				</div>
			<?php endif; ?>
			<?php if ( count( $hero ) > 1 ) : ?><div class="dots" id="dots"></div><?php endif; ?>
		</div>
	</div>
	<svg class="torn" viewBox="0 0 1200 34" preserveAspectRatio="none" aria-hidden="true"><path fill="currentColor" d="M0 18 40 10 75 22 120 8 160 20 210 12 250 26 300 6 345 19 390 11 440 24 480 9 530 21 575 13 620 25 665 7 710 20 760 12 800 23 850 8 895 19 940 10 985 24 1030 12 1075 21 1120 9 1160 20 1200 12V34H0Z"/></svg>
</div>

<?php if ( $last ) : ?>
<section class="wrap">
	<div class="head"><h2>Poslední výsledky</h2><a class="chip g" href="<?php echo esc_url( bp_url( 'vysledky', $season ) ); ?>">Všechny výsledky a fotky <?php echo (int) $season; ?></a></div>
	<?php
	// Po ročnících, aby se letošní a loňské výsledky nepletly (Leoš 1. 1. 2027).
	$by_year = array();
	foreach ( $last as $r ) {
		$by_year[ bp_race_year( $r->ID ) ][] = $r;
	}
	foreach ( $by_year as $y => $races ) :
		if ( count( $by_year ) > 1 ) :
			?>
			<div class="head yr"><h3><?php echo (int) $y; ?></h3><?php if ( (int) $y !== (int) $season ) : ?><a class="chip g" href="<?php echo esc_url( bp_url( 'vysledky', $y ) ); ?>">Všechny výsledky a fotky <?php echo (int) $y; ?></a><?php endif; ?></div>
		<?php endif; ?>
		<div class="tiles">
			<?php foreach ( $races as $r ) {
				bpt_result_tile( $r );
			} ?>
		</div>
	<?php endforeach; ?>
</section>
<?php endif; ?>

<?php
$upcoming = bp_get_races( array( 'from' => $today, 'limit' => 6, 'exclude' => array_filter( array( $next ? $next->ID : 0, $done_today ? $done_today->ID : 0 ) ) ) );
if ( $upcoming ) :
	$u_year = bp_race_year( $upcoming[0]->ID );
	$pdf    = (int) bp_season_setting( $u_year, 'terminovka_pdf', 0 );
	?>
<section class="wrap"<?php echo $last ? ' style="padding-top:0"' : ''; ?>>
	<div class="head"><h2>Termínovka</h2>
		<div class="chips">
			<a class="chip g" href="<?php echo esc_url( bp_url( 'vysledky', $u_year ) ); ?>">Celá termínovka <?php echo (int) $u_year; ?></a>
			<?php if ( $pdf && ( $pu = wp_get_attachment_url( $pdf ) ) ) : ?><a class="chip g" href="<?php echo esc_url( $pu ); ?>">PDF</a><?php endif; ?>
			<a class="chip g" href="<?php echo esc_url( str_replace( array( 'https://', 'http://' ), 'webcal://', bp_url( 'ical' ) ) ); ?>" title="Kalendář závodů do telefonu, změny se propíšou samy">Přidat do kalendáře</a>
		</div>
	</div>
	<ol class="cal">
		<?php foreach ( $upcoming as $r ) :
			$d = bp_race_date( $r->ID );
			$m = bp_meta( $r->ID, 'misto' );
			?>
			<li>
				<span class="no"><?php echo (int) bp_race_number( $r->ID ) ?: '★'; ?></span>
				<span class="dt"><?php echo esc_html( bp_day_name( $d ) . ' ' . bp_fmt_date( $d, bp_race_year( $r->ID ) !== $year ) ); ?></span>
				<span class="nm"><a href="<?php echo esc_url( get_permalink( $r ) ); ?>"><?php echo esc_html( get_the_title( $r ) ); ?></a><?php if ( $m ) : ?> <span class="muted small">· <?php echo esc_html( bpt_short_place( $m ) ); ?></span><?php endif; ?><?php if ( $p = bp_meta( $r->ID, 'poznamka' ) ) : ?> <span class="alert small"><?php echo esc_html( $p ); ?></span><?php endif; ?></span>
				<span class="st"><span class="muted small"><?php echo esc_html( bp_until( $d ) ); ?></span></span>
			</li>
		<?php endforeach; ?>
	</ol>
</section>
<?php endif; ?>

<section class="band"><div class="wrap two">
	<div><h2 style="font-size:40px">Jak seriál funguje</h2>
		<p><?php echo esc_html( bp_setting( 'bp_about' ) ); ?></p>
		<a class="btn pri" href="<?php echo esc_url( bp_url( 'pravidla' ) ); ?>">Pravidla</a></div>
	<div class="panel"><h3 style="font-size:24px;margin-bottom:8px">Výsledky a fotky od roku <?php echo esc_html( bp_setting( 'bp_since' ) ); ?></h3>
		<p class="muted" style="margin:0 0 12px">Každý závod každého ročníku má na jednom místě výsledky i fotogalerii.</p>
		<div class="chips"><?php foreach ( bp_season_years() as $y ) : if ( $y > $season ) { continue; } ?><a class="chip" href="<?php echo esc_url( bp_url( 'vysledky', $y ) ); ?>"><?php echo (int) $y; ?></a><?php endforeach; ?></div></div>
</div></section>
<?php
get_footer();
