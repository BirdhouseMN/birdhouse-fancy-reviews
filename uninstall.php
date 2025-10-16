<?php
if (!defined('WP_UNINSTALL_PLUGIN')) exit;

/**
 * Safe uninstall cleanup (Item 8):
 * - Delete exact options we own
 * - Carefully remove transients with our prefix on each site (multisite-aware)
 * - Also sweep network-wide site transients in sitemeta on multisite
 * - Avoid blanket SQL DELETEs
 */

global $wpdb;

/** 1) Options we explicitly own */
$option_keys = [
	'bfrv_settings',
	'bfrv_gbp_oauth',
];

foreach ($option_keys as $k) {
	delete_option($k);
	delete_site_option($k); // if ever stored network-wide
}

/** 2) Per-site transients in wp_options */
$transient_prefix      = '_transient_bfrv_';
$site_transient_prefix = '_site_transient_bfrv_';

$purge_transients_for_blog = function() use ($wpdb, $transient_prefix, $site_transient_prefix) {
	$names = [];

	$like1 = $wpdb->esc_like($transient_prefix) . '%';
	$like2 = $wpdb->esc_like($site_transient_prefix) . '%';

	$rows1 = $wpdb->get_col( $wpdb->prepare(
		"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $like1
	) );
	if (is_array($rows1)) $names = array_merge($names, $rows1);

	$rows2 = $wpdb->get_col( $wpdb->prepare(
		"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $like2
	) );
	if (is_array($rows2)) $names = array_merge($names, $rows2);

	foreach (array_unique($names) as $oname) {
		delete_option($oname);
	}
};

/** 3) Run the per-site sweep */
if (is_multisite()) {
	$current = get_current_blog_id();
	$sites   = get_sites(['fields' => 'ids']);
	if ($sites) {
		foreach ($sites as $sid) {
			switch_to_blog($sid);
			$purge_transients_for_blog();
		}
		switch_to_blog($current);
	} else {
		$purge_transients_for_blog();
	}
} else {
	$purge_transients_for_blog();
}

/** 4) Network site-transients in sitemeta (multisite only)
 *    These are stored as meta_key "_site_transient_..." and "_site_transient_timeout_..."
 *    We enumerate keys and delete precisely via delete_site_option().
 */
if (is_multisite()) {
	// Collect meta_keys for our prefix
	$like_main    = $wpdb->esc_like('_site_transient_bfrv_') . '%';
	$like_timeout = $wpdb->esc_like('_site_transient_timeout_bfrv_') . '%';

	$meta_keys = $wpdb->get_col( $wpdb->prepare(
		"SELECT DISTINCT meta_key FROM {$wpdb->sitemeta}
		 WHERE meta_key LIKE %s OR meta_key LIKE %s",
		$like_main, $like_timeout
	) );

	if (is_array($meta_keys) && $meta_keys) {
		foreach ($meta_keys as $mk) {
			// Convert meta_key -> option name for delete_site_option (strip the leading "_")
			$opt_name = ltrim($mk, '_');
			delete_site_option($opt_name);
		}
	}
}
