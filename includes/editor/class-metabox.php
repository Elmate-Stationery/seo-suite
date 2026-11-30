<?php
/**
 * Post editor meta box: keyphrase, snippet, analysis, advanced, schema and social tabs.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Editor;

use SEO_Suite\Capabilities;
use SEO_Suite\Frontend\Replace_Vars;
use SEO_Suite\Meta;
use SEO_Suite\Options;
use SEO_Suite\Primary_Term;
use SEO_Suite\Settings_Schema;

defined( 'ABSPATH' ) || exit;

final class Metabox {

	const NONCE = 'seo_suite_metabox';

	/** Keys that need the advanced capability. */
	private static function advanced_keys() {
		return array( 'canonical', 'noindex', 'sitemap_exclude', 'nofollow', 'noarchive', 'noimageindex', 'nosnippet', 'breadcrumb_title', 'schema_page', 'schema_article' );
	}

	public function register() {
		add_action( 'add_meta_boxes', array( $this, 'add' ) );
		add_action( 'save_post', array( $this, 'save' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
	}

	private function enabled_for( $post_type ) {
		return in_array( $post_type, Options::post_types(), true ) && Options::post_type( $post_type )['display_metabox'];
	}

	public function add( $post_type ) {
		if ( ! $this->enabled_for( $post_type ) ) {
			return;
		}
		add_meta_box( 'seo-suite-metabox', __( 'SEO Suite', 'seo-suite' ), array( $this, 'render' ), $post_type, 'normal', 'high' );
	}

	/* Saving --------------------------------------------------------------- */

	public function save( $post_id, $post ) {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) || ! $this->enabled_for( $post->post_type ) ) {
			return;
		}

		$input    = isset( $_POST['seo_suite'] ) && is_array( $_POST['seo_suite'] ) ? wp_unslash( $_POST['seo_suite'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$advanced = current_user_can( Capabilities::ADVANCED );

		foreach ( array_keys( Meta::schema() ) as $key ) {
			if ( ! array_key_exists( $key, $input ) ) {
				continue;
			}
			if ( in_array( $key, self::advanced_keys(), true ) && ! $advanced ) {
				continue;
			}
			Meta::set_post( $post_id, $key, $input[ $key ] );
		}

		if ( isset( $_POST['seo_suite_primary_term'] ) && is_array( $_POST['seo_suite_primary_term'] ) ) {
			foreach ( wp_unslash( $_POST['seo_suite_primary_term'] ) as $taxonomy => $term_id ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
				$taxonomy = sanitize_key( $taxonomy );
				if ( in_array( $taxonomy, Primary_Term::taxonomies_for( $post->post_type ), true ) ) {
					Primary_Term::set( $post_id, $taxonomy, $term_id );
				}
			}
		}
	}

	/* Assets --------------------------------------------------------------- */

	public function assets( $hook ) {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		$post = get_post();
		if ( ! $post || ! $this->enabled_for( $post->post_type ) ) {
			return;
		}

		wp_enqueue_media();
		wp_enqueue_style( 'seo-suite-metabox', SEO_SUITE_URL . 'assets/css/metabox.css', array(), SEO_SUITE_VERSION );
		wp_enqueue_script( 'seo-suite-analysis', SEO_SUITE_URL . 'assets/js/analysis.js', array( 'wp-i18n' ), SEO_SUITE_VERSION, true );
		wp_enqueue_script( 'seo-suite-metabox', SEO_SUITE_URL . 'assets/js/metabox.js', array( 'seo-suite-analysis', 'wp-i18n', 'wp-data' ), SEO_SUITE_VERSION, true );
		wp_set_script_translations( 'seo-suite-metabox', 'seo-suite' );
		wp_set_script_translations( 'seo-suite-analysis', 'seo-suite' );

		$sample   = get_sample_permalink( $post->ID );
		$thumb_id = (int) get_post_thumbnail_id( $post );
		$thumb    = $thumb_id ? (string) wp_get_attachment_image_url( $thumb_id, 'medium' ) : '';
		$thumb_alt = $thumb_id ? (string) get_post_meta( $thumb_id, '_wp_attachment_image_alt', true ) : '';
		$gallery  = array();
		if ( 'product' === $post->post_type ) {
			// WooCommerce gallery images (the product image is the featured image).
			foreach ( array_filter( array_map( 'absint', explode( ',', (string) get_post_meta( $post->ID, '_product_image_gallery', true ) ) ) ) as $gid ) {
				$gallery[] = array(
					'id'    => $gid,
					'thumb' => (string) wp_get_attachment_image_url( $gid, 'medium' ),
					'alt'   => (string) get_post_meta( $gid, '_wp_attachment_image_alt', true ),
				);
			}
		}
		$pt     = Options::post_type( $post->post_type );
		$prim   = Primary_Term::term( $post->ID, 'category' );

		wp_localize_script(
			'seo-suite-metabox',
			'seoSuiteEditor',
			array(
				'restUrl'       => esc_url_raw( rest_url( 'seo-suite/v1/' ) ),
				'wpRestUrl'     => esc_url_raw( rest_url( 'wp/v2/' ) ),
				'nonce'         => wp_create_nonce( 'wp_rest' ),
				'thumbnail'     => $thumb,
				'thumbnailId'   => $thumb_id,
				'thumbnailAlt'  => $thumb_alt,
				'gallery'       => $gallery,
				'postId'        => (int) $post->ID,
				'postType'      => $post->post_type,
				'siteName'      => Replace_Vars::site_name(),
				'siteDesc'      => wp_specialchars_decode( get_bloginfo( 'description' ), ENT_QUOTES ),
				'sep'           => Replace_Vars::sep(),
				'home'          => home_url( '/' ),
				'permalink'     => $sample[0],
				'slug'          => $sample[1],
				'titleTemplate' => $pt['title'],
				'descTemplate'  => $pt['description'],
				'primaryTerm'   => $prim ? $prim->name : '',
				'authorName'    => get_the_author_meta( 'display_name', $post->post_author ),
				'currentYear'   => wp_date( 'Y' ),
				'currentMonth'  => wp_date( 'F' ),
				'ptSingle'      => get_post_type_object( $post->post_type )->labels->singular_name,
				'ptPlural'      => get_post_type_object( $post->post_type )->labels->name,
				'extraContent'  => (string) apply_filters( 'seo_suite_extra_content', '', $post ),
				'features'      => array(
					'seo'         => Options::enabled( 'enable_seo_analysis' ),
					'readability' => Options::enabled( 'enable_readability_analysis' ),
					'inclusive'   => Options::enabled( 'enable_inclusive_language' ),
					'cornerstone' => Options::enabled( 'enable_cornerstone_content' ),
					'insights'    => Options::enabled( 'enable_metabox_insights' ),
					'links'       => Options::enabled( 'enable_link_suggestions' ),
				),
			)
		);
	}

	/* Rendering ------------------------------------------------------------ */

	private static function field_name( $key ) {
		return 'seo_suite[' . $key . ']';
	}

	private static function row( $label, $control, $help = '' ) {
		echo '<div class="seo-mb-row"><label class="seo-mb-label">' . esc_html( $label ) . '</label><div class="seo-mb-control">' . $control . ( $help ? '<p class="seo-mb-help">' . esc_html( $help ) . '</p>' : '' ) . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	private static function text( $key, $value, $attrs = '' ) {
		return '<input type="text" class="widefat" name="' . esc_attr( self::field_name( $key ) ) . '" id="seo-f-' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '" ' . $attrs . ' />';
	}

	private static function area( $key, $value, $rows = 3 ) {
		return '<textarea class="widefat" rows="' . (int) $rows . '" name="' . esc_attr( self::field_name( $key ) ) . '" id="seo-f-' . esc_attr( $key ) . '">' . esc_textarea( $value ) . '</textarea>';
	}

	private static function flag( $key, $value, $label ) {
		return '<input type="hidden" name="' . esc_attr( self::field_name( $key ) ) . '" value="" /><label><input type="checkbox" name="' . esc_attr( self::field_name( $key ) ) . '" value="1" id="seo-f-' . esc_attr( $key ) . '" ' . checked( '1', (string) $value, false ) . ' /> ' . esc_html( $label ) . '</label>';
	}

	private static function select( $key, $value, array $options ) {
		$html = '<select name="' . esc_attr( self::field_name( $key ) ) . '" id="seo-f-' . esc_attr( $key ) . '">';
		foreach ( $options as $v => $l ) {
			$html .= '<option value="' . esc_attr( $v ) . '"' . selected( (string) $value, (string) $v, false ) . '>' . esc_html( $l ) . '</option>';
		}
		return $html . '</select>';
	}

	private static function image( $prefix, $url, $id ) {
		return '<div class="seo-mb-image" data-seo-image>'
			. '<input type="hidden" name="' . esc_attr( self::field_name( $prefix . '_image' ) ) . '" value="' . esc_attr( $url ) . '" data-seo-image-url />'
			. '<input type="hidden" name="' . esc_attr( self::field_name( $prefix . '_image_id' ) ) . '" value="' . esc_attr( $id ) . '" data-seo-image-id />'
			. '<img src="' . esc_url( $url ) . '" alt="" data-seo-image-preview' . ( $url ? '' : ' hidden' ) . ' />'
			. '<button type="button" class="button" data-seo-image-pick>' . esc_html__( 'Choose image', 'seo-suite' ) . '</button> '
			. '<button type="button" class="button-link" data-seo-image-clear' . ( $url ? '' : ' hidden' ) . '>' . esc_html__( 'Remove', 'seo-suite' ) . '</button></div>';
	}

	public function render( $post ) {
		wp_nonce_field( self::NONCE, self::NONCE );
		$id       = $post->ID;
		$f        = Options::section( 'site_features' );
		$advanced = current_user_can( Capabilities::ADVANCED );
		$pt       = Options::post_type( $post->post_type );

		$m = array();
		foreach ( array_keys( Meta::schema() ) as $key ) {
			$m[ $key ] = Meta::post( $id, $key );
		}
		$tabs = array(
			'general' => __( 'SEO', 'seo-suite' ),
		);
		if ( $advanced ) {
			$tabs['advanced'] = __( 'Advanced', 'seo-suite' );
			if ( $f['enable_schema'] ) {
				$tabs['schema'] = __( 'Schema', 'seo-suite' );
			}
		}
		if ( $f['enable_opengraph'] || $f['enable_twitter_card'] ) {
			$tabs['social'] = __( 'Social', 'seo-suite' );
		}
		?>
		<div class="seo-mb" data-seo-metabox>
			<div class="seo-mb-tabs" role="tablist">
				<?php foreach ( $tabs as $slug => $label ) : ?>
					<button type="button" role="tab" class="seo-mb-tab<?php echo 'general' === $slug ? ' is-active' : ''; ?>" data-seo-tab="<?php echo esc_attr( $slug ); ?>" aria-selected="<?php echo 'general' === $slug ? 'true' : 'false'; ?>"><?php echo esc_html( $label ); ?></button>
				<?php endforeach; ?>
			</div>

			<div class="seo-mb-panel is-active" data-seo-panel="general">
				<?php if ( $f['enable_seo_analysis'] ) : ?>
					<?php
					self::row(
						__( 'Focus keyphrase', 'seo-suite' ),
						self::text( 'focuskw', $m['focuskw'], 'autocomplete="off"' ),
						__( 'The search term you want this page to rank for.', 'seo-suite' )
					);
					self::row( __( 'Synonyms', 'seo-suite' ), self::text( 'kw_synonyms', $m['kw_synonyms'], 'placeholder="' . esc_attr__( 'comma, separated', 'seo-suite' ) . '"' ) );
					?>
					<div class="seo-mb-row">
						<label class="seo-mb-label"><?php esc_html_e( 'Related keyphrases', 'seo-suite' ); ?></label>
						<div class="seo-mb-control">
							<input type="hidden" name="seo_suite[extra_kw]" id="seo-f-extra_kw" value="<?php echo esc_attr( $m['extra_kw'] ); ?>" />
							<div data-seo-extra-list></div>
							<button type="button" class="button" data-seo-extra-add><?php esc_html_e( 'Add related keyphrase', 'seo-suite' ); ?></button>
							<p class="seo-mb-help"><?php esc_html_e( 'Up to four more keyphrases, each analyzed separately.', 'seo-suite' ); ?></p>
						</div>
					</div>
				<?php endif; ?>

				<div class="seo-mb-row">
					<label class="seo-mb-label"><?php esc_html_e( 'Search appearance', 'seo-suite' ); ?></label>
					<div class="seo-mb-control">
						<div class="seo-serp" data-seo-serp>
							<div class="seo-serp__modes">
								<button type="button" class="button button-small is-active" data-seo-serp-mode="mobile"><?php esc_html_e( 'Mobile', 'seo-suite' ); ?></button>
								<button type="button" class="button button-small" data-seo-serp-mode="desktop"><?php esc_html_e( 'Desktop', 'seo-suite' ); ?></button>
							</div>
							<div class="seo-serp__card seo-serp__card--mobile" data-seo-serp-card>
								<div class="seo-serp__site"><span class="seo-serp__favicon" aria-hidden="true"></span><span><span class="seo-serp__name" data-seo-serp-name></span><span class="seo-serp__url" data-seo-serp-url></span></span></div>
								<div class="seo-serp__row">
									<div class="seo-serp__text">
										<div class="seo-serp__title" data-seo-serp-title></div>
										<div class="seo-serp__desc" data-seo-serp-desc></div>
									</div>
									<img class="seo-serp__thumb" data-seo-serp-thumb alt="" hidden />
								</div>
							</div>
						</div>
					</div>
				</div>

				<?php
				self::row(
					__( 'SEO title', 'seo-suite' ),
					self::text( 'title', $m['title'], 'placeholder="' . esc_attr( $pt['title'] ) . '" data-seo-vars' )
					. '<div class="seo-meter" data-seo-meter="title"><span></span></div>'
					. '<p class="seo-mb-vars">' . self::vars_buttons( 'title' ) . '</p>'
				);
				self::row(
					__( 'Meta description', 'seo-suite' ),
					self::area( 'metadesc', $m['metadesc'], 3 )
					. '<div class="seo-meter" data-seo-meter="desc"><span></span></div>'
					. '<p class="seo-mb-vars">' . self::vars_buttons( 'metadesc' ) . '</p>'
				);
				if ( $f['enable_cornerstone_content'] ) {
					self::row( __( 'Cornerstone content', 'seo-suite' ), self::flag( 'cornerstone', $m['cornerstone'], __( 'This is cornerstone content (one of the most important pages)', 'seo-suite' ) ) );
				}
				?>

				<input type="hidden" name="seo_suite[seo_score]" id="seo-f-seo_score" value="<?php echo esc_attr( $m['seo_score'] ); ?>" />
				<input type="hidden" name="seo_suite[readability_score]" id="seo-f-readability_score" value="<?php echo esc_attr( $m['readability_score'] ); ?>" />
				<input type="hidden" name="seo_suite[inclusive_score]" id="seo-f-inclusive_score" value="<?php echo esc_attr( $m['inclusive_score'] ); ?>" />
				<input type="hidden" name="seo_suite[title_score]" id="seo-f-title_score" value="<?php echo esc_attr( $m['title_score'] ); ?>" />
				<input type="hidden" name="seo_suite[desc_score]" id="seo-f-desc_score" value="<?php echo esc_attr( $m['desc_score'] ); ?>" />

				<div class="seo-analysis" data-seo-analysis>
					<div class="seo-analysis__tabs">
						<?php if ( $f['enable_seo_analysis'] ) : ?>
							<button type="button" class="seo-analysis__tab is-active" data-seo-atab="seo"><span class="seo-dot" data-seo-score-dot="seo"></span><?php esc_html_e( 'SEO analysis', 'seo-suite' ); ?></button>
						<?php endif; ?>
						<?php if ( $f['enable_readability_analysis'] ) : ?>
							<button type="button" class="seo-analysis__tab" data-seo-atab="readability"><span class="seo-dot" data-seo-score-dot="readability"></span><?php esc_html_e( 'Readability', 'seo-suite' ); ?></button>
						<?php endif; ?>
						<?php if ( $f['enable_inclusive_language'] ) : ?>
							<button type="button" class="seo-analysis__tab" data-seo-atab="inclusive"><span class="seo-dot" data-seo-score-dot="inclusive"></span><?php esc_html_e( 'Inclusive language', 'seo-suite' ); ?></button>
						<?php endif; ?>
						<?php if ( $f['enable_metabox_insights'] || $f['enable_link_suggestions'] ) : ?>
							<button type="button" class="seo-analysis__tab" data-seo-atab="insights"><?php esc_html_e( 'Insights', 'seo-suite' ); ?></button>
						<?php endif; ?>
					</div>
					<div class="seo-analysis__panel is-active" data-seo-apanel="seo"></div>
					<div class="seo-analysis__panel" data-seo-apanel="readability"></div>
					<div class="seo-analysis__panel" data-seo-apanel="inclusive"></div>
					<div class="seo-analysis__panel" data-seo-apanel="insights"></div>
				</div>
			</div>

			<?php if ( $advanced ) : ?>
				<div class="seo-mb-panel" data-seo-panel="advanced" hidden>
					<?php
					self::row(
						__( 'Allow search engines to show this page in results?', 'seo-suite' ),
						self::select(
							'noindex',
							$m['noindex'],
							array(
								''  => $pt['noindex'] ? __( 'Default for this content type: No', 'seo-suite' ) : __( 'Default for this content type: Yes', 'seo-suite' ),
								'2' => __( 'Yes', 'seo-suite' ),
								'1' => __( 'No', 'seo-suite' ),
							)
						)
					);
					self::row( __( 'XML sitemap', 'seo-suite' ), self::flag( 'sitemap_exclude', $m['sitemap_exclude'], __( 'Exclude this page from the XML sitemap', 'seo-suite' ) ), __( 'Search engines can still index the page. Use the setting above to hide it from search results too.', 'seo-suite' ) );
					self::row( __( 'Follow links', 'seo-suite' ), self::flag( 'nofollow', $m['nofollow'], __( 'Tell search engines not to follow links on this page (nofollow)', 'seo-suite' ) ) );
					self::row( __( 'Robots meta', 'seo-suite' ), self::flag( 'noarchive', $m['noarchive'], __( 'No archive (do not show a cached copy)', 'seo-suite' ) ) . '<br />' . self::flag( 'noimageindex', $m['noimageindex'], __( 'No image index', 'seo-suite' ) ) . '<br />' . self::flag( 'nosnippet', $m['nosnippet'], __( 'No snippet', 'seo-suite' ) ) );
					self::row( __( 'Breadcrumbs title', 'seo-suite' ), self::text( 'breadcrumb_title', $m['breadcrumb_title'] ) );
					self::row( __( 'Canonical URL', 'seo-suite' ), self::text( 'canonical', $m['canonical'], 'placeholder="' . esc_attr( (string) get_permalink( $post ) ) . '"' ), __( 'Only change this if the content lives somewhere else first.', 'seo-suite' ) );

					foreach ( Primary_Term::taxonomies_for( $post->post_type ) as $tax ) {
						$terms = wp_get_object_terms( $id, $tax );
						if ( ! $terms || is_wp_error( $terms ) || count( $terms ) < 2 ) {
							continue;
						}
						$opts = array( '' => __( 'Automatic', 'seo-suite' ) );
						foreach ( $terms as $t ) {
							$opts[ $t->term_id ] = $t->name;
						}
						$tax_obj = get_taxonomy( $tax );
						/* translators: %s: taxonomy name. */
						$label = sprintf( __( 'Primary %s', 'seo-suite' ), strtolower( $tax_obj->labels->singular_name ) );
						self::row( $label, self::select_raw( 'seo_suite_primary_term[' . $tax . ']', Primary_Term::id( $id, $tax ), $opts ) );
					}
					?>
				</div>

				<?php if ( $f['enable_schema'] ) : ?>
					<div class="seo-mb-panel" data-seo-panel="schema" hidden>
						<?php
						self::row( __( 'Page type', 'seo-suite' ), self::select( 'schema_page', $m['schema_page'], array( '' => __( 'Default', 'seo-suite' ) ) + Settings_Schema::page_types() ) );
						self::row( __( 'Article type', 'seo-suite' ), self::select( 'schema_article', $m['schema_article'], array( '' => __( 'Default', 'seo-suite' ) ) + Settings_Schema::article_types() ) );
						?>
					</div>
				<?php endif; ?>
			<?php endif; ?>

			<?php if ( isset( $tabs['social'] ) ) : ?>
				<div class="seo-mb-panel" data-seo-panel="social" hidden>
					<?php if ( $f['enable_opengraph'] ) : ?>
						<h4 class="seo-mb-heading"><?php esc_html_e( 'Facebook / Open Graph', 'seo-suite' ); ?></h4>
						<?php
						self::row( __( 'Title', 'seo-suite' ), self::text( 'og_title', $m['og_title'], 'data-seo-vars' ) );
						self::row( __( 'Description', 'seo-suite' ), self::area( 'og_desc', $m['og_desc'], 2 ) );
						self::row( __( 'Image', 'seo-suite' ), self::image( 'og', $m['og_image'], $m['og_image_id'] ), __( 'Recommended size: 1200 x 630 px.', 'seo-suite' ) );
						?>
					<?php endif; ?>
					<?php if ( $f['enable_twitter_card'] ) : ?>
						<h4 class="seo-mb-heading"><?php esc_html_e( 'X / Twitter', 'seo-suite' ); ?></h4>
						<?php
						self::row( __( 'Title', 'seo-suite' ), self::text( 'tw_title', $m['tw_title'], 'data-seo-vars' ) );
						self::row( __( 'Description', 'seo-suite' ), self::area( 'tw_desc', $m['tw_desc'], 2 ) );
						self::row( __( 'Image', 'seo-suite' ), self::image( 'tw', $m['tw_image'], $m['tw_image_id'] ) );
						?>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	private static function select_raw( $name, $value, array $options ) {
		$html = '<select name="' . esc_attr( $name ) . '">';
		foreach ( $options as $v => $l ) {
			$html .= '<option value="' . esc_attr( $v ) . '"' . selected( (string) $value, (string) $v, false ) . '>' . esc_html( $l ) . '</option>';
		}
		return $html . '</select>';
	}

	private static function vars_buttons( $target ) {
		$vars = array( 'title', 'sitename', 'sep', 'page', 'primary_category', 'excerpt', 'date', 'currentyear' );
		$out  = '';
		foreach ( $vars as $v ) {
			$out .= '<button type="button" class="button button-small" data-seo-insert-var="%%' . esc_attr( $v ) . '%%" data-seo-target="' . esc_attr( $target ) . '">' . esc_html( ucfirst( str_replace( '_', ' ', $v ) ) ) . '</button> ';
		}
		return $out;
	}
}
