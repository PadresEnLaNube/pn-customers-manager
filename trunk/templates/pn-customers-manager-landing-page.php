<?php
/**
 * Template Name: PN Customers Manager — Landing Page
 *
 * A page template without title, navigation menu or footer.
 * Ideal for landing pages, sales pages and standalone funnels.
 *
 * @package PN_CUSTOMERS_MANAGER
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php wp_head(); ?>
</head>
<body <?php body_class( 'pn-customers-manager-landing-page' ); ?>>
<?php wp_body_open(); ?>

<?php while ( have_posts() ) : the_post(); ?>
	<div class="pn-customers-manager-page-content pn-customers-manager-landing-page-content">
		<?php the_content(); ?>
	</div>
<?php endwhile; ?>

<?php wp_footer(); ?>
</body>
</html>
