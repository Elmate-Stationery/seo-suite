<?php
/**
 * Builds the connected schema.org JSON-LD graph.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Schema;

use SEO_Suite\Frontend\Breadcrumbs;
use SEO_Suite\Frontend\Context;
use SEO_Suite\Frontend\Image;
use SEO_Suite\Frontend\Meta_Resolver;
use SEO_Suite\Frontend\Replace_Vars;
use SEO_Suite\Meta;
use SEO_Suite\Options;
use SEO_Suite\Primary_Term;
use SEO_Suite\Text;

defined( 'ABSPATH' ) || exit;

final class Graph {

	public static function website_id() {
		return trailingslashit( home_url() ) . '#website';
	}

	public static function organization_id() {
		return trailingslashit( home_url() ) . '#organization';
	}

	public static function person_id( $user_id ) {
		return trailingslashit( home_url() ) . '#/schema/person/' . md5( home_url() . '|' . (int) $user_id );
	}

	/** @id of the entity that publishes the site. */
	public static function publisher_id() {
		$rep = Options::section( 'site_representation' );
		if ( 'person' === $rep['company_or_person'] && $rep['person_user_id'] ) {
			return self::person_id( $rep['person_user_id'] );
		}
		return self::organization_id();
	}

	/** The entity that sells the products, or null when the site represents a person who is not chosen yet. */
	public static function seller() {
		$rep = Options::section( 'site_representation' );
		return 'person' === $rep['company_or_person'] && ! $rep['person_user_id'] ? null : array( '@id' => self::publisher_id() );
	}

	/** @return array[] */
	public static function build( ?array $ctx = null ) {
		$ctx = $ctx ? $ctx : Context::current();
		$url = Meta_Resolver::canonical( $ctx );
		if ( '' === $url ) {
			$url = trailingslashit( home_url() );
			if ( 'search' === $ctx['type'] || '404' === $ctx['type'] ) {
				$host = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
				$uri  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
				$url  = esc_url_raw( ( is_ssl() ? 'https://' : 'http://' ) . $host . $uri );
			}
		}

		$pieces   = array();
		$pieces[] = self::website();
		$pub      = self::publisher();
		if ( $pub ) {
			$pieces[] = $pub;
		}

		$page = self::webpage( $ctx, $url );
		$crumbs = Breadcrumbs::trail( $ctx );
		if ( count( $crumbs ) > 1 ) {
			$page['breadcrumb'] = array( '@id' => $url . '#breadcrumb' );
		}

		$image = Meta_Resolver::image( $ctx, 'og' );
		if ( $image ) {
			$img_id                  = $url . '#primaryimage';
			$page['primaryImageOfPage'] = array( '@id' => $img_id );
			$page['image']              = array( '@id' => $img_id );
			$page['thumbnailUrl']       = $image['url'];
			$pieces[] = array(
				'@type'      => 'ImageObject',
				'@id'        => $img_id,
				'url'        => $image['url'],
				'contentUrl' => $image['url'],
				'width'      => $image['width'] ?: null,
				'height'     => $image['height'] ?: null,
				'inLanguage' => get_bloginfo( 'language' ),
			);
		}
		$pieces[] = $page;

		if ( count( $crumbs ) > 1 ) {
			$items = array();
			foreach ( $crumbs as $i => $crumb ) {
				$item = array(
					'@type'    => 'ListItem',
					'position' => $i + 1,
					'name'     => $crumb['text'],
				);
				if ( '' !== $crumb['url'] ) {
					$item['item'] = $crumb['url'];
				}
				$items[] = $item;
			}
			$pieces[] = array(
				'@type'           => 'BreadcrumbList',
				'@id'             => $url . '#breadcrumb',
				'itemListElement' => $items,
			);
		}

		if ( 'post' === $ctx['type'] ) {
			$post    = $ctx['post'];
			$article = self::article( $post, $url, $image );
			if ( $article ) {
				$pieces[] = $article;
				$author   = self::author( $post->post_author );
				if ( $author ) {
					$pieces[] = $author;
				}
			}
			if ( Options::enabled( 'enable_schema' ) ) {
				$pieces = array_merge( $pieces, Blocks::pieces( $post, $url ) );
			}
		} elseif ( 'author' === $ctx['type'] ) {
			$author = self::author( $ctx['user']->ID );
			if ( $author ) {
				$pieces[] = $author;
			}
		}

		$pieces = array_values( array_filter( $pieces ) );
		$pieces = apply_filters( 'seo_suite_schema_graph', $pieces, $ctx );
		return self::dedupe( $pieces );
	}

	/** Remove null values and merge duplicate @ids. */
	private static function dedupe( array $pieces ) {
		$by_id = array();
		$out   = array();
		foreach ( $pieces as $piece ) {
			$piece = self::clean( $piece );
			if ( isset( $piece['@id'] ) ) {
				if ( isset( $by_id[ $piece['@id'] ] ) ) {
					$out[ $by_id[ $piece['@id'] ] ] = array_merge( $out[ $by_id[ $piece['@id'] ] ], $piece );
					continue;
				}
				$by_id[ $piece['@id'] ] = count( $out );
			}
			$out[] = $piece;
		}
		return $out;
	}

	private static function clean( array $piece ) {
		foreach ( $piece as $k => $v ) {
			if ( null === $v || '' === $v || array() === $v ) {
				unset( $piece[ $k ] );
			} elseif ( is_array( $v ) ) {
				$piece[ $k ] = self::clean( $v );
			}
		}
		return $piece;
	}

	/* Pieces --------------------------------------------------------------- */

	private static function website() {
		$home = trailingslashit( home_url() );
		return array(
			'@type'           => 'WebSite',
			'@id'             => self::website_id(),
			'url'             => $home,
			'name'            => Replace_Vars::site_name(),
			'alternateName'   => Options::get( 'site_basics', 'alternate_site_name', '' ),
			'description'     => wp_specialchars_decode( get_bloginfo( 'description' ), ENT_QUOTES ),
			'publisher'       => array( '@id' => self::publisher_id() ),
			'potentialAction' => array(
				array(
					'@type'       => 'SearchAction',
					'target'      => array(
						'@type'       => 'EntryPoint',
						'urlTemplate' => $home . '?s={search_term_string}',
					),
					'query-input' => array(
						'@type'         => 'PropertyValueSpecification',
						'valueRequired' => true,
						'valueName'     => 'search_term_string',
					),
				),
			),
			'inLanguage'      => get_bloginfo( 'language' ),
		);
	}

	private static function social_profiles() {
		$rep = Options::section( 'site_representation' );
		$out = array();
		foreach ( array( 'facebook_url', 'instagram_url', 'linkedin_url', 'youtube_url', 'pinterest_url', 'wikipedia_url', 'mastodon_url' ) as $key ) {
			if ( ! empty( $rep[ $key ] ) ) {
				$out[] = $rep[ $key ];
			}
		}
		if ( ! empty( $rep['twitter_site'] ) ) {
			$out[] = 'https://x.com/' . ltrim( $rep['twitter_site'], '@' );
		}
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $rep['other_social_urls'] ) as $line ) {
			$line = trim( $line );
			if ( '' !== $line && wp_http_validate_url( $line ) ) {
				$out[] = $line;
			}
		}
		return array_values( array_unique( $out ) );
	}

	private static function publisher() {
		$rep = Options::section( 'site_representation' );
		$sameas = self::social_profiles();

		if ( 'person' === $rep['company_or_person'] ) {
			$uid = (int) $rep['person_user_id'];
			return $uid ? self::author( $uid, $sameas ) : null;
		}

		$name = '' !== $rep['company_name'] ? $rep['company_name'] : Replace_Vars::site_name();
		$org  = array(
			'@type'         => 'Organization',
			'@id'           => self::organization_id(),
			'name'          => $name,
			'alternateName' => $rep['company_alternate_name'],
			'legalName'     => $rep['org_legal_name'],
			'url'           => trailingslashit( home_url() ),
			'description'   => $rep['org_description'],
			'email'         => $rep['org_email'],
			'telephone'     => $rep['org_phone'],
			'foundingDate'  => $rep['org_founding_date'],
			'vatID'         => $rep['org_vat_id'],
			'taxID'         => $rep['org_tax_id'],
			'iso6523Code'   => $rep['org_iso'],
			'duns'          => $rep['org_duns'],
			'leiCode'       => $rep['org_leicode'],
			'naics'         => $rep['org_naics'],
			'sameAs'        => $sameas,
		);
		if ( '' !== $rep['org_number_employees'] ) {
			$org['numberOfEmployees'] = array(
				'@type' => 'QuantitativeValue',
				'value' => $rep['org_number_employees'],
			);
		}
		if ( '' !== $rep['company_logo'] ) {
			$logo           = Image::resolve( 0, $rep['company_logo'] );
			$logo_id        = trailingslashit( home_url() ) . '#/schema/logo/image/';
			$org['logo']    = array(
				'@type'      => 'ImageObject',
				'@id'        => $logo_id,
				'url'        => $rep['company_logo'],
				'contentUrl' => $rep['company_logo'],
				'width'      => $logo && $logo['width'] ? $logo['width'] : null,
				'height'     => $logo && $logo['height'] ? $logo['height'] : null,
				'caption'    => $name,
			);
			$org['image'] = array( '@id' => $logo_id );
		}
		return $org;
	}

	private static function author( $user_id, array $same_as = array() ) {
		$user = get_userdata( (int) $user_id );
		if ( ! $user ) {
			return null;
		}
		$avatar = get_avatar_url( $user->ID, array( 'size' => 96 ) );
		foreach ( array( 'u_facebook', 'u_instagram', 'u_linkedin' ) as $k ) {
			$link = Meta::user( $user->ID, $k );
			if ( '' !== $link ) {
				$same_as[] = $link;
			}
		}
		$tw = ltrim( (string) Meta::user( $user->ID, 'u_twitter' ), '@' );
		if ( '' !== $tw ) {
			$same_as[] = 'https://x.com/' . $tw;
		}
		$same_as = array_values( array_unique( $same_as ) );
		$person = array(
			'@type'       => 'Person',
			'@id'         => self::person_id( $user->ID ),
			'name'        => $user->display_name,
			'description' => Text::plain( $user->description ),
			'url'         => get_author_posts_url( $user->ID ),
			'sameAs'      => $same_as,
		);
		if ( $avatar ) {
			$person['image'] = array(
				'@type'      => 'ImageObject',
				'@id'        => self::person_id( $user->ID ) . '/image',
				'url'        => $avatar,
				'contentUrl' => $avatar,
				'caption'    => $user->display_name,
			);
		}
		return $person;
	}

	private static function webpage( array $ctx, $url ) {
		$type = 'WebPage';
		$name = Meta_Resolver::title( $ctx );

		switch ( $ctx['type'] ) {
			case 'post':
				$post = $ctx['post'];
				$type = Meta::post( $post->ID, 'schema_page' );
				if ( '' === $type ) {
					$type = Options::post_type( $post->post_type )['schema_page_type'];
				}
				if ( '' === $type ) {
					$type = Options::get( 'schema_framework', 'default_page_type', 'WebPage' );
				}
				break;
			case 'home':
			case 'term':
			case 'archive':
			case 'date':
				$type = 'CollectionPage';
				break;
			case 'author':
				$type = 'ProfilePage';
				break;
			case 'search':
				$type = 'SearchResultsPage';
				break;
		}

		$page = array(
			'@type'      => $type,
			'@id'        => $url . '#webpage',
			'url'        => $url,
			'name'       => $name,
			'isPartOf'   => array( '@id' => self::website_id() ),
			'inLanguage' => get_bloginfo( 'language' ),
		);

		$desc = Meta_Resolver::description_or_fallback( $ctx );
		if ( '' !== $desc ) {
			$page['description'] = $desc;
		}

		if ( 'post' === $ctx['type'] ) {
			$post = $ctx['post'];
			$page['datePublished'] = get_post_time( 'c', true, $post );
			$page['dateModified']  = get_post_modified_time( 'c', true, $post );
			if ( ! empty( $ctx['is_front'] ) ) {
				$page['about'] = array( '@id' => self::publisher_id() );
			}
		}

		if ( ! in_array( $ctx['type'], array( 'search', '404' ), true ) ) {
			$page['potentialAction'] = array(
				array(
					'@type'  => 'ReadAction',
					'target' => array( $url ),
				),
			);
		}
		return $page;
	}

	private static function article( \WP_Post $post, $url, $image ) {
		if ( ! Options::enabled( 'enable_schema' ) ) {
			return null;
		}
		$type = Meta::post( $post->ID, 'schema_article' );
		if ( '' === $type ) {
			$type = Options::post_type( $post->post_type )['schema_article_type'];
		}
		if ( '' === $type ) {
			$type = Options::get( 'schema_framework', 'default_article_type', 'Article' );
		}
		if ( 'None' === $type || 'attachment' === $post->post_type ) {
			return null;
		}

		$article = array(
			'@type'            => $type,
			'@id'              => $url . '#article',
			'isPartOf'         => array( '@id' => $url . '#webpage' ),
			'author'           => array( '@id' => self::person_id( $post->post_author ) ),
			'headline'         => wp_strip_all_tags( get_the_title( $post ) ),
			'datePublished'    => get_post_time( 'c', true, $post ),
			'dateModified'     => get_post_modified_time( 'c', true, $post ),
			'mainEntityOfPage' => array( '@id' => $url . '#webpage' ),
			'wordCount'        => Text::word_count( $post->post_content ),
			'commentCount'     => (int) $post->comment_count,
			'publisher'        => array( '@id' => self::publisher_id() ),
			'inLanguage'       => get_bloginfo( 'language' ),
		);
		if ( $image ) {
			$article['image']        = array( '@id' => $url . '#primaryimage' );
			$article['thumbnailUrl'] = $image['url'];
		}
		$cats = get_the_terms( $post->ID, 'category' );
		if ( $cats && ! is_wp_error( $cats ) ) {
			$article['articleSection'] = array_values( wp_list_pluck( $cats, 'name' ) );
		}
		$tags = get_the_terms( $post->ID, 'post_tag' );
		if ( $tags && ! is_wp_error( $tags ) ) {
			$article['keywords'] = array_values( wp_list_pluck( $tags, 'name' ) );
		}
		return $article;
	}

	/** Full JSON-LD document string. */
	public static function json( ?array $ctx = null ) {
		$graph = self::build( $ctx );
		return wp_json_encode(
			array(
				'@context' => 'https://schema.org',
				'@graph'   => $graph,
			),
			JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP
		);
	}
}
