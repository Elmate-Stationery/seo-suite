<?php
/**
 * General page: dashboard and alert center.
 *
 * @var string $tab
 * @var array  $alerts
 * @var array  $counts
 * @var array  $tables
 * @var array  $schema
 * @var array  $features
 * @var array  $tasks
 * @var bool   $wizard_done
 */

use SEO_Suite\Admin\Form;
use SEO_Suite\Admin\Menu;
use SEO_Suite\Admin\View;

defined( 'ABSPATH' ) || exit;

$total = $counts['error'] + $counts['warning'];

View::render( 'partials/header', array( 'page_title' => __( 'General', 'seo-suite' ) ) );
View::render(
	'partials/sidebar',
	array(
		'active' => $tab,
		'items'  => array(
			array(
				'key'   => 'dashboard',
				'label' => __( 'Dashboard', 'seo-suite' ),
				'url'   => Menu::url( 'general' ),
			),
			array(
				'key'   => 'alerts',
				'label' => __( 'Alert center', 'seo-suite' ),
				'url'   => Menu::url( 'general', array( 'tab' => 'alerts' ) ),
				'badge' => $total ? (string) $total : '',
			),
			array(
				'key'   => 'wizard',
				'label' => __( 'First-time configuration', 'seo-suite' ),
				'url'   => Menu::url( 'general', array( 'tab' => 'wizard' ) ),
			),
		),
	)
);
?>
<main class="seo-main">
<?php if ( 'dashboard' === $tab ) : ?>

	<?php if ( ! $wizard_done ) : ?>
		<section class="seo-card seo-card--accent">
			<h2 class="seo-card__title"><?php esc_html_e( 'Finish setting up SEO Suite', 'seo-suite' ); ?></h2>
			<p class="seo-card__desc"><?php esc_html_e( 'A short guided setup covers who you are, your social profiles and how your site appears in search.', 'seo-suite' ); ?></p>
			<p><a class="seo-button seo-button--primary" href="<?php echo esc_url( Menu::url( 'general', array( 'tab' => 'wizard' ) ) ); ?>"><?php esc_html_e( 'Start the first-time configuration', 'seo-suite' ); ?></a></p>
		</section>
	<?php endif; ?>

	<?php if ( $tasks ) : ?>
		<?php $done_count = count( array_filter( wp_list_pluck( $tasks, 'done' ) ) ); ?>
		<section class="seo-card">
			<h2 class="seo-card__title"><?php esc_html_e( 'Task list', 'seo-suite' ); ?> <span class="seo-pill"><?php echo esc_html( $done_count . ' / ' . count( $tasks ) ); ?></span></h2>
			<ul class="seo-tasks">
				<?php foreach ( $tasks as $task ) : ?>
					<li class="seo-task<?php echo $task['done'] ? ' is-done' : ''; ?>">
						<span class="seo-task__mark" aria-hidden="true"><?php echo $task['done'] ? '&#10003;' : ''; ?></span>
						<?php if ( $task['done'] ) : ?>
							<span><?php echo esc_html( $task['label'] ); ?></span>
							<span class="screen-reader-text"><?php esc_html_e( '(done)', 'seo-suite' ); ?></span>
						<?php else : ?>
							<a href="<?php echo esc_url( $task['url'] ); ?>"><?php echo esc_html( $task['label'] ); ?></a>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
	<?php endif; ?>

	<section class="seo-card">
		<h2 class="seo-card__title"><?php esc_html_e( 'Site status', 'seo-suite' ); ?></h2>
		<?php if ( ! $alerts ) : ?>
			<p class="seo-status-line"><span class="seo-dot seo-dot--good"></span><?php esc_html_e( 'No problems found. Your SEO setup looks healthy.', 'seo-suite' ); ?></p>
		<?php else : ?>
			<p class="seo-status-line">
				<?php if ( $counts['error'] ) : ?>
					<span class="seo-dot seo-dot--error"></span>
					<?php
					/* translators: %d: number of problems. */
					echo esc_html( sprintf( _n( '%d problem', '%d problems', $counts['error'], 'seo-suite' ), $counts['error'] ) );
					?>
				<?php endif; ?>
				<?php if ( $counts['warning'] ) : ?>
					<span class="seo-dot seo-dot--warning"></span>
					<?php
					/* translators: %d: number of notifications. */
					echo esc_html( sprintf( _n( '%d notification', '%d notifications', $counts['warning'], 'seo-suite' ), $counts['warning'] ) );
					?>
				<?php endif; ?>
			</p>
			<ul class="seo-alert-list">
				<?php foreach ( array_slice( $alerts, 0, 3 ) as $alert ) : ?>
					<li class="seo-alert seo-alert--<?php echo esc_attr( $alert['level'] ); ?>">
						<span class="seo-dot seo-dot--<?php echo esc_attr( $alert['level'] ); ?>"></span>
						<span><?php echo esc_html( $alert['title'] ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
			<p><a class="seo-button seo-button--secondary" href="<?php echo esc_url( Menu::url( 'general', array( 'tab' => 'alerts' ) ) ); ?>"><?php esc_html_e( 'Open alert center', 'seo-suite' ); ?></a></p>
		<?php endif; ?>
	</section>

	<section class="seo-card">
		<h2 class="seo-card__title"><?php esc_html_e( 'Features', 'seo-suite' ); ?></h2>
		<ul class="seo-feature-grid">
			<?php foreach ( $schema['site_features']['fields'] as $field ) : ?>
				<?php $on = ! empty( $features[ $field['key'] ] ); ?>
				<li class="seo-feature">
					<span class="seo-feature__name"><?php echo esc_html( $field['label'] ); ?></span>
					<span class="seo-pill seo-pill--<?php echo $on ? 'on' : 'off'; ?>"><?php echo $on ? esc_html__( 'On', 'seo-suite' ) : esc_html__( 'Off', 'seo-suite' ); ?></span>
				</li>
			<?php endforeach; ?>
		</ul>
		<p><a class="seo-button seo-button--secondary" href="<?php echo esc_url( Menu::url( 'settings', array( 'section' => 'site_features' ) ) ); ?>"><?php esc_html_e( 'Manage features', 'seo-suite' ); ?></a></p>
	</section>

	<section class="seo-card">
		<h2 class="seo-card__title"><?php esc_html_e( 'Database', 'seo-suite' ); ?></h2>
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
	</section>

<?php elseif ( 'wizard' === $tab ) : ?>

	<section class="seo-card seo-wizard" data-seo-wizard data-finish-url="<?php echo esc_url( Menu::url( 'tools', array( 'tab' => 'indexing' ) ) ); ?>">
		<h2 class="seo-card__title"><?php esc_html_e( 'First-time configuration', 'seo-suite' ); ?></h2>
		<ol class="seo-wizard__steps" aria-label="<?php esc_attr_e( 'Steps', 'seo-suite' ); ?>">
			<li class="is-active" data-step-label="1"><?php esc_html_e( 'Your site', 'seo-suite' ); ?></li>
			<li data-step-label="2"><?php esc_html_e( 'Social profiles', 'seo-suite' ); ?></li>
			<li data-step-label="3"><?php esc_html_e( 'Search appearance', 'seo-suite' ); ?></li>
			<li data-step-label="4"><?php esc_html_e( 'Finish', 'seo-suite' ); ?></li>
		</ol>

		<div class="seo-wizard__step is-active" data-step="1">
			<p class="seo-card__desc"><?php esc_html_e( 'Tell search engines who is behind this site.', 'seo-suite' ); ?></p>
			<?php
			Form::field_for( 'site_basics', 'site_name' );
			Form::field_for( 'site_representation', 'company_or_person' );
			Form::field_for( 'site_representation', 'company_name' );
			Form::field_for( 'site_representation', 'company_logo' );
			Form::field_for( 'site_representation', 'person_user_id' );
			?>
		</div>

		<div class="seo-wizard__step" data-step="2" hidden>
			<p class="seo-card__desc"><?php esc_html_e( 'Add the profiles you want search engines to associate with your site. All fields are optional.', 'seo-suite' ); ?></p>
			<?php
			foreach ( array( 'facebook_url', 'instagram_url', 'linkedin_url', 'youtube_url', 'twitter_site' ) as $k ) {
				Form::field_for( 'site_representation', $k );
			}
			?>
		</div>

		<div class="seo-wizard__step" data-step="3" hidden>
			<p class="seo-card__desc"><?php esc_html_e( 'Choose how your pages are presented and which features to use.', 'seo-suite' ); ?></p>
			<?php
			Form::field_for( 'site_basics', 'title_separator' );
			foreach ( array( 'enable_xml_sitemap', 'enable_schema', 'enable_opengraph', 'enable_twitter_card' ) as $k ) {
				Form::field_for( 'site_features', $k );
			}
			Form::field_for( 'site_connections', 'google_verify' );
			?>
		</div>

		<div class="seo-wizard__step" data-step="4" hidden>
			<p class="seo-card__desc"><?php esc_html_e( 'You are all set. One last step: build SEO data for the content you already have, so scores, link counts and suggestions are ready.', 'seo-suite' ); ?></p>
		</div>

		<div class="seo-form__footer">
			<button type="button" class="seo-button seo-button--secondary" data-back hidden><?php esc_html_e( 'Back', 'seo-suite' ); ?></button>
			<button type="button" class="seo-button seo-button--primary" data-next><?php esc_html_e( 'Save and continue', 'seo-suite' ); ?></button>
			<button type="button" class="seo-button seo-button--primary" data-finish hidden><?php esc_html_e( 'Finish and index my content', 'seo-suite' ); ?></button>
			<span class="seo-form__status" data-msg role="status" aria-live="polite"></span>
		</div>
	</section>

<?php else : ?>

	<section class="seo-card">
		<h2 class="seo-card__title"><?php esc_html_e( 'Alert center', 'seo-suite' ); ?></h2>
		<?php if ( ! $alerts ) : ?>
			<p class="seo-status-line"><span class="seo-dot seo-dot--good"></span><?php esc_html_e( 'Nothing needs your attention right now.', 'seo-suite' ); ?></p>
		<?php else : ?>
			<ul class="seo-alert-list seo-alert-list--full">
				<?php foreach ( $alerts as $alert ) : ?>
					<li class="seo-alert seo-alert--<?php echo esc_attr( $alert['level'] ); ?>">
						<span class="seo-dot seo-dot--<?php echo esc_attr( $alert['level'] ); ?>"></span>
						<div>
							<p class="seo-alert__title"><?php echo esc_html( $alert['title'] ); ?></p>
							<p class="seo-alert__text"><?php echo esc_html( $alert['message'] ); ?></p>
							<?php if ( ! empty( $alert['action_url'] ) ) : ?>
								<a class="seo-link" href="<?php echo esc_url( $alert['action_url'] ); ?>"><?php echo esc_html( $alert['action_label'] ); ?></a>
							<?php endif; ?>
						</div>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</section>

<?php endif; ?>
</main>
<?php
View::render( 'partials/footer' );
