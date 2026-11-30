<?php
/**
 * Úvod: karta příštího závodu (přepíná se sama podle data), nadcházející a proběhlé závody.
 */

get_header();
if ( ! bpt_plugin_ok() ) {
	get_footer();
	return;
}
$today = bp_today();
$next  = bp_next_race();
$year  = (int) wp_date( 'Y' );
$hero  = $next ? bp_hero_images( $next->ID ) : array();
if ( ! $hero ) {
	$hero = array( bpt_img( 'hero.jpg' ) );
}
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
			<?php if ( $p_year ) :
				$stav = bp_season_setting( $p_year, 'poradi_stav' );
				?>
				<div class="hcard"><h2><?php echo esc_html( false !== stripos( (string) $stav, 'konečn' ) ? 'Konečné pořadí ' . $p_year : 'Průběžné pořadí ' . $p_year ); ?></h2>
					<p><?php echo esc_html( $stav ? ucfirst( $stav ) . '.' : 'Najděte se podle jména.' ); ?></p>
					<div class="btns" style="margin-top:10px"><a class="btn pri" href="<?php echo esc_url( bp_url( 'poradi', $p_year ) ); ?>">Najít se</a></div></div>
			<?php endif; ?>
			<div class="hcard"><p><b>Termínovka v telefonu:</b> přidejte si kalendář závodů, změny se propíšou samy.</p>
				<div class="btns" style="margin-top:10px"><a class="btn sec" href="<?php echo esc_url( str_replace( array( 'https://', 'http://' ), 'webcal://', bp_url( 'ical' ) ) ); ?>">Přidat do kalendáře</a></div>
				<?php if ( count( $hero ) > 1 ) : ?><div class="dots" id="dots"></div><?php endif; ?>
			</div>
		</div>
	</div>
	<svg class="torn" viewBox="0 0 1200 34" preserveAspectRatio="none" aria-hidden="true"><path fill="currentColor" d="M0 18 40 10 75 22 120 8 160 20 210 12 250 26 300 6 345 19 390 11 440 24 480 9 530 21 575 13 620 25 665 7 710 20 760 12 800 23 850 8 895 19 940 10 985 24 1030 12 1075 21 1120 9 1160 20 1200 12V34H0Z"/></svg>
</div>

<?php
$upcoming = bp_get_races( array( 'from' => $today, 'limit' => 6 ) );
if ( $upcoming ) :
	$pdf = (int) bp_season_setting( bp_race_year( $upcoming[0]->ID ), 'terminovka_pdf', 0 );
	?>
<section class="wrap">
	<div class="head"><h2>Nadcházející závody</h2>
		<div class="chips">
			<?php if ( $pdf && ( $pu = wp_get_attachment_url( $pdf ) ) ) : ?><a class="chip g" href="<?php echo esc_url( $pu ); ?>">Termínovka PDF</a><?php endif; ?>
			<a class="chip g" href="<?php echo esc_url( bp_url( 'vysledky', bp_race_year( $upcoming[0]->ID ) ) ); ?>">Celá termínovka <?php echo (int) bp_race_year( $upcoming[0]->ID ); ?></a>
			<a class="chip g" href="<?php echo esc_url( bp_url( 'ical' ) ); ?>">iCal</a>
		</div>
	</div>
	<div class="tiles">
		<?php foreach ( $upcoming as $r ) {
			bpt_tile( $r, $next && $r->ID === $next->ID );
		} ?>
	</div>
</section>
<?php endif; ?>

<?php
$past = bp_get_races( array( 'year' => $year, 'before' => $today, 'order' => 'DESC', 'include_events' => false ) );
if ( $past ) : ?>
<section class="wrap"<?php echo $upcoming ? ' style="padding-top:0"' : ''; ?>>
	<div class="head"><h2>Proběhlo v sezóně <?php echo (int) $year; ?></h2><a class="chip g" href="<?php echo esc_url( bp_url( 'vysledky', $year ) ); ?>">Výsledky a fotky <?php echo (int) $year; ?></a></div>
	<ol class="cal">
		<?php foreach ( $past as $r ) : ?>
			<li>
				<span class="no"><?php echo (int) bp_race_number( $r->ID ) ?: '–'; ?></span>
				<span class="dt"><?php echo esc_html( bp_day_name( bp_race_date( $r->ID ) ) . ' ' . bp_fmt_date( bp_race_date( $r->ID ), false ) ); ?></span>
				<span class="nm"><a href="<?php echo esc_url( get_permalink( $r ) ); ?>"><?php echo esc_html( get_the_title( $r ) ); ?></a></span>
				<span class="st"><?php bpt_result_chips( $r->ID ); bpt_photo_chip( $r->ID ); ?></span>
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
		<div class="chips"><?php foreach ( bp_season_years() as $y ) : ?><a class="chip" href="<?php echo esc_url( bp_url( 'vysledky', $y ) ); ?>"><?php echo (int) $y; ?></a><?php endforeach; ?></div></div>
</div></section>
<?php
get_footer();
