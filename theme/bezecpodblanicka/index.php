<?php
get_header();
?>
<section class="wrap">
	<?php if ( have_posts() ) : ?>
		<?php while ( have_posts() ) : the_post(); ?>
			<article class="content" style="margin-bottom:32px">
				<h2><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2>
				<?php the_excerpt(); ?>
			</article>
		<?php endwhile; ?>
	<?php else : ?>
		<div class="head"><h1>Nic tu není</h1></div>
		<p><a class="btn dk" href="<?php echo esc_url( home_url( '/' ) ); ?>">Na termínovku</a></p>
	<?php endif; ?>
</section>
<?php
get_footer();
