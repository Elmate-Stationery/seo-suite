<?php
/**
 * Settings page: sidebar of sections plus one schema-driven form.
 *
 * @var array  $sections Visible sections (id => schema).
 * @var string $active   Active section id.
 */

use SEO_Suite\Admin\Form;
use SEO_Suite\Admin\Menu;
use SEO_Suite\Admin\View;

defined( 'ABSPATH' ) || exit;

$items = array();
foreach ( $sections as $id => $section ) {
	$items[] = array(
		'key'   => $id,
		'label' => $section['title'],
		'url'   => Menu::url( 'settings', array( 'section' => $id ) ),
	);
}
$items[] = array(
	'key'   => 'content_types',
	'label' => __( 'Content types', 'seo-suite' ),
	'url'   => Menu::url( 'settings', array( 'section' => 'content_types' ) ),
);
$items[] = array(
	'key'   => 'taxonomies',
	'label' => __( 'Categories & tags', 'seo-suite' ),
	'url'   => Menu::url( 'settings', array( 'section' => 'taxonomies' ) ),
);

$map_titles = array(
	'content_types' => array( __( 'Content types', 'seo-suite' ), __( 'Titles, descriptions and indexing for posts, pages and custom post types.', 'seo-suite' ) ),
	'taxonomies'    => array( __( 'Categories & tags', 'seo-suite' ), __( 'Titles, descriptions and indexing for category, tag and custom taxonomy archives.', 'seo-suite' ) ),
);
$is_map = isset( $map_titles[ $active ] );
$title  = $is_map ? $map_titles[ $active ][0] : $sections[ $active ]['title'];
$desc   = $is_map ? $map_titles[ $active ][1] : ( isset( $sections[ $active ]['desc'] ) ? $sections[ $active ]['desc'] : '' );

View::render( 'partials/header', array( 'page_title' => __( 'Settings', 'seo-suite' ) ) );
View::render(
	'partials/sidebar',
	array(
		'items'  => $items,
		'active' => $active,
	)
);
?>
<main class="seo-main">
	<section class="seo-card">
		<h2 class="seo-card__title"><?php echo esc_html( $title ); ?></h2>
		<?php if ( $desc ) : ?>
			<p class="seo-card__desc"><?php echo esc_html( $desc ); ?></p>
		<?php endif; ?>
		<?php
		if ( $is_map ) {
			Form::render_map( $active );
		} else {
			Form::render( $active );
		}
		?>
	</section>
</main>
<?php
View::render( 'partials/footer' );
