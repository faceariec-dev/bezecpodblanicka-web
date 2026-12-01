<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width,initial-scale=1">
<script>document.documentElement.classList.add('js')</script>
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="skip" href="#obsah">Přeskočit na obsah</a>
<header class="site"><div class="wrap">
	<a class="brand" href="<?php echo esc_url( home_url( '/' ) ); ?>"><span class="mk"><img src="<?php echo esc_url( bpt_img( 'logo.png' ) ); ?>" alt="" width="96" height="100"></span><span><b>Běžec<br>Podblanicka</b><small>běžecký seriál</small></span></a>
	<button class="menu-toggle" type="button" aria-expanded="false" aria-controls="hlavni-menu"><span class="bars" aria-hidden="true"><i></i><i></i><i></i></span><span class="lbl">Menu</span></button>
	<nav class="main" id="hlavni-menu" aria-label="Hlavní menu">
		<?php
		wp_nav_menu( array(
			'theme_location' => 'hlavni',
			'container'      => false,
			'depth'          => 1,
			'fallback_cb'    => 'bpt_default_menu',
		) );
		?>
	</nav>
</div></header>
<?php echo function_exists( 'bp_sponsors_place' ) && bp_sponsors_place( 'hlavicka' ) ? bp_sponsors_html( array( 'variant' => 'pasek' ) ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput -- escapováno uvnitř ?>
<main id="obsah">
<?php if ( ! bpt_plugin_ok() ) : ?>
<section class="wrap"><div class="panel"><h2>Chybí plugin</h2><p>Zapněte v administraci plugin „Běžec Podblanicka – seriál“.</p></div></section>
<?php endif; ?>
