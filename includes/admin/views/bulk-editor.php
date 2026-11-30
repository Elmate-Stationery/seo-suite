<?php
/**
 * Bulk editor page shell. The UI is rendered by assets/js/bulk-editor.js.
 *
 * @var array $types Post types: slug + label.
 */

use SEO_Suite\Admin\View;

defined( 'ABSPATH' ) || exit;

View::render( 'partials/header', array( 'page_title' => __( 'Bulk editor', 'seo-suite' ) ) );
?>
<main class="seo-main seo-main--full">
	<div data-seo-bulk data-types="<?php echo esc_attr( wp_json_encode( $types ) ); ?>">
		<p class="seo-card__desc"><?php esc_html_e( 'Loading…', 'seo-suite' ); ?></p>
	</div>
</main>
<?php
View::render( 'partials/footer' );
