</main>
<?php echo function_exists( 'bp_sponsors_place' ) && bp_sponsors_place( 'paticka' ) ? bp_sponsors_html() : ''; // phpcs:ignore WordPress.Security.EscapeOutput -- escapováno uvnitř ?>
<footer class="site"><div class="wrap">
	<img class="logo" src="<?php echo esc_url( bpt_img( 'logo.png' ) ); ?>" alt="Běžec Podblanicka" width="84" height="84" loading="lazy">
	<div>
		<h3>Běžec Podblanicka</h3>
		Seriál běžeckých závodů na Podblanicku od roku <?php echo esc_html( function_exists( 'bp_setting' ) ? bp_setting( 'bp_since' ) : '2016' ); ?>.<br>
		<?php if ( function_exists( 'bp_contact_email' ) ) : ?><a href="mailto:<?php echo esc_attr( bp_contact_email() ); ?>"><?php echo esc_html( bp_contact_email() ); ?></a><?php endif; ?>
		<?php if ( function_exists( 'bp_setting' ) && bp_setting( 'bp_facebook' ) ) : ?> · <a href="<?php echo esc_url( bp_setting( 'bp_facebook' ) ); ?>" rel="noopener">Facebook</a><?php endif; ?>
	</div>
	<?php if ( bpt_plugin_ok() ) : ?>
	<div><h3>Rychle</h3><a href="<?php echo esc_url( home_url( '/' ) ); ?>">Termínovka</a> · <a href="<?php echo esc_url( bp_url( 'poradi' ) ); ?>">Pořadí</a> · <a href="<?php echo esc_url( bp_url( 'vysledky' ) ); ?>">Výsledky a foto</a> · <a href="<?php echo esc_url( bp_url( 'pravidla' ) ); ?>">Pravidla</a> · <a href="<?php echo esc_url( bp_url( 'kontakt' ) ); ?>">Kontakt</a> · <a href="<?php echo esc_url( bp_url( 'ical' ) ); ?>">Kalendář (iCal)</a></div>
	<?php endif; ?>
</div></footer>
<div class="lb" id="lb" hidden role="dialog" aria-modal="true" aria-label="Fotka"><img alt=""><button class="x" type="button" aria-label="Zavřít">×</button><button class="pv" type="button" aria-label="Předchozí">‹</button><button class="nx" type="button" aria-label="Další">›</button><p></p></div>
<?php wp_footer(); ?>
</body>
</html>
