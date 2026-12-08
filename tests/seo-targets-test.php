<?php
/**
 * Checks save and undo for every supported SEO plugin's fields.
 * Run: wp eval-file tests/seo-targets-test.php
 *
 * @package AIMW
 */

wp_set_current_user( 1 );
$post_id = wp_insert_post( array( 'post_title' => 'AIMW target test', 'post_status' => 'publish', 'post_content' => 'Test content.' ) );
$fail    = 0;
$orig    = AIMW_Settings::get();

foreach ( AIMW_SEO::targets() as $id => $t ) {
	$s               = $orig;
	$s['seo_plugin'] = $id;
	update_option( 'aimw_settings', $s );

	$suffix = AIMW_SEO::suffix();
	AIMW_SEO::save( $post_id, array( 'title' => 'New Title' . $suffix, 'description' => 'New description.', 'focus_keyword' => 'test keyword' ), 'btest' . $id );

	$ok = get_post_meta( $post_id, $t['title'], true ) === 'New Title' . $suffix
		&& get_post_meta( $post_id, $t['desc'], true ) === 'New description.'
		&& ( ! $t['kw'] || get_post_meta( $post_id, $t['kw'], true ) === 'test keyword' );
	$preview = AIMW_SEO::preview( 'New Title' . $suffix, $post_id );
	$ok      = $ok && false === strpos( $preview, '%' ) && false === strpos( $preview, '#' );

	AIMW_SEO::undo_batch( 'btest' . $id );
	$ok = $ok && '' === get_post_meta( $post_id, $t['title'], true ) && '' === get_post_meta( $post_id, $t['desc'], true );

	echo ( $ok ? 'PASS ' : 'FAIL ' ) . str_pad( $t['label'], 18 ) . ' keys: ' . $t['title'] . ', ' . $t['desc'] . ( $t['kw'] ? ', ' . $t['kw'] : ( 'aioseo' === $id ? ', keyphrase via AIOSEO table (not tested here)' : '' ) ) . ' | preview: ' . $preview . "\n";
	$fail += $ok ? 0 : 1;
}

update_option( 'aimw_settings', $orig );
wp_delete_post( $post_id, true );
echo $fail ? "FAILED: $fail\n" : "ALL PASSED\n";
