<?php
/**
 * Builds the prompt for one post and turns the AI reply into clean meta.
 *
 * @package AIMW
 */

defined( 'ABSPATH' ) || exit;

/**
 * Generator.
 */
class AIMW_Generator {

	/**
	 * Generate a title, description and focus keyword for a post.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $keyword Optional target keyword typed by the user. Wins over the saved one.
	 * @return array|WP_Error
	 */
	public static function generate( $post_id, $keyword = '' ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return new WP_Error( 'aimw_no_post', __( 'Post not found.', 'ai-seo-meta-writer' ) );
		}

		$settings = AIMW_Settings::get();
		$provider = $settings['provider'];
		$model    = $settings['models'][ $provider ];
		$budget   = self::title_budget( $settings );
		$context  = self::context( $post );
		$keyword  = trim( sanitize_text_field( (string) $keyword ) );
		if ( '' !== $keyword ) {
			$context['focus_keyword'] = mb_substr( $keyword, 0, 80 );
		}

		if ( 'demo' === $provider ) {
			$raw   = self::demo( $context, $settings, $budget );
			$usage = array();
		} else {
			$reply = AIMW_Providers::complete(
				$provider,
				$model,
				self::system_prompt( $settings, $budget ),
				self::user_prompt( $context )
			);
			if ( is_wp_error( $reply ) ) {
				return $reply;
			}
			$raw = self::parse_json( $reply['text'] );
			if ( is_wp_error( $raw ) ) {
				return $raw;
			}
			$usage = $reply['usage'];
		}

		$clean = self::clean( $raw, $settings, $budget );
		if ( '' !== $keyword ) {
			$clean['focus_keyword'] = mb_strtolower( $context['focus_keyword'] );
			if ( false === mb_stripos( $clean['title'], $context['focus_keyword'] ) ) {
				$clean['warnings'][] = __( 'Your keyword is not in the title. Edit it or click Regenerate.', 'ai-seo-meta-writer' );
			}
			if ( false === mb_stripos( $clean['description'], $context['focus_keyword'] ) ) {
				$clean['warnings'][] = __( 'Your keyword is not in the description. Edit it or click Regenerate.', 'ai-seo-meta-writer' );
			}
		}
		$clean['provider'] = $provider;
		$clean['model']    = $model;
		$clean['usage']    = $usage;
		return $clean;
	}

	/**
	 * Characters the AI may use for the title, leaving room for " - Site Name".
	 *
	 * @param array $settings Settings.
	 * @return int
	 */
	public static function title_budget( $settings ) {
		$max = (int) $settings['title_max'];
		if ( ! empty( $settings['append_site_name'] ) ) {
			$max -= mb_strlen( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ) + 3;
		}
		return max( 30, $max );
	}

	/**
	 * Facts about the post that the AI is allowed to use.
	 *
	 * @param WP_Post $post Post.
	 * @return array
	 */
	public static function context( $post ) {
		$type_obj = get_post_type_object( $post->post_type );
		$content  = $post->post_content;
		$content  = preg_replace( '/<!--(.|\s)*?-->/', ' ', $content );
		$content  = strip_shortcodes( $content );
		$content  = wp_strip_all_tags( $content, true );
		$content  = html_entity_decode( $content, ENT_QUOTES, 'UTF-8' );
		$content  = trim( preg_replace( '/\s+/', ' ', $content ) );

		$terms = array();
		foreach ( get_object_taxonomies( $post->post_type, 'objects' ) as $tax ) {
			if ( ! $tax->public || in_array( $tax->name, array( 'post_format', 'product_type', 'product_visibility', 'product_shipping_class' ), true ) ) {
				continue;
			}
			$names = wp_get_post_terms( $post->ID, $tax->name, array( 'fields' => 'names' ) );
			if ( ! is_wp_error( $names ) && $names ) {
				$terms[ $tax->labels->singular_name ] = implode( ', ', array_slice( $names, 0, 6 ) );
			}
		}

		$ctx = array(
			'type'          => $type_obj ? $type_obj->labels->singular_name : $post->post_type,
			'title'         => html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ),
			'slug'          => $post->post_name,
			'excerpt'       => trim( wp_strip_all_tags( $post->post_excerpt ) ),
			'content'       => mb_substr( $content, 0, 2500 ),
			'terms'         => $terms,
			'focus_keyword' => AIMW_SEO::focus_keyword( $post->ID ),
			'facts'         => array(),
		);

		if ( 'product' === $post->post_type && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $post->ID );
			if ( $product ) {
				$price = $product->get_price();
				if ( '' !== $price && null !== $price ) {
					$ctx['facts']['Price'] = html_entity_decode( wp_strip_all_tags( wc_price( $price ) ), ENT_QUOTES, 'UTF-8' );
				}
				$ctx['facts']['In stock'] = $product->is_in_stock() ? 'yes' : 'no';
				if ( ! $ctx['excerpt'] ) {
					$ctx['excerpt'] = trim( wp_strip_all_tags( $product->get_short_description() ) );
				}
			}
		}

		/**
		 * Filter the facts sent to the AI for one post.
		 *
		 * @param array   $ctx  Context.
		 * @param WP_Post $post Post.
		 */
		return apply_filters( 'aimw_post_context', $ctx, $post );
	}

	/**
	 * System prompt.
	 *
	 * @param array $settings Settings.
	 * @param int   $budget   Title budget.
	 * @return string
	 */
	public static function system_prompt( $settings, $budget ) {
		$tones = array(
			'professional' => 'professional and clear',
			'friendly'     => 'friendly and warm, still credible',
			'bold'         => 'bold and direct, short sentences',
			'plain'        => 'plain and factual, no hype',
		);
		$tone = isset( $tones[ $settings['tone'] ] ) ? $tones[ $settings['tone'] ] : $tones['professional'];
		$lang = $settings['language'] ? $settings['language'] : 'the same language as the page content';

		$lines = array(
			'You write SEO titles and meta descriptions for one web page at a time.',
			'Return only a JSON object with these keys: "title", "description", "focus_keyword".',
			'',
			'Rules for "title":',
			"- At most {$budget} characters. Do not add the site name, it is added later.",
			'- Put the main keyword near the start. Make it specific to this page.',
			'- No quotes, no emojis, no ALL CAPS, no clickbait, no trailing period.',
			'',
			'Rules for "description":',
			"- Between {$settings['desc_min']} and {$settings['desc_max']} characters.",
			'- Include the main keyword once, naturally. Say what the reader gets and end with a clear reason to click.',
			'- One or two sentences. No quotes, no emojis, no hashtags.',
			'',
			'Rules for "focus_keyword":',
			'- The 2 to 4 word phrase this page should rank for. Lowercase.',
			'- If a target keyword is given, return it unchanged. The exact phrase MUST appear in the title and in the description (you may change letter case only).',
			'',
			'General:',
			"- Tone: {$tone}.",
			"- Write in {$lang}.",
			'- Use only facts from the page. Never invent prices, numbers, awards, locations or claims.',
		);

		if ( ! empty( $settings['site_context'] ) ) {
			$lines[] = '';
			$lines[] = 'About the website: ' . $settings['site_context'];
		}

		return implode( "\n", $lines );
	}

	/**
	 * User prompt with the page facts.
	 *
	 * @param array $ctx Context.
	 * @return string
	 */
	public static function user_prompt( $ctx ) {
		$out   = array();
		$out[] = 'Page type: ' . $ctx['type'];
		$out[] = 'Page title: ' . $ctx['title'];
		$out[] = 'URL slug: ' . $ctx['slug'];
		if ( $ctx['focus_keyword'] ) {
			$out[] = 'Target keyword: ' . $ctx['focus_keyword'];
		}
		foreach ( $ctx['terms'] as $label => $names ) {
			$out[] = $label . ': ' . $names;
		}
		foreach ( $ctx['facts'] as $label => $value ) {
			$out[] = $label . ': ' . $value;
		}
		if ( $ctx['excerpt'] ) {
			$out[] = 'Summary: ' . $ctx['excerpt'];
		}
		$out[] = 'Content:';
		$out[] = $ctx['content'] ? $ctx['content'] : '(no body text)';
		return implode( "\n", $out );
	}

	/**
	 * Pull a JSON object out of a model reply (handles code fences and extra text).
	 *
	 * @param string $text Reply.
	 * @return array|WP_Error
	 */
	public static function parse_json( $text ) {
		$text = trim( $text );
		$text = preg_replace( '/^```(?:json)?\s*|\s*```$/i', '', $text );
		$data = json_decode( $text, true );
		if ( ! is_array( $data ) ) {
			$start = strpos( $text, '{' );
			$end   = strrpos( $text, '}' );
			if ( false !== $start && false !== $end && $end > $start ) {
				$data = json_decode( substr( $text, $start, $end - $start + 1 ), true );
			}
		}
		if ( ! is_array( $data ) || ( empty( $data['title'] ) && empty( $data['description'] ) ) ) {
			return new WP_Error( 'aimw_bad_json', __( 'The AI reply was not valid JSON. Try again.', 'ai-seo-meta-writer' ) );
		}
		return $data;
	}

	/**
	 * Clean and check the values. Flags problems instead of hiding them.
	 *
	 * @param array $raw      Raw values.
	 * @param array $settings Settings.
	 * @param int   $budget   Title budget.
	 * @return array
	 */
	public static function clean( $raw, $settings, $budget ) {
		$title = self::tidy( isset( $raw['title'] ) ? $raw['title'] : '' );
		$title = rtrim( $title, '.' );
		$desc  = self::tidy( isset( $raw['description'] ) ? $raw['description'] : '' );
		$kw    = mb_strtolower( self::tidy( isset( $raw['focus_keyword'] ) ? $raw['focus_keyword'] : '' ) );

		$warnings = array();
		if ( mb_strlen( $title ) > $budget + 8 ) {
			$title      = self::cut( $title, $budget );
			$warnings[] = __( 'Title was too long and was shortened.', 'ai-seo-meta-writer' );
		}
		if ( mb_strlen( $desc ) > (int) $settings['desc_max'] + 25 ) {
			$desc       = self::cut( $desc, (int) $settings['desc_max'] );
			$warnings[] = __( 'Description was too long and was shortened.', 'ai-seo-meta-writer' );
		}

		return array(
			'title'         => $title,
			'description'   => $desc,
			'focus_keyword' => $kw,
			'warnings'      => $warnings,
		);
	}

	/**
	 * Strip tags, quotes and extra spaces.
	 *
	 * @param string $s Text.
	 * @return string
	 */
	private static function tidy( $s ) {
		$s = wp_strip_all_tags( (string) $s );
		$s = str_replace( array( "\r", "\n", "\t" ), ' ', $s );
		$s = preg_replace( '/\s+/', ' ', $s );
		$s = trim( $s, " \"'“”‘’" );
		return $s;
	}

	/**
	 * Cut at a word boundary.
	 *
	 * @param string $s   Text.
	 * @param int    $max Max chars.
	 * @return string
	 */
	public static function cut( $s, $max ) {
		if ( mb_strlen( $s ) <= $max ) {
			return $s;
		}
		$s   = mb_substr( $s, 0, $max + 1 );
		$pos = mb_strrpos( $s, ' ' );
		if ( false !== $pos && $pos > $max * 0.6 ) {
			$s = mb_substr( $s, 0, $pos );
		} else {
			$s = mb_substr( $s, 0, $max );
		}
		return rtrim( $s, " ,;:-–" );
	}

	/**
	 * Demo mode: simple rule-based drafts so the workflow can be tried without a key.
	 *
	 * @param array $ctx      Context.
	 * @param array $settings Settings.
	 * @param int   $budget   Title budget.
	 * @return array
	 */
	private static function demo( $ctx, $settings, $budget ) {
		$source = $ctx['excerpt'] ? $ctx['excerpt'] : $ctx['content'];
		$desc   = '';
		foreach ( preg_split( '/(?<=[.!?])\s+/', $source ) as $sentence ) {
			if ( mb_strlen( $desc . ' ' . $sentence ) > (int) $settings['desc_max'] ) {
				break;
			}
			$desc = trim( $desc . ' ' . $sentence );
		}
		if ( '' === $desc ) {
			$desc = self::cut( $source, (int) $settings['desc_max'] );
		}
		$title = $ctx['title'];
		$kw    = trim( (string) $ctx['focus_keyword'] );
		if ( '' !== $kw && false === mb_stripos( $title, $kw ) ) {
			$short = preg_match( '/^(.{10,}?)(?::| - | \| )/u', $title, $mm ) ? $mm[1] : $title;
			$title = mb_convert_case( $kw, MB_CASE_TITLE, 'UTF-8' ) . ': ' . $short;
		}
		if ( mb_strlen( $title ) > $budget && preg_match( '/^(.{15,}?)(?::| - | \| )/u', $title, $m ) && mb_strlen( $m[1] ) <= $budget ) {
			$title = $m[1];
		}
		return array(
			'title'         => self::cut( $title, $budget ),
			'description'   => $desc,
			'focus_keyword' => $ctx['focus_keyword'],
		);
	}
}
