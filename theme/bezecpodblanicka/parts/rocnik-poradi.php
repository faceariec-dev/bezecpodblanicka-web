<?php
/**
 * Průběžné pořadí: celé se nevypisuje (cca 3000 lidí). Hledání podle jména + stažení souboru.
 */
$year  = (int) $args['year'];
$q     = isset( $_GET['hledat'] ) ? sanitize_text_field( wp_unslash( $_GET['hledat'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
$total = bp_standings_count( $year );
$dl    = bp_standings_downloads( $year );
$stav  = bp_season_setting( $year, 'poradi_stav' );
$res   = $q ? bp_standings_search( $year, $q ) : null;
$years = array_values( array_filter( bp_season_years(), function ( $y ) {
	return bp_standings_count( $y ) || bp_standings_downloads( $y );
} ) );
if ( ! in_array( $year, $years, true ) ) {
	$years[] = $year;
	rsort( $years );
}
?>
<section class="wrap">
	<div class="head"><h1>Pořadí <?php echo (int) $year; ?></h1>
		<div class="chips"><?php foreach ( $dl as $f ) : ?><a class="chip g" href="<?php echo esc_url( $f['url'] ); ?>" download><?php echo esc_html( $f['label'] . ' (' . $f['ext'] . ')' ); ?></a><?php endforeach; ?></div>
	</div>
	<?php if ( count( $years ) > 1 ) {
		get_template_part( 'parts/years', null, array( 'view' => 'poradi', 'year' => $year, 'years' => $years ) );
	} ?>
	<div class="panel" style="display:grid;gap:12px;margin-top:12px">
		<?php if ( $total ) : ?>
			<p class="muted small" style="margin:0"><?php echo esc_html( ( $stav ? ucfirst( $stav ) . '. ' : '' ) . 'V pořadí je ' . number_format_i18n( $total ) . ' ' . bp_plural( $total, 'běžec', 'běžci', 'běžců' ) . '. Najděte se podle jména, celé pořadí si můžete stáhnout.' ); ?></p>
			<form class="search" method="get" action="<?php echo esc_url( bp_url( 'poradi', $year ) ); ?>" role="search" data-standings="<?php echo (int) $year; ?>">
				<label for="find">Najít běžce<input type="search" id="find" name="hledat" value="<?php echo esc_attr( $q ); ?>" placeholder="Příjmení, jméno nebo oddíl" autocomplete="off" minlength="2"></label>
				<button class="btn dk" type="submit">Hledat</button>
			</form>
			<div id="results" aria-live="polite">
				<?php if ( $res ) {
					bpt_standings_table( $res, $q );
				} ?>
			</div>
		<?php elseif ( $dl ) : ?>
			<p style="margin:0"><?php echo esc_html( $stav ? ucfirst( $stav ) . '. ' : '' ); ?>Pořadí tohoto ročníku je ke stažení jako soubor (odkaz nahoře).</p>
		<?php else : ?>
			<p style="margin:0" class="muted">Pořadí ročníku <?php echo (int) $year; ?> zatím není k dispozici. Objeví se po prvních závodech.</p>
		<?php endif; ?>
	</div>
	<p class="muted small">Chyba v pořadí? Napište nám přes <a href="<?php echo esc_url( bp_url( 'kontakt' ) ); ?>">kontakt</a>. Pravidla bodování najdete v <a href="<?php echo esc_url( bp_url( 'pravidla', $year ) ); ?>">Pravidlech <?php echo (int) $year; ?></a>.</p>
</section>
