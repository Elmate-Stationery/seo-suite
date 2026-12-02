<?php
/**
 * "AI SEO Agent" panel in the post editor. Fills the SEO Suite fields; the author saves as usual.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\AI;

use SEO_Suite\Capabilities;
use SEO_Suite\Admin\Menu;

defined( 'ABSPATH' ) || exit;

final class Metabox {

	private static function visible( $post_type ) {
		return current_user_can( Capabilities::BULK ) && in_array( $post_type, Settings::post_types(), true );
	}

	public static function add( $post_type ) {
		if ( ! self::visible( $post_type ) ) {
			return;
		}
		add_meta_box( 'seo-suite-ai', __( 'AI SEO Agent', 'seo-suite' ), array( __CLASS__, 'render' ), $post_type, 'normal', 'default' );
	}

	/** What is known about this page: index status and protection. Observed values only. */
	private static function facts( $post ) {
		if ( 'publish' !== $post->post_status || ! current_user_can( Capabilities::MANAGE ) ) {
			return;
		}
		$s = \SEO_Suite\Evidence\Index_Status::of( 'post', $post->ID );
		echo '<p><strong>' . esc_html__( 'Google index:', 'seo-suite' ) . '</strong> ' . esc_html( $s ? $s['label'] : __( 'Not checked yet', 'seo-suite' ) );
		if ( $s && '' !== $s['checked_at'] ) {
			/* translators: %s: date */
			echo ' &ndash; ' . esc_html( sprintf( __( 'checked %s', 'seo-suite' ), substr( $s['checked_at'], 0, 10 ) ) );
		}
		if ( '' !== (string) Settings::get( 'gsc_site' ) ) {
			echo ' &ndash; <a href="' . esc_url( \SEO_Suite\Evidence\Index_Status::console_link( get_permalink( $post ) ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open in Search Console', 'seo-suite' ) . '</a>';
		}
		echo '</p>';
		$p = \SEO_Suite\Evidence\Stability::protection( 'post', $post->ID );
		echo '<p>';
		if ( $p['level'] >= 2 ) {
			echo '<span data-seo-protect-now><strong>' . esc_html__( 'Protected page:', 'seo-suite' ) . '</strong> ' . esc_html( $p['why'] ) . '</span> ';
		} elseif ( $p['level'] ) {
			echo '<strong>' . esc_html__( 'Important page:', 'seo-suite' ) . '</strong> ' . esc_html( $p['why'] ) . ' ';
		}
		if ( 2 !== $p['level'] ) { // Protection found in the results ends by itself.
			echo '<button type="button" class="button button-small" data-seo-protect="' . ( 3 === $p['level'] ? '0' : '1' ) . '">' . ( 3 === $p['level'] ? esc_html__( 'Remove protection', 'seo-suite' ) : esc_html__( 'Protect this page', 'seo-suite' ) ) . '</button> <span role="status" aria-live="polite" data-seo-protect-msg></span>';
		}
		echo '</p>';
	}

	public static function render( $post ) {
		self::facts( $post );
		if ( ! Settings::is_configured() ) {
			echo '<p>' . esc_html__( 'Add an API key to let the AI suggest your SEO title, description and keyphrase.', 'seo-suite' );
			if ( current_user_can( Capabilities::MANAGE ) ) {
				echo ' <a href="' . esc_url( Menu::url( 'ai-agent', array( 'tab' => 'settings' ) ) ) . '">' . esc_html__( 'Open AI Agent settings', 'seo-suite' ) . '</a>';
			}
			echo '</p>';
			return;
		}
		if ( Gate::stopped() ) {
			echo '<p>' . esc_html__( 'The AI Agent is switched off, so no AI suggestions are made. Your SEO fields work as usual.', 'seo-suite' );
			if ( current_user_can( Capabilities::MANAGE ) ) {
				echo ' <a href="' . esc_url( Menu::url( 'ai-agent', array( 'tab' => 'settings' ) ) ) . '">' . esc_html__( 'Open AI Agent settings', 'seo-suite' ) . '</a>';
			}
			echo '</p>';
			return;
		}
		?>
		<div class="seo-ai-box" data-seo-ai-box>
			<p class="description"><?php esc_html_e( 'Reads this page (including unsaved changes) and suggests SEO fields. Nothing is saved until you click Update.', 'seo-suite' ); ?></p>
			<p>
				<input type="text" class="regular-text" data-ai-keyword placeholder="<?php esc_attr_e( 'Keyphrase to target (optional)', 'seo-suite' ); ?>" />
				<button type="button" class="button button-primary" data-ai-run><?php esc_html_e( 'Suggest with AI', 'seo-suite' ); ?></button>
				<span class="spinner" data-ai-spin style="float:none"></span>
			</p>
			<p class="seo-ai-msg" data-ai-msg role="status" aria-live="polite"></p>
			<div data-ai-out></div>
			<div class="seo-ai-chat" data-ai-chat>
				<h4><?php esc_html_e( 'Ask for a change', 'seo-suite' ); ?></h4>
				<p class="description"><?php esc_html_e( 'The AI proposes edits to this page. You accept each one, and nothing is saved until you click Update.', 'seo-suite' ); ?></p>
				<div data-ai-log role="log" aria-live="polite"></div>
				<p>
					<textarea class="large-text" rows="2" maxlength="1500" data-ai-ask aria-label="<?php esc_attr_e( 'What should be changed?', 'seo-suite' ); ?>" placeholder="<?php esc_attr_e( 'What should be changed?', 'seo-suite' ); ?>"></textarea>
					<button type="button" class="button" data-ai-send><?php esc_html_e( 'Send', 'seo-suite' ); ?></button>
				</p>
			</div>
		</div>
		<?php
	}

	public static function assets( $hook ) {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		$post = get_post();
		if ( ! $post || ! self::visible( $post->post_type ) ) {
			return;
		}
		if ( 'publish' === $post->post_status && current_user_can( Capabilities::MANAGE ) ) {
			wp_enqueue_script( 'seo-suite-protect', SEO_SUITE_URL . 'assets/js/protect.js', array( 'wp-api-fetch', 'wp-i18n' ), SEO_SUITE_VERSION, true );
			wp_set_script_translations( 'seo-suite-protect', 'seo-suite' );
			wp_localize_script( 'seo-suite-protect', 'seoSuiteProtect', array( 'id' => (int) $post->ID ) );
		}
		if ( ! Settings::is_configured() || Gate::stopped() ) {
			return;
		}
		wp_enqueue_style( 'seo-suite-ai-editor', SEO_SUITE_URL . 'assets/css/ai.css', array(), SEO_SUITE_VERSION );
		wp_enqueue_script( 'seo-suite-ai-metabox', SEO_SUITE_URL . 'assets/js/ai-metabox.js', array( 'wp-i18n' ), SEO_SUITE_VERSION, true );
		wp_set_script_translations( 'seo-suite-ai-metabox', 'seo-suite' );
		wp_localize_script(
			'seo-suite-ai-metabox',
			'seoSuiteAIEditor',
			array(
				'restUrl' => esc_url_raw( rest_url( 'seo-suite/v1/' ) ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
				'postId'  => (int) $post->ID,
				'content' => esc_url_raw( Menu::url( 'ai-agent', array( 'tab' => 'content', 'type' => 'post', 'obj' => (int) $post->ID ) ) ),
				'links'   => esc_url_raw( Menu::url( 'ai-agent', array( 'tab' => 'links' ) ) ),
			)
		);
	}
}
