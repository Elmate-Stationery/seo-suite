<?php
/**
 * Tools page: import/export and database maintenance.
 *
 * @var string $tab
 * @var array  $tables
 */

use SEO_Suite\Admin\Form;
use SEO_Suite\Admin\Menu;
use SEO_Suite\Admin\View;

defined( 'ABSPATH' ) || exit;

View::render( 'partials/header', array( 'page_title' => __( 'Tools', 'seo-suite' ) ) );
View::render(
	'partials/sidebar',
	array(
		'active' => $tab,
		'items'  => array(
			array( 'key' => 'import-export', 'label' => __( 'Import & export', 'seo-suite' ), 'url' => Menu::url( 'tools' ) ),
			array( 'key' => 'health', 'label' => __( 'Health check', 'seo-suite' ), 'url' => Menu::url( 'tools', array( 'tab' => 'health' ) ) ),
			array( 'key' => 'indexing', 'label' => __( 'SEO data indexing', 'seo-suite' ), 'url' => Menu::url( 'tools', array( 'tab' => 'indexing' ) ) ),
			array( 'key' => 'importers', 'label' => __( 'Import from other plugins', 'seo-suite' ), 'url' => Menu::url( 'tools', array( 'tab' => 'importers' ) ) ),
			array( 'key' => 'files', 'label' => __( 'File editor', 'seo-suite' ), 'url' => Menu::url( 'tools', array( 'tab' => 'files' ) ) ),
			array( 'key' => 'database', 'label' => __( 'Database & cleanup', 'seo-suite' ), 'url' => Menu::url( 'tools', array( 'tab' => 'database' ) ) ),
		),
	)
);
?>
<main class="seo-main">
<?php if ( 'import-export' === $tab ) : ?>

	<section class="seo-card">
		<h2 class="seo-card__title"><?php esc_html_e( 'Export settings', 'seo-suite' ); ?></h2>
		<p class="seo-card__desc"><?php esc_html_e( 'Download all SEO Suite settings as a JSON file to back them up or move them to another site.', 'seo-suite' ); ?></p>
		<p>
			<button type="button" class="seo-button seo-button--primary" data-seo-export><?php esc_html_e( 'Export settings', 'seo-suite' ); ?></button>
			<span class="seo-form__status" data-seo-export-status role="status" aria-live="polite"></span>
		</p>
	</section>

	<section class="seo-card">
		<h2 class="seo-card__title"><?php esc_html_e( 'Import settings', 'seo-suite' ); ?></h2>
		<p class="seo-card__desc"><?php esc_html_e( 'Choose an export file created by SEO Suite. Existing settings in the file will overwrite the current ones.', 'seo-suite' ); ?></p>
		<div class="seo-field">
			<label class="seo-field__label" for="seo-import-file"><?php esc_html_e( 'Settings file (.json)', 'seo-suite' ); ?></label>
			<input type="file" id="seo-import-file" accept="application/json,.json" data-seo-import-file>
		</div>
		<p>
			<button type="button" class="seo-button seo-button--primary" data-seo-import><?php esc_html_e( 'Import settings', 'seo-suite' ); ?></button>
			<span class="seo-form__status" data-seo-import-status role="status" aria-live="polite"></span>
		</p>
	</section>

<?php elseif ( 'health' === $tab ) : ?>

	<section class="seo-card" data-seo-health>
		<h2 class="seo-card__title"><?php esc_html_e( 'Health check', 'seo-suite' ); ?></h2>
		<p class="seo-card__desc"><?php esc_html_e( 'Requests your homepage, robots.txt, sitemap and llms.txt the way a crawler or Lighthouse does, and reports status, speed and content problems. Pages that take more than a few seconds are reported as timeouts by audit tools.', 'seo-suite' ); ?></p>
		<p>
			<button type="button" class="seo-button seo-button--primary" data-run><?php esc_html_e( 'Run health check', 'seo-suite' ); ?></button>
			<span class="seo-form__status" data-msg role="status" aria-live="polite"></span>
		</p>
		<div data-results></div>
	</section>

<?php elseif ( 'indexing' === $tab ) : ?>

	<section class="seo-card" data-seo-indexing>
		<h2 class="seo-card__title"><?php esc_html_e( 'SEO data indexing', 'seo-suite' ); ?></h2>
		<p class="seo-card__desc"><?php esc_html_e( 'Builds the SEO data (scores, link counts, prominent words) for content that existed before SEO Suite was installed. New and updated content is indexed automatically.', 'seo-suite' ); ?></p>
		<ul class="seo-bullets" data-status></ul>
		<div class="seo-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><span data-bar></span></div>
		<p>
			<button type="button" class="seo-button seo-button--primary" data-start><?php esc_html_e( 'Start indexing', 'seo-suite' ); ?></button>
			<span class="seo-form__status" data-label role="status" aria-live="polite"></span>
		</p>
	</section>

<?php elseif ( 'importers' === $tab ) : ?>

	<section class="seo-card">
		<h2 class="seo-card__title"><?php esc_html_e( 'Import from other SEO plugins', 'seo-suite' ); ?></h2>
		<p class="seo-card__desc"><?php esc_html_e( 'Copy SEO data saved by another plugin. The other plugin does not have to be active, and its data is never deleted.', 'seo-suite' ); ?></p>
		<div class="seo-integration-grid" data-seo-importers><p><?php esc_html_e( 'Looking for data…', 'seo-suite' ); ?></p></div>
	</section>

<?php elseif ( 'files' === $tab ) : ?>

	<?php foreach ( array( 'robots' => 'robots.txt', 'htaccess' => '.htaccess' ) as $which => $label ) : ?>
		<section class="seo-card" data-seo-file="<?php echo esc_attr( $which ); ?>">
			<h2 class="seo-card__title"><?php echo esc_html( $label ); ?></h2>
			<p class="seo-card__desc" data-note></p>
			<textarea class="seo-input seo-input--mono" rows="12" spellcheck="false" aria-label="<?php echo esc_attr( $label ); ?>"></textarea>
			<p>
				<button type="button" class="seo-button seo-button--primary" data-save><?php esc_html_e( 'Save changes', 'seo-suite' ); ?></button>
				<?php if ( 'robots' === $which ) : ?>
					<button type="button" class="seo-button seo-button--secondary" data-reset hidden><?php esc_html_e( 'Use generated file', 'seo-suite' ); ?></button>
				<?php endif; ?>
				<span class="seo-form__status" data-msg role="status" aria-live="polite"></span>
			</p>
		</section>
	<?php endforeach; ?>

<?php else : ?>

	<section class="seo-card">
		<h2 class="seo-card__title"><?php esc_html_e( 'Database tables', 'seo-suite' ); ?></h2>
		<p class="seo-card__desc"><?php esc_html_e( 'All SEO Suite data lives in tables starting with seo_. Recreating tables never deletes existing rows.', 'seo-suite' ); ?></p>
		<div class="seo-table-wrap">
			<table class="seo-table">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Table', 'seo-suite' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Status', 'seo-suite' ); ?></th>
						<th scope="col" class="is-num"><?php esc_html_e( 'Rows', 'seo-suite' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $tables as $row ) : ?>
						<tr>
							<td><code><?php echo esc_html( $row['name'] ); ?></code></td>
							<td>
								<span class="seo-dot seo-dot--<?php echo $row['exists'] ? 'good' : 'error'; ?>"></span>
								<?php echo $row['exists'] ? esc_html__( 'Ready', 'seo-suite' ) : esc_html__( 'Missing', 'seo-suite' ); ?>
							</td>
							<td class="is-num"><?php echo esc_html( number_format_i18n( $row['rows'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<p>
			<button type="button" class="seo-button seo-button--secondary" data-seo-reinstall><?php esc_html_e( 'Check and create missing tables', 'seo-suite' ); ?></button>
			<span class="seo-form__status" data-seo-reinstall-status role="status" aria-live="polite"></span>
		</p>
	</section>

	<section class="seo-card">
		<h2 class="seo-card__title"><?php esc_html_e( 'Uninstall behavior', 'seo-suite' ); ?></h2>
		<?php Form::render( 'tools' ); ?>
	</section>

<?php endif; ?>
</main>
<?php
View::render( 'partials/footer' );
