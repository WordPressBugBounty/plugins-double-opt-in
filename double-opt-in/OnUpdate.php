<?php

namespace forge12\contactform7\CF7DoubleOptIn;

use Forge12\Shared\Logger;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Store the highest opt-in id that existed before opt-out tokens (DOI-32).
 *
 * Opt-out links of records up to this id were built from the confirmation
 * hash and keep working (plan/optout-token-separation.md, "Übergangsregel").
 * Written once: an existing value is never moved, a later value would widen
 * the Altlink window to records that never had a hash-based link. Fresh
 * installs store 0. Autoloaded because the safety net reads it on every load.
 *
 * When the option is lost on a site whose table already had the
 * optout_token column, rows created since the update never had a
 * hash-based link; MAX(id) would open the Altlink rule for all of them.
 * That case stores 0 (no Altlinks) instead.
 *
 * @since 5.16.0
 * @param bool $tokenColumnExisted Whether optout_token existed before this run.
 * @return bool True when the option was written now (first run on this site).
 */
function ensureOptOutTokenCutover( $tokenColumnExisted = false ) {
	global $wpdb;

	if ( false !== get_option( 'f12_doi_optout_token_cutover_id', false ) ) {
		return false;
	}

	$maxId = $tokenColumnExisted
		? 0
		: (int) $wpdb->get_var( 'SELECT MAX(id) FROM ' . $wpdb->prefix . 'f12_cf7_doubleoptin' );

	update_option( 'f12_doi_optout_token_cutover_id', $maxId, true );

	return true;
}

/**
 * Whether the opt-in table already has the optout_token column (DOI-32).
 *
 * @since 5.16.0
 * @return bool
 */
function optOutTokenColumnExists() {
	global $wpdb;

	$table = $wpdb->prefix . 'f12_cf7_doubleoptin';

	return null !== $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM {$table} LIKE %s", 'optout_token' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb->prefix.
}

/**
 * Whether the opt-in table exists on the current blog.
 *
 * @since 5.16.0
 * @return bool
 */
function optInTableExists() {
	global $wpdb;

	$table = $wpdb->prefix . 'f12_cf7_doubleoptin';

	return null !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
}

/**
 * Store the new-installation settings (`delete` = 0) on the current blog
 * when it carries no trace of an earlier installation.
 *
 * Every caller must run this BEFORE it writes the version option or creates
 * the opt-in table on that blog: onUpdate() at include time, and the
 * network activation / wp_initialize_site paths in OnActivation.php, which
 * create the tables of sub-sites via switch_to_blog() before onUpdate() ever
 * runs there. plan/loeschfrist-standard-neuinstallation.md
 *
 * @since 5.16.0
 * @return bool True when the defaults were stored now.
 */
function applyFreshInstallDefaults() {
	$storedVersion = get_option( FORGE12_OPTIN_SLUG . '_version' );

	// Existing sites always carry the version: skip the table query.
	if ( false !== $storedVersion ) {
		return false;
	}

	require_once __DIR__ . '/src/Setup/FreshInstallDefaults.php';

	if ( ! \Forge12\DoubleOptIn\Setup\FreshInstallDefaults::apply( $storedVersion, optInTableExists() ) ) {
		return false;
	}

	Logger::getInstance()->info(
		'New installation: automatic deletion of confirmed opt-ins is off by default',
		array( 'plugin' => 'double-opt-in' )
	);

	return true;
}

function onUpdate() {
	$logger = Logger::getInstance();

	$logger->info( 'Running onUpdate routine', [
		'plugin' => 'double-opt-in',
		'class'  => __CLASS__ ?? null,
		'method' => __FUNCTION__,
	] );

	// Read and write the stored version with the SAME scope. Historically
	// the read used get_site_option() (network scope on multisite) while
	// every write below uses update_option() (blog scope) — so on a
	// network-activated multisite the version never read back, and every
	// idempotent block re-ran on each admin load. Blog scope matches the
	// per-site tables created in OnActivation.php.
	$currentVersion = get_option( FORGE12_OPTIN_SLUG . '_version' );

	// A brand-new installation starts with automatic deletion of confirmed
	// opt-ins switched off (consent proof). Must run before anything below
	// writes the version option or creates the tables, the two traces that
	// tell an existing site apart. Existing sites, including those that
	// never saved the setting, keep the code default of 12 months.
	// plan/loeschfrist-standard-neuinstallation.md
	applyFreshInstallDefaults();

	if ( version_compare( $currentVersion, '1.7' ) < 0 ) {
		$logger->info( 'Updating to version 1.7', [
			'plugin'  => 'double-opt-in',
			'current' => $currentVersion,
			'target'  => '1.7',
		] );

		createTableOptinCategories();
		$logger->debug( 'createTableOptinCategories executed', [
			'plugin' => 'double-opt-in',
		] );

		createTableOptin();
		$logger->debug( 'createTableOptin executed', [
			'plugin' => 'double-opt-in',
		] );

		update_option( FORGE12_OPTIN_SLUG . '_version', '1.7' );
		$logger->info( 'Version updated to 1.7', [
			'plugin' => 'double-opt-in',
		] );
	}

	if ( version_compare( $currentVersion, '2.0' ) < 0 ) {
		$logger->info( 'Updating to version 2.0', [
			'plugin'  => 'double-opt-in',
			'current' => $currentVersion,
			'target'  => '2.0',
		] );

		createTableOptin();
		$logger->debug( 'createTableOptin executed', [
			'plugin' => 'double-opt-in',
		] );

		update_option( FORGE12_OPTIN_SLUG . '_version', '2.0' );
		$logger->info( 'Version updated to 2.0', [
			'plugin' => 'double-opt-in',
		] );
	}

	if ( version_compare( $currentVersion, '3.0.1' ) < 0 ) {
		$logger->info( 'Updating to version 3.0.1', [
			'plugin'  => 'double-opt-in',
			'current' => $currentVersion,
			'target'  => '3.0.1',
		] );

		createTableOptin();
		$logger->debug( 'createTableOptin executed', [
			'plugin' => 'double-opt-in',
		] );

		update_option( FORGE12_OPTIN_SLUG . '_version', '3.0.1' );
		$logger->info( 'Version updated to 3.0.1', [
			'plugin' => 'double-opt-in',
		] );
	}

	if ( version_compare( $currentVersion, '3.2.0' ) < 0 ) {
		$logger->info( 'Updating to version 3.2.0', [
			'plugin'  => 'double-opt-in',
			'current' => $currentVersion,
			'target'  => '3.2.0',
		] );

		createTableOptin();
		$logger->debug( 'createTableOptin executed', [
			'plugin' => 'double-opt-in',
		] );

		update_option( FORGE12_OPTIN_SLUG . '_version', '3.2.0' );
		$logger->info( 'Version updated to 3.2.0', [
			'plugin' => 'double-opt-in',
		] );
	}

	if ( version_compare( $currentVersion, '3.3.0' ) < 0 ) {
		$logger->info( 'Updating to version 3.3.0', [
			'plugin'  => 'double-opt-in',
			'current' => $currentVersion,
			'target'  => '3.3.0',
		] );

		// Migrate Unix timestamps to ISO 8601 format
		global $wpdb;
		$table = $wpdb->prefix . 'f12_cf7_doubleoptin';
		foreach ( [ 'createtime', 'updatetime', 'optouttime' ] as $col ) {
			$wpdb->query(
				"UPDATE {$table} SET {$col} = FROM_UNIXTIME({$col})
				 WHERE {$col} REGEXP '^[0-9]+$' AND {$col} != '' AND {$col} != '0'"
			);
			$logger->debug( "Migrated column {$col} from Unix to ISO 8601", [
				'plugin' => 'double-opt-in',
			] );
		}

		update_option( FORGE12_OPTIN_SLUG . '_version', '3.3.0' );
		$logger->info( 'Version updated to 3.3.0', [
			'plugin' => 'double-opt-in',
		] );
	}

	if ( version_compare( $currentVersion, '3.4.0' ) < 0 ) {
		$logger->info( 'Updating to version 3.4.0', [
			'plugin'  => 'double-opt-in',
			'current' => $currentVersion,
			'target'  => '3.4.0',
		] );

		createTableOptin();
		$logger->debug( 'createTableOptin executed (adds reminder columns)', [
			'plugin' => 'double-opt-in',
		] );

		update_option( FORGE12_OPTIN_SLUG . '_version', '3.4.0' );
		$logger->info( 'Version updated to 3.4.0', [
			'plugin' => 'double-opt-in',
		] );
	}

	if ( version_compare( $currentVersion, '4.2.0' ) < 0 ) {
		$logger->info( 'Updating to version 4.2.0', [
			'plugin'  => 'double-opt-in',
			'current' => $currentVersion,
			'target'  => '4.2.0',
		] );

		createTableAuditLog();
		$logger->debug( 'createTableAuditLog executed', [
			'plugin' => 'double-opt-in',
		] );

		update_option( FORGE12_OPTIN_SLUG . '_version', '4.2.0' );
		$logger->info( 'Version updated to 4.2.0', [
			'plugin' => 'double-opt-in',
		] );
	}

	if ( version_compare( $currentVersion, '5.0.1' ) < 0 ) {
		$logger->info( 'Updating to version 5.0.1 (adds consent_field column)', [
			'plugin'  => 'double-opt-in',
			'current' => $currentVersion,
			'target'  => '5.0.1',
		] );

		// dbDelta detects the new `consent_field` column in
		// createTableOptin()'s schema and ALTERs the existing table
		// to add it. Existing rows get the column's DEFAULT '' so
		// no data migration is needed.
		createTableOptin();
		$logger->debug( 'createTableOptin executed (adds consent_field column)', [
			'plugin' => 'double-opt-in',
		] );

		update_option( FORGE12_OPTIN_SLUG . '_version', '5.0.1' );
		$logger->info( 'Version updated to 5.0.1', [
			'plugin' => 'double-opt-in',
		] );
	}

	if ( version_compare( $currentVersion, '5.6.0' ) < 0 ) {
		$logger->info( 'Updating to version 5.6.0 (adds follow-up status table)', [
			'plugin'  => 'double-opt-in',
			'current' => $currentVersion,
			'target'  => '5.6.0',
		] );

		// New table only. Opt-ins confirmed before this version get no
		// rows and are shown as "no status recorded" — deliberately not
		// replayed, which would re-send historic mails.
		\Forge12\DoubleOptIn\Repository\FollowUpSchema::install();

		update_option( FORGE12_OPTIN_SLUG . '_version', '5.6.0' );
	}

	if ( version_compare( $currentVersion, '5.8.0' ) < 0 ) {
		$logger->info( 'Updating to version 5.8.0 (adds confirmation mail status columns)', [
			'plugin'  => 'double-opt-in',
			'current' => $currentVersion,
			'target'  => '5.8.0',
		] );

		// mail_status / mail_error / mail_status_at. Existing rows keep an
		// empty status ("recorded before 5.8"), nothing is back-filled.
		createTableOptin();

		update_option( FORGE12_OPTIN_SLUG . '_version', '5.8.0' );
	}

	if ( version_compare( $currentVersion, '5.12.0' ) < 0 ) {
		$logger->info( 'Updating to version 5.12.0 (adds form_ref column)', [
			'plugin'  => 'double-opt-in',
			'current' => $currentVersion,
			'target'  => '5.12.0',
		] );

		// form_ref tells two forms on the same page apart. Existing rows
		// keep an empty value and stay tied to the whole form; nothing is
		// guessed or back-filled.
		createTableOptin();

		update_option( FORGE12_OPTIN_SLUG . '_version', '5.12.0' );
	}

	if ( version_compare( $currentVersion, '5.16.0' ) < 0 ) {
		$logger->info( 'Updating to version 5.16.0 (adds integration + optout_token columns)', [
			'plugin'  => 'double-opt-in',
			'current' => $currentVersion,
			'target'  => '5.16.0',
		] );

		// One dbDelta for DOI-7 (integration) and DOI-32 (optout_token +
		// index). Existing rows get '' and are filled by the backfill job.
		createTableOptin();

		// Rows up to this id may still carry opt-out links built from the
		// confirmation hash (Altlinks); see plan/optout-token-separation.md.
		// The backfill starts from the first row only on the first pass; if
		// the block runs again (stored version pinned below 5.16.0), the job
		// just continues — restarting it every request would never finish.
		require_once __DIR__ . '/src/Migration/MigrationOptInTableBackfill.php';
		if ( ensureOptOutTokenCutover() ) {
			\Forge12\DoubleOptIn\Migration\MigrationOptInTableBackfill::restart();
		} else {
			\Forge12\DoubleOptIn\Migration\MigrationOptInTableBackfill::scheduleIfPending();
		}

		update_option( FORGE12_OPTIN_SLUG . '_version', '5.16.0' );
	}

	// Safety net: Ensure both tables always exist regardless of stored version.
	// Handles edge cases such as database migrations, manual file uploads, or
	// restored backups that are missing the custom tables.
	global $wpdb;
	$optinTable    = $wpdb->prefix . 'f12_cf7_doubleoptin';
	$categoryTable = $wpdb->prefix . 'f12_cf7_doubleoptin_categories';

	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $optinTable ) ) !== $optinTable ) {
		$logger->warning( 'OptIn table missing – recreating.', [ 'plugin' => 'double-opt-in', 'table' => $optinTable ] );
		createTableOptin();
	}

	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $categoryTable ) ) !== $categoryTable ) {
		$logger->warning( 'Categories table missing – recreating.', [ 'plugin' => 'double-opt-in', 'table' => $categoryTable ] );
		createTableOptinCategories();
	}

	$auditTable = $wpdb->prefix . 'f12_cf7_doubleoptin_audit_log';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $auditTable ) ) !== $auditTable ) {
		$logger->warning( 'Audit log table missing – recreating.', [ 'plugin' => 'double-opt-in', 'table' => $auditTable ] );
		createTableAuditLog();
	}

	if ( ! \Forge12\DoubleOptIn\Repository\FollowUpSchema::isCurrent() ) {
		$logger->warning( 'Follow-up table missing or outdated – running dbDelta.', [ 'plugin' => 'double-opt-in' ] );
		\Forge12\DoubleOptIn\Repository\FollowUpSchema::install();
	}

	// A missing cut-over option on a site past 5.16.0 means the options were
	// lost (restored database, manual cleanup): the columns may be missing
	// too. Without the option no Altlink would be accepted any more.
	if ( false === get_option( 'f12_doi_optout_token_cutover_id', false ) ) {
		$logger->warning( 'Opt-out token cut-over missing – restoring columns, cut-over and backfill.', [ 'plugin' => 'double-opt-in' ] );
		$hadTokenColumn = optOutTokenColumnExists();
		createTableOptin();
		require_once __DIR__ . '/src/Migration/MigrationOptInTableBackfill.php';
		if ( ensureOptOutTokenCutover( $hadTokenColumn ) ) {
			\Forge12\DoubleOptIn\Migration\MigrationOptInTableBackfill::restart();
		}
	}

	// Always pin the stored version to the live plugin version. The
	// version_compare ladder above only writes the target of the last
	// block that ran (e.g. '5.0.1'), so without this line the stored
	// version permanently lags FORGE12_OPTIN_VERSION even after the
	// upgrade completed — including for releases that ship no schema
	// change (e.g. 5.1.0). Unconditional so it self-heals any drift.
	if ( defined( 'FORGE12_OPTIN_VERSION' )
		&& version_compare( (string) $currentVersion, FORGE12_OPTIN_VERSION, '<' ) ) {
		update_option( FORGE12_OPTIN_SLUG . '_version', FORGE12_OPTIN_VERSION );
		$logger->info( 'Stored version pinned to current plugin version', [
			'plugin'  => 'double-opt-in',
			'from'    => $currentVersion,
			'to'      => FORGE12_OPTIN_VERSION,
		] );
	}

	$logger->info( 'onUpdate routine finished', [
		'plugin' => 'double-opt-in',
	] );
}

onUpdate();
