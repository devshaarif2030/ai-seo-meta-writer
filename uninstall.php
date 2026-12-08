<?php
/**
 * Uninstall: remove plugin settings, keys and undo history.
 * Titles and descriptions you saved stay in your SEO plugin.
 *
 * @package AIMW
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'aimw_settings' );
delete_option( 'aimw_api_keys' );
delete_option( 'aimw_batches' );
delete_post_meta_by_key( '_aimw_history' );
