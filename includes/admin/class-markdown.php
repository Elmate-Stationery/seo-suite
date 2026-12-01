<?php
/**
 * Turns the plugin's own documentation files into safe HTML. Not a general Markdown parser:
 * headings, paragraphs, tables, flat lists, fenced code, rules, bold, italic, code and links.
 * Everything is escaped; HTML in a file is shown as text.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Admin;

defined( 'ABSPATH' ) || exit;

final class Markdown {

	/** Anchor of a heading, by the same rule as on GitHub. */
	public static function slug( $text ) {
		$text = mb_strtolower( trim( $text ), 'UTF-8' );
		return str_replace( ' ', '-', (string) preg_replace( '/[^\p{L}\p{N}\s_-]/u', '', $text ) );
	}

	/**
	 * Split a file into blocks.
	 *
	 * @return array[] Each: type (heading, text, list, table, code, rule) and its content.
	 */
	public static function blocks( $text ) {
		$lines  = explode( "\n", str_replace( array( "\r\n", "\r" ), "\n", (string) $text ) );
		$total  = count( $lines );
		$blocks = array();
		$used   = array();
		$i      = 0;
		while ( $i < $total ) {
			$line = $lines[ $i ];
			if ( '' === trim( $line ) ) {
				++$i;
			} elseif ( 0 === strpos( $line, '```' ) ) {
				$code = array();
				for ( ++$i; $i < $total && 0 !== strpos( $lines[ $i ], '```' ); ++$i ) {
					$code[] = $lines[ $i ];
				}
				++$i;
				$blocks[] = array( 'type' => 'code', 'text' => implode( "\n", $code ) );
			} elseif ( preg_match( '/^(#{1,6}) +(.+?) *$/', $line, $m ) ) {
				$slug          = self::slug( $m[2] );
				$used[ $slug ] = isset( $used[ $slug ] ) ? $used[ $slug ] + 1 : 0;
				$blocks[]      = array(
					'type'  => 'heading',
					'level' => strlen( $m[1] ),
					'text'  => $m[2],
					'id'    => $used[ $slug ] ? $slug . '-' . $used[ $slug ] : $slug,
				);
				++$i;
			} elseif ( preg_match( '/^-{3,}$/', trim( $line ) ) ) {
				$blocks[] = array( 'type' => 'rule' );
				++$i;
			} elseif ( '|' === $line[0] && isset( $lines[ $i + 1 ] ) && preg_match( '/^\|[\s:|-]+\|\s*$/', $lines[ $i + 1 ] ) ) {
				$head = self::cells( $line );
				$rows = array();
				for ( $i += 2; $i < $total && '' !== $lines[ $i ] && '|' === $lines[ $i ][0]; ++$i ) {
					$rows[] = self::cells( $lines[ $i ] );
				}
				$blocks[] = array( 'type' => 'table', 'head' => $head, 'rows' => $rows );
			} elseif ( preg_match( '/^(?:(-)|(\d+)\.) /', $line, $m ) ) {
				$ordered = '' === $m[1];
				$pattern = $ordered ? '/^\d+\. +(.*)$/' : '/^- +(.*)$/';
				$start   = $ordered ? (int) $m[2] : 1;
				$items   = array();
				for ( ; $i < $total; ++$i ) {
					if ( preg_match( $pattern, $lines[ $i ], $m ) ) {
						$items[] = $m[1];
					} elseif ( $items && preg_match( '/^\s+\S/', $lines[ $i ] ) ) {
						$items[ count( $items ) - 1 ] .= ' ' . trim( $lines[ $i ] );
					} else {
						break;
					}
				}
				$blocks[] = array( 'type' => 'list', 'ordered' => $ordered, 'start' => $start, 'items' => $items );
			} else {
				$par = array();
				do {
					$par[] = trim( $lines[ $i ] );
					++$i;
				} while ( $i < $total && '' !== trim( $lines[ $i ] ) && ! preg_match( '/^(```|#{1,6} |\||- |\d+\. )/', $lines[ $i ] ) );
				$blocks[] = array( 'type' => 'text', 'text' => implode( ' ', $par ) );
			}
		}
		return $blocks;
	}

	private static function cells( $line ) {
		$line  = preg_replace( '/^\||(?<!\\\\)\|$/', '', trim( $line ) );
		$cells = preg_split( '/(?<!\\\\)\|/', $line );
		return array_map(
			static function ( $c ) {
				return str_replace( '\\|', '|', trim( $c ) );
			},
			$cells
		);
	}

	/**
	 * HTML of a list of blocks. The file's "#" becomes an h2, because the screen has its own h1.
	 *
	 * @param array[]  $blocks From blocks().
	 * @param callable $link   Gets a link target, returns an address or '' for "no link".
	 */
	public static function html( array $blocks, callable $link ) {
		$out = '';
		foreach ( $blocks as $b ) {
			switch ( $b['type'] ) {
				case 'heading':
					$tag  = 'h' . min( 6, $b['level'] + 1 );
					$out .= '<' . $tag . ' id="' . esc_attr( $b['id'] ) . '">' . self::inline( $b['text'], $link ) . '</' . $tag . ">\n";
					break;
				case 'code':
					$out .= '<pre tabindex="0"><code>' . self::raw( $b['text'] ) . "</code></pre>\n";
					break;
				case 'rule':
					$out .= "<hr>\n";
					break;
				case 'list':
					$tag  = $b['ordered'] ? 'ol' : 'ul';
					$out .= '<' . $tag . ( $b['start'] > 1 ? ' start="' . (int) $b['start'] . '"' : '' ) . '>';
					foreach ( $b['items'] as $item ) {
						$out .= '<li>' . self::inline( $item, $link ) . '</li>';
					}
					$out .= '</' . $tag . ">\n";
					break;
				case 'table':
					$out .= '<div class="seo-table-wrap" tabindex="0"><table class="seo-table"><thead><tr>';
					foreach ( $b['head'] as $cell ) {
						$out .= '<th scope="col">' . self::inline( $cell, $link ) . '</th>';
					}
					$out .= '</tr></thead><tbody>';
					foreach ( $b['rows'] as $row ) {
						$out .= '<tr>';
						foreach ( $row as $cell ) {
							$out .= '<td>' . self::inline( $cell, $link ) . '</td>';
						}
						$out .= '</tr>';
					}
					$out .= "</tbody></table></div>\n";
					break;
				default:
					$out .= '<p>' . self::inline( $b['text'], $link ) . "</p>\n";
			}
		}
		return $out;
	}

	/** Text with inline marks, escaped. */
	private static function inline( $text, callable $link ) {
		$stash = array();
		$keep  = static function ( $html ) use ( &$stash ) {
			$stash[] = $html;
			return "\x02" . ( count( $stash ) - 1 ) . "\x03";
		};
		$text  = str_replace( array( "\x02", "\x03" ), '', $text );
		$text  = preg_replace_callback(
			'/`([^`]+)`/',
			static function ( $m ) use ( $keep ) {
				return $keep( '<code>' . self::raw( $m[1] ) . '</code>' );
			},
			$text
		);
		$text  = preg_replace_callback(
			'/\[([^\]]+)\]\(([^)\s]+)\)/',
			static function ( $m ) use ( $keep, $link ) {
				$to = (string) call_user_func( $link, $m[2] );
				if ( '' === $to ) {
					return $m[1];
				}
				$label = self::emphasis( self::raw( $m[1] ) );
				$out   = preg_match( '#^https?://#', $m[2] ) ? ' target="_blank" rel="noopener noreferrer"' : '';
				return $keep( '<a href="' . esc_url( $to ) . '"' . $out . '>' . $label . '</a>' );
			},
			$text
		);
		$text  = self::emphasis( self::raw( $text ) );
		// A link label may itself hold a code span.
		for ( $n = 0; $n < 3 && false !== strpos( $text, "\x02" ); ++$n ) {
			$text = preg_replace_callback(
				'/\x02(\d+)\x03/',
				static function ( $m ) use ( &$stash ) {
					return $stash[ (int) $m[1] ];
				},
				$text
			);
		}
		return $text;
	}

	private static function emphasis( $html ) {
		$html = preg_replace( '/\*\*(?!\s)(.+?)(?<!\s)\*\*/u', '<strong>$1</strong>', $html );
		return preg_replace( '/(?<![\w*])\*(?![\s*])([^*]+)(?<!\s)\*(?![\w*])/u', '<em>$1</em>', $html );
	}

	private static function raw( $text ) {
		return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
	}

	/** The words of a block without any marks, for searching. */
	public static function plain( array $b ) {
		switch ( $b['type'] ) {
			case 'rule':
				return '';
			case 'code':
				return $b['text'];
			case 'list':
				$text = implode( "\n", $b['items'] );
				break;
			case 'table':
				$rows = array();
				foreach ( $b['rows'] as $row ) {
					$rows[] = implode( ', ', array_filter( $row, 'strlen' ) );
				}
				$text = implode( "\n", $rows );
				break;
			default:
				$text = $b['text'];
		}
		$text = preg_replace( '/\[([^\]]+)\]\([^)\s]+\)/', '$1', $text );
		$text = preg_replace( '/(?<![\w*])\*{1,2}(?!\s)|(?<!\s)\*{1,2}(?![\w*])|`/u', '', $text );
		// Items and rows read as sentences.
		return trim( preg_replace( '/([^.!?:…])?\n/u', '$1. ', $text ) );
	}
}
