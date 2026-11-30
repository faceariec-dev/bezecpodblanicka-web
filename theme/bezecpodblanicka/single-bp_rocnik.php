<?php
/**
 * Ročník: /vysledky/2026/, /poradi/2026/ a /pravidla/2026/.
 */

get_header();
if ( bpt_plugin_ok() ) {
	the_post();
	$view = bp_current_view();
	$year = (int) get_post_field( 'post_name', get_the_ID() );
	get_template_part( 'parts/rocnik', $view, array( 'year' => $year, 'season' => get_post() ) );
}
get_footer();
