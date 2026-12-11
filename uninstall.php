<?php
/**
 * Uninstall routine — optional, opt-in destructive cleanup.
 *
 * Runs only when the plugin is deleted via the WP admin UI (not on
 * deactivate). As of 0.10.0 this routine is gated behind the explicit
 * `aifirst_delete_data_on_uninstall` option (default: false).
 *
 * The default path is SAFE: deleting the plugin from wp-admin preserves
 * every custom table and option. A site admin must consciously opt in to
 * destructive uninstall from the plugin's Settings → Danger zone section.
 *
 * Rationale: on 2026-12-12 an accidental "Delete" from the Plugins page
 * dropped all 16 wp_aifirst_* tables and wiped 119 tools / 364 plans /
 * 324 FAQs / 128 radar entries. Recovery required a database backup
 * restore. This gate makes deletion non-destructive by default — matching
 * WooCommerce, Rank Math, and other data-heavy plugins.
 *
 * @package AIFirst
 * @since   0.1.0
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// @since 0.10.0 — opt-in gate. Default false means "preserve data".
$aifirst_delete_data = (bool) get_option( 'aifirst_delete_data_on_uninstall', false );

if ( ! $aifirst_delete_data ) {
	// Preserve every table and option. The plugin can be reinstalled
	// later and will pick up the existing data on activation.
	return;
}

global $wpdb;

$aifirst_tables = array(
	$wpdb->prefix . 'aifirst_tool_meta',
	$wpdb->prefix . 'aifirst_plans',
	$wpdb->prefix . 'aifirst_faq',
	$wpdb->prefix . 'aifirst_radar',
	$wpdb->prefix . 'aifirst_cannot_do',
	$wpdb->prefix . 'aifirst_relationships',
	$wpdb->prefix . 'aifirst_tool_features',
	$wpdb->prefix . 'aifirst_maturity_breakdown',
	$wpdb->prefix . 'aifirst_industries',
	$wpdb->prefix . 'aifirst_sentiment',
	$wpdb->prefix . 'aifirst_quotes',
	$wpdb->prefix . 'aifirst_category_meta',
	$wpdb->prefix . 'aifirst_feature_meta',
	$wpdb->prefix . 'aifirst_submissions',
	$wpdb->prefix . 'aifirst_reports',
	$wpdb->prefix . 'aifirst_subscribers',
	$wpdb->prefix . 'aifirst_activity_log',
);

foreach ( $aifirst_tables as $aifirst_table ) {
	// Table names cannot be parameterized via $wpdb->prepare(); each name
	// is built from a trusted prefix and a hardcoded suffix above.
	$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( $aifirst_table ) . '`' );
}

$aifirst_options = array(
	'aifirst_db_version',
	'aifirst_show_activation_notice',
	'aifirst_delete_data_on_uninstall',
	'aifirst_own_home',
	'aifirst_link_follow',
	'aifirst_rewrite_flushed_at_version',
	'aifirst_settings',
);

foreach ( $aifirst_options as $aifirst_option ) {
	delete_option( $aifirst_option );
	delete_site_option( $aifirst_option );
}
