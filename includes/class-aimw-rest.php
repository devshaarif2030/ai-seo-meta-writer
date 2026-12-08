<?php
/**
 * REST endpoints used by the bulk screen.
 *
 * @package AIMW
 */

defined( 'ABSPATH' ) || exit;

/**
 * REST API under /wp-json/aimw/v1.
 */
class AIMW_Rest {

	const NS = 'aimw/v1';

	/**
	 * Hook.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Post types the plugin works on.
	 *
	 * @return array slug => label
	 */
	public static function post_types() {
		$out = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( in_array( $type->name, array( 'attachment', 'elementor_library', 'e-landing-page' ), true ) ) {
				continue;
			}
			$out[ $type->name ] = $type->labels->name;
		}
		/**
		 * Filter the post types shown in AI Meta Writer.
		 *
		 * @param array $out slug => label.
		 */
		return apply_filters( 'aimw_post_types', $out );
	}

	/**
	 * Main taxonomy for a post type (category, product_cat...).
	 *
	 * @param string $post_type Post type.
	 * @return string
	 */
	public static function main_taxonomy( $post_type ) {
		$preferred = array(
			'post'    => 'category',
			'product' => 'product_cat',
		);
		if ( isset( $preferred[ $post_type ] ) && taxonomy_exists( $preferred[ $post_type ] ) ) {
			return $preferred[ $post_type ];
		}
		foreach ( get_object_taxonomies( $post_type, 'objects' ) as $tax ) {
			if ( $tax->public && $tax->hierarchical ) {
				return $tax->name;
			}
		}
		return '';
	}

	/**
	 * Register routes.
	 */
	public static function routes() {
		$can = static function () {
			return current_user_can( 'edit_posts' );
		};

		register_rest_route(
			self::NS,
			'/items',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'items' ),
				'permission_callback' => $can,
			)
		);
		register_rest_route(
			self::NS,
			'/terms',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'terms' ),
				'permission_callback' => $can,
			)
		);
		register_rest_route(
			self::NS,
			'/generate',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'generate' ),
				'permission_callback' => $can,
				'args'                => array(
					'id'      => array(
						'required' => true,
						'type'     => 'integer',
					),
					'keyword' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/save',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'save' ),
				'permission_callback' => $can,
			)
		);
		register_rest_route(
			self::NS,
			'/undo',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'undo' ),
				'permission_callback' => $can,
			)
		);
		register_rest_route(
			self::NS,
			'/batches',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'batches' ),
				'permission_callback' => $can,
			)
		);
		register_rest_route(
			self::NS,
			'/test',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'test' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
			)
		);
	}

	/**
	 * List posts with their current Rank Math values.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function items( $req ) {
		$types     = self::post_types();
		$post_type = sanitize_key( (string) $req->get_param( 'post_type' ) );
		$post_type = isset( $types[ $post_type ] ) ? $post_type : 'post';
		$missing   = sanitize_key( (string) $req->get_param( 'missing' ) );
		$term      = (int) $req->get_param( 'term' );
		$search    = sanitize_text_field( (string) $req->get_param( 'search' ) );
		$page      = max( 1, (int) $req->get_param( 'page' ) );
		$per_page  = min( 100, max( 5, (int) ( $req->get_param( 'per_page' ) ? $req->get_param( 'per_page' ) : 20 ) ) );

		$args = array(
			'post_type'      => $post_type,
			'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private' ),
			'posts_per_page' => $per_page,
			'paged'          => $page,
			'orderby'        => 'date',
			'order'          => 'DESC',
		);
		if ( $search ) {
			$args['s'] = $search;
		}
		$tax = self::main_taxonomy( $post_type );
		if ( $term && $tax ) {
			$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'taxonomy' => $tax,
					'terms'    => $term,
				),
			);
		}

		$empty = static function ( $key ) {
			return array(
				'relation' => 'OR',
				array(
					'key'     => $key,
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => $key,
					'value'   => '',
					'compare' => '=',
				),
			);
		};
		if ( 'title' === $missing ) {
			$args['meta_query'] = array( $empty( AIMW_Rank_Math::TITLE ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		} elseif ( 'description' === $missing ) {
			$args['meta_query'] = array( $empty( AIMW_Rank_Math::DESC ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		} elseif ( 'any' === $missing ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
				'relation' => 'OR',
				$empty( AIMW_Rank_Math::TITLE ),
				$empty( AIMW_Rank_Math::DESC ),
			);
		}

		$q     = new WP_Query( $args );
		$items = array();
		foreach ( $q->posts as $post ) {
			if ( ! current_user_can( 'edit_post', $post->ID ) ) {
				continue;
			}
			$current = AIMW_Rank_Math::get( $post->ID );
			$items[] = array(
				'id'            => $post->ID,
				'title'         => html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ),
				'status'        => $post->post_status,
				'edit'          => get_edit_post_link( $post->ID, 'raw' ),
				'link'          => get_permalink( $post ),
				'current'       => $current,
				'current_title' => $current['title'] ? AIMW_Rank_Math::preview( $current['title'], $post->ID ) : '',
				'has_history'   => (bool) AIMW_Rank_Math::history( $post->ID ),
			);
		}

		return rest_ensure_response(
			array(
				'items' => $items,
				'total' => (int) $q->found_posts,
				'pages' => (int) $q->max_num_pages,
				'page'  => $page,
			)
		);
	}

	/**
	 * Terms for the filter dropdown.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function terms( $req ) {
		$tax = self::main_taxonomy( sanitize_key( (string) $req->get_param( 'post_type' ) ) );
		if ( ! $tax ) {
			return rest_ensure_response( array() );
		}
		$terms = get_terms(
			array(
				'taxonomy'   => $tax,
				'hide_empty' => true,
				'number'     => 200,
			)
		);
		$out = array();
		foreach ( is_wp_error( $terms ) ? array() : $terms as $t ) {
			$out[] = array(
				'id'    => $t->term_id,
				'name'  => html_entity_decode( $t->name, ENT_QUOTES, 'UTF-8' ),
				'count' => $t->count,
			);
		}
		return rest_ensure_response( $out );
	}

	/**
	 * Generate for one post. Nothing is saved here.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function generate( $req ) {
		$id = (int) $req->get_param( 'id' );
		if ( ! current_user_can( 'edit_post', $id ) ) {
			return new WP_Error( 'aimw_forbidden', __( 'You cannot edit this post.', 'ai-meta-writer-for-rank-math' ), array( 'status' => 403 ) );
		}
		$result = AIMW_Generator::generate( $id, (string) $req->get_param( 'keyword' ) );
		if ( is_wp_error( $result ) ) {
			$data = $result->get_error_data();
			return new WP_Error(
				$result->get_error_code(),
				$result->get_error_message(),
				array( 'status' => 'aimw_rate_limit' === $result->get_error_code() ? 429 : 400 ) + ( is_array( $data ) ? $data : array() )
			);
		}
		$settings          = AIMW_Settings::get();
		$result['id']      = $id;
		$result['suffix']  = $settings['append_site_name'] ? ' %sep% %sitename%' : '';
		$result['preview'] = AIMW_Rank_Math::preview( $result['title'] . $result['suffix'], $id );
		return rest_ensure_response( $result );
	}

	/**
	 * Save approved rows.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function save( $req ) {
		$rows     = (array) $req->get_param( 'items' );
		$batch    = sanitize_key( (string) $req->get_param( 'batch' ) );
		$batch    = $batch ? $batch : 'b' . time();
		$settings = AIMW_Settings::get();
		$suffix   = $settings['append_site_name'] ? ' %sep% %sitename%' : '';
		$done     = array();
		$failed   = array();

		foreach ( array_slice( $rows, 0, 200 ) as $row ) {
			$id = isset( $row['id'] ) ? (int) $row['id'] : 0;
			if ( ! $id || ! get_post( $id ) || ! current_user_can( 'edit_post', $id ) ) {
				$failed[] = $id;
				continue;
			}
			$new = array();
			if ( isset( $row['title'] ) && '' !== trim( (string) $row['title'] ) ) {
				$title        = trim( (string) $row['title'] );
				$new['title'] = ( $suffix && false === strpos( $title, '%sitename%' ) ) ? $title . $suffix : $title;
			}
			if ( isset( $row['description'] ) ) {
				$new['description'] = (string) $row['description'];
			}
			// A keyword the user typed is always saved. An AI suggestion only fills an empty field.
			$user_kw = ! empty( $row['keyword_user'] );
			if ( isset( $row['focus_keyword'] ) && ( $user_kw || ( ! empty( $settings['suggest_keyword'] ) && '' === AIMW_Rank_Math::focus_keyword( $id ) ) ) ) {
				$new['focus_keyword'] = (string) $row['focus_keyword'];
			}
			$via    = array(
				'provider' => isset( $row['provider'] ) ? sanitize_key( $row['provider'] ) : '',
				'model'    => isset( $row['model'] ) ? sanitize_text_field( $row['model'] ) : '',
			);
			$saved  = AIMW_Rank_Math::save( $id, $new, $batch, $via );
			$done[] = array(
				'id'            => $id,
				'current'       => AIMW_Rank_Math::get( $id ),
				'current_title' => isset( $saved['title'] ) ? AIMW_Rank_Math::preview( $saved['title'], $id ) : '',
			);
		}

		return rest_ensure_response(
			array(
				'batch'  => $batch,
				'saved'  => $done,
				'failed' => $failed,
			)
		);
	}

	/**
	 * Undo a post or a batch.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function undo( $req ) {
		$batch = sanitize_key( (string) $req->get_param( 'batch' ) );
		if ( $batch ) {
			return rest_ensure_response( array( 'restored' => AIMW_Rank_Math::undo_batch( $batch ) ) );
		}
		$id = (int) $req->get_param( 'id' );
		if ( ! $id || ! current_user_can( 'edit_post', $id ) ) {
			return new WP_Error( 'aimw_forbidden', __( 'You cannot edit this post.', 'ai-meta-writer-for-rank-math' ), array( 'status' => 403 ) );
		}
		$restored = AIMW_Rank_Math::undo( $id );
		if ( false === $restored ) {
			return new WP_Error( 'aimw_no_history', __( 'Nothing to undo for this post.', 'ai-meta-writer-for-rank-math' ), array( 'status' => 400 ) );
		}
		return rest_ensure_response(
			array(
				'id'            => $id,
				'current'       => $restored,
				'current_title' => $restored['title'] ? AIMW_Rank_Math::preview( $restored['title'], $id ) : '',
				'has_history'   => (bool) AIMW_Rank_Math::history( $id ),
			)
		);
	}

	/**
	 * Recent batches.
	 *
	 * @return WP_REST_Response
	 */
	public static function batches() {
		return rest_ensure_response( AIMW_Rank_Math::batches() );
	}

	/**
	 * Test the saved provider and key with a tiny request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function test() {
		$settings = AIMW_Settings::get();
		$provider = $settings['provider'];
		if ( 'demo' === $provider ) {
			return rest_ensure_response( array( 'message' => __( 'Demo mode needs no key. It works offline.', 'ai-meta-writer-for-rank-math' ) ) );
		}
		$start = microtime( true );
		$reply = AIMW_Providers::complete(
			$provider,
			$settings['models'][ $provider ],
			'Return only JSON.',
			'Return {"title":"ok","description":"ok"}'
		);
		if ( is_wp_error( $reply ) ) {
			return new WP_Error( 'aimw_test_failed', $reply->get_error_message(), array( 'status' => 400 ) );
		}
		return rest_ensure_response(
			array(
				/* translators: 1: model, 2: seconds */
				'message' => sprintf( __( 'Connected. %1$s answered in %2$s s.', 'ai-meta-writer-for-rank-math' ), $settings['models'][ $provider ], number_format( microtime( true ) - $start, 1 ) ),
			)
		);
	}
}
