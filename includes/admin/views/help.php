<?php
/**
 * Help page.
 *
 * @var string $doc     Key of the document shown.
 * @var string $query   Search text, or ''.
 * @var array  $results Found sections.
 */

use SEO_Suite\Admin\Help;
use SEO_Suite\Admin\Menu;
use SEO_Suite\Admin\View;

defined( 'ABSPATH' ) || exit;

$docs     = Help::visible();
$groups   = array(
	'guide'   => __( 'Guides', 'seo-suite' ),
	'chapter' => __( 'Chapters', 'seo-suite' ),
	'more'    => __( 'Versions', 'seo-suite' ),
);
$html     = '' === $query ? Help::html( $doc ) : '';
$contents = '' === $query ? Help::contents( $doc ) : array();

View::render( 'partials/header', array( 'page_title' => __( 'Help', 'seo-suite' ) ) );
?>
<div class="seo-help__side">
	<form class="seo-help__search" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" role="search">
		<input type="hidden" name="page" value="<?php echo esc_attr( Menu::SLUG . '-help' ); ?>">
		<label for="seo-help-q"><?php esc_html_e( 'Search the help', 'seo-suite' ); ?></label>
		<div class="seo-help__searchrow">
			<input class="seo-input" type="search" id="seo-help-q" name="q" value="<?php echo esc_attr( $query ); ?>" maxlength="<?php echo (int) Help::MAX_QUERY; ?>">
			<button type="submit" class="seo-button seo-button--secondary"><?php esc_html_e( 'Search', 'seo-suite' ); ?></button>
		</div>
	</form>
	<nav class="seo-help__nav" aria-label="<?php esc_attr_e( 'Help pages', 'seo-suite' ); ?>">
		<?php foreach ( $groups as $group => $group_label ) : ?>
			<p class="seo-help__group"><?php echo esc_html( $group_label ); ?></p>
			<ul class="seo-nav__list">
				<?php foreach ( $docs as $key => $item ) : ?>
					<?php
					if ( $group !== $item[2] ) {
						continue;
					}
					$is_active = '' === $query && $key === $doc;
					?>
					<li><a class="seo-nav__link<?php echo $is_active ? ' is-active' : ''; ?>" href="<?php echo esc_url( Help::url( $key ) ); ?>"<?php echo $is_active ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $item[1] ); ?></a></li>
				<?php endforeach; ?>
			</ul>
		<?php endforeach; ?>
	</nav>
</div>
<main class="seo-main seo-help">
	<?php if ( '' !== $query ) : ?>
		<section class="seo-card">
			<h2 class="seo-card__title">
				<?php
				/* translators: %s: search text */
				echo esc_html( sprintf( __( 'Results for "%s"', 'seo-suite' ), $query ) );
				?>
			</h2>
			<?php if ( $results ) : ?>
				<p class="seo-card__desc">
					<?php
					if ( count( $results ) < Help::MAX_RESULTS ) {
						/* translators: %d: number of sections */
						echo esc_html( sprintf( _n( '%d section found.', '%d sections found.', count( $results ), 'seo-suite' ), count( $results ) ) );
					} else {
						/* translators: %d: number of sections */
						echo esc_html( sprintf( __( 'The first %d sections. Add a word to narrow it down.', 'seo-suite' ), Help::MAX_RESULTS ) );
					}
					?>
				</p>
				<ul class="seo-help__results" lang="en">
					<?php foreach ( $results as $hit ) : ?>
						<li>
							<a href="<?php echo esc_url( $hit['url'] ); ?>"><?php echo Help::mark( $hit['heading'], $query ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in mark(). ?></a>
							<span class="seo-help__from"><?php echo esc_html( $hit['doc'] ); ?></span>
							<?php if ( '' !== $hit['snippet'] ) : ?>
								<p><?php echo Help::mark( $hit['snippet'], $query ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in mark(). ?></p>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php else : ?>
				<p><?php esc_html_e( 'No section has all of these words. Try fewer words, or a word as it is written on the screen. The help is in English.', 'seo-suite' ); ?></p>
				<p><a href="<?php echo esc_url( Help::url( 'troubleshooting' ) ); ?>"><?php esc_html_e( 'Open Troubleshooting', 'seo-suite' ); ?></a></p>
			<?php endif; ?>
		</section>
	<?php elseif ( '' === $html ) : ?>
		<section class="seo-card">
			<h2 class="seo-card__title"><?php esc_html_e( 'This help page is not installed', 'seo-suite' ); ?></h2>
			<p>
				<?php
				/* translators: %s: file name */
				echo esc_html( sprintf( __( 'The file %s is missing from the plugin folder. Install SEO Suite again from a package that includes the documentation.', 'seo-suite' ), $docs[ $doc ][0] ) );
				?>
			</p>
		</section>
	<?php else : ?>
		<?php if ( count( $contents ) > 1 ) : ?>
			<details class="seo-card seo-help__contents">
				<summary><?php esc_html_e( 'On this page', 'seo-suite' ); ?></summary>
				<ul lang="en">
					<?php foreach ( $contents as $anchor => $label ) : ?>
						<li><a href="#<?php echo esc_attr( $anchor ); ?>"><?php echo esc_html( $label ); ?></a></li>
					<?php endforeach; ?>
				</ul>
			</details>
		<?php endif; ?>
		<article class="seo-card seo-help__text" lang="en">
			<?php echo $html; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in Markdown. ?>
		</article>
		<?php list( $before, $after ) = Help::neighbours( $doc ); ?>
		<nav class="seo-help__next" aria-label="<?php esc_attr_e( 'Previous and next help page', 'seo-suite' ); ?>">
			<?php if ( '' !== $before ) : ?>
				<a href="<?php echo esc_url( Help::url( $before ) ); ?>">
					<?php
					/* translators: %s: title */
					echo esc_html( sprintf( __( 'Previous: %s', 'seo-suite' ), $docs[ $before ][1] ) );
					?>
				</a>
			<?php endif; ?>
			<?php if ( '' !== $after ) : ?>
				<a class="seo-help__after" href="<?php echo esc_url( Help::url( $after ) ); ?>">
					<?php
					/* translators: %s: title */
					echo esc_html( sprintf( __( 'Next: %s', 'seo-suite' ), $docs[ $after ][1] ) );
					?>
				</a>
			<?php endif; ?>
		</nav>
	<?php endif; ?>
</main>
<?php
View::render( 'partials/footer' );
