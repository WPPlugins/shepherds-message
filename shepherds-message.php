<?php
/**
 * Plugin Name:       Shepherd's Message
 * Description:       Show the sermons your church publishes with Shepherd's Message, transcripts included, on your own WordPress site.
 * Version:           0.8.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Shepherd's Message
 * Author URI:        https://www.shepherdsmessage.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       shepherds-message
 *
 * @package ShepherdsMessage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SHEPMSG_PLUGIN_VERSION', '0.8.1' );
define( 'SHEPMSG_PLUGIN_FILE', __FILE__ );

require_once __DIR__ . '/includes/lib.php';
require_once __DIR__ . '/includes/sanitize.php';
require_once __DIR__ . '/includes/client.php';
require_once __DIR__ . '/includes/filters.php';
require_once __DIR__ . '/includes/player.php';
require_once __DIR__ . '/includes/settings.php';
require_once __DIR__ . '/includes/theme.php';
require_once __DIR__ . '/includes/router.php';
require_once __DIR__ . '/includes/shortcodes.php';

/**
 * On activation, forget which address the rewrite rules were built for, so the
 * next request builds them for a plugin that was connected before
 * (shepmsg_maybe_flush_rewrite() in includes/router.php). WordPress may have
 * rebuilt them without this plugin in the meantime.
 */
function shepmsg_activate() {
	delete_option( 'shepmsg_rules_for' );
}
register_activation_hook( __FILE__, 'shepmsg_activate' );

/**
 * On deactivation, take the rules back out, on every site of a network when it
 * is the network that turns the plugin off.
 *
 * The stored rules are dropped, and WordPress builds them again on the next
 * request, when this plugin is no longer loaded. flush_rewrite_rules() here
 * would rebuild them while the plugin's own are still registered, and so write
 * them straight back (#2670).
 *
 * @param bool $network_wide Whether the whole network turned it off.
 */
function shepmsg_deactivate( $network_wide = false ) {
	$sites = $network_wide ? get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) : array( get_current_blog_id() );
	foreach ( $sites as $site ) {
		if ( $network_wide ) {
			switch_to_blog( $site );
		}
		delete_option( 'shepmsg_rules_for' );
		delete_option( 'rewrite_rules' );
		if ( $network_wide ) {
			restore_current_blog();
		}
	}
}
register_deactivation_hook( __FILE__, 'shepmsg_deactivate' );

/**
 * The stylesheet: on the plugin's own pages, and on one with its list of
 * sermons in it. WordPress prints a file this small into the page itself.
 */
function shepmsg_enqueue_styles() {
	wp_register_style( 'shepherds-message', plugins_url( 'css/sermons.css', SHEPMSG_PLUGIN_FILE ), array(), SHEPMSG_PLUGIN_VERSION );
	wp_style_add_data( 'shepherds-message', 'path', __DIR__ . '/css/sermons.css' );
	$post = is_singular() ? get_post() : null;
	if ( shepmsg_is_sermon_request() || ( $post && has_shortcode( $post->post_content, 'shepherds_message_sermons' ) ) ) {
		wp_enqueue_style( 'shepherds-message' );
	}
}
add_action( 'wp_enqueue_scripts', 'shepmsg_enqueue_styles' );
