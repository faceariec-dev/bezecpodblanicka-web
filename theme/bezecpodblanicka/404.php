<?php
get_header();
?>
<section class="wrap">
	<div class="head"><h1>Stránka nenalezena</h1></div>
	<p>Tahle stránka tu není, možná zůstala na starém webu. Zkuste termínovku nebo výsledky.</p>
	<div class="btns">
		<?php if ( bpt_plugin_ok() ) : ?><a class="btn dk" href="<?php echo esc_url( bp_url( 'vysledky', bp_current_year() ) ); ?>">Termínovka a výsledky</a> <a class="btn sec" href="<?php echo esc_url( bp_url( 'poradi' ) ); ?>">Pořadí</a><?php endif; ?>
		<a class="btn sec" href="<?php echo esc_url( home_url( '/' ) ); ?>">Úvodní stránka</a>
	</div>
</section>
<?php
get_footer();
