<?php
/**
 * Reads and writes Rank Math meta, and keeps a history so every save can be undone.
 *
 * @package AIMW
 */

defined( 'ABSPATH' ) || exit;

/**
 * Rank Math storage.
 */
class AIMW_Rank_Math {

	const TITLE    = 'rank_math_title';
	const DESC     = 'rank_math_description';
	const KEYWORD  = 'rank_math_focus_keyword';
	const HISTORY  = '_aimw_history';
	const BATCHES  = 'aimw_batches';
	const MAX_HIST = 5;

	/**
	 * Is Rank Math active?
	 *
	 * @return bool
	 */
	public static function active() {
		return defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath' );
	}

	/**
	 * Current values.
	 *
	 * @param int $post_id Post ID.
	 * @return array
	 */
	public static function get( $post_id ) {
		return array(
			'title'         => (string) get_post_meta( $post_id, self::TITLE, true ),
			'description'   => (string) get_post_meta( $post_id, self::DESC, true ),
			'focus_keyword' => (string) get_post_meta( $post_id, self::KEYWORD, true ),
		);
	}

	/**
	 * First focus keyword (Rank Math stores a comma separated list).
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function focus_keyword( $post_id ) {
		$kw = (string) get_post_meta( $post_id, self::KEYWORD, true );
		$kw = explode( ',', $kw );
		return trim( $kw[0] );
	}

	/**
	 * Title separator from Rank Math settings.
	 *
	 * @return string
	 */
	public static function separator() {
		$opts = get_option( 'rank-math-options-titles', array() );
		$sep  = is_array( $opts ) && ! empty( $opts['title_separator'] ) ? $opts['title_separator'] : '-';
		return html_entity_decode( $sep, ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Replace the common Rank Math variables for a preview.
	 *
	 * @param string $text    Text with variables.
	 * @param int    $post_id Post ID.
	 * @return string
	 */
	public static function preview( $text, $post_id ) {
		$map = array(
			'%sep%'      => self::separator(),
			'%sitename%' => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'%title%'    => html_entity_decode( get_the_title( $post_id ), ENT_QUOTES, 'UTF-8' ),
		);
		return strtr( $text, $map );
	}

	/**
	 * Save new values and record the old ones.
	 *
	 * @param int    $post_id Post ID.
	 * @param array  $new     title, description, focus_keyword (any may be missing).
	 * @param string $batch   Batch id.
	 * @param array  $meta    Extra info (provider, model).
	 * @return array Saved values.
	 */
	public static function save( $post_id, $new, $batch = '', $meta = array() ) {
		$old = self::get( $post_id );

		$map = array(
			'title'         => self::TITLE,
			'description'   => self::DESC,
			'focus_keyword' => self::KEYWORD,
		);
		$saved = array();
		foreach ( $map as $field => $key ) {
			if ( ! array_key_exists( $field, $new ) ) {
				continue;
			}
			$value = sanitize_text_field( $new[ $field ] );
			if ( '' === $value ) {
				continue;
			}
			update_post_meta( $post_id, $key, $value );
			$saved[ $field ] = $value;
		}

		$history   = self::history( $post_id );
		$history[] = array(
			'time'  => time(),
			'user'  => get_current_user_id(),
			'batch' => $batch,
			'old'   => $old,
			'new'   => $saved,
			'via'   => $meta,
		);
		$history = array_slice( $history, -self::MAX_HIST );
		update_post_meta( $post_id, self::HISTORY, $history );

		if ( $batch ) {
			$batches = get_option( self::BATCHES, array() );
			$batches = is_array( $batches ) ? $batches : array();
			if ( ! isset( $batches[ $batch ] ) ) {
				$batches[ $batch ] = array(
					'time' => time(),
					'ids'  => array(),
				);
			}
			$batches[ $batch ]['ids'][] = (int) $post_id;
			$batches[ $batch ]['ids']   = array_values( array_unique( $batches[ $batch ]['ids'] ) );
			uasort(
				$batches,
				static function ( $a, $b ) {
					return $b['time'] - $a['time'];
				}
			);
			update_option( self::BATCHES, array_slice( $batches, 0, 10, true ), false );
		}

		return $saved;
	}

	/**
	 * History for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array
	 */
	public static function history( $post_id ) {
		$h = get_post_meta( $post_id, self::HISTORY, true );
		return is_array( $h ) ? $h : array();
	}

	/**
	 * Undo the last save on a post.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $batch   Only undo if the last save belongs to this batch.
	 * @return array|false Restored values or false.
	 */
	public static function undo( $post_id, $batch = '' ) {
		$history = self::history( $post_id );
		if ( ! $history ) {
			return false;
		}
		$last = end( $history );
		if ( $batch && ( ! isset( $last['batch'] ) || $last['batch'] !== $batch ) ) {
			return false;
		}
		$map = array(
			'title'         => self::TITLE,
			'description'   => self::DESC,
			'focus_keyword' => self::KEYWORD,
		);
		foreach ( $map as $field => $key ) {
			if ( ! isset( $last['new'][ $field ] ) ) {
				continue;
			}
			$old = isset( $last['old'][ $field ] ) ? $last['old'][ $field ] : '';
			if ( '' === $old ) {
				delete_post_meta( $post_id, $key );
			} else {
				update_post_meta( $post_id, $key, $old );
			}
		}
		array_pop( $history );
		if ( $history ) {
			update_post_meta( $post_id, self::HISTORY, $history );
		} else {
			delete_post_meta( $post_id, self::HISTORY );
		}
		return self::get( $post_id );
	}

	/**
	 * Undo a whole batch.
	 *
	 * @param string $batch Batch id.
	 * @return int Number of posts restored.
	 */
	public static function undo_batch( $batch ) {
		$batches = get_option( self::BATCHES, array() );
		if ( ! is_array( $batches ) || empty( $batches[ $batch ] ) ) {
			return 0;
		}
		$count = 0;
		foreach ( $batches[ $batch ]['ids'] as $id ) {
			if ( current_user_can( 'edit_post', $id ) && false !== self::undo( $id, $batch ) ) {
				++$count;
			}
		}
		unset( $batches[ $batch ] );
		update_option( self::BATCHES, $batches, false );
		return $count;
	}

	/**
	 * Recent batches for the UI.
	 *
	 * @return array
	 */
	public static function batches() {
		$batches = get_option( self::BATCHES, array() );
		$out     = array();
		foreach ( (array) $batches as $id => $b ) {
			$out[] = array(
				'id'    => (string) $id,
				'time'  => (int) $b['time'],
				'count' => count( $b['ids'] ),
			);
		}
		return $out;
	}
}
