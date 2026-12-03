<?php

namespace forge12\contactform7\CF7DoubleOptIn;

use Forge12\Shared\Logger;

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	die;
}

require_once plugin_dir_path( __FILE__ ) . 'logger/logger.php';

/**
 * Whether the admin asked to KEEP opt-in data when deleting the plugin.
 *
 * Defaults to KEEP: data is dropped ONLY when the
 * `keep_data_on_uninstall` setting is explicitly 0. A site that never
 * touched the setting (key absent) keeps its data — deleting the plugin
 * must never silently destroy GDPR consent records.
 *
 * @return bool True if the opt-in tables should be preserved.
 */
function should_keep_data_on_uninstall(): bool {
	$settings = get_option( 'f12-doi-settings', array() );

	if ( ! is_array( $settings ) || ! array_key_exists( 'keep_data_on_uninstall', $settings ) ) {
		return true; // key absent → safe default: keep.
	}

	return (int) $settings['keep_data_on_uninstall'] !== 0;
}

function drop_table_optin() {
	global $wpdb;

	$logger = Logger::getInstance();

	$tableName   = 'f12_cf7_doubleoptin';
	$wpTableName = $wpdb->prefix . $tableName;

	$logger->info( 'Dropping table if exists', [
		'plugin'     => 'double-opt-in',
		'table_name' => $wpTableName,
		'class'      => __CLASS__ ?? null,
		'method'     => __FUNCTION__,
	] );

	$wpdb->query( "DROP TABLE IF EXISTS " . esc_sql( $wpTableName ) );

	$logger->info( 'Table dropped', [
		'plugin'     => 'double-opt-in',
		'table_name' => $wpTableName,
	] );
}

function drop_table_categories() {
	global $wpdb;

	$logger = Logger::getInstance();

	$tableName   = 'f12_cf7_doubleoptin_categories';
	$wpTableName = $wpdb->prefix . $tableName;

	$logger->info( 'Dropping table if exists', [
		'plugin'     => 'double-opt-in',
		'table_name' => $wpTableName,
		'class'      => __CLASS__ ?? null,
		'method'     => __FUNCTION__,
	] );

	$wpdb->query( "DROP TABLE IF EXISTS " . esc_sql( $wpTableName ) );

	$logger->info( 'Table dropped', [
		'plugin'     => 'double-opt-in',
		'table_name' => $wpTableName,
	] );
}

function drop_table_followup() {
	global $wpdb;

	// Follow-up status only references opt-ins; it goes with them.
	$wpdb->query( "DROP TABLE IF EXISTS " . esc_sql( $wpdb->prefix . 'f12_cf7_doubleoptin_followup' ) );
}

if ( should_keep_data_on_uninstall() ) {
	Logger::getInstance()->info( 'Uninstall: keeping opt-in data (keep_data_on_uninstall enabled).', [
		'plugin' => 'double-opt-in',
	] );
} else {
	Logger::getInstance()->info( 'Uninstall: deleting opt-in data (keep_data_on_uninstall disabled by admin).', [
		'plugin' => 'double-opt-in',
	] );
	drop_table_categories();
	drop_table_followup();
	drop_table_optin();
	// The opt-out token cut-over (5.16.0) describes the rows of the table
	// just dropped. Kept together with the data otherwise: recomputing it
	// later would widen the Altlink window to rows that already had tokens.
	delete_option( 'f12_doi_optout_token_cutover_id' );
}

// Purely operational options with no value after removal. Admin-set config
// (f12-doi-settings) is intentionally left in place, and cross-package options
// (bundle-pro licence, addon settings) are owned by their own uninstallers.
delete_option( 'f12_cf7_doubleoptin_installed_at' );
delete_option( 'f12_cf7_doubleoptin_installation_uuid' );
delete_option( 'f12_cf7_doubleoptin_telemetry_counters' );
// Setup wizard progress. The sender defaults it stored (f12_doi_form_defaults)
// are admin-set config and stay, like f12-doi-settings.
delete_option( 'f12_doi_setup' );
delete_transient( 'f12_doi_setup_redirect' );
// 5.16.0 backfill state (Forge12\DoubleOptIn\Migration\MigrationOptInTableBackfill).
// Re-running the job after a reinstall is harmless: it skips filled rows.
delete_option( 'f12_doi_optin_backfill_last_id' );
delete_option( 'f12_doi_optin_backfill_done' );
wp_clear_scheduled_hook( 'f12_doi_optin_table_backfill' );
// Cached count of the Site Health check for old opt-out links (5.16.0).
delete_transient( 'f12_doi_legacy_optout_links' );

// The daily telemetry job is no longer scheduled, but an installation that ran
// an older version still carries the event. Uninstalling has to take it with
// it, otherwise the entry outlives the plugin in the WP-Cron table.
wp_clear_scheduled_hook( 'f12_cf7_doubleoptin_daily_telemetry' );
wp_clear_scheduled_hook( 'f12_doi_follow_up_sweep' );
// Retry events carry the opt-in id as argument; only unschedule_hook
// removes them regardless of arguments.
wp_unschedule_hook( 'f12_doi_follow_up_retry' );
