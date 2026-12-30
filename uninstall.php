<?php
/**
 * Deleting the plugin removes what it saved: its three settings, the delivery
 * key among them, its note of which address the rewrite rules were built for,
 * the crisis line it keeps for a search that is not answered, and its list of
 * the addresses that are real, which lasts a month.
 *
 * The rest of its cache needs nothing here. It is transients of a few minutes,
 * which WordPress clears by itself.
 *
 * @package ShepherdsMessage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/** Removes them from the current site. */
function shepmsg_uninstall_site() {
	delete_option( 'shepmsg_api_base' );
	delete_option( 'shepmsg_api_key' );
	delete_option( 'shepmsg_base_path' );
	delete_option( 'shepmsg_rules_for' );
	delete_option( 'shepmsg_crisis_line' );
	delete_transient( 'shepmsg_known' );
	// Written until 0.6.3, and gone again by the next request.
	delete_option( 'shepmsg_flush_rewrite' );
}

if ( is_multisite() ) {
	// Each site of a network has its own settings, its own key among them.
	$shepmsg_sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $shepmsg_sites as $shepmsg_site ) {
		switch_to_blog( $shepmsg_site );
		shepmsg_uninstall_site();
		restore_current_blog();
	}
} else {
	shepmsg_uninstall_site();
}
