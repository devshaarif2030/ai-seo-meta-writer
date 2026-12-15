<?php
/**
 * AI provider calls. One method, four APIs, plain wp_remote_post.
 *
 * @package AIMW
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sends a system + user prompt to the chosen provider and returns the text reply.
 */
class AIMW_Providers {

	/**
	 * Call a provider.
	 *
	 * @param string $provider Provider id.
	 * @param string $model    Model id.
	 * @param string $system   System prompt.
	 * @param string $user     User prompt.
	 * @param string $key      Optional key to use instead of the saved one (connection test).
	 * @return array|WP_Error  { text: string, usage: array }
	 */
	public static function complete( $provider, $model, $system, $user, $key = '' ) {
		$key = '' !== $key ? $key : AIMW_Settings::api_key( $provider );
		if ( '' === $key ) {
			return new WP_Error( 'aimw_no_key', __( 'No API key saved for this provider. Add one in Settings.', 'ai-seo-meta-writer' ) );
		}

		switch ( $provider ) {
			case 'gemini':
				$url  = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $model ) . ':generateContent';
				$args = array(
					'headers' => array(
						'Content-Type'   => 'application/json',
						'x-goog-api-key' => $key,
					),
					'body'    => wp_json_encode(
						array(
							'systemInstruction' => array( 'parts' => array( array( 'text' => $system ) ) ),
							'contents'          => array(
								array(
									'role'  => 'user',
									'parts' => array( array( 'text' => $user ) ),
								),
							),
							'generationConfig'  => array(
								'temperature'      => 0.6,
								'responseMimeType' => 'application/json',
							),
						)
					),
				);
				break;

			case 'groq':
			case 'openai':
				$url  = 'groq' === $provider
					? 'https://api.groq.com/openai/v1/chat/completions'
					: 'https://api.openai.com/v1/chat/completions';
				$args = array(
					'headers' => array(
						'Content-Type'  => 'application/json',
						'Authorization' => 'Bearer ' . $key,
					),
					'body'    => wp_json_encode(
						array(
							'model'           => $model,
							'temperature'     => 0.6,
							'response_format' => array( 'type' => 'json_object' ),
							'messages'        => array(
								array(
									'role'    => 'system',
									'content' => $system,
								),
								array(
									'role'    => 'user',
									'content' => $user,
								),
							),
						)
					),
				);
				break;

			case 'anthropic':
				$url  = 'https://api.anthropic.com/v1/messages';
				$args = array(
					'headers' => array(
						'Content-Type'      => 'application/json',
						'x-api-key'         => $key,
						'anthropic-version' => '2023-06-01',
					),
					'body'    => wp_json_encode(
						array(
							'model'      => $model,
							'max_tokens' => 600,
							'system'     => $system,
							'messages'   => array(
								array(
									'role'    => 'user',
									'content' => $user,
								),
							),
						)
					),
				);
				break;

			default:
				return new WP_Error( 'aimw_bad_provider', __( 'Unknown provider.', 'ai-seo-meta-writer' ) );
		}

		$args['timeout'] = 45;
		$response        = wp_remote_post( $url, $args );

		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'aimw_http', $response->get_error_message() );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error(
				429 === $code ? 'aimw_rate_limit' : 'aimw_api',
				self::error_message( $provider, $code, $body ),
				array( 'status' => $code )
			);
		}

		$text  = '';
		$usage = array();
		if ( 'gemini' === $provider ) {
			foreach ( (array) ( $body['candidates'][0]['content']['parts'] ?? array() ) as $part ) {
				$text .= isset( $part['text'] ) ? $part['text'] : '';
			}
			$usage = array(
				'input'  => (int) ( $body['usageMetadata']['promptTokenCount'] ?? 0 ),
				'output' => (int) ( $body['usageMetadata']['candidatesTokenCount'] ?? 0 ),
			);
		} elseif ( 'anthropic' === $provider ) {
			foreach ( (array) ( $body['content'] ?? array() ) as $block ) {
				$text .= ( isset( $block['type'] ) && 'text' === $block['type'] ) ? $block['text'] : '';
			}
			$usage = array(
				'input'  => (int) ( $body['usage']['input_tokens'] ?? 0 ),
				'output' => (int) ( $body['usage']['output_tokens'] ?? 0 ),
			);
		} else {
			$text  = (string) ( $body['choices'][0]['message']['content'] ?? '' );
			$usage = array(
				'input'  => (int) ( $body['usage']['prompt_tokens'] ?? 0 ),
				'output' => (int) ( $body['usage']['completion_tokens'] ?? 0 ),
			);
		}

		if ( '' === trim( $text ) ) {
			return new WP_Error( 'aimw_empty', __( 'The AI returned an empty answer. Try again or switch model.', 'ai-seo-meta-writer' ) );
		}

		return array(
			'text'  => $text,
			'usage' => $usage,
		);
	}

	/**
	 * Readable error from an API response. Never includes the key.
	 *
	 * @param string $provider Provider.
	 * @param int    $code     HTTP code.
	 * @param mixed  $body     Decoded body.
	 * @return string
	 */
	private static function error_message( $provider, $code, $body ) {
		$detail = '';
		if ( is_array( $body ) ) {
			if ( isset( $body['error']['message'] ) ) {
				$detail = $body['error']['message'];
			} elseif ( isset( $body['error'] ) && is_string( $body['error'] ) ) {
				$detail = $body['error'];
			}
		}
		$labels = AIMW_Settings::providers();
		$label  = isset( $labels[ $provider ] ) ? $labels[ $provider ]['label'] : $provider;

		if ( 401 === $code || 403 === $code ) {
			$hint = __( 'The API key was rejected. Check it in Settings.', 'ai-seo-meta-writer' );
		} elseif ( 429 === $code ) {
			$hint = __( 'Rate limit reached. The plugin will wait and retry.', 'ai-seo-meta-writer' );
		} elseif ( 404 === $code ) {
			$hint = __( 'Model not found. Check the model name in Settings.', 'ai-seo-meta-writer' );
		} else {
			$hint = '';
		}

		/* translators: 1: provider, 2: HTTP code */
		$msg = sprintf( __( '%1$s returned HTTP %2$d.', 'ai-seo-meta-writer' ), $label, $code );
		$msg = trim( $msg . ' ' . $hint . ' ' . mb_substr( wp_strip_all_tags( (string) $detail ), 0, 200 ) );
		return $msg;
	}
}
