<?php
get_header();
?>
<section class="wrap">
	<div class="head"><h1>Stránka nenalezena</h1></div>
	<p>Tahle stránka tu není, možná zůstala na starém webu. Zkuste termínovku nebo výsledky.</p>
	<div class="btns">
		<a class="btn dk" href="<?php echo esc_url( home_url( '/' ) ); ?>">Termínovka</a>
		<?php if ( bpt_plugin_ok() ) : ?><a class="btn sec" href="<?php echo esc_url( bp_url( 'vysledky' ) ); ?>">Výsledky a fotky</a><?php endif; ?>
	</div>
</section>
<?php
get_footer();
