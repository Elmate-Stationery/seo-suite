<?php
/**
 * Works out the SEO title, description, canonical, robots and social data for a context.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Frontend;

use SEO_Suite\Meta;
use SEO_Suite\Options;
use SEO_Suite\Text;

defined( 'ABSPATH' ) || exit;

final class Meta_Resolver {

	private static function ctx( $ctx ) {
		return $ctx ? $ctx : Context::current();
	}

	/** Raw (unreplaced) title template or custom title for the context. */
	public static function title_template( array $ctx ) {
		switch ( $ctx['type'] ) {
			case 'home':
				return (string) Options::get( 'homepage', 'home_title' );
			case 'post':
				$custom = Meta::post( $ctx['post']->ID, 'title' );
				if ( '' !== $custom ) {
					return $custom;
				}
				if ( ! empty( $ctx['is_front'] ) && '' !== trim( (string) Options::get( 'homepage', 'home_title' ) ) ) {
					return (string) Options::get( 'homepage', 'home_title' );
				}
				$pt = Options::post_type( $ctx['post']->post_type );
				return $pt['title'];
			case 'term':
				$custom = Meta::term( $ctx['term']->term_id, 'title' );
				if ( '' !== $custom ) {
					return $custom;
				}
				$t = Options::taxonomy( $ctx['term']->taxonomy );
				return $t['title'];
			case 'archive':
				$pt = Options::post_type( $ctx['post_type'] );
				return $pt['archive_title'];
			case 'author':
				$custom = Meta::user( $ctx['user']->ID, 'title' );
				return '' !== $custom ? $custom : (string) Options::get( 'author_archives', 'title_author' );
			case 'date':
				return (string) Options::get( 'date_archives', 'title_archive' );
			case 'search':
				return (string) Options::get( 'special_pages', 'title_search' );
			case '404':
				return (string) Options::get( 'special_pages', 'title_404' );
		}
		return '';
	}

	public static function description_template( array $ctx ) {
		switch ( $ctx['type'] ) {
			case 'home':
				return (string) Options::get( 'homepage', 'home_description' );
			case 'post':
				$custom = Meta::post( $ctx['post']->ID, 'metadesc' );
				if ( '' !== $custom ) {
					return $custom;
				}
				if ( ! empty( $ctx['is_front'] ) && '' !== trim( (string) Options::get( 'homepage', 'home_description' ) ) ) {
					return (string) Options::get( 'homepage', 'home_description' );
				}
				$pt = Options::post_type( $ctx['post']->post_type );
				return $pt['description'];
			case 'term':
				$custom = Meta::term( $ctx['term']->term_id, 'metadesc' );
				if ( '' !== $custom ) {
					return $custom;
				}
				$t = Options::taxonomy( $ctx['term']->taxonomy );
				return $t['description'];
			case 'archive':
				$pt = Options::post_type( $ctx['post_type'] );
				return $pt['archive_description'];
			case 'author':
				$custom = Meta::user( $ctx['user']->ID, 'metadesc' );
				return '' !== $custom ? $custom : (string) Options::get( 'author_archives', 'description_author' );
			case 'date':
				return (string) Options::get( 'date_archives', 'description_archive' );
		}
		return '';
	}

	public static function title( ?array $ctx = null ) {
		$ctx = self::ctx( $ctx );
		$tpl = self::title_template( $ctx );
		return '' === $tpl ? '' : Replace_Vars::replace( $tpl, $ctx );
	}

	public static function description( ?array $ctx = null ) {
		$ctx = self::ctx( $ctx );
		$tpl = self::description_template( $ctx );
		return '' === $tpl ? '' : Replace_Vars::replace( $tpl, $ctx );
	}

	/**
	 * Meta description that is never empty when the "generate" setting is on:
	 * custom/template description, then excerpt or start of the content, then the tagline.
	 */
	public static function description_or_fallback( ?array $ctx = null ) {
		$ctx = self::ctx( $ctx );
		$d   = self::description( $ctx );
		if ( '' !== $d || ! Options::get( 'site_basics', 'auto_meta_description', true ) ) {
			return $d;
		}

		$text = '';
		switch ( $ctx['type'] ) {
			case 'post':
				$post = $ctx['post'];
				if ( Context::has_password( $post ) ) {
					break;
				}
				$text = '' !== trim( $post->post_excerpt ) ? $post->post_excerpt : $post->post_content;
				if ( Text::word_count( $text ) < 5 ) {
					$extra = (string) apply_filters( 'seo_suite_extra_content', '', $post );
					$text  = '' !== trim( $extra ) ? $extra : $text;
				}
				break;
			case 'term':
				$text = $ctx['term']->description;
				break;
			case 'author':
				$text = $ctx['user']->description;
				break;
			case 'archive':
				$obj  = get_post_type_object( $ctx['post_type'] );
				$text = $obj && ! empty( $obj->description ) ? $obj->description : '';
				break;
		}
		$text = Text::truncate( $text, 156 );

		if ( '' === $text && in_array( $ctx['type'], array( 'home', 'post', 'term', 'archive', 'author' ), true ) ) {
			$text = trim( wp_specialchars_decode( get_bloginfo( 'description' ), ENT_QUOTES ) );
			if ( '' === $text && 'home' === $ctx['type'] ) {
				$text = Replace_Vars::site_name();
			}
		}
		return $text;
	}

	/* Canonical ------------------------------------------------------------ */

	public static function canonical( ?array $ctx = null ) {
		$ctx = self::ctx( $ctx );
		$url = '';

		switch ( $ctx['type'] ) {
			case 'home':
				$url = home_url( '/' );
				if ( $ctx['paged'] > 1 ) {
					$url = get_pagenum_link( $ctx['paged'] );
				}
				break;
			case 'post':
				$custom = Meta::post( $ctx['post']->ID, 'canonical' );
				if ( '' !== $custom ) {
					return $custom;
				}
				$url = ! empty( $ctx['is_front'] ) ? home_url( '/' ) : (string) get_permalink( $ctx['post'] );
				if ( $url && $ctx['paged'] > 1 ) {
					$url = self::paged_post( $url, $ctx );
				}
				break;
			case 'term':
				$custom = Meta::term( $ctx['term']->term_id, 'canonical' );
				if ( '' !== $custom ) {
					return $custom;
				}
				$link = get_term_link( $ctx['term'] );
				$url  = is_wp_error( $link ) ? '' : $link;
				if ( $url && $ctx['paged'] > 1 ) {
					$url = get_pagenum_link( $ctx['paged'] );
				}
				break;
			case 'archive':
				$url = (string) get_post_type_archive_link( $ctx['post_type'] );
				if ( $url && $ctx['paged'] > 1 ) {
					$url = get_pagenum_link( $ctx['paged'] );
				}
				break;
			case 'author':
				$url = get_author_posts_url( $ctx['user']->ID );
				if ( $ctx['paged'] > 1 ) {
					$url = get_pagenum_link( $ctx['paged'] );
				}
				break;
			case 'date':
				$url = get_pagenum_link( $ctx['paged'] );
				break;
		}

		if ( $url && get_option( 'permalink_structure' ) ) {
			$url = strtok( $url, '?' );
		}
		return apply_filters( 'seo_suite_canonical', $url, $ctx );
	}

	/** Later pages of the posts page or of a split text are pages of their own. */
	private static function paged_post( $url, array $ctx ) {
		$n     = (int) $ctx['paged'];
		$front = ! empty( $ctx['is_front'] );
		if ( ! $front && (int) get_option( 'page_for_posts' ) === (int) $ctx['post']->ID ) {
			return get_pagenum_link( $n );
		}
		if ( $n > 1 + substr_count( $ctx['post']->post_content, '<!--nextpage-->' ) ) {
			// Not a split text: a list on the front page has pages of its own, anything else has no such page.
			return $front ? get_pagenum_link( $n ) : $url;
		}
		if ( ! get_option( 'permalink_structure' ) ) {
			return add_query_arg( 'page', $n, $url );
		}
		global $wp_rewrite;
		return trailingslashit( $url ) . user_trailingslashit( $front ? $wp_rewrite->pagination_base . '/' . $n : $n, 'single_paged' );
	}

	/* Robots --------------------------------------------------------------- */

	public static function robots( ?array $ctx = null ) {
		$ctx = self::ctx( $ctx );
		$r   = array(
			'index'        => true,
			'follow'       => true,
			'noarchive'    => false,
			'noimageindex' => false,
			'nosnippet'    => false,
		);

		switch ( $ctx['type'] ) {
			case '404':
			case 'search':
				$r['index'] = false;
				break;

			case 'post':
				$post = $ctx['post'];
				$pt   = Options::post_type( $post->post_type );
				$tri  = Meta::post( $post->ID, 'noindex' );
				if ( '1' === $tri ) {
					$r['index'] = false;
				} elseif ( '2' === $tri ) {
					$r['index'] = true;
				} elseif ( $pt['noindex'] ) {
					$r['index'] = false;
				}
				if ( 'publish' !== $post->post_status || ! empty( $post->post_password ) ) {
					$r['index'] = false;
				}
				$r['follow']       = '1' !== Meta::post( $post->ID, 'nofollow' );
				$r['noarchive']    = '1' === Meta::post( $post->ID, 'noarchive' );
				$r['noimageindex'] = '1' === Meta::post( $post->ID, 'noimageindex' );
				$r['nosnippet']    = '1' === Meta::post( $post->ID, 'nosnippet' );
				break;

			case 'term':
				$term = $ctx['term'];
				$tax  = Options::taxonomy( $term->taxonomy );
				$tri  = Meta::term( $term->term_id, 'noindex' );
				if ( '1' === $tri ) {
					$r['index'] = false;
				} elseif ( '2' === $tri ) {
					$r['index'] = true;
				} elseif ( $tax['noindex'] || 0 === (int) $term->count ) {
					$r['index'] = false;
				}
				$r['follow']    = '1' !== Meta::term( $term->term_id, 'nofollow' );
				$r['noarchive'] = '1' === Meta::term( $term->term_id, 'noarchive' );
				break;

			case 'archive':
				$pt = Options::post_type( $ctx['post_type'] );
				if ( $pt['noindex'] || $pt['archive_noindex'] ) {
					$r['index'] = false;
				}
				break;

			case 'author':
				$tri = Meta::user( $ctx['user']->ID, 'noindex' );
				if ( '1' === $tri ) {
					$r['index'] = false;
				} elseif ( '2' !== $tri && ( Options::get( 'author_archives', 'noindex_author' )
					|| ( Options::get( 'author_archives', 'noindex_author_noposts' ) && 0 === (int) count_user_posts( $ctx['user']->ID, 'post', true ) ) ) ) {
					$r['index'] = false;
				}
				break;

			case 'date':
				if ( Options::get( 'date_archives', 'noindex_archive' ) ) {
					$r['index'] = false;
				}
				break;
		}

		return apply_filters( 'seo_suite_robots', $r, $ctx );
	}

	/* Social --------------------------------------------------------------- */

	/** Primary image for social cards and schema. */
	public static function image( ?array $ctx = null, $prefer = 'og' ) {
		$ctx = self::ctx( $ctx );
		$img = null;

		if ( 'post' === $ctx['type'] ) {
			$id  = $ctx['post']->ID;
			$key = 'tw' === $prefer ? 'tw' : 'og';
			$img = Image::resolve( Meta::post( $id, $key . '_image_id' ), Meta::post( $id, $key . '_image' ) );
			if ( ! $img && 'tw' === $prefer ) {
				$img = Image::resolve( Meta::post( $id, 'og_image_id' ), Meta::post( $id, 'og_image' ) );
			}
			if ( ! $img && has_post_thumbnail( $id ) ) {
				$img = Image::resolve( get_post_thumbnail_id( $id ) );
			}
			if ( ! $img && 'attachment' === $ctx['post']->post_type && wp_attachment_is_image( $id ) ) {
				$img = Image::resolve( $id );
			}
		} elseif ( 'term' === $ctx['type'] ) {
			$id  = $ctx['term']->term_id;
			$img = Image::resolve( Meta::term( $id, 'og_image_id' ), Meta::term( $id, 'og_image' ) );
		} elseif ( 'home' === $ctx['type'] ) {
			$img = Image::resolve( 0, (string) Options::get( 'homepage', 'home_og_image' ) );
		}

		if ( ! $img ) {
			$default = (string) Options::get( 'site_representation', 'og_default_image' );
			if ( '' !== $default ) {
				$img = Image::resolve( 0, $default );
			}
		}
		return $img;
	}

	/**
	 * @return array{og:array,twitter:array}
	 */
	public static function social( ?array $ctx = null ) {
		$ctx   = self::ctx( $ctx );
		$title = self::title( $ctx );
		$desc  = self::description_or_fallback( $ctx );
		$og_t  = $title;
		$og_d  = $desc;
		$tw_t  = '';
		$tw_d  = '';

		if ( 'post' === $ctx['type'] ) {
			$id   = $ctx['post']->ID;
			$og_t = Meta::post( $id, 'og_title' ) ? Replace_Vars::replace( Meta::post( $id, 'og_title' ), $ctx ) : $og_t;
			$og_d = Meta::post( $id, 'og_desc' ) ? Replace_Vars::replace( Meta::post( $id, 'og_desc' ), $ctx ) : $og_d;
			$tw_t = Meta::post( $id, 'tw_title' ) ? Replace_Vars::replace( Meta::post( $id, 'tw_title' ), $ctx ) : '';
			$tw_d = Meta::post( $id, 'tw_desc' ) ? Replace_Vars::replace( Meta::post( $id, 'tw_desc' ), $ctx ) : '';
			if ( ! empty( $ctx['is_front'] ) ) {
				$og_t = Meta::post( $id, 'og_title' ) ? $og_t : ( Options::get( 'homepage', 'home_og_title' ) ? Replace_Vars::replace( Options::get( 'homepage', 'home_og_title' ), $ctx ) : $og_t );
				$og_d = Meta::post( $id, 'og_desc' ) ? $og_d : ( Options::get( 'homepage', 'home_og_description' ) ? Replace_Vars::replace( Options::get( 'homepage', 'home_og_description' ), $ctx ) : $og_d );
			}
		} elseif ( 'term' === $ctx['type'] ) {
			$id   = $ctx['term']->term_id;
			$og_t = Meta::term( $id, 'og_title' ) ? Replace_Vars::replace( Meta::term( $id, 'og_title' ), $ctx ) : $og_t;
			$og_d = Meta::term( $id, 'og_desc' ) ? Replace_Vars::replace( Meta::term( $id, 'og_desc' ), $ctx ) : $og_d;
			$tw_t = Meta::term( $id, 'tw_title' ) ? Replace_Vars::replace( Meta::term( $id, 'tw_title' ), $ctx ) : '';
			$tw_d = Meta::term( $id, 'tw_desc' ) ? Replace_Vars::replace( Meta::term( $id, 'tw_desc' ), $ctx ) : '';
		} elseif ( 'home' === $ctx['type'] ) {
			$h = (string) Options::get( 'homepage', 'home_og_title' );
			$d = (string) Options::get( 'homepage', 'home_og_description' );
			$og_t = '' !== $h ? Replace_Vars::replace( $h, $ctx ) : $og_t;
			$og_d = '' !== $d ? Replace_Vars::replace( $d, $ctx ) : $og_d;
		}

		$tw_t = '' !== $tw_t ? $tw_t : $og_t;
		$tw_d = '' !== $tw_d ? $tw_d : $og_d;
		$url  = self::canonical( $ctx );

		$type = 'website';
		if ( 'post' === $ctx['type'] && empty( $ctx['is_front'] ) ) {
			$type = 'article';
		} elseif ( 'author' === $ctx['type'] ) {
			$type = 'profile';
		}

		$og = array(
			'og:locale'      => get_locale(),
			'og:type'        => $type,
			'og:title'       => $og_t,
			'og:description' => $og_d,
			'og:url'         => $url,
			'og:site_name'   => Replace_Vars::site_name(),
		);

		$image = self::image( $ctx, 'og' );
		$og_image = array();
		if ( $image ) {
			$og_image = array(
				'og:image'        => $image['url'],
				'og:image:width'  => $image['width'] ? (string) $image['width'] : '',
				'og:image:height' => $image['height'] ? (string) $image['height'] : '',
				'og:image:type'   => $image['type'],
			);
		}

		$article = array();
		if ( 'post' === $ctx['type'] && 'article' === $type ) {
			$post    = $ctx['post'];
			$article = array(
				'article:published_time' => get_post_time( 'c', true, $post ),
				'article:modified_time'  => get_post_modified_time( 'c', true, $post ),
			);
		}

		$tw_image = self::image( $ctx, 'tw' );
		$card     = $tw_image ? (string) Options::get( 'site_representation', 'twitter_card_type', 'summary_large_image' ) : 'summary';
		$site     = ltrim( (string) Options::get( 'site_representation', 'twitter_site', '' ), '@' );

		$twitter = array(
			'twitter:card'        => $card,
			'twitter:title'       => $tw_t,
			'twitter:description' => $tw_d,
			'twitter:image'       => $tw_image ? $tw_image['url'] : '',
			'twitter:site'        => '' !== $site ? '@' . $site : '',
		);

		if ( 'post' === $ctx['type'] && 'article' === $type && Options::enabled( 'enable_enhanced_slack_sharing' ) ) {
			$post = $ctx['post'];
			$twitter['twitter:label1'] = __( 'Written by', 'seo-suite' );
			$twitter['twitter:data1']  = get_the_author_meta( 'display_name', $post->post_author );
			$twitter['twitter:label2'] = __( 'Est. reading time', 'seo-suite' );
			/* translators: %d: minutes. */
			$twitter['twitter:data2']  = sprintf( _n( '%d minute', '%d minutes', Text::reading_minutes( $post->post_content ), 'seo-suite' ), Text::reading_minutes( $post->post_content ) );
		}

		$result = array(
			'og'      => array_merge( $og, $og_image, $article ),
			'twitter' => $twitter,
		);

		/**
		 * Filter Open Graph and Twitter data.
		 *
		 * @param array $result Keys: og, twitter.
		 * @param array $ctx    Request context.
		 */
		return apply_filters( 'seo_suite_social', $result, $ctx );
	}
}
