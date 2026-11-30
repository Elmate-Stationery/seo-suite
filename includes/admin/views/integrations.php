<?php
/**
 * Integrations page.
 *
 * @var array $integrations From Integrations::all().
 */

use SEO_Suite\Admin\Form;
use SEO_Suite\Admin\View;
use SEO_Suite\Options;

defined( 'ABSPATH' ) || exit;

$values = Options::section( 'integrations' );

View::render( 'partials/header', array( 'page_title' => __( 'Integrations', 'seo-suite' ) ) );
?>
<main class="seo-main seo-main--full">
	<section class="seo-card">
		<h2 class="seo-card__title"><?php esc_html_e( 'Integrations', 'seo-suite' ); ?></h2>
		<p class="seo-card__desc"><?php esc_html_e( 'Connect SEO Suite with the tools you already use.', 'seo-suite' ); ?></p>
		<form class="seo-form" data-seo-form data-section="integrations" novalidate>
			<ul class="seo-integration-grid">
				<?php foreach ( $integrations as $key => $item ) : ?>
					<li class="seo-integration">
						<div class="seo-integration__head">
							<h3 class="seo-integration__name"><?php echo esc_html( $item['name'] ); ?></h3>
							<?php if ( $item['active'] ) : ?>
								<span class="seo-pill seo-pill--on"><?php esc_html_e( 'Plugin active', 'seo-suite' ); ?></span>
							<?php else : ?>
								<span class="seo-pill seo-pill--off"><?php esc_html_e( 'Plugin not found', 'seo-suite' ); ?></span>
							<?php endif; ?>
						</div>
						<p class="seo-integration__desc"><?php echo esc_html( $item['desc'] ); ?></p>
						<?php
						if ( $item['toggle'] ) {
							Form::field(
							array(
								'key'   => $key,
								'type'  => 'toggle',
								'label' => __( 'Enable integration', 'seo-suite' ),
								'help'  => '',
							),
							! empty( $values[ $key ] )
							);
						}
						?>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php Form::footer(); ?>
		</form>
	</section>
</main>
<?php
View::render( 'partials/footer' );
