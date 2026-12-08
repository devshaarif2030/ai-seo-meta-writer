<?php
/**
 * Plugin Name:       AI SEO Meta Writer
 * Plugin URI:        https://github.com/devshaarif2030/ai-seo-meta-writer
 * Description:       Write SEO titles and meta descriptions in bulk with AI (bring your own API key), review them in a table, and save them to Rank Math, Yoast SEO, All in One SEO, SEOPress or The SEO Framework. Every save can be undone.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            DevShaarif
 * Author URI:        https://devshaarif.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ai-seo-meta-writer
 */

defined( 'ABSPATH' ) || exit;

define( 'AIMW_VERSION', '1.0.0' );
define( 'AIMW_FILE', __FILE__ );
define( 'AIMW_DIR', plugin_dir_path( __FILE__ ) );
define( 'AIMW_URL', plugin_dir_url( __FILE__ ) );

require_once AIMW_DIR . 'includes/class-aimw-settings.php';
require_once AIMW_DIR . 'includes/class-aimw-providers.php';
require_once AIMW_DIR . 'includes/class-aimw-generator.php';
require_once AIMW_DIR . 'includes/class-aimw-seo.php';
require_once AIMW_DIR . 'includes/class-aimw-rest.php';
require_once AIMW_DIR . 'includes/class-aimw-admin.php';

add_action(
	'plugins_loaded',
	static function () {
		AIMW_Settings::init();
		AIMW_Rest::init();
		AIMW_Admin::init();
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	static function ( $links ) {
		$url = admin_url( 'admin.php?page=aimw' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Open', 'ai-seo-meta-writer' ) . '</a>' );
		return $links;
	}
);
