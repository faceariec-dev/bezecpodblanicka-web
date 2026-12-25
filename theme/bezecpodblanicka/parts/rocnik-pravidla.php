<?php
/** Pravidla ročníku: tabulka z nastavení + text z editoru. */
$year   = (int) $args['year'];
$season = $args['season'];
$years  = array_values( array_filter( bp_season_years(), function ( $y ) {
	$s = bp_get_season( $y );
	return $s && trim( $s->post_content );
} ) );
$kat  = bp_parse_pairs( bp_season_setting( $year, 'kategorie' ) );
$body = bp_parse_pairs( bp_season_setting( $year, 'body' ) );
?>
<section class="wrap" style="max-width:900px">
	<div class="head"><h1>Pravidla <?php echo (int) $year; ?></h1></div>
	<?php if ( count( $years ) > 1 ) {
		get_template_part( 'parts/years', null, array( 'view' => 'pravidla', 'year' => $year, 'years' => $years ) );
	} ?>
	<div class="tbl info" style="margin-top:12px"><table><tbody>
		<tr><th>Počítá se</th><td><?php echo (int) bp_season_setting( $year, 'nejlepsich', 11 ); ?> nejlepších výsledků</td></tr>
		<tr><th>Hodnocen je, kdo má</th><td>aspoň <?php $mn = (int) bp_season_setting( $year, 'minimum', 4 ); echo esc_html( $mn . ' ' . bp_plural( $mn, 'závod', 'závody', 'závodů' ) ); ?></td></tr>
		<tr><th>Oceňuje se</th><td><?php echo esc_html( bp_season_setting( $year, 'ocenovana', '1.–6.' ) ); ?> místo v každé kategorii</td></tr>
		<?php if ( $r = bp_season_setting( $year, 'rovnost' ) ) : ?><tr><th>Při rovnosti bodů</th><td><?php echo esc_html( $r ); ?></td></tr><?php endif; ?>
	</tbody></table></div>
	<?php if ( $kat || $body ) : ?>
	<div class="two" style="margin-top:16px">
		<?php if ( $kat ) : ?><div class="tbl info"><table><thead><tr><th>Kategorie</th><th></th></tr></thead><tbody><?php foreach ( $kat as $k ) : ?><tr><th><?php echo esc_html( $k[0] ); ?></th><td><?php echo esc_html( $k[1] ); ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
		<?php if ( $body ) : ?><div class="tbl info"><table><thead><tr><th>Umístění</th><th>Body</th></tr></thead><tbody><?php foreach ( $body as $b ) : ?><tr><th><?php echo esc_html( $b[0] ); ?></th><td><?php echo esc_html( $b[1] ); ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
	</div>
	<?php endif; ?>
	<div class="content" style="margin-top:20px">
		<?php
		if ( trim( $season->post_content ) ) {
			the_content();
		} else {
			echo '<p class="muted">Podrobný text pravidel pro tento ročník zatím není zveřejněný.</p>';
		}
		?>
	</div>
</section>
