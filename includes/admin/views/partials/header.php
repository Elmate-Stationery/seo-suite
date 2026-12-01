<?php
/**
 * Page header. Opens .seo-wrap > .seo-app > .seo-layout (closed in footer.php).
 *
 * @var string $page_title
 */

use SEO_Suite\Admin\Help;

defined( 'ABSPATH' ) || exit;

$seo_help = Help::current_url();
?>
<div class="wrap seo-wrap">
	<h1 class="screen-reader-text"><?php echo esc_html( $page_title ); ?></h1>
	<div class="seo-app">
		<header class="seo-header">
			<span class="seo-logo" aria-hidden="true">
				<svg viewBox="0 0 20 20" width="22" height="22" focusable="false"><path fill="currentColor" fill-rule="evenodd" d="M8.5 1a7.5 7.5 0 1 0 4.6 13.4l4.5 4.5 1.4-1.4-4.5-4.5A7.5 7.5 0 0 0 8.5 1zm0 2.2a5.3 5.3 0 1 1 0 10.6 5.3 5.3 0 0 1 0-10.6z"/></svg>
			</span>
			<div class="seo-header__titles">
				<p class="seo-header__brand"><?php esc_html_e( 'SEO Suite', 'seo-suite' ); ?></p>
				<p class="seo-header__page"><?php echo esc_html( $page_title ); ?></p>
			</div>
			<?php if ( '' !== $seo_help ) : ?>
				<a class="seo-header__help" href="<?php echo esc_url( $seo_help ); ?>"><?php esc_html_e( 'Help for this screen', 'seo-suite' ); ?></a>
			<?php endif; ?>
			<span class="seo-pill"><?php echo esc_html( 'v' . SEO_SUITE_VERSION ); ?></span>
		</header>
		<div class="seo-layout">
