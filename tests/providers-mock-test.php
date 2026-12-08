<?php
/**
 * Mock test: checks each provider's request format and reply parsing without a real API call.
 * Run: wp eval-file tests/providers-mock-test.php
 *
 * @package AIMW
 */

$replies = array(
	'gemini'    => array( 'candidates' => array( array( 'content' => array( 'parts' => array( array( 'text' => '{"title":"Gemini Title","description":"Gemini description text.","focus_keyword":"Cold Brew"}' ) ) ) ) ), 'usageMetadata' => array( 'promptTokenCount' => 10, 'candidatesTokenCount' => 5 ) ),
	'groq'      => array( 'choices' => array( array( 'message' => array( 'content' => "```json\n{\"title\":\"Groq Title.\",\"description\":\"Groq desc\",\"focus_keyword\":\"x\"}\n```" ) ) ), 'usage' => array( 'prompt_tokens' => 1, 'completion_tokens' => 2 ) ),
	'openai'    => array( 'choices' => array( array( 'message' => array( 'content' => 'Sure! {"title":"OpenAI Title","description":"OpenAI desc","focus_keyword":"y"}' ) ) ) ),
	'anthropic' => array( 'content' => array( array( 'type' => 'text', 'text' => '{"title":"\"Claude Title\"","description":"Claude desc","focus_keyword":"z"}' ) ), 'usage' => array( 'input_tokens' => 3, 'output_tokens' => 4 ) ),
);
$seen = array();
add_filter(
	'pre_http_request',
	function ( $pre, $args, $url ) use ( &$replies, &$seen ) {
		$seen[] = array( 'url' => $url, 'headers' => $args['headers'], 'body' => json_decode( $args['body'], true ) );
		foreach ( $replies as $p => $r ) {
			if ( ( 'gemini' === $p && strpos( $url, 'generativelanguage' ) ) || ( 'groq' === $p && strpos( $url, 'groq' ) ) || ( 'openai' === $p && strpos( $url, 'openai.com' ) ) || ( 'anthropic' === $p && strpos( $url, 'anthropic' ) ) ) {
				return array( 'headers' => array(), 'body' => wp_json_encode( $r ), 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array() );
			}
		}
		return new WP_Error( 'x', 'unexpected url' );
	},
	10,
	3
);

$fail = 0;
$post = get_posts( array( 'numberposts' => 1 ) )[0];
update_option( 'aimw_api_keys', array( 'gemini' => 'k1', 'groq' => 'k2', 'openai' => 'k3', 'anthropic' => 'k4' ) );
foreach ( array( 'gemini' => 'Gemini Title', 'groq' => 'Groq Title', 'openai' => 'OpenAI Title', 'anthropic' => 'Claude Title' ) as $p => $want ) {
	$s             = AIMW_Settings::get();
	$s['provider'] = $p;
	update_option( 'aimw_settings', $s );
	$r   = AIMW_Generator::generate( $post->ID );
	$ok  = ! is_wp_error( $r ) && $r['title'] === $want;
	$req = end( $seen );
	$ok  = $ok && false === strpos( wp_json_encode( $req['body'] ), 'k' . '1"' );
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $p . ' -> ' . ( is_wp_error( $r ) ? $r->get_error_message() : wp_json_encode( $r ) ) . "\n";
	echo '     url: ' . $req['url'] . "\n";
	$fail += $ok ? 0 : 1;
}

// Rate limit maps to aimw_rate_limit.
remove_all_filters( 'pre_http_request' );
add_filter( 'pre_http_request', function () {
	return array( 'headers' => array(), 'body' => '{"error":{"message":"quota"}}', 'response' => array( 'code' => 429, 'message' => 'Too Many' ), 'cookies' => array() );
} );
$r = AIMW_Generator::generate( $post->ID );
$ok = is_wp_error( $r ) && 'aimw_rate_limit' === $r->get_error_code();
echo ( $ok ? 'PASS ' : 'FAIL ' ) . '429 -> ' . ( is_wp_error( $r ) ? $r->get_error_message() : 'no error' ) . "\n";
$fail += $ok ? 0 : 1;

// Too-long output gets cut at a word boundary with a warning.
$c  = AIMW_Generator::clean( array( 'title' => str_repeat( 'Word ', 30 ), 'description' => str_repeat( 'Long text ', 40 ) ), AIMW_Settings::get(), 40 );
$ok = mb_strlen( $c['title'] ) <= 40 && mb_strlen( $c['description'] ) <= 155 && 2 === count( $c['warnings'] );
echo ( $ok ? 'PASS ' : 'FAIL ' ) . 'length guard -> ' . mb_strlen( $c['title'] ) . ' / ' . mb_strlen( $c['description'] ) . "\n";
$fail += $ok ? 0 : 1;

delete_option( 'aimw_api_keys' );
$s             = AIMW_Settings::get();
$s['provider'] = 'demo';
update_option( 'aimw_settings', $s );
echo $fail ? "FAILED: $fail\n" : "ALL PASSED\n";
