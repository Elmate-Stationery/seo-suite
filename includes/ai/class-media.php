<?php
/**
 * AI image texts in the Media Library: a review box on the image edit screen, a button in the
 * media window and a bulk action in the list view. Suggestions are only saved when a person accepts them.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\AI;

use SEO_Suite\Capabilities;
use SEO_Suite\Admin\Menu;
use SEO_Suite\Evidence\Audit;

defined( 'ABSPATH' ) || exit;

final class Media {

	const BULK = 'seo_suite_ai_images';

	public function register() {
		add_action( 'add_meta_boxes_attachment', array( __CLASS__, 'add' ), 20 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ), 30 );
		add_filter( 'attachment_fields_to_edit', array( __CLASS__, 'field' ), 20, 2 );
		add_filter( 'bulk_actions-upload', array( __CLASS__, 'add_bulk' ) );
		add_filter( 'handle_bulk_actions-upload', array( __CLASS__, 'handle_bulk' ), 10, 3 );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
	}

	/** People who work with the AI. */
	private static function team() {
		return current_user_can( Capabilities::MANAGE ) || current_user_can( Capabilities::REVIEW ) || current_user_can( Capabilities::BULK );
	}

	/** The feature is on, the person works with the AI and may edit this image. The master switch is checked by the caller. */
	public static function visible( $id ) {
		return Image_Agent::on() && self::team() && current_user_can( 'edit_post', (int) $id ) && null !== Image_Agent::image( $id );
	}

	/* Edit screen --------------------------------------------------------- */

	public static function add( $post ) {
		if ( ! $post || ! self::visible( $post->ID ) ) {
			return;
		}
		add_meta_box( 'seo-suite-ai-image', __( 'AI image texts', 'seo-suite' ), array( __CLASS__, 'render' ), 'attachment', 'normal', 'high' );
	}

	public static function render( $post ) {
		$settings = current_user_can( Capabilities::MANAGE ) ? ' <a href="' . esc_url( Menu::url( 'ai-agent', array( 'tab' => 'settings' ) ) ) . '">' . esc_html__( 'Open AI Agent settings', 'seo-suite' ) . '</a>' : '';
		if ( Gate::stopped() ) {
			echo '<p>' . esc_html__( 'The AI Agent is switched off, so no AI suggestions are made. You can edit the image texts as usual.', 'seo-suite' ) . $settings . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
			return;
		}
		if ( ! Settings::is_configured() ) {
			echo '<p>' . esc_html__( 'Connect an AI provider to get suggestions for this image.', 'seo-suite' ) . $settings . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
			return;
		}
		?>
		<div class="seo-ai-box seo-ai-image" data-seo-ai-image="<?php echo (int) $post->ID; ?>">
			<p class="description"><?php esc_html_e( 'The AI looks at this image and suggests a title, alt text, caption and description. You review each one; nothing changes until you accept it.', 'seo-suite' ); ?></p>
			<p class="seo-ai-image-actions">
				<button type="button" class="button button-primary" data-img-suggest><?php esc_html_e( 'Suggest texts', 'seo-suite' ); ?></button>
				<button type="button" class="button" data-img-again hidden><?php esc_html_e( 'Ask the AI again', 'seo-suite' ); ?></button>
				<span class="spinner" data-img-spin style="float:none"></span>
			</p>
			<p class="seo-ai-msg" data-img-msg role="status" aria-live="polite"></p>
			<div data-img-out></div>
		</div>
		<?php
	}

	/* Media window -------------------------------------------------------- */

	/** A button in the media window's details. Not on the edit screen, which has the full box. */
	public static function field( $fields, $post ) {
		if ( did_action( 'add_meta_boxes_attachment' ) || ! $post || Gate::stopped() || ! Settings::is_configured() || ! self::visible( $post->ID ) ) {
			return $fields;
		}
		$edit = get_edit_post_link( $post->ID, 'raw' );
		$html = '<span data-seo-ai-image-modal="' . (int) $post->ID . '">'
			. '<button type="button" class="button button-small" data-img-modal-ask>' . esc_html__( 'Suggest SEO texts', 'seo-suite' ) . '</button> '
			. '<a href="' . esc_url( $edit . '#seo-suite-ai-image' ) . '">' . esc_html__( 'Review suggestions', 'seo-suite' ) . '</a>'
			. '<span class="description" data-img-modal-msg role="status" aria-live="polite" style="display:block;margin-top:4px"></span>'
			. '</span>';
		$fields['seo_suite_ai_image'] = array(
			'label' => __( 'AI image texts', 'seo-suite' ),
			'input' => 'html',
			'html'  => $html,
		);
		return $fields;
	}

	/* Assets -------------------------------------------------------------- */

	public static function assets( $hook ) {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php', 'upload.php' ), true ) ) {
			return;
		}
		if ( ! Image_Agent::on() || ! self::team() || Gate::stopped() || ! Settings::is_configured() ) {
			return;
		}
		$post = 'post.php' === $hook ? get_post() : null;
		$id   = $post && 'attachment' === $post->post_type && self::visible( $post->ID ) ? (int) $post->ID : 0;
		wp_enqueue_style( 'seo-suite-ai-editor', SEO_SUITE_URL . 'assets/css/ai.css', array(), SEO_SUITE_VERSION );
		wp_enqueue_script( 'seo-suite-ai-image', SEO_SUITE_URL . 'assets/js/ai-image.js', array( 'wp-i18n' ), SEO_SUITE_VERSION, true );
		wp_set_script_translations( 'seo-suite-ai-image', 'seo-suite' );
		wp_localize_script(
			'seo-suite-ai-image',
			'seoSuiteAIImage',
			array(
				'restUrl' => esc_url_raw( rest_url( 'seo-suite/v1/' ) ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
				'id'      => $id,
				'queue'   => current_user_can( Capabilities::MANAGE ) ? esc_url_raw( Menu::url( 'ai-agent', array( 'tab' => 'dashboard' ) ) ) : '',
				'review'  => esc_url_raw( Menu::url( 'ai-agent', array( 'tab' => 'review' ) ) ),
			)
		);
	}

	/* Bulk action (Media Library list view) -------------------------------- */

	public static function add_bulk( $actions ) {
		if ( current_user_can( Capabilities::BULK ) && Image_Agent::on() && ! Gate::stopped() && Settings::is_configured() ) {
			$actions[ self::BULK ] = __( 'Suggest AI image texts (add to queue)', 'seo-suite' );
		}
		return $actions;
	}

	public static function handle_bulk( $redirect, $action, $ids ) {
		if ( self::BULK !== $action ) {
			return $redirect;
		}
		$redirect = remove_query_arg( array( 'seo_suite_img_q', 'seo_suite_img_s', 'seo_suite_img_p', 'seo_suite_img_e' ), $redirect );
		if ( ! current_user_can( Capabilities::BULK ) ) {
			return add_query_arg( 'seo_suite_img_e', 'forbidden', $redirect );
		}
		$res = Image_Agent::enqueue_many( array_slice( array_map( 'absint', (array) $ids ), 0, 200 ) );
		if ( is_wp_error( $res ) ) {
			return add_query_arg( 'seo_suite_img_e', sanitize_key( str_replace( 'seo_suite_ai_', '', $res->get_error_code() ) ), $redirect );
		}
		Audit::log( 'image_enqueue', array( 'queued' => $res['queued'], 'skipped' => $res['skipped'] ), 'image', 0 );
		return add_query_arg(
			array(
				'seo_suite_img_q' => (int) $res['queued'],
				'seo_suite_img_s' => (int) $res['skipped'],
				'seo_suite_img_p' => (int) $res['paid'],
			),
			$redirect
		);
	}

	public static function notice() {
		// phpcs:disable WordPress.Security.NonceVerification
		if ( isset( $_GET['seo_suite_img_e'] ) ) {
			$why  = sanitize_key( wp_unslash( $_GET['seo_suite_img_e'] ) );
			$text = array(
				'stopped'   => __( 'The AI Agent is switched off, so no images were added to the queue.', 'seo-suite' ),
				'media_off' => __( 'AI image texts are switched off, so no images were added to the queue.', 'seo-suite' ),
				'nokey'     => __( 'Connect an AI provider first. No images were added to the queue.', 'seo-suite' ),
				'novision'  => __( 'The chosen AI provider cannot look at images, so no images were added to the queue.', 'seo-suite' ),
			);
			echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html( isset( $text[ $why ] ) ? $text[ $why ] : __( 'No images were added to the queue.', 'seo-suite' ) ) . '</p></div>';
			return;
		}
		if ( ! isset( $_GET['seo_suite_img_q'] ) ) {
			return;
		}
		$n    = absint( $_GET['seo_suite_img_q'] );
		$skip = isset( $_GET['seo_suite_img_s'] ) ? absint( $_GET['seo_suite_img_s'] ) : 0;
		$paid = isset( $_GET['seo_suite_img_p'] ) ? absint( $_GET['seo_suite_img_p'] ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification
		echo '<div class="notice notice-success is-dismissible"><p>';
		/* translators: %d: number of images */
		echo esc_html( sprintf( _n( '%d image added to the AI queue.', '%d images added to the AI queue.', $n, 'seo-suite' ), $n ) );
		if ( $skip ) {
			/* translators: %d: number of files */
			echo ' ' . esc_html( sprintf( _n( '%d file was left out (not a readable image, no permission, or already waiting).', '%d files were left out (not readable images, no permission, or already waiting).', $skip, 'seo-suite' ), $skip ) );
		}
		if ( $n > $paid ) {
			echo ' ' . esc_html__( 'Images the AI has already seen use the kept answer and cost nothing.', 'seo-suite' );
		}
		$e = $paid > 0 ? Budget::estimate( $paid, 'image' ) : array();
		if ( isset( $e['low'] ) ) {
			/* translators: 1: USD, 2: USD */
			echo ' ' . esc_html( sprintf( __( 'Expected cost: $%1$s to $%2$s.', 'seo-suite' ), $e['low'], $e['high'] ) );
		}
		echo ' ' . esc_html__( 'They are handled one at a time by the AI Agent queue. Each suggestion waits for your review on the image screen or on the Review page.', 'seo-suite' );
		$url = Menu::url( 'ai-agent', array( 'tab' => 'dashboard' ) );
		if ( current_user_can( Capabilities::MANAGE ) ) {
			echo ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Open AI Agent', 'seo-suite' ) . '</a>';
		}
		echo '</p></div>';
	}
}
