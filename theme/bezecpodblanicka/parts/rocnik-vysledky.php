<?php
/** Výsledky a fotky ročníku = termínovka roku s odkazy. */
$year  = (int) $args['year'];
$races = bp_get_races( array( 'year' => $year ) );
$today = bp_today();
?>
<section class="wrap">
	<div class="head"><h1><?php echo esc_html( ( bpt_season_has_future( $year ) ? 'Termínovka a výsledky ' : 'Výsledky a fotky ' ) . $year ); ?></h1><span class="muted small"><?php $cnt = (int) bp_count_races( $year ); echo esc_html( $cnt . ' ' . bp_plural( $cnt, 'závod', 'závody', 'závodů' ) . ' v ročníku' ); ?></span></div>
	<?php get_template_part( 'parts/years', null, array( 'view' => 'vysledky', 'year' => $year ) ); ?>
	<div class="tbl rk" style="margin-top:12px"><table>
		<thead><tr><th class="n">#</th><th>Závod</th><th>Datum</th><th>Výsledky</th><th>Fotky</th></tr></thead>
		<tbody>
		<?php if ( ! $races ) : ?>
			<tr><td colspan="5" class="muted">Pro tento ročník zatím nejsou žádné závody.</td></tr>
		<?php endif; ?>
		<?php foreach ( $races as $r ) :
			$d = bp_race_date( $r->ID );
			$n = bp_race_number( $r->ID );
			?>
			<tr>
				<td class="n"><?php echo $n ? (int) $n : '★'; ?></td>
				<td><a href="<?php echo esc_url( get_permalink( $r ) ); ?>"><?php echo esc_html( get_the_title( $r ) ); ?></a><?php echo ! bp_is_event( $r->ID ) && ! bp_meta( $r->ID, 'bodovany', '1' ) ? ' <span class="muted small">(nebodovaný)</span>' : ''; ?></td>
				<td><?php echo esc_html( bp_day_name( $d ) . ' ' . bp_fmt_date( $d, false ) ); ?></td>
				<td><div class="chips"><?php
				if ( bp_results_links( $r->ID ) ) {
					bpt_result_chips( $r->ID );
				} elseif ( $d >= $today ) {
					echo '<span class="muted small">' . esc_html( bp_until( $d ) ) . '</span>';
				} elseif ( ! bp_is_event( $r->ID ) ) {
					echo '<span class="muted small">připravujeme</span>';
				}
				?></div></td>
				<td><?php bpt_photo_chip( $r->ID ); ?></td>
			</tr>
		<?php endforeach; ?>
		<tr><td class="n">★</td><td colspan="4"><a href="<?php echo esc_url( bp_url( 'poradi', $year ) ); ?>"><b>Pořadí seriálu <?php echo (int) $year; ?></b></a> · <a href="<?php echo esc_url( bp_url( 'pravidla', $year ) ); ?>">Pravidla <?php echo (int) $year; ?></a></td></tr>
		</tbody>
	</table></div>
</section>
