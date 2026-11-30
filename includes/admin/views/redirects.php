<?php
/**
 * Redirect manager page shell. The UI is rendered by assets/js/redirects.js.
 *
 * @var string $tab
 * @var string $default_type
 */

use SEO_Suite\Admin\Menu;
use SEO_Suite\Admin\View;

defined( 'ABSPATH' ) || exit;

View::render( 'partials/header', array( 'page_title' => __( 'Redirects', 'seo-suite' ) ) );
View::render(
	'partials/sidebar',
	array(
		'active' => $tab,
		'items'  => array(
			array(
				'key'   => 'redirects',
				'label' => __( 'Redirects', 'seo-suite' ),
				'url'   => Menu::url( 'redirects' ),
			),
			array(
				'key'   => '404',
				'label' => __( '404 errors', 'seo-suite' ),
				'url'   => Menu::url( 'redirects', array( 'tab' => '404' ) ),
			),
		),
	)
);
?>
<main class="seo-main">
	<div data-seo-redirects data-mode="<?php echo '404' === $tab ? 'logs' : 'redirects'; ?>" data-default-type="<?php echo esc_attr( $default_type ); ?>">
		<p class="seo-card__desc"><?php esc_html_e( 'Loading…', 'seo-suite' ); ?></p>
	</div>
</main>
<?php
View::render( 'partials/footer' );
