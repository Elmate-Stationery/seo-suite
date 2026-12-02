<?php
/**
 * AI Agent page. Dashboard, review queue, research and log are rendered by assets/js/ai-agent.js;
 * the settings form is rendered here from AI\Settings::fields().
 *
 * @var string $tab
 */

use SEO_Suite\Admin\Form;
use SEO_Suite\Admin\Menu;
use SEO_Suite\Admin\View;
use SEO_Suite\AI\Secrets;
use SEO_Suite\AI\Settings;
use SEO_Suite\AI\Store;
use SEO_Suite\Options;

defined( 'ABSPATH' ) || exit;

$counts  = Store::counts();
$pending = isset( $counts['pending'] ) ? (int) $counts['pending'] : 0;
$drafts  = \SEO_Suite\Content\Jobs::counts();
$drafts  = ( isset( $drafts['draft'] ) ? $drafts['draft'] : 0 ) + ( isset( $drafts['questions'] ) ? $drafts['questions'] : 0 );
$manage  = current_user_can( \SEO_Suite\Capabilities::MANAGE );

View::render( 'partials/header', array( 'page_title' => __( 'AI Agent', 'seo-suite' ) ) );
$alerts = \SEO_Suite\Evidence\Alerts::open();
$rivals = \SEO_Suite\Evidence\Alerts::open( 'competitor' );
$nav    = array(
	array( __( 'Work', 'seo-suite' ), array( 'dashboard' => __( 'Dashboard', 'seo-suite' ), 'review' => __( 'Review queue', 'seo-suite' ), 'content' => __( 'Content', 'seo-suite' ), 'links' => __( 'Links', 'seo-suite' ), 'assistant' => __( 'Assistant', 'seo-suite' ) ) ),
	array( __( 'Research', 'seo-suite' ), array( 'insights' => __( 'Insights & tools', 'seo-suite' ), 'research' => __( 'Keyword research', 'seo-suite' ), 'competitors' => __( 'Competitors', 'seo-suite' ) ) ),
	array( __( 'Results', 'seo-suite' ), array( 'results' => __( 'Results & indexing', 'seo-suite' ), 'log' => __( 'Activity log', 'seo-suite' ) ) ),
	array( __( 'Setup', 'seo-suite' ), array( 'settings' => __( 'Settings', 'seo-suite' ) ) ),
);
$badges = array( 'review' => array( $pending, __( 'waiting for review', 'seo-suite' ) ), 'content' => array( $drafts, __( 'open drafts', 'seo-suite' ) ), 'competitors' => array( $rivals, __( 'new alerts', 'seo-suite' ) ), 'results' => array( $alerts, __( 'new alerts', 'seo-suite' ) ) );
?>
<nav class="seo-nav" aria-label="<?php esc_attr_e( 'AI Agent sections', 'seo-suite' ); ?>">
	<?php foreach ( $nav as $n => $group ) : ?>
		<?php
		$links = $manage ? $group[1] : array_intersect_key( $group[1], array_flip( array( 'content', 'links', 'review' ) ) );
		if ( ! $links ) {
			continue;
		}
		?>
		<p class="seo-ai-nav__group" id="seo-ai-nav-<?php echo (int) $n; ?>"><?php echo esc_html( $group[0] ); ?></p>
		<ul class="seo-nav__list" aria-labelledby="seo-ai-nav-<?php echo (int) $n; ?>">
			<?php foreach ( $links as $key => $label ) : ?>
				<li>
					<a class="seo-nav__link<?php echo $key === $tab ? ' is-active' : ''; ?>" href="<?php echo esc_url( Menu::url( 'ai-agent', 'dashboard' === $key ? array() : array( 'tab' => $key ) ) ); ?>"<?php echo $key === $tab ? ' aria-current="page"' : ''; ?>>
						<?php echo esc_html( $label ); ?>
						<?php if ( ! empty( $badges[ $key ][0] ) ) : ?>
							<span class="seo-nav__badge seo-nav__badge--alert"><?php echo (int) $badges[ $key ][0]; ?><span class="screen-reader-text"> <?php echo esc_html( $badges[ $key ][1] ); ?></span></span>
						<?php endif; ?>
					</a>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endforeach; ?>
</nav>
<main class="seo-main">
<?php if ( 'settings' !== $tab ) : ?>
	<?php
	$config = array(
		'tab'          => $tab,
		'settingsUrl'  => Menu::url( 'ai-agent', array( 'tab' => 'settings' ) ),
		'reviewUrl'    => Menu::url( 'ai-agent', array( 'tab' => 'review' ) ),
		'contentUrl'   => Menu::url( 'ai-agent', array( 'tab' => 'content' ) ),
		'manage'       => $manage,
		// phpcs:ignore WordPress.Security.NonceVerification
		'start'        => array( 'opportunity' => isset( $_GET['opportunity'] ) ? absint( $_GET['opportunity'] ) : 0, 'type' => isset( $_GET['type'] ) && 'term' === $_GET['type'] ? 'term' : 'post', 'obj' => isset( $_GET['obj'] ) ? absint( $_GET['obj'] ) : 0, 'job' => isset( $_GET['job'] ) ? absint( $_GET['job'] ) : 0 ),
		'configured'   => Settings::is_configured(),
		'ownTabs'      => array_keys( \SEO_Suite\AI\Agent::SCREENS ),
		'pages'        => array(),
	);
	if ( in_array( $tab, array( 'research', 'insights' ), true ) ) {
		$posts = get_posts(
			array(
				'post_type'        => Settings::post_types() ? Settings::post_types() : 'page',
				'post_status'      => 'publish',
				'numberposts'      => 150,
				'orderby'          => 'modified',
				'order'            => 'DESC',
				'suppress_filters' => true,
			)
		);
		foreach ( $posts as $p ) {
			if ( current_user_can( 'edit_post', $p->ID ) ) {
				$config['pages'][] = array( 'id' => $p->ID, 'title' => wp_strip_all_tags( get_the_title( $p ) ) );
			}
		}
	}
	?>
	<div data-ai-app data-config="<?php echo esc_attr( wp_json_encode( $config ) ); ?>">
		<p class="seo-card__desc"><?php esc_html_e( 'Loading…', 'seo-suite' ); ?></p>
	</div>
<?php else : ?>
	<?php
	$values = Settings::form();
	$groups = Settings::groups();
	$fields = Settings::fields();
	$off    = \SEO_Suite\AI\Gate::stopped();
	?>
	<section class="seo-card seo-ai-master<?php echo $off ? ' is-off' : ' is-on'; ?>" data-ai-master-card>
		<h2 class="seo-card__title"><?php echo $off ? esc_html__( 'The AI Agent is off', 'seo-suite' ) : esc_html__( 'The AI Agent is on', 'seo-suite' ); ?></h2>
		<?php if ( $off ) : ?>
			<?php
			$by = $off['by'] ? get_userdata( (int) $off['by'] ) : false;
			/* translators: 1: user name, 2: date and time */
			$said = sprintf( __( 'Switched off by %1$s on %2$s.', 'seo-suite' ), $by ? $by->display_name : __( 'someone', 'seo-suite' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $off['at'] ) );
			?>
			<p class="seo-card__desc"><?php echo esc_html( $said . ( '' !== $off['why'] ? ' ' . $off['why'] : '' ) ); ?></p>
			<p class="seo-card__desc"><?php esc_html_e( 'Nothing is sent to the AI: no suggestions, drafts, image texts, reports or questions, and none of its background work runs. Waiting work is kept. SEO Suite itself (titles you write, redirects, schema, sitemaps, Search Console) works as usual.', 'seo-suite' ); ?></p>
		<?php else : ?>
			<p class="seo-card__desc"><?php esc_html_e( 'Each AI feature below can be switched on or off on its own. Switching the AI Agent off stops all of them at once, including background work, until someone switches it on again.', 'seo-suite' ); ?></p>
		<?php endif; ?>
		<div class="seo-ai-row">
			<?php if ( $off ) : ?>
				<button type="button" class="seo-button seo-button--primary" data-ai-master="on"><?php esc_html_e( 'Switch the AI Agent on', 'seo-suite' ); ?></button>
			<?php else : ?>
				<label class="screen-reader-text" for="seo-ai-master-why"><?php esc_html_e( 'Reason (optional)', 'seo-suite' ); ?></label>
				<input type="text" id="seo-ai-master-why" class="regular-text" maxlength="200" placeholder="<?php esc_attr_e( 'Reason (optional)', 'seo-suite' ); ?>" data-ai-master-why>
				<button type="button" class="seo-button" data-ai-master="off"><?php esc_html_e( 'Switch the AI Agent off', 'seo-suite' ); ?></button>
			<?php endif; ?>
			<span class="seo-form__status" role="status" data-ai-master-status></span>
		</div>
	</section>
	<section class="seo-card">
		<h2 class="seo-card__title"><?php esc_html_e( 'AI Agent settings', 'seo-suite' ); ?></h2>
		<p class="seo-card__desc"><?php esc_html_e( 'Page text is sent to the AI provider you choose. Only enable content types you are comfortable sending, and review the provider\'s data policy.', 'seo-suite' ); ?></p>
		<div class="seo-ai-set">
		<ul class="seo-ai-toc" aria-label="<?php esc_attr_e( 'Sections of the settings', 'seo-suite' ); ?>">
			<?php foreach ( $groups as $gid => $group ) : ?>
				<li><a href="#seo-ai-set-<?php echo esc_attr( $gid ); ?>"><?php echo esc_html( $group[0] ); ?></a></li>
			<?php endforeach; ?>
		</ul>
		<form class="seo-form" data-ai-settings novalidate>
			<?php foreach ( $groups as $gid => $group ) : ?>
				<section class="seo-ai-sect" id="seo-ai-set-<?php echo esc_attr( $gid ); ?>">
				<h3 class="seo-ai__h3"><?php echo esc_html( $group[0] ); ?></h3>
				<?php if ( '' !== $group[1] ) : ?>
					<p class="seo-card__desc"><?php echo esc_html( $group[1] ); ?></p>
				<?php endif; ?>

				<?php
				if ( 'automation' === $gid && ! Settings::budget_confirmed() ) {
					$preset = Settings::all();
					if ( (float) $preset['daily_budget'] > 0 || (float) $preset['monthly_budget'] > 0 ) {
						/* translators: 1: USD per day, 2: USD per month */
						$say = sprintf( __( 'No budget entered yet, so nothing runs by itself. For work you start yourself, $%1$s per day and $%2$s per month apply.', 'seo-suite' ), number_format( (float) $preset['daily_budget'], 2 ), number_format( (float) $preset['monthly_budget'], 2 ) );
					} else {
						$say = __( 'No budget entered yet, so nothing runs by itself.', 'seo-suite' );
					}
					echo '<div class="seo-ai-note seo-ai-note--info">' . esc_html( $say ) . '</div>';
				}
				foreach ( $fields as $field ) {
					if ( $field['group'] === $gid ) {
						Form::field( $field, isset( $values[ $field['key'] ] ) ? $values[ $field['key'] ] : '' );
					}
				}
				?>

				<?php if ( 'connection' === $gid ) : ?>
					<?php foreach ( Settings::providers() as $pid => $pm ) : ?>
						<div class="seo-ai-prov" data-ai-provider="<?php echo esc_attr( $pid ); ?>"<?php echo $pid === $values['provider'] ? '' : ' hidden'; ?>>
							<?php Form::field( Settings::field( $pid . '_model' ), isset( $values[ $pid . '_model' ] ) ? $values[ $pid . '_model' ] : '' ); ?>
							<div class="seo-field">
								<label class="seo-field__label" for="seo-ai-key-<?php echo esc_attr( $pid ); ?>"><?php echo esc_html( $pm['key_label'] ); ?></label>
								<?php if ( 'constant' === Secrets::source( $pid ) ) : ?>
									<p class="seo-field__help"><?php echo esc_html( sprintf( /* translators: %s: constant name */ __( 'Set in wp-config.php (%s). This is the most secure option.', 'seo-suite' ), 'SEO_SUITE_' . strtoupper( $pid ) . '_KEY' ) ); ?></p>
								<?php else : ?>
									<input type="password" class="seo-input" id="seo-ai-key-<?php echo esc_attr( $pid ); ?>" name="key_<?php echo esc_attr( $pid ); ?>" autocomplete="new-password" spellcheck="false" placeholder="<?php echo esc_attr( Secrets::has( $pid ) ? Secrets::hint( $pid ) . ' — ' . __( 'saved. Type to replace.', 'seo-suite' ) : __( 'Paste your API key', 'seo-suite' ) ); ?>">
									<p class="seo-field__help"><?php echo esc_html( sprintf( /* translators: %s: constant name */ __( 'Stored encrypted. For best security define %s in wp-config.php instead.', 'seo-suite' ), 'SEO_SUITE_' . strtoupper( $pid ) . '_KEY' ) ); ?></p>
									<?php if ( Secrets::has( $pid ) ) : ?>
										<label class="seo-ai__clear"><input type="checkbox" name="clear_<?php echo esc_attr( $pid ); ?>" value="1"> <?php esc_html_e( 'Remove the saved key', 'seo-suite' ); ?></label>
									<?php endif; ?>
								<?php endif; ?>
								<p class="seo-field__help"><?php echo esc_html( $pm['web'] ? __( 'Supports web search (used for trending keywords and competitor discovery).', 'seo-suite' ) : __( 'No built-in web search: keyword research uses autocomplete and the model\'s own knowledge; paste competitor URLs yourself.', 'seo-suite' ) ); ?></p>
							</div>
						</div>
					<?php endforeach; ?>
				<?php endif; ?>

				<?php if ( 'insights' === $gid ) : ?>
					<div class="seo-field">
						<label class="seo-field__label" for="seo-ai-key-gsc"><?php esc_html_e( 'Search Console service account (JSON)', 'seo-suite' ); ?></label>
						<?php if ( 'constant' === Secrets::source( 'gsc' ) ) : ?>
							<p class="seo-field__help"><?php esc_html_e( 'Set in wp-config.php (SEO_SUITE_GSC_KEY).', 'seo-suite' ); ?></p>
						<?php else : ?>
							<textarea class="seo-input seo-input--mono" rows="4" id="seo-ai-key-gsc" name="key_gsc" autocomplete="off" spellcheck="false" placeholder="<?php echo esc_attr( Secrets::has( 'gsc' ) ? Secrets::hint( 'gsc' ) . ' — ' . __( 'saved. Paste a new JSON file to replace.', 'seo-suite' ) : '{ "type": "service_account", ... }' ); ?>"></textarea>
							<p class="seo-field__help"><?php esc_html_e( 'Create a service account in Google Cloud, enable the Search Console API, download its JSON key, then add its client_email as a user with Full permission in Search Console (Restricted is enough for search figures, but not for index checks). The plugin only reads. Stored encrypted.', 'seo-suite' ); ?></p>
							<?php if ( Secrets::has( 'gsc' ) ) : ?>
								<label class="seo-ai__clear"><input type="checkbox" name="clear_gsc" value="1"> <?php esc_html_e( 'Remove the saved service account', 'seo-suite' ); ?></label>
							<?php endif; ?>
						<?php endif; ?>
					</div>
					<div class="seo-field">
						<label class="seo-field__label" for="seo-ai-key-dataforseo"><?php esc_html_e( 'Keyword service: DataForSEO login:password', 'seo-suite' ); ?></label>
						<?php if ( 'constant' === Secrets::source( 'dataforseo' ) ) : ?>
							<p class="seo-field__help"><?php esc_html_e( 'Set in wp-config.php (SEO_SUITE_DATAFORSEO_KEY).', 'seo-suite' ); ?></p>
						<?php else : ?>
							<input type="password" class="seo-input" id="seo-ai-key-dataforseo" name="key_dataforseo" autocomplete="new-password" spellcheck="false" placeholder="<?php echo esc_attr( Secrets::has( 'dataforseo' ) ? Secrets::hint( 'dataforseo' ) . ' — ' . __( 'saved. Type to replace.', 'seo-suite' ) : 'login:password' ); ?>">
							<p class="seo-field__help"><?php esc_html_e( 'Optional. Delivers search volume and difficulty. It is only asked when you press a button, and it charges for each question. Without a service these figures stay empty; they are never estimated.', 'seo-suite' ); ?></p>
							<?php if ( Secrets::has( 'dataforseo' ) ) : ?>
								<label class="seo-ai__clear"><input type="checkbox" name="clear_dataforseo" value="1"> <?php esc_html_e( 'Remove the saved login', 'seo-suite' ); ?></label>
							<?php endif; ?>
						<?php endif; ?>
					</div>
					<p class="seo-field__help"><?php echo esc_html( sprintf( /* translators: %s: URL */ __( 'Agent (MCP) endpoint: %s', 'seo-suite' ), rest_url( 'seo-suite/v1/mcp' ) ) ); ?></p>
				<?php endif; ?>

				<?php if ( 'scope' === $gid ) : ?>
					<p class="seo-field__label"><?php esc_html_e( 'Content types the agent may work on', 'seo-suite' ); ?></p>
					<?php
					foreach ( Options::post_types() as $slug ) {
						$obj = get_post_type_object( $slug );
						Form::field(
							array( 'key' => 'post_types[' . $slug . ']', 'type' => 'toggle', 'label' => $obj->labels->name . ' (' . $slug . ')', 'help' => '' ),
							in_array( $slug, (array) $values['post_types'], true )
						);
					}
					?>
				<?php endif; ?>
				</section>
			<?php endforeach; ?>

			<div class="seo-form__footer">
				<button type="submit" class="seo-button seo-button--primary"><?php esc_html_e( 'Save changes', 'seo-suite' ); ?></button>
				<button type="button" class="seo-button seo-button--secondary" data-ai-test><?php esc_html_e( 'Save and test connection', 'seo-suite' ); ?></button>
				<span class="seo-form__status" role="status" aria-live="polite"></span>
			</div>
		</form>
		</div>
	</section>
<?php endif; ?>
</main>
<?php
View::render( 'partials/footer' );
