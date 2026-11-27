<?php
/**
 * Template Name: PN Customers Manager — No Title
 *
 * A page template that hides the page title.
 * Used by default for plugin-managed pages.
 *
 * @package PN_CUSTOMERS_MANAGER
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Remove the title from the page output.
add_filter( 'the_title', function ( $title, $id ) {
	if ( is_page() && in_the_loop() && is_main_query() && get_the_ID() === $id ) {
		return '';
	}
	return $title;
}, 10, 2 );

get_header();
?>

<?php while ( have_posts() ) : the_post(); ?>
	<div class="pn-customers-manager-page-content" style="margin-top:100px;">
		<?php the_content(); ?>
	</div>
<?php endwhile; ?>

<?php
get_footer();
