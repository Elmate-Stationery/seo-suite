<?php
/**
 * Help page: shows the files in /docs and the changelog inside WordPress.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Admin;

use SEO_Suite\Capabilities;

defined( 'ABSPATH' ) || exit;

final class Help {

	const HOME = 'start';

	/** Longest search text and most results shown. */
	const MAX_QUERY   = 80;
	const MAX_RESULTS = 40;

	/** @var array Parsed files of this request. */
	private static $parsed = array();

	/** Every document: key => file, menu label, group and, if not for everyone, the capability. */
	public static function docs() {
		return array(
			self::HOME          => array( 'docs/README.md', __( 'Start here', 'seo-suite' ), 'guide' ),
			'guide-settings'    => array( 'docs/USER-GUIDE-SETTINGS.md', __( 'User guide: Settings', 'seo-suite' ), 'guide' ),
			'guide-ai'          => array( 'docs/USER-GUIDE-AI-AGENT.md', __( 'User guide: AI Agent', 'seo-suite' ), 'guide' ),
			'getting-started'   => array( 'docs/01-getting-started.md', __( 'Getting started', 'seo-suite' ), 'chapter' ),
			'search-appearance' => array( 'docs/02-search-appearance.md', __( 'Search appearance', 'seo-suite' ), 'chapter' ),
			'editor'            => array( 'docs/03-editor.md', __( 'Editor', 'seo-suite' ), 'chapter' ),
			'schema'            => array( 'docs/04-schema.md', __( 'Schema', 'seo-suite' ), 'chapter' ),
			'technical'         => array( 'docs/05-technical-seo.md', __( 'Technical SEO', 'seo-suite' ), 'chapter' ),
			'redirects'         => array( 'docs/06-redirects-and-links.md', __( 'Redirects and links', 'seo-suite' ), 'chapter' ),
			'ai-setup'          => array( 'docs/07-ai-agent-setup.md', __( 'AI Agent: setup', 'seo-suite' ), 'chapter' ),
			'ai-features'       => array( 'docs/08-ai-agent-features.md', __( 'AI Agent: features', 'seo-suite' ), 'chapter' ),
			'results'           => array( 'docs/09-search-console-and-results.md', __( 'Search Console and results', 'seo-suite' ), 'chapter' ),
			'content'           => array( 'docs/10-competitors-and-content.md', __( 'Competitors and content', 'seo-suite' ), 'chapter' ),
			'settings'          => array( 'docs/11-settings-reference.md', __( 'Settings reference', 'seo-suite' ), 'chapter' ),
			'developer'         => array( 'docs/12-developer-reference.md', __( 'Developer reference', 'seo-suite' ), 'chapter', 'manage_options' ),
			'troubleshooting'   => array( 'docs/13-troubleshooting.md', __( 'Troubleshooting', 'seo-suite' ), 'chapter' ),
			'changelog'         => array( 'CHANGELOG.md', __( 'Changelog', 'seo-suite' ), 'more' ),
		);
	}

	/** The documents this user may read. */
	public static function visible() {
		return array_filter(
			self::docs(),
			static function ( $doc ) {
				return empty( $doc[3] ) || current_user_can( $doc[3] );
			}
		);
	}

	/** A document and, optionally, a heading in it: "redirects" or "redirects#62-404-log". */
	public static function url( $target = self::HOME ) {
		$parts = explode( '#', $target, 2 );
		return Menu::url( 'help', self::HOME === $parts[0] ? array() : array( 'doc' => $parts[0] ) ) . ( isset( $parts[1] ) ? '#' . $parts[1] : '' );
	}

	/** Blocks of a document, or an empty array if the file is not there. */
	public static function blocks( $key ) {
		$docs = self::docs();
		if ( ! isset( $docs[ $key ] ) ) {
			return array();
		}
		if ( ! isset( self::$parsed[ $key ] ) ) {
			$file = SEO_SUITE_DIR . $docs[ $key ][0];
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$text = is_readable( $file ) ? (string) file_get_contents( $file ) : '';
			// The line with previous and next is replaced by links of this page.
			$text                 = preg_replace( '/^\[Documentation index\].*$/m', '', $text );
			self::$parsed[ $key ] = Markdown::blocks( $text );
		}
		return self::$parsed[ $key ];
	}

	/** HTML of a document. Every part of it is escaped in Markdown. */
	public static function html( $key ) {
		return Markdown::html( self::blocks( $key ), array( __CLASS__, 'link' ) );
	}

	/** Address for a link in a document; '' if it leads nowhere this user can go. */
	public static function link( $href ) {
		if ( preg_match( '#^https?://#', $href ) ) {
			return $href;
		}
		$parts  = explode( '#', $href, 2 );
		$anchor = isset( $parts[1] ) ? '#' . $parts[1] : '';
		if ( '' === $parts[0] ) {
			return $anchor;
		}
		foreach ( self::visible() as $key => $doc ) {
			if ( basename( $doc[0] ) === basename( $parts[0] ) ) {
				return self::url( $key . $anchor );
			}
		}
		return '';
	}

	/** Headings of the second level, for "On this page". */
	public static function contents( $key ) {
		$out = array();
		foreach ( self::blocks( $key ) as $b ) {
			if ( 'heading' === $b['type'] && 2 === $b['level'] ) {
				$out[ $b['id'] ] = Markdown::plain( $b );
			}
		}
		return $out;
	}

	/** Documents before and after this one. */
	public static function neighbours( $key ) {
		$keys = array_keys( self::visible() );
		$at   = array_search( $key, $keys, true );
		return array(
			$at > 0 ? $keys[ $at - 1 ] : '',
			false !== $at && isset( $keys[ $at + 1 ] ) ? $keys[ $at + 1 ] : '',
		);
	}

	/** The search text as used. */
	public static function query( $query ) {
		return mb_substr( trim( (string) preg_replace( '/\s+/u', ' ', (string) $query ) ), 0, self::MAX_QUERY, 'UTF-8' );
	}

	private static function words( $query ) {
		return array_unique( preg_split( '/ /', mb_strtolower( self::query( $query ), 'UTF-8' ), -1, PREG_SPLIT_NO_EMPTY ) );
	}

	/**
	 * Sections that hold every word of the search. Those with a word in the heading come first.
	 *
	 * @return array[] Each: doc, heading, url, snippet (plain text).
	 */
	public static function search( $query ) {
		$words = self::words( $query );
		if ( ! $words ) {
			return array();
		}
		$found = array();
		$order = 0;
		foreach ( array_keys( self::visible() ) as $key ) {
			foreach ( self::sections( $key ) as $s ) {
				++$order;
				$head  = mb_strtolower( $s['heading'], 'UTF-8' );
				$text  = mb_strtolower( $s['text'], 'UTF-8' );
				$score = 0;
				$first = null;
				foreach ( $words as $w ) {
					$in_head = false !== mb_strpos( $head, $w, 0, 'UTF-8' );
					$at      = mb_strpos( $text, $w, 0, 'UTF-8' );
					if ( ! $in_head && false === $at ) {
						continue 2;
					}
					$score += $in_head ? 10 : 1;
					if ( false !== $at ) {
						$first = null === $first ? $at : min( $first, $at );
					}
				}
				// What is true now goes before what changed.
				$found[] = array( 'changelog' === $key ? 0 : $score, $order, $key, $s, (int) $first );
			}
		}
		usort(
			$found,
			static function ( $a, $b ) {
				return $a[0] === $b[0] ? $a[1] - $b[1] : $b[0] - $a[0];
			}
		);
		$docs = self::docs();
		$out  = array();
		foreach ( array_slice( $found, 0, self::MAX_RESULTS ) as $f ) {
			$text  = $f[3]['text'];
			$from  = max( 0, $f[4] - 60 );
			$space = $from ? mb_strpos( $text, ' ', $from, 'UTF-8' ) : false;
			// Begin with a whole word, but not behind the found one.
			$from  = false !== $space && $space < $f[4] ? $space + 1 : $from;
			$out[] = array(
				'doc'     => $docs[ $f[2] ][1],
				'heading' => $f[3]['heading'],
				'url'     => self::url( $f[2] . '#' . $f[3]['id'] ),
				'snippet' => ( $from ? '…' : '' ) . mb_substr( $text, $from, 220, 'UTF-8' ) . ( mb_strlen( $text, 'UTF-8' ) > $from + 220 ? '…' : '' ),
			);
		}
		return $out;
	}

	/** Escaped text with the searched words marked. */
	public static function mark( $text, $query ) {
		$words = array_map(
			static function ( $w ) {
				return preg_quote( $w, '/' );
			},
			self::words( $query )
		);
		$parts = $words ? preg_split( '/(' . implode( '|', $words ) . ')/iu', $text, -1, PREG_SPLIT_DELIM_CAPTURE ) : array( $text );
		$out   = '';
		foreach ( (array) $parts as $i => $part ) {
			$part = htmlspecialchars( (string) $part, ENT_QUOTES, 'UTF-8' );
			$out .= $i % 2 ? '<mark>' . $part . '</mark>' : $part;
		}
		return $out;
	}

	/** A document cut at its headings. */
	private static function sections( $key ) {
		$out   = array();
		$outer = '';
		foreach ( self::blocks( $key ) as $b ) {
			if ( 'heading' === $b['type'] ) {
				$name = Markdown::plain( $b );
				if ( $b['level'] < 3 ) {
					$outer = $b['level'] < 2 ? '' : $name;
				} elseif ( '' !== $outer ) {
					$name = $outer . ' › ' . $name;
				}
				$out[] = array( 'heading' => $name, 'id' => $b['id'], 'text' => '' );
			} elseif ( $out ) {
				$last                  = count( $out ) - 1;
				$out[ $last ]['text'] .= ( '' === $out[ $last ]['text'] ? '' : ' ' ) . Markdown::plain( $b );
			}
		}
		return $out;
	}

	/** Which help belongs to which screen: page => tab or section => target. "" is the rest of the page. */
	public static function screens() {
		return array(
			'general'      => array(
				''       => 'getting-started#the-task-list',
				'wizard' => 'getting-started#14-the-setup-wizard',
			),
			'settings'     => array(
				''                    => 'settings#111-seo-suite--settings',
				'site_basics'         => 'settings#site-basics',
				'site_representation' => 'settings#site-representation',
				'site_connections'    => 'settings#site-connections',
				'homepage'            => 'settings#homepage',
				'media_pages'         => 'search-appearance#27-archives-and-media-pages',
				'author_archives'     => 'search-appearance#27-archives-and-media-pages',
				'date_archives'       => 'search-appearance#27-archives-and-media-pages',
				'format_archives'     => 'search-appearance#27-archives-and-media-pages',
				'special_pages'       => 'settings#special-pages',
				'breadcrumbs'         => 'search-appearance#26-breadcrumbs',
				'rss'                 => 'technical#56-rss',
				'crawl_optimization'  => 'technical#55-crawl-optimization-all-off-by-default',
				'schema_framework'    => 'schema',
				'llms_txt'            => 'technical#53-llmstxt',
				'sitemaps'            => 'technical#51-xml-sitemaps',
				'redirects'           => 'settings#redirects',
				'content_types'       => 'settings#content-types-each-one',
				'taxonomies'          => 'settings#categories--tags-each-taxonomy',
			),
			'integrations' => array( '' => 'settings#integrations-and-tools-other-screens' ),
			'tools'        => array(
				''          => 'getting-started#16-import-and-export-of-settings',
				'health'    => 'technical#58-health-check',
				'indexing'  => 'getting-started#indexing-your-content',
				'importers' => 'getting-started#15-importing-from-another-seo-plugin',
				'files'     => 'technical#52-robotstxt-and-htaccess',
				'database'  => 'troubleshooting#131-first-steps',
			),
			'redirects'    => array(
				''    => 'redirects#61-redirects',
				'404' => 'redirects#62-404-log',
			),
			'bulk-editor'  => array( '' => 'editor#37-bulk-editor' ),
			'ai-agent'     => array(
				''            => 'guide-ai',
				'review'      => 'ai-features#82-review-queue',
				'assistant'   => 'ai-features#85-assistant',
				'insights'    => 'ai-features#88-insights--tools',
				'log'         => 'ai-features#810-activity-log',
				'settings'    => 'ai-setup',
				'content'     => 'content#104-content-list',
				'research'    => 'content#103-keyword-research-and-competitor-analysis',
				'competitors' => 'content#101-competitor-watch',
				'links'       => 'redirects#64-links-screen',
				'results'     => 'results',
			),
			'support'      => array( '' => 'troubleshooting#138-asking-for-help' ),
		);
	}

	/**
	 * Help for a screen.
	 *
	 * @param string $slug The "page" of the address, e.g. seo-suite-tools.
	 * @param string $part The "tab" or "section" of the address.
	 * @return string Target for url(), or '' on the help page itself and on other screens.
	 */
	public static function for_screen( $slug, $part = '' ) {
		$screens = self::screens();
		foreach ( Menu::pages() as $key => $page ) {
			if ( $page[0] !== $slug || ! isset( $screens[ $key ] ) ) {
				continue;
			}
			if ( ! current_user_can( Capabilities::MANAGE ) ) {
				// The same choice as Menu::render_general() and render_ai_agent().
				if ( 'general' === $key ) {
					$key = current_user_can( Capabilities::BULK ) ? 'bulk-editor' : ( current_user_can( Capabilities::REDIRECTS ) ? 'redirects' : 'ai-agent' );
				}
				if ( 'ai-agent' === $key && ! in_array( $part, array( 'content', 'links', 'review' ), true ) ) {
					$part = 'content';
				}
			}
			return isset( $screens[ $key ][ $part ] ) ? $screens[ $key ][ $part ] : $screens[ $key ][''];
		}
		return '';
	}

	/** Address of the help for the screen shown now, or ''. */
	public static function current_url() {
		$get = array();
		foreach ( array( 'page', 'tab', 'section' ) as $name ) {
			// phpcs:ignore WordPress.Security.NonceVerification
			$get[ $name ] = isset( $_GET[ $name ] ) && is_string( $_GET[ $name ] ) ? sanitize_key( wp_unslash( $_GET[ $name ] ) ) : '';
		}
		$target = self::for_screen( $get['page'], Menu::SLUG . '-settings' === $get['page'] ? $get['section'] : $get['tab'] );
		return '' === $target ? '' : self::url( $target );
	}
}
