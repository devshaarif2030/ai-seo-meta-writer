<?php
/**
 * Checks that a bad first answer (title is only the keyword, lowercase) is sent back once
 * and the fixed second answer is used, and that the keyword is put in Title Case.
 * Run: wp eval-file tests/keyword-retry-test.php
 *
 * @package AIMW
 */

$answers = array(
	'{"title":"best coffee in london","description":"Discover how roast levels affect your best coffee in london with insights on flavor, caffeine myths, and brewing tips. Read the full guide now.","focus_keyword":"best coffee in london"}',
	'{"title":"Light vs Dark Roast: best coffee in london","description":"Discover how roast levels affect your best coffee in london with insights on flavor, caffeine myths, and brewing tips. Read the full guide now.","focus_keyword":"best coffee in london"}',
);
$calls   = 0;
$prompts = array();
add_filter(
	'pre_http_request',
	function ( $pre, $args ) use ( &$calls, &$prompts, $answers ) {
		$prompts[] = $args['body'];
		$text      = $answers[ min( $calls, 1 ) ];
		++$calls;
		$body = array( 'candidates' => array( array( 'content' => array( 'parts' => array( array( 'text' => $text ) ) ) ) ) );
		return array( 'headers' => array(), 'body' => wp_json_encode( $body ), 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array() );
	},
	10,
	2
);
update_option( 'aimw_api_keys', array( 'gemini' => 'k' ) );
$orig          = AIMW_Settings::get();
$s             = $orig;
$s['provider'] = 'gemini';
update_option( 'aimw_settings', $s );

$post = get_posts( array( 'numberposts' => 1 ) )[0];
$r    = AIMW_Generator::generate( $post->ID, 'best coffee in london' );
$fail = 0;
$checks = array(
	'2 calls made'                 => 2 === $calls,
	'retry lists the problem'      => false !== strpos( $prompts[1], 'only the keyword' ),
	'second answer used'           => 0 === strpos( $r['title'], 'Light vs Dark Roast' ),
	'keyword in Title Case'        => false !== strpos( $r['title'], 'Best Coffee in London' ),
	'no keyword warnings'          => ! array_filter( $r['warnings'], function ( $w ) { return false !== stripos( $w, 'keyword' ); } ),
);
foreach ( $checks as $name => $ok ) {
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . "\n";
	$fail += $ok ? 0 : 1;
}
echo 'title: ' . $r['title'] . "\n";
update_option( 'aimw_settings', $orig );
delete_option( 'aimw_api_keys' );
echo $fail ? "FAILED: $fail\n" : "ALL PASSED\n";
