<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width,initial-scale=1">
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="skip" href="#obsah">Přeskočit na obsah</a>
<header class="site"><div class="wrap">
	<a class="brand" href="<?php echo esc_url( home_url( '/' ) ); ?>"><span class="mk"><img src="<?php echo esc_url( bpt_img( 'logo.png' ) ); ?>" alt="" width="50" height="50"></span><span><b>Běžec<br>Podblanicka</b><small>běžecký seriál</small></span></a>
	<nav class="main" aria-label="Hlavní menu">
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
<main id="obsah">
<?php if ( ! bpt_plugin_ok() ) : ?>
<section class="wrap"><div class="panel"><h2>Chybí plugin</h2><p>Zapněte v administraci plugin „Běžec Podblanicka – seriál“.</p></div></section>
<?php endif; ?>
