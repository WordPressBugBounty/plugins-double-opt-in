<?php
/**
 * Backfill for the opt-in table columns added in 5.16.0.
 *
 * @package Forge12\DoubleOptIn\Migration
 * @since   5.16.0
 */

declare(strict_types=1);

namespace Forge12\DoubleOptIn\Migration;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class MigrationOptInTableBackfill
 *
 * Fills the two columns 5.16.0 added to `f12_cf7_doubleoptin` on rows
 * stored before:
 *
 *  - `optout_token` (DOI-32): a fresh random token where the column is empty.
 *  - `integration` (DOI-7, plan M2), only where the column is empty:
 *      1. content carries the Gravity Forms entry marker → `gravityforms`
 *      2. cf_form_id is a CF7 / WPForms / Avada form post → `cf7` / `wpforms` / `avada`
 *      3. cf_form_id is a post with Elementor data → `elementor`
 *      4. everything else stays empty; OptIn::isType() keeps guessing.
 *    Stage 1 runs first because a GF form id can equal any post id.
 *
 * Runs on WP-Cron in batches of {@see BATCH_SIZE} rows, walking the table
 * by id; the last processed id lives in {@see PROGRESS_OPTION}. Every write
 * is guarded by "column is empty", so re-running a batch (or the whole job
 * via {@see restart()}) changes nothing that is already filled. Rows
 * inserted after the update carry both values from the start.
 *
 * Until the job reaches a row, OptOutTokenRepositoryInterface::ensureOptOutToken()
 * creates its token on demand.
 *
 * Not a {@see MigrationInterface}: those run once, inline, on admin_init;
 * this one may take many requests on a large table.
 */
final class MigrationOptInTableBackfill {

	public const CRON_HOOK       = 'f12_doi_optin_table_backfill';
	public const PROGRESS_OPTION = 'f12_doi_optin_backfill_last_id';
	public const DONE_OPTION     = 'f12_doi_optin_backfill_done';
	public const BATCH_SIZE      = 500;

	/**
	 * Pause between two batches, in seconds.
	 */
	private const DELAY = 60;

	/**
	 * Post type → integration identifier (stage 2).
	 */
	private const POST_TYPES = array(
		'wpcf7_contact_form' => 'cf7',
		'wpforms'            => 'wpforms',
		'fusion_form'        => 'avada',
	);

	/**
	 * @var \wpdb
	 */
	private $wpdb;

	/**
	 * @var string
	 */
	private $table;

	public function __construct( \wpdb $wpdb ) {
		$this->wpdb  = $wpdb;
		$this->table = $wpdb->prefix . 'f12_cf7_doubleoptin';
	}

	/**
	 * Whether every row has been visited.
	 */
	public static function isDone(): bool {
		return (bool) get_option( self::DONE_OPTION, false );
	}

	/**
	 * Start over from the first row and queue the first batch. Used by the
	 * update ladder; safe to call again — filled rows are skipped.
	 */
	public static function restart(): void {
		delete_option( self::DONE_OPTION );
		delete_option( self::PROGRESS_OPTION );
		wp_clear_scheduled_hook( self::CRON_HOOK );
		self::schedule();
	}

	/**
	 * Queue the next batch unless the job is finished or already queued.
	 * Called on admin_init as a self-heal for lost cron events.
	 */
	public static function scheduleIfPending(): void {
		if ( self::isDone() || wp_next_scheduled( self::CRON_HOOK ) ) {
			return;
		}
		self::schedule();
	}

	/**
	 * Queue one batch.
	 */
	private static function schedule(): void {
		wp_schedule_single_event( time() + self::DELAY, self::CRON_HOOK );
	}

	/**
	 * Process the next batch.
	 *
	 * @return bool True when more rows remain (next batch is queued).
	 */
	public function runBatch(): bool {
		if ( self::isDone() ) {
			return false;
		}

		$lastId = (int) get_option( self::PROGRESS_OPTION, 0 );

		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- WPCS does not recognise $this->wpdb->prepare(); table names come from $wpdb; the IN list is built from placeholders.
		$ids = $this->wpdb->get_col(
			$this->wpdb->prepare(
				"SELECT id FROM {$this->table} WHERE id > %d ORDER BY id ASC LIMIT %d",
				$lastId,
				self::BATCH_SIZE
			)
		);
		// phpcs:enable
		$ids = array_map( 'intval', is_array( $ids ) ? $ids : array() );

		if ( empty( $ids ) ) {
			$this->finish();
			return false;
		}

		$maxId = max( $ids );

		$this->fillOptOutTokens( $lastId, $maxId );
		$this->fillIntegration( $lastId, $maxId );

		if ( count( $ids ) < self::BATCH_SIZE ) {
			$this->finish();
			return false;
		}

		update_option( self::PROGRESS_OPTION, $maxId, false );
		self::schedule();

		return true;
	}

	/**
	 * One fresh token per row in (from, to] whose column is empty.
	 *
	 * @param int $from Exclusive lower id bound.
	 * @param int $to   Inclusive upper id bound.
	 */
	private function fillOptOutTokens( int $from, int $to ): void {
		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- WPCS does not recognise $this->wpdb->prepare(); table names come from $wpdb; the IN list is built from placeholders.
		$missing = $this->wpdb->get_col(
			$this->wpdb->prepare(
				"SELECT id FROM {$this->table} WHERE id > %d AND id <= %d AND optout_token = ''",
				$from,
				$to
			)
		);

		foreach ( is_array( $missing ) ? $missing : array() as $id ) {
			$this->wpdb->query(
				$this->wpdb->prepare(
					"UPDATE {$this->table} SET optout_token = %s WHERE id = %d AND optout_token = ''",
					bin2hex( random_bytes( 32 ) ),
					(int) $id
				)
			);
		}
		// phpcs:enable
	}

	/**
	 * Stages 1–3 of plan M2 for rows in (from, to] with an empty column.
	 *
	 * @param int $from Exclusive lower id bound.
	 * @param int $to   Inclusive upper id bound.
	 */
	private function fillIntegration( int $from, int $to ): void {
		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- WPCS does not recognise $this->wpdb->prepare(); table names come from $wpdb; the IN list is built from placeholders.
		// Stage 1: Gravity Forms stores its entry id in the content.
		$this->wpdb->query(
			$this->wpdb->prepare(
				"UPDATE {$this->table} SET integration = %s WHERE id > %d AND id <= %d AND integration = '' AND content LIKE %s",
				'gravityforms',
				$from,
				$to,
				'%' . $this->wpdb->esc_like( '_gf_entry_id' ) . '%'
			)
		);

		// Stage 2: the form id is a form post of a known type.
		$case   = '';
		$params = array();
		foreach ( self::POST_TYPES as $postType => $integration ) {
			$case    .= ' WHEN %s THEN %s';
			$params[] = $postType;
			$params[] = $integration;
		}
		$in     = implode( ',', array_fill( 0, count( self::POST_TYPES ), '%s' ) );
		$params = array_merge( $params, array( $from, $to ), array_keys( self::POST_TYPES ) );

		$this->wpdb->query(
			$this->wpdb->prepare(
				"UPDATE {$this->table} o INNER JOIN {$this->wpdb->posts} p ON p.ID = o.cf_form_id
				 SET o.integration = CASE p.post_type{$case} ELSE o.integration END
				 WHERE o.id > %d AND o.id <= %d AND o.integration = '' AND p.post_type IN ({$in})",
				$params
			)
		);

		// Stage 3: Elementor forms live inside a page with Elementor data.
		$this->wpdb->query(
			$this->wpdb->prepare(
				"UPDATE {$this->table} o INNER JOIN {$this->wpdb->postmeta} m ON m.post_id = o.cf_form_id AND m.meta_key = %s
				 SET o.integration = %s
				 WHERE o.id > %d AND o.id <= %d AND o.integration = '' AND m.meta_value <> ''",
				'_elementor_data',
				'elementor',
				$from,
				$to
			)
		);
		// phpcs:enable
	}

	/**
	 * Mark the job as finished.
	 */
	private function finish(): void {
		// Autoloaded: scheduleIfPending() reads it on every admin request.
		update_option( self::DONE_OPTION, 1, true );
		delete_option( self::PROGRESS_OPTION );
	}
}
