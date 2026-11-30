<?php
/** Přepínač ročníků. $args: view, year, years (volitelně). */
$years = $args['years'] ?? bp_season_years();
?>
<nav class="years" aria-label="Ročník">
	<?php foreach ( $years as $y ) : ?>
		<a class="chip<?php echo (int) $y === (int) $args['year'] ? '' : ' g'; ?>" href="<?php echo esc_url( bp_url( $args['view'], $y ) ); ?>"<?php echo (int) $y === (int) $args['year'] ? ' aria-current="page"' : ''; ?>><?php echo (int) $y; ?></a>
	<?php endforeach; ?>
</nav>
