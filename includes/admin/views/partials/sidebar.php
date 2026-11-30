<?php
/**
 * Left navigation.
 *
 * @var array[] $items  Each: key, label, url, optional badge, optional disabled.
 * @var string  $active Active item key.
 */

defined( 'ABSPATH' ) || exit;
?>
<nav class="seo-nav" aria-label="<?php esc_attr_e( 'SEO Suite sections', 'seo-suite' ); ?>">
	<ul class="seo-nav__list">
		<?php foreach ( $items as $item ) : ?>
			<?php
			$is_active = ( $item['key'] === $active );
			$disabled  = ! empty( $item['disabled'] );
			?>
			<li>
				<?php if ( $disabled ) : ?>
					<span class="seo-nav__link is-disabled" aria-disabled="true">
						<?php echo esc_html( $item['label'] ); ?>
						<?php if ( ! empty( $item['badge'] ) ) : ?>
							<span class="seo-nav__badge"><?php echo esc_html( $item['badge'] ); ?></span>
						<?php endif; ?>
					</span>
				<?php else : ?>
					<a class="seo-nav__link<?php echo $is_active ? ' is-active' : ''; ?>" href="<?php echo esc_url( $item['url'] ); ?>"<?php echo $is_active ? ' aria-current="page"' : ''; ?>>
						<?php echo esc_html( $item['label'] ); ?>
						<?php if ( ! empty( $item['badge'] ) ) : ?>
							<span class="seo-nav__badge seo-nav__badge--alert"><?php echo esc_html( $item['badge'] ); ?></span>
						<?php endif; ?>
					</a>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
</nav>
