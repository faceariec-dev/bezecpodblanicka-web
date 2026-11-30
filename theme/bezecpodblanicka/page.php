<?php
get_header();
while ( have_posts() ) :
	the_post();
	?>
	<section class="wrap">
		<div class="head"><h1><?php the_title(); ?></h1></div>
		<div class="content"><?php the_content(); ?></div>
	</section>
	<?php
endwhile;
get_footer();
