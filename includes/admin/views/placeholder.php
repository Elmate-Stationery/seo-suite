<?php
/**
 * Placeholder for tools scheduled in a later build phase.
 *
 * @var string   $title
 * @var string   $intro
 * @var int      $phase
 * @var string[] $points
 */

use SEO_Suite\Admin\View;

defined( 'ABSPATH' ) || exit;

View::render( 'partials/header', array( 'page_title' => $title ) );
?>
<main class="seo-main seo-main--full">
	<section class="seo-card">
		<h2 class="seo-card__title"><?php echo esc_html( $title ); ?></h2>
		<p class="seo-card__desc"><?php echo esc_html( $intro ); ?></p>
		<p>
			<span class="seo-pill">
				<?php
				/* translators: %d: build phase number. */
				echo esc_html( sprintf( __( 'Planned for phase %d', 'seo-suite' ), (int) $phase ) );
				?>
			</span>
		</p>
		<ul class="seo-bullets">
			<?php foreach ( $points as $point ) : ?>
				<li><?php echo esc_html( $point ); ?></li>
			<?php endforeach; ?>
		</ul>
	</section>
</main>
<?php
View::render( 'partials/footer' );
