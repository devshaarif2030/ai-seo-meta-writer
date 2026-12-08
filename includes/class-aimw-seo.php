<?php
/**
 * Reads and writes SEO fields for the supported SEO plugins, and keeps a history
 * so every save can be undone.
 *
 * Supported: Rank Math, Yoast SEO, All in One SEO, SEOPress, The SEO Framework.
 *
 * @package AIMW
 */

defined( 'ABSPATH' ) || exit;

/**
 * SEO plugin storage.
 */
class AIMW_SEO {

	const HISTORY  = '_aimw_history';
	const BATCHES  = 'aimw_batches';
	const MAX_HIST = 5;

	/**
	 * Supported SEO plugins and where they keep their fields.
	 *
	 * Keys: label, active (bool), title/desc/kw meta keys (kw may be ''), supports_kw,
	 * suffix (variables that add separator + site name, '' if the plugin adds it itself).
	 *
	 * @return array
	 */
	public static function targets() {
		$targets = array(
			'rankmath' => array(
				'label'  => 'Rank Math',
				'active' => defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath' ),
				'title'  => 'rank_math_title',
				'desc'   => 'rank_math_description',
				'kw'     => 'rank_math_focus_keyword',
				'suffix' => ' %sep% %sitename%',
			),
			'yoast'    => array(
				'label'  => 'Yoast SEO',
				'active' => defined( 'WPSEO_VERSION' ),
				'title'  => '_yoast_wpseo_title',
				'desc'   => '_yoast_wpseo_metadesc',
				'kw'     => '_yoast_wpseo_focuskw',
				'suffix' => ' %%sep%% %%sitename%%',
			),
			'aioseo'   => array(
				'label'  => 'All in One SEO',
				'active' => defined( 'AIOSEO_VERSION' ) || function_exists( 'aioseo' ),
				'title'  => '_aioseo_title',
				'desc'   => '_aioseo_description',
				'kw'     => '', // Focus keyphrase lives only in the AIOSEO table, see aioseo_write().
				'suffix' => ' #separator_sa #site_title',
			),
			'seopress' => array(
				'label'  => 'SEOPress',
				'active' => defined( 'SEOPRESS_VERSION' ),
				'title'  => '_seopress_titles_title',
				'desc'   => '_seopress_titles_desc',
				'kw'     => '_seopress_analysis_target_kw',
				'suffix' => ' %%sep%% %%sitetitle%%',
			),
			'tsf'      => array(
				'label'  => 'The SEO Framework',
				'active' => defined( 'THE_SEO_FRAMEWORK_VERSION' ) || function_exists( 'the_seo_framework' ),
				'title'  => '_genesis_title',
				'desc'   => '_genesis_description',
				'kw'     => '',
				'suffix' => '', // TSF adds the site title on its own.
			),
		);
		/**
		 * Filter supported SEO plugins.
		 *
		 * @param array $targets Targets.
		 */
		foreach ( $targets as $id => $t ) {
			$targets[ $id ]['supports_kw'] = '' !== $t['kw'] || ( 'aioseo' === $id && class_exists( '\AIOSEO\Plugin\Common\Models\Post' ) );
		}
		return apply_filters( 'aimw_seo_targets', $targets );
	}

	/**
	 * Active SEO plugins.
	 *
	 * @return array id => label
	 */
	public static function active_targets() {
		$out = array();
		foreach ( self::targets() as $id => $t ) {
			if ( $t['active'] ) {
				$out[ $id ] = $t['label'];
			}
		}
		return $out;
	}

	/**
	 * The plugin we read from and write to.
	 *
	 * @return string Target id.
	 */
	public static function current() {
		$targets = self::targets();
		$setting = AIMW_Settings::get()['seo_plugin'];
		if ( 'auto' !== $setting && isset( $targets[ $setting ] ) ) {
			return $setting;
		}
		$active = array_keys( self::active_targets() );
		return $active ? $active[0] : 'rankmath';
	}

	/**
	 * Current target config.
	 *
	 * @param string $id Optional id.
	 * @return array
	 */
	public static function target( $id = '' ) {
		$targets = self::targets();
		$id      = $id && isset( $targets[ $id ] ) ? $id : self::current();
		return $targets[ $id ] + array( 'id' => $id );
	}

	/**
	 * Whether the selected plugin is actually active.
	 *
	 * @return bool
	 */
	public static function active() {
		return (bool) self::target()['active'];
	}

	/**
	 * Suffix added to AI titles for the current plugin, or '' if turned off.
	 *
	 * @return string
	 */
	public static function suffix() {
		$settings = AIMW_Settings::get();
		return $settings['append_site_name'] ? self::target()['suffix'] : '';
	}

	/**
	 * Current values.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $id      Target id.
	 * @return array
	 */
	public static function get( $post_id, $id = '' ) {
		$t = self::target( $id );
		if ( 'aioseo' === $t['id'] ) {
			$row = self::aioseo_row( $post_id );
			if ( $row ) {
				return array(
					'title'         => (string) $row['title'],
					'description'   => (string) $row['description'],
					'focus_keyword' => self::aioseo_keyphrase( $row['keyphrases'] ),
				);
			}
		}
		return array(
			'title'         => (string) get_post_meta( $post_id, $t['title'], true ),
			'description'   => (string) get_post_meta( $post_id, $t['desc'], true ),
			'focus_keyword' => $t['kw'] ? (string) get_post_meta( $post_id, $t['kw'], true ) : '',
		);
	}

	/**
	 * First focus keyword (Rank Math and SEOPress store a comma separated list).
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function focus_keyword( $post_id ) {
		$kw = explode( ',', self::get( $post_id )['focus_keyword'] );
		return trim( $kw[0] );
	}

	/**
	 * Separator for previews.
	 *
	 * @return string
	 */
	public static function separator() {
		$id = self::current();
		$sep = '-';
		if ( 'rankmath' === $id ) {
			$o   = get_option( 'rank-math-options-titles', array() );
			$sep = is_array( $o ) && ! empty( $o['title_separator'] ) ? $o['title_separator'] : '-';
		} elseif ( 'yoast' === $id ) {
			$o   = get_option( 'wpseo_titles', array() );
			$map = array(
				'sc-dash'   => '-',
				'sc-ndash'  => '–',
				'sc-mdash'  => '—',
				'sc-colon'  => ':',
				'sc-middot' => '·',
				'sc-bull'   => '•',
				'sc-star'   => '*',
				'sc-smstar' => '⋆',
				'sc-pipe'   => '|',
				'sc-tilde'  => '~',
				'sc-laquo'  => '«',
				'sc-raquo'  => '»',
				'sc-lt'     => '<',
				'sc-gt'     => '>',
			);
			$key = is_array( $o ) && ! empty( $o['separator'] ) ? $o['separator'] : 'sc-dash';
			$sep = isset( $map[ $key ] ) ? $map[ $key ] : '-';
		} elseif ( 'seopress' === $id ) {
			$o   = get_option( 'seopress_titles_option_name', array() );
			$sep = is_array( $o ) && ! empty( $o['seopress_titles_sep'] ) ? $o['seopress_titles_sep'] : '-';
		} elseif ( 'tsf' === $id ) {
			$o   = get_option( 'autodescription-site-settings', array() );
			$map = array(
				'hyphen' => '-',
				'pipe'   => '|',
				'dash'   => '–',
				'ndash'  => '–',
				'mdash'  => '—',
				'bull'   => '•',
				'middot' => '·',
			);
			$key = is_array( $o ) && ! empty( $o['title_separator'] ) ? $o['title_separator'] : 'hyphen';
			$sep = isset( $map[ $key ] ) ? $map[ $key ] : '-';
		}
		return html_entity_decode( $sep, ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Replace the common title variables of every supported plugin for a preview.
	 *
	 * @param string $text    Text with variables.
	 * @param int    $post_id Post ID.
	 * @return string
	 */
	public static function preview( $text, $post_id ) {
		$site  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$title = html_entity_decode( get_the_title( $post_id ), ENT_QUOTES, 'UTF-8' );
		$sep   = self::separator();
		$map   = array(
			'%%sep%%'        => $sep,
			'%%sitename%%'   => $site,
			'%%sitetitle%%'  => $site,
			'%%title%%'      => $title,
			'%%post_title%%' => $title,
			'%sep%'          => $sep,
			'%sitename%'     => $site,
			'%title%'        => $title,
			'#separator_sa'  => $sep,
			'#site_title'    => $site,
			'#post_title'    => $title,
		);
		$out = strtr( $text, $map );
		if ( 'tsf' === self::current() && '' !== $out ) {
			$out .= ' ' . $sep . ' ' . $site;
		}
		return $out;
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
		$t   = self::target();
		$old = self::get( $post_id );

		$saved = array();
		foreach ( array( 'title', 'description', 'focus_keyword' ) as $field ) {
			if ( ! array_key_exists( $field, $new ) ) {
				continue;
			}
			$value = sanitize_text_field( $new[ $field ] );
			if ( '' === $value || ( 'focus_keyword' === $field && empty( $t['supports_kw'] ) ) ) {
				continue;
			}
			$saved[ $field ] = $value;
		}
		self::write( $post_id, $t['id'], $saved );

		$history   = self::history( $post_id );
		$history[] = array(
			'time'   => time(),
			'user'   => get_current_user_id(),
			'batch'  => $batch,
			'target' => $t['id'],
			'old'    => $old,
			'new'    => $saved,
			'via'    => $meta,
		);
		update_post_meta( $post_id, self::HISTORY, array_slice( $history, -self::MAX_HIST ) );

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
	 * Write values. An empty string deletes the field.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $id      Target id.
	 * @param array  $values  title, description, focus_keyword.
	 */
	private static function write( $post_id, $id, $values ) {
		$t   = self::target( $id );
		$map = array(
			'title'         => $t['title'],
			'description'   => $t['desc'],
			'focus_keyword' => $t['kw'],
		);
		foreach ( $values as $field => $value ) {
			if ( empty( $map[ $field ] ) ) {
				continue;
			}
			if ( '' === $value ) {
				delete_post_meta( $post_id, $map[ $field ] );
			} else {
				update_post_meta( $post_id, $map[ $field ], $value );
			}
		}
		if ( 'aioseo' === $id ) {
			self::aioseo_write( $post_id, $values );
		}
		if ( 'yoast' === $id ) {
			// Yoast caches SEO data in its indexables table. Ask it to rebuild this post.
			do_action( 'wpseo_saved_postdata' );
			if ( function_exists( 'YoastSEO' ) ) {
				try {
					$repo = YoastSEO()->classes->get( 'Yoast\WP\SEO\Repositories\Indexable_Repository' );
					$idx  = $repo ? $repo->find_by_id_and_type( $post_id, 'post', false ) : null;
					if ( $idx ) {
						$idx->title       = isset( $values['title'] ) && '' !== $values['title'] ? $values['title'] : ( isset( $values['title'] ) ? null : $idx->title );
						$idx->description = isset( $values['description'] ) && '' !== $values['description'] ? $values['description'] : ( isset( $values['description'] ) ? null : $idx->description );
						$idx->save();
					}
				} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement
					// Yoast will rebuild the indexable on the next post save.
				}
			}
		}
		clean_post_cache( $post_id );
	}

	/**
	 * AIOSEO keeps its data in its own table ({prefix}aioseo_posts). Update it through
	 * its model when available, so the change shows straight away.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $values  Values.
	 */
	private static function aioseo_write( $post_id, $values ) {
		if ( ! class_exists( '\AIOSEO\Plugin\Common\Models\Post' ) ) {
			return;
		}
		try {
			$post = \AIOSEO\Plugin\Common\Models\Post::getPost( $post_id );
			if ( ! $post ) {
				return;
			}
			if ( isset( $values['title'] ) ) {
				$post->title = '' === $values['title'] ? null : $values['title'];
			}
			if ( isset( $values['description'] ) ) {
				$post->description = '' === $values['description'] ? null : $values['description'];
			}
			if ( isset( $values['focus_keyword'] ) ) {
				$kp = json_decode( (string) $post->keyphrases, true );
				$kp = is_array( $kp ) ? $kp : array();
				if ( '' === $values['focus_keyword'] ) {
					unset( $kp['focus'] );
				} else {
					$kp['focus'] = array(
						'keyphrase' => $values['focus_keyword'],
						'score'     => 0,
						'analysis'  => new stdClass(),
					);
				}
				if ( ! isset( $kp['additional'] ) ) {
					$kp['additional'] = array();
				}
				$post->keyphrases = wp_json_encode( $kp );
			}
			$post->post_id = $post_id;
			$post->save();
		} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement
			// Post meta copy is still written.
		}
	}

	/**
	 * AIOSEO row for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array|null
	 */
	private static function aioseo_row( $post_id ) {
		global $wpdb;
		if ( ! class_exists( '\AIOSEO\Plugin\Common\Models\Post' ) ) {
			return null;
		}
		$table = $wpdb->prefix . 'aioseo_posts';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT title, description, keyphrases FROM {$table} WHERE post_id = %d", $post_id ), ARRAY_A );
		return $row ? $row : null;
	}

	/**
	 * Focus keyphrase from AIOSEO's JSON.
	 *
	 * @param string $json JSON.
	 * @return string
	 */
	private static function aioseo_keyphrase( $json ) {
		$kp = json_decode( (string) $json, true );
		return is_array( $kp ) && ! empty( $kp['focus']['keyphrase'] ) ? (string) $kp['focus']['keyphrase'] : '';
	}

	/**
	 * Post IDs whose title or description is empty, for the "missing" filter
	 * when the plugin keeps data outside post meta (AIOSEO).
	 *
	 * @return bool True if missing filters can use post meta.
	 */
	public static function meta_filter_ok() {
		return 'aioseo' !== self::current() || ! class_exists( '\AIOSEO\Plugin\Common\Models\Post' );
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
	 * Undo the last save on a post. Restores into the plugin it was saved to.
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
		$target  = isset( $last['target'] ) ? $last['target'] : 'rankmath';
		$restore = array();
		foreach ( array_keys( (array) $last['new'] ) as $field ) {
			$restore[ $field ] = isset( $last['old'][ $field ] ) ? (string) $last['old'][ $field ] : '';
		}
		self::write( $post_id, $target, $restore );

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
		$out = array();
		foreach ( (array) get_option( self::BATCHES, array() ) as $id => $b ) {
			$out[] = array(
				'id'    => (string) $id,
				'time'  => (int) $b['time'],
				'count' => count( $b['ids'] ),
			);
		}
		return $out;
	}
}
