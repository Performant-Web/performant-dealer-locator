<?php
/**
 * Test fixture: the smallest theme that prints a page's content.
 *
 * @package Performant\DealerLocator
 */

wp_head();
while ( have_posts() ) {
	the_post();
	the_content();
}
wp_footer();
