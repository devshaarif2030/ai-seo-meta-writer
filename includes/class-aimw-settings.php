<?php
/**
 * Plugin settings: provider, models, API keys and writing rules.
 *
 * @package AIMW
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stores and sanitizes settings. API keys live in their own option so they are
 * never printed back into the settings form.
 */
class AIMW_Settings {

	const OPTION     = 'aimw_settings';
	const KEY_OPTION = 'aimw_api_keys';

	/**
	 * Register settings.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Providers the plugin can talk to.
	 *
	 * @return array
	 */
	public static function providers() {
		return array(
			'gemini'    => array(
				'label'      => 'Google Gemini',
				'model'      => 'gemini-flash-lite-latest',
				'models'     => array( 'gemini-flash-lite-latest', 'gemini-flash-latest' ),
				'key_url'    => 'https://aistudio.google.com/apikey',
				'note'       => __( 'Has a free tier. Good default.', 'ai-seo-meta-writer' ),
				'needs_key'  => true,
				'key_prefix' => 'AIMW_GEMINI_KEY',
			),
			'groq'      => array(
				'label'      => 'Groq',
				'model'      => 'llama-3.3-70b-versatile',
				'models'     => array( 'llama-3.3-70b-versatile', 'openai/gpt-oss-20b', 'llama-3.1-8b-instant' ),
				'key_url'    => 'https://console.groq.com/keys',
				'note'       => __( 'Has a free tier. Very fast.', 'ai-seo-meta-writer' ),
				'needs_key'  => true,
				'key_prefix' => 'AIMW_GROQ_KEY',
			),
			'openai'    => array(
				'label'      => 'OpenAI',
				'model'      => 'gpt-4.1-nano',
				'models'     => array( 'gpt-4.1-nano', 'gpt-4.1-mini', 'gpt-4o-mini' ),
				'key_url'    => 'https://platform.openai.com/api-keys',
				'note'       => __( 'Paid. Small models cost a fraction of a cent per post.', 'ai-seo-meta-writer' ),
				'needs_key'  => true,
				'key_prefix' => 'AIMW_OPENAI_KEY',
			),
			'anthropic' => array(
				'label'      => 'Anthropic Claude',
				'model'      => 'claude-haiku-5-5',
				'models'     => array( 'claude-haiku-5-5', 'claude-sonnet-5-5' ),
				'key_url'    => 'https://console.anthropic.com/settings/keys',
				'note'       => __( 'Paid. Strong writing quality.', 'ai-seo-meta-writer' ),
				'needs_key'  => true,
				'key_prefix' => 'AIMW_ANTHROPIC_KEY',
			),
			'demo'      => array(
				'label'      => __( 'Demo mode (no AI)', 'ai-seo-meta-writer' ),
				'model'      => 'rules',
				'models'     => array( 'rules' ),
				'key_url'    => '',
				'note'       => __( 'No API call. Builds simple drafts from the post title and first sentence so you can try the workflow. Not AI output.', 'ai-seo-meta-writer' ),
				'needs_key'  => false,
				'key_prefix' => '',
			),
		);
	}

	/**
	 * Defaults.
	 *
	 * @return array
	 */
	public static function defaults() {
		$models = array();
		foreach ( self::providers() as $id => $p ) {
			$models[ $id ] = $p['model'];
		}
		return array(
			'provider'         => 'gemini',
			'seo_plugin'       => 'auto',
			'models'           => $models,
			'site_context'     => '',
			'tone'             => 'professional',
			'language'         => '',
			'title_max'        => 60,
			'desc_min'         => 120,
			'desc_max'         => 155,
			'append_site_name' => 1,
			'suggest_keyword'  => 1,
			'delay_ms'         => 1500,
		);
	}

	/**
	 * Current settings merged with defaults.
	 *
	 * @return array
	 */
	public static function get() {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		$out   = wp_parse_args( $saved, self::defaults() );
		$out['models'] = wp_parse_args( (array) $out['models'], self::defaults()['models'] );
		return $out;
	}

	/**
	 * API key for a provider. A constant in wp-config.php wins over the stored value.
	 *
	 * @param string $provider Provider id.
	 * @return string
	 */
	public static function api_key( $provider ) {
		$providers = self::providers();
		if ( empty( $providers[ $provider ]['key_prefix'] ) ) {
			return '';
		}
		$const = $providers[ $provider ]['key_prefix'];
		if ( defined( $const ) && constant( $const ) ) {
			return (string) constant( $const );
		}
		$keys = get_option( self::KEY_OPTION, array() );
		return is_array( $keys ) && ! empty( $keys[ $provider ] ) ? (string) $keys[ $provider ] : '';
	}

	/**
	 * Whether a key comes from wp-config.php.
	 *
	 * @param string $provider Provider id.
	 * @return bool
	 */
	public static function key_from_constant( $provider ) {
		$providers = self::providers();
		$const     = isset( $providers[ $provider ] ) ? $providers[ $provider ]['key_prefix'] : '';
		return $const && defined( $const ) && constant( $const );
	}

	/**
	 * Masked hint for a saved key, like "...abcd".
	 *
	 * @param string $provider Provider id.
	 * @return string
	 */
	public static function key_hint( $provider ) {
		$key = self::api_key( $provider );
		return $key ? '••••' . substr( $key, -4 ) : '';
	}

	/**
	 * Register options with sanitizers.
	 */
	public static function register() {
		register_setting(
			'aimw_settings_group',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
		register_setting(
			'aimw_settings_group',
			self::KEY_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_keys' ),
			)
		);
	}

	/**
	 * Sanitize the main settings.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$defaults = self::defaults();
		$out      = array();

		$provider        = isset( $input['provider'] ) ? sanitize_key( $input['provider'] ) : $defaults['provider'];
		$out['provider'] = array_key_exists( $provider, self::providers() ) ? $provider : $defaults['provider'];

		$seo               = isset( $input['seo_plugin'] ) ? sanitize_key( $input['seo_plugin'] ) : 'auto';
		$out['seo_plugin'] = ( 'auto' === $seo || array_key_exists( $seo, AIMW_SEO::targets() ) ) ? $seo : 'auto';

		$out['models'] = array();
		foreach ( self::providers() as $id => $p ) {
			$model                = isset( $input['models'][ $id ] ) ? sanitize_text_field( wp_unslash( $input['models'][ $id ] ) ) : '';
			$out['models'][ $id ] = preg_match( '/^[A-Za-z0-9._:\/-]{1,100}$/', $model ) ? $model : $p['model'];
		}

		$out['site_context'] = isset( $input['site_context'] ) ? sanitize_textarea_field( wp_unslash( $input['site_context'] ) ) : '';
		$out['site_context'] = mb_substr( $out['site_context'], 0, 1000 );

		$tones       = array_keys( self::tones() );
		$tone        = isset( $input['tone'] ) ? sanitize_key( $input['tone'] ) : '';
		$out['tone'] = in_array( $tone, $tones, true ) ? $tone : $defaults['tone'];

		$out['language'] = isset( $input['language'] ) ? sanitize_text_field( wp_unslash( $input['language'] ) ) : '';
		$out['language'] = mb_substr( $out['language'], 0, 40 );

		$out['title_max'] = self::clamp( $input, 'title_max', 30, 80, $defaults['title_max'] );
		$out['desc_min']  = self::clamp( $input, 'desc_min', 50, 200, $defaults['desc_min'] );
		$out['desc_max']  = self::clamp( $input, 'desc_max', 70, 320, $defaults['desc_max'] );
		if ( $out['desc_min'] > $out['desc_max'] ) {
			$out['desc_min'] = max( 50, $out['desc_max'] - 30 );
		}

		$out['append_site_name'] = empty( $input['append_site_name'] ) ? 0 : 1;
		$out['suggest_keyword']  = empty( $input['suggest_keyword'] ) ? 0 : 1;
		$out['delay_ms']         = self::clamp( $input, 'delay_ms', 0, 60000, $defaults['delay_ms'] );

		return $out;
	}

	/**
	 * Sanitize keys. An empty field keeps the saved key; the "remove" box clears it.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize_keys( $input ) {
		$input   = is_array( $input ) ? $input : array();
		$current = get_option( self::KEY_OPTION, array() );
		$current = is_array( $current ) ? $current : array();
		$out     = array();

		foreach ( self::providers() as $id => $p ) {
			if ( empty( $p['needs_key'] ) ) {
				continue;
			}
			$new = isset( $input[ $id ] ) ? trim( sanitize_text_field( wp_unslash( $input[ $id ] ) ) ) : '';
			if ( ! empty( $input[ 'remove_' . $id ] ) ) {
				continue;
			}
			if ( '' !== $new ) {
				$out[ $id ] = $new;
			} elseif ( ! empty( $current[ $id ] ) ) {
				$out[ $id ] = $current[ $id ];
			}
		}
		return $out;
	}

	/**
	 * Tone options.
	 *
	 * @return array
	 */
	public static function tones() {
		return array(
			'professional' => __( 'Professional', 'ai-seo-meta-writer' ),
			'friendly'     => __( 'Friendly', 'ai-seo-meta-writer' ),
			'bold'         => __( 'Bold and direct', 'ai-seo-meta-writer' ),
			'plain'        => __( 'Plain and factual', 'ai-seo-meta-writer' ),
		);
	}

	/**
	 * Clamp an integer field.
	 *
	 * @param array  $input   Input.
	 * @param string $key     Field.
	 * @param int    $min     Min.
	 * @param int    $max     Max.
	 * @param int    $default Default.
	 * @return int
	 */
	private static function clamp( $input, $key, $min, $max, $default ) {
		if ( ! isset( $input[ $key ] ) || '' === $input[ $key ] ) {
			return (int) $default;
		}
		return max( $min, min( $max, (int) $input[ $key ] ) );
	}
}
