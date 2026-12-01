<?php
/**
 * Support page with copyable system information.
 *
 * @var array $tables
 */

use SEO_Suite\Admin\Help;
use SEO_Suite\Admin\View;

defined( 'ABSPATH' ) || exit;

global $wpdb;
$theme = wp_get_theme();
$ok    = 0;
foreach ( $tables as $row ) {
	if ( $row['exists'] ) {
		++$ok;
	}
}

$info = array(
	__( 'SEO Suite version', 'seo-suite' )  => SEO_SUITE_VERSION,
	__( 'Database version', 'seo-suite' )   => (string) get_option( 'seo_suite_db_version', '-' ),
	__( 'Tables ready', 'seo-suite' )       => $ok . ' / ' . count( $tables ),
	__( 'WordPress', 'seo-suite' )          => get_bloginfo( 'version' ),
	__( 'PHP', 'seo-suite' )                => PHP_VERSION,
	__( 'Database server', 'seo-suite' )    => $wpdb->db_version(),
	__( 'Multisite', 'seo-suite' )          => is_multisite() ? __( 'Yes', 'seo-suite' ) : __( 'No', 'seo-suite' ),
	__( 'Theme', 'seo-suite' )              => $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ),
	__( 'Locale', 'seo-suite' )             => get_locale(),
	__( 'Permalink structure', 'seo-suite' ) => get_option( 'permalink_structure' ) ? (string) get_option( 'permalink_structure' ) : __( 'Plain', 'seo-suite' ),
	__( 'Search engine visibility', 'seo-suite' ) => '0' === (string) get_option( 'blog_public' ) ? __( 'Discouraged', 'seo-suite' ) : __( 'Allowed', 'seo-suite' ),
	__( 'WP_DEBUG', 'seo-suite' )           => ( defined( 'WP_DEBUG' ) && WP_DEBUG ) ? __( 'On', 'seo-suite' ) : __( 'Off', 'seo-suite' ),
	__( 'Memory limit', 'seo-suite' )       => WP_MEMORY_LIMIT,
);

$plain = '';
foreach ( $info as $label => $value ) {
	$plain .= $label . ': ' . $value . "\n";
}

View::render( 'partials/header', array( 'page_title' => __( 'Support', 'seo-suite' ) ) );
?>
<main class="seo-main seo-main--full">
	<section class="seo-card">
		<h2 class="seo-card__title"><?php esc_html_e( 'Help', 'seo-suite' ); ?></h2>
		<p class="seo-card__desc"><?php esc_html_e( 'Guides, every setting, and answers to common problems. Works without internet.', 'seo-suite' ); ?></p>
		<p>
			<a class="seo-button seo-button--primary" href="<?php echo esc_url( Help::url() ); ?>"><?php esc_html_e( 'Open the help', 'seo-suite' ); ?></a>
			<a class="seo-button seo-button--secondary" href="<?php echo esc_url( Help::url( 'troubleshooting' ) ); ?>"><?php esc_html_e( 'Troubleshooting', 'seo-suite' ); ?></a>
		</p>
	</section>
	<section class="seo-card">
		<h2 class="seo-card__title"><?php esc_html_e( 'System information', 'seo-suite' ); ?></h2>
		<p class="seo-card__desc"><?php esc_html_e( 'Copy this and include it when you report a problem.', 'seo-suite' ); ?></p>
		<div class="seo-table-wrap">
			<table class="seo-table">
				<tbody>
					<?php foreach ( $info as $label => $value ) : ?>
						<tr>
							<th scope="row"><?php echo esc_html( $label ); ?></th>
							<td><?php echo esc_html( $value ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<textarea class="seo-input seo-input--mono" id="seo-sysinfo" rows="6" readonly><?php echo esc_textarea( $plain ); ?></textarea>
		<p>
			<button type="button" class="seo-button seo-button--secondary" data-seo-copy="#seo-sysinfo"><?php esc_html_e( 'Copy to clipboard', 'seo-suite' ); ?></button>
			<span class="seo-form__status" data-seo-copy-status role="status" aria-live="polite"></span>
		</p>
	</section>
</main>
<?php
View::render( 'partials/footer' );
