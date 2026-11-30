<?php
/**
 * One next step per page, decided by fixed rules in a fixed order. The reason is always shown.
 *
 * @package SEO_Suite
 */

namespace SEO_Suite\Evidence;

use SEO_Suite\Content\Term_Watch;
use SEO_Suite\Indexables\Link_Check;
use SEO_Suite\Indexables\Repository;

defined( 'ABSPATH' ) || exit;

final class Decisions {

	public static function labels() {
		return array(
			'index'   => __( 'Fix why it is not indexed', 'seo-suite' ),
			'claims'  => __( 'Correct wrong statements', 'seo-suite' ),
			'wait'    => __( 'Wait: the last change is being measured', 'seo-suite' ),
			'merge'   => __( 'Merge with or point to a stronger page', 'seo-suite' ),
			'refresh' => __( 'Bring the text up to date', 'seo-suite' ),
			'title'   => __( 'Test another title', 'seo-suite' ),
			'watch'   => __( 'Nothing to change on the page; keep watching', 'seo-suite' ),
			'expand'  => __( 'Answer more of what people search', 'seo-suite' ),
			'write'   => __( 'Write a first text', 'seo-suite' ),
			'links'   => __( 'Link to it from other pages', 'seo-suite' ),
			'fill'    => __( 'Fill empty SEO fields', 'seo-suite' ),
			'leave'   => __( 'Leave it alone', 'seo-suite' ),
		);
	}

	/**
	 * The rules, apart from where the facts come from.
	 *
	 * @param array $f index, claims, until, conflict, decay, evidence (ctr|position), position, words, class, incoming, missing, protected, excluded
	 * @return array{0:string,1:string} Action and reason.
	 */
	public static function decide( array $f ) {
		$f += array( 'index' => '', 'claims' => '', 'until' => '', 'conflict' => null, 'decay' => null, 'evidence' => '', 'position' => 0, 'class' => '', 'incoming' => null, 'missing' => '', 'protected' => '', 'excluded' => '', 'can_write' => true );
		if ( '' !== $f['excluded'] ) {
			return array( 'leave', $f['excluded'] );
		}
		if ( '' !== $f['index'] ) {
			return array( 'index', $f['index'] );
		}
		if ( '' !== $f['claims'] ) {
			return array( 'claims', $f['claims'] );
		}
		if ( '' !== $f['until'] ) {
			/* translators: %s: date */
			return array( 'wait', sprintf( __( 'Until %s', 'seo-suite' ), $f['until'] ) );
		}
		if ( $f['conflict'] ) {
			return array( 'merge', $f['conflict'] );
		}
		if ( $f['decay'] ) {
			$map = array( 'index' => 'index', 'position' => 'refresh', 'mixed' => 'refresh', 'ctr' => 'title' );
			return array( isset( $map[ $f['decay']['cause'] ] ) ? $map[ $f['decay']['cause'] ] : 'watch', '-' . $f['decay']['drop'] . '%: ' . $f['decay']['why'] );
		}
		if ( '' !== $f['protected'] ) {
			return array( 'leave', $f['protected'] );
		}
		if ( 'ctr' === $f['evidence'] ) {
			return array( 'title', __( 'Fewer clicks than your other pages get at this position', 'seo-suite' ) );
		}
		if ( 'empty' === $f['class'] && $f['can_write'] ) {
			return array( 'write', __( 'It has no text', 'seo-suite' ) );
		}
		if ( 0 === $f['incoming'] ) {
			return array( 'links', __( 'No page links to it', 'seo-suite' ) );
		}
		if ( 'position' === $f['evidence'] ) {
			/* translators: %s: position */
			return array( 'expand', sprintf( __( 'Shown on average at position %s', 'seo-suite' ), $f['position'] ) );
		}
		if ( '' !== $f['missing'] ) {
			return array( 'fill', '' );
		}
		return array( 'leave', __( 'Nothing speaks for a change', 'seo-suite' ) );
	}

	/** @param array $r Row of item_state. */
	public static function of( array $r ) {
		static $diag = null;
		$diag = null === $diag ? Diagnosis::stored() : $diag;
		$type = $r['object_type'];
		$id   = (int) $r['object_id'];
		$k    = $type . ':' . $id;
		$info = (array) json_decode( (string) $r['content_info'], true );
		$f    = array(
			'class'     => (string) $r['content_class'],
			'excluded'  => 'excluded' === $r['content_class'] ? ( isset( $info['why'] ) ? $info['why'] : __( 'Left out', 'seo-suite' ) ) : '',
			'missing'   => isset( $info['missing'] ) ? $info['missing'] : '',
			'evidence'  => isset( $info['evidence']['why'] ) ? $info['evidence']['why'] : '',
			'position'  => isset( $info['evidence']['position'] ) ? $info['evidence']['position'] : 0,
			'protected' => (int) $r['protection'] >= 2 ? (string) $r['protect_why'] : '',
			'can_write' => empty( $info['no_ai'] ),
		);
		$ix = Index_Status::of( $type, $id );
		// Only what Google really said counts, never a page that was not checked.
		if ( $ix && '' !== $ix['checked_at'] && in_array( $ix['status'], array( 'crawled', 'discovered', 'robots', 'soft404', 'not_found', 'error', 'duplicate', 'indexed_other', 'noindex' ), true ) ) {
			$f['index'] = $ix['label'];
		}
		if ( 'term' === $type ) {
			foreach ( Term_Watch::claims( $id ) as $c ) {
				if ( 'block' === $c['level'] ) {
					$f['claims'] = $c['text'];
					break;
				}
			}
		} else {
			$x = Repository::find( 'post', $id );
			if ( $x && ! in_array( $id, Link_Check::not_orphans(), true ) ) {
				$f['incoming'] = (int) $x['incoming_link_count'];
			}
		}
		$w = Stability::window( $type, $id );
		if ( $w ) {
			$f['until'] = substr( $w['stable_until'], 0, 10 );
		}
		if ( isset( $diag['conflict'][ $k ] ) ) {
			$c = $diag['conflict'][ $k ];
			list( $wt, $wi ) = explode( ':', $c['with'] );
			/* translators: 1: search query, 2: page title */
			$f['conflict'] = sprintf( __( 'For "%1$s", "%2$s" does better', 'seo-suite' ), $c['query'], Urls::describe( $wt, (int) $wi )['title'] );
		}
		if ( isset( $diag['decay'][ $k ] ) ) {
			$f['decay'] = $diag['decay'][ $k ];
		}
		list( $do, $why ) = self::decide( $f );
		$labels           = self::labels();
		return array( 'do' => $do, 'label' => $labels[ $do ], 'why' => $why );
	}
}
