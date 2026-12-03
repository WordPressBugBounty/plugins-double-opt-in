<?php
/**
 * OptIn Repository Implementation
 *
 * @package Forge12\DoubleOptIn\Repository
 * @since   4.0.0
 */

namespace Forge12\DoubleOptIn\Repository;

use Forge12\DoubleOptIn\Entity\OptIn;
use Forge12\DoubleOptIn\Service\RetentionPolicy;
use Forge12\Shared\LoggerInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class OptInRepository
 *
 * Database operations for OptIn entities using WordPress wpdb.
 */
class OptInRepository implements OptInRepositoryInterface, OptOutTokenRepositoryInterface, ExpiredOptInCounterInterface {

	private \wpdb $wpdb;
	private string $table;
	private LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param \wpdb           $wpdb   The WordPress database instance.
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct( \wpdb $wpdb, LoggerInterface $logger ) {
		$this->wpdb   = $wpdb;
		$this->table  = $wpdb->prefix . 'f12_cf7_doubleoptin';
		$this->logger = $logger;
	}

	/**
	 * {@inheritdoc}
	 */
	public function findById( int $id ): ?OptIn {
		$wpdb = $this->wpdb;

		$row = $wpdb->get_row(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb->prefix, no user input.
			$wpdb->prepare( "SELECT * FROM {$this->table} WHERE id = %d", $id ),
			ARRAY_A
		);

		if ( ! $row ) {
			$this->logger->debug(
				'OptIn not found by ID',
				array(
					'plugin' => 'double-opt-in',
					'id'     => $id,
				)
			);
			return null;
		}

		return OptIn::fromArray( $row );
	}

	/**
	 * {@inheritdoc}
	 */
	public function findByHash( string $hash ): ?OptIn {
		$wpdb = $this->wpdb;

		$hash = sanitize_text_field( $hash );

		$row = $wpdb->get_row(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb->prefix, no user input.
			$wpdb->prepare( "SELECT * FROM {$this->table} WHERE hash = %s", $hash ),
			ARRAY_A
		);

		if ( ! $row ) {
			$this->logger->debug(
				'OptIn not found by hash',
				array(
					'plugin' => 'double-opt-in',
				)
			);
			return null;
		}

		return OptIn::fromArray( $row );
	}

	/**
	 * {@inheritdoc}
	 */
	public function findByEmail( string $email ): array {
		$wpdb = $this->wpdb;

		$email = sanitize_email( $email );

		$rows = $wpdb->get_results(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb->prefix, no user input.
			$wpdb->prepare( "SELECT * FROM {$this->table} WHERE email = %s ORDER BY id DESC", $email ),
			ARRAY_A
		);

		return array_map( array( OptIn::class, 'fromArray' ), $rows ? $rows : array() );
	}

	/**
	 * {@inheritdoc}
	 */
	public function findConfirmedByEmail( string $email ): array {
		$wpdb = $this->wpdb;

		$email = sanitize_email( $email );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb->prefix, no user input.
				"SELECT * FROM {$this->table} WHERE email = %s AND doubleoptin = 1 ORDER BY id DESC",
				$email
			),
			ARRAY_A
		);

		return array_map( array( OptIn::class, 'fromArray' ), $rows ? $rows : array() );
	}

	/**
	 * {@inheritdoc}
	 */
	public function findUnconfirmedByEmail( string $email ): array {
		$wpdb = $this->wpdb;

		$email = sanitize_email( $email );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb->prefix, no user input.
				"SELECT * FROM {$this->table} WHERE email = %s AND doubleoptin = 0 ORDER BY id DESC",
				$email
			),
			ARRAY_A
		);

		return array_map( array( OptIn::class, 'fromArray' ), $rows ? $rows : array() );
	}

	/**
	 * {@inheritdoc}
	 */
	public function findByCategory( int $categoryId, array $options = array() ): array {
		$wpdb = $this->wpdb;

		$perPage = max( 1, (int) ( $options['perPage'] ?? 10 ) );
		$page    = max( 1, (int) ( $options['page'] ?? 1 ) );
		$orderBy = $options['orderBy'] ?? 'id';
		$orderBy = in_array( $orderBy, array( 'id', 'createtime', 'updatetime', 'email' ), true ) ? $orderBy : 'id';
		$order   = strtoupper( $options['order'] ?? 'DESC' ) === 'ASC' ? 'ASC' : 'DESC';
		$keyword = $options['keyword'] ?? '';
		$offset  = ( $page - 1 ) * $perPage;

		$where  = 'WHERE category = %d';
		$params = array( $categoryId );

		if ( ! empty( $keyword ) ) {
			$where   .= ' AND content LIKE %s';
			$params[] = '%%' . $wpdb->esc_like( $keyword ) . '%%';
		}

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- table name from $wpdb->prefix; $where holds fixed fragments with placeholders, $orderBy/$order are whitelisted above; values are passed as one array.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$this->table} {$where} ORDER BY {$orderBy} {$order} LIMIT %d OFFSET %d",
				array_merge( $params, array( $perPage, $offset ) )
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

		$this->logger->debug(
			'OptIns fetched by category',
			array(
				'plugin'   => 'double-opt-in',
				'category' => $categoryId,
				'count'    => count( $rows ? $rows : array() ),
			)
		);

		return array_map( array( OptIn::class, 'fromArray' ), $rows ? $rows : array() );
	}

	/**
	 * {@inheritdoc}
	 */
	public function countByCategory( int $categoryId, string $keyword = '' ): int {
		$wpdb = $this->wpdb;

		$where  = 'WHERE category = %d';
		$params = array( $categoryId );

		if ( ! empty( $keyword ) ) {
			$where   .= ' AND content LIKE %s';
			$params[] = '%%' . $wpdb->esc_like( $keyword ) . '%%';
		}

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- table name from $wpdb->prefix; $where holds fixed fragments whose placeholders are filled from $params.
		$count = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$this->table} {$where}",
				$params
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

		return (int) $count;
	}

	/**
	 * {@inheritdoc}
	 */
	public function countByFormId( int $formId ): int {
		$wpdb = $this->wpdb;

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb->prefix, no user input.
				"SELECT COUNT(*) FROM {$this->table} WHERE cf_form_id = %d",
				$formId
			)
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function save( OptIn $optIn ): OptIn {
		if ( $optIn->isNew() ) {
			return $this->insert( $optIn );
		}

		return $this->update( $optIn );
	}

	/**
	 * Insert a new OptIn.
	 *
	 * @param OptIn $optIn The OptIn entity.
	 *
	 * @return OptIn The entity with ID and hash.
	 */
	private function insert( OptIn $optIn ): OptIn {
		$wpdb = $this->wpdb;

		$data = $optIn->toInsertArray();

		// The opt-out token goes in with the row (DOI-32): a record must
		// never exist without one, or its opt-out link would fall back to
		// the confirmation hash.
		if ( $data['optout_token'] === '' ) {
			$data['optout_token'] = self::generateToken();
		}

		$result = $wpdb->insert( $this->table, $data );

		if ( $result === false ) {
			$this->logger->error(
				'Failed to insert OptIn',
				array(
					'plugin' => 'double-opt-in',
					'error'  => $wpdb->last_error,
				)
			);
			throw new \RuntimeException( 'Failed to save OptIn: ' . esc_html( $wpdb->last_error ) );
		}

		$id = $wpdb->insert_id;
		$optIn->setId( $id );
		$optIn->setOptOutToken( $data['optout_token'] );

		// Generate cryptographically secure hash
		$hash = self::generateToken();
		$wpdb->update( $this->table, array( 'hash' => $hash ), array( 'id' => $id ) );
		$optIn->setHash( $hash );

		$this->logger->info(
			'OptIn created',
			array(
				'plugin' => 'double-opt-in',
				'id'     => $id,
			)
		);

		return $optIn;
	}

	/**
	 * Update an existing OptIn.
	 *
	 * @param OptIn $optIn The OptIn entity.
	 *
	 * @return OptIn
	 */
	private function update( OptIn $optIn ): OptIn {
		$wpdb = $this->wpdb;

		$data = $optIn->toArray();
		$id   = $data['id'];
		unset( $data['id'] );

		// An entity loaded before the backfill or ensureOptOutToken() ran
		// carries empty values; writing them back would wipe what is stored
		// by now. Blanking the token is clearOptOutToken()'s job only.
		if ( $data['optout_token'] === '' ) {
			unset( $data['optout_token'] );
		}
		if ( $data['integration'] === '' ) {
			unset( $data['integration'] );
		}

		$result = $wpdb->update( $this->table, $data, array( 'id' => $id ) );

		if ( $result === false ) {
			$this->logger->error(
				'Failed to update OptIn',
				array(
					'plugin' => 'double-opt-in',
					'id'     => $id,
					'error'  => $wpdb->last_error,
				)
			);
			throw new \RuntimeException( 'Failed to update OptIn: ' . esc_html( $wpdb->last_error ) );
		}

		$this->logger->info(
			'OptIn updated',
			array(
				'plugin' => 'double-opt-in',
				'id'     => $id,
			)
		);

		return $optIn;
	}

	/**
	 * {@inheritdoc}
	 */
	public function delete( OptIn $optIn ): bool {
		$wpdb = $this->wpdb;

		$result = $wpdb->delete( $this->table, array( 'id' => $optIn->getId() ) );

		if ( $result === false ) {
			$this->logger->error(
				'Failed to delete OptIn',
				array(
					'plugin' => 'double-opt-in',
					'id'     => $optIn->getId(),
					'error'  => $wpdb->last_error,
				)
			);
			return false;
		}

		$this->logger->info(
			'OptIn deleted',
			array(
				'plugin' => 'double-opt-in',
				'id'     => $optIn->getId(),
			)
		);

		return true;
	}

	/**
	 * {@inheritdoc}
	 */
	public function deleteByHash( string $hash ): int {
		$wpdb = $this->wpdb;

		$hash = sanitize_text_field( $hash );

		$result = $wpdb->delete( $this->table, array( 'hash' => $hash ) );

		if ( $result === false ) {
			$this->logger->error(
				'Failed to delete OptIn by hash',
				array(
					'plugin' => 'double-opt-in',
					'error'  => $wpdb->last_error,
				)
			);
			return 0;
		}

		$this->logger->info(
			'OptIn deleted by hash',
			array(
				'plugin'  => 'double-opt-in',
				'deleted' => $result,
			)
		);

		return (int) $result;
	}

	/**
	 * {@inheritdoc}
	 */
	public function bulkUpdateCategory( int $fromCategoryId, int $toCategoryId ): int {
		$wpdb = $this->wpdb;

		$result = $wpdb->update(
			$this->table,
			array( 'category' => $toCategoryId ),
			array( 'category' => $fromCategoryId )
		);

		$this->logger->info(
			'Bulk category update',
			array(
				'plugin'  => 'double-opt-in',
				'from'    => $fromCategoryId,
				'to'      => $toCategoryId,
				'updated' => $result,
			)
		);

		return $result === false ? 0 : (int) $result;
	}

	/**
	 * {@inheritdoc}
	 */
	public function deleteOlderThan( int $timestamp, bool $confirmed ): int {
		$wpdb = $this->wpdb;

		$dateTime = gmdate( 'Y-m-d H:i:s', $timestamp );
		$status   = $confirmed ? 1 : 0;

		$result = $wpdb->query(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb->prefix, no user input.
				"DELETE FROM {$this->table} WHERE createtime < %s AND doubleoptin = %d",
				$dateTime,
				$status
			)
		);

		$this->logger->notice(
			'OptIns older than threshold deleted',
			array(
				'plugin'    => 'double-opt-in',
				'threshold' => $dateTime,
				'confirmed' => $confirmed,
				'deleted'   => $result,
			)
		);

		return $result === false ? 0 : (int) $result;
	}

	/**
	 * {@inheritdoc}
	 */
	public function findEligibleForReminder( int $delaySeconds, int $safetyFloorSeconds = 0, int $limit = 50 ): array {
		$wpdb = $this->wpdb;

		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $delaySeconds );
		$floor  = $safetyFloorSeconds > 0
			? gmdate( 'Y-m-d H:i:s', time() - $safetyFloorSeconds )
			: '1970-01-01 00:00:00';

		$sql = $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb->prefix, no user input.
			"SELECT * FROM {$this->table}
			 WHERE doubleoptin = 0
			   AND (reminder_sent_at IS NULL OR reminder_sent_at = '')
			   AND email IS NOT NULL AND email != ''
			   AND (optouttime IS NULL OR optouttime = '' OR optouttime = '0')
			   AND createtime < %s
			   AND createtime > %s
			 ORDER BY createtime ASC
			 LIMIT %d",
			$cutoff,
			$floor,
			$limit
		);

		$rows = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql is the prepare() result above.

		$this->logger->debug(
			'OptIns eligible for reminder fetched',
			array(
				'plugin' => 'double-opt-in',
				'count'  => count( $rows ? $rows : array() ),
				'cutoff' => $cutoff,
				'floor'  => $floor,
			)
		);

		return array_map( array( OptIn::class, 'fromArray' ), $rows ? $rows : array() );
	}

	/**
	 * Find all OptIns with pagination and filtering.
	 *
	 * @param array    $options       Query options (perPage, page, order, keyword, cf_form_id).
	 * @param int|null $numberOfPages Reference to store total page count.
	 *
	 * @return array<OptIn>
	 */
	public function findAll( array $options = array(), ?int &$numberOfPages = null ): array {
		$wpdb = $this->wpdb;

		$perPage = max( 1, (int) ( $options['perPage'] ?? 10 ) );
		$page    = max( 1, (int) ( $options['page'] ?? 1 ) );
		$order   = strtoupper( $options['order'] ?? 'DESC' ) === 'ASC' ? 'ASC' : 'DESC';
		$keyword = $options['keyword'] ?? '';
		$formId  = $options['cf_form_id'] ?? '';
		$offset  = ( $page - 1 ) * $perPage;

		$where  = array();
		$params = array();

		if ( ! empty( $keyword ) ) {
			$where[]  = 'content LIKE %s';
			$params[] = '%%' . $wpdb->esc_like( $keyword ) . '%%';
		}

		if ( ! empty( $formId ) ) {
			$where[]  = 'cf_form_id = %d';
			$params[] = (int) $formId;
		}

		$whereClause = ! empty( $where ) ? 'WHERE ' . implode( ' AND ', $where ) : '';

		// Count total for pagination
		if ( $numberOfPages !== null ) {
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- table name from $wpdb->prefix; $whereClause holds fixed fragments whose placeholders are filled from $params; without filters there are no placeholders, so prepare() must not run.
			$countQuery = "SELECT COUNT(*) FROM {$this->table} {$whereClause}";
			if ( ! empty( $params ) ) {
				$countQuery = $wpdb->prepare( $countQuery, $params );
			}
			$totalItems = (int) $wpdb->get_var( $countQuery );
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

			$numberOfPages = $totalItems > 0 ? (int) ceil( $totalItems / $perPage ) : 0;

			if ( $numberOfPages === 0 ) {
				return array();
			}
		}

		// Main query
		$query    = "SELECT * FROM {$this->table} {$whereClause} ORDER BY id {$order} LIMIT %d OFFSET %d";
		$params[] = $perPage;
		$params[] = $offset;

		$rows = $wpdb->get_results(
			$wpdb->prepare( $query, $params ), // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $query: table name from $wpdb->prefix, fixed WHERE fragments, whitelisted $order.
			ARRAY_A
		);

		$this->logger->debug(
			'OptIns fetched',
			array(
				'plugin' => 'double-opt-in',
				'count'  => count( $rows ? $rows : array() ),
				'page'   => $page,
			)
		);

		return array_map( array( OptIn::class, 'fromArray' ), $rows ? $rows : array() );
	}

	/**
	 * Update category for a single OptIn by ID.
	 *
	 * @param int $optInId    The OptIn ID.
	 * @param int $categoryId The new category ID.
	 *
	 * @return bool
	 */
	public function updateCategoryById( int $optInId, int $categoryId ): bool {
		$wpdb = $this->wpdb;

		$result = $wpdb->update(
			$this->table,
			array( 'category' => $categoryId ),
			array( 'id' => $optInId )
		);

		$this->logger->info(
			'OptIn category updated',
			array(
				'plugin'   => 'double-opt-in',
				'optInId'  => $optInId,
				'category' => $categoryId,
				'result'   => $result,
			)
		);

		return $result !== false;
	}

	/**
	 * {@inheritdoc}
	 */
	public function existsByEmailAndFormId( string $email, int $formId, bool $confirmedOnly = true ): bool {
		$wpdb = $this->wpdb;

		$sql = "SELECT COUNT(*) FROM {$this->table} WHERE email = %s AND cf_form_id = %d";

		if ( $confirmedOnly ) {
			$sql .= ' AND doubleoptin = 1';
		}

		// Opt-Outs release the email (non-opted-out entries only)
		$sql .= " AND (optouttime IS NULL OR optouttime = '' OR optouttime = '0')";

		$count = (int) $wpdb->get_var(
			$wpdb->prepare( $sql, sanitize_email( $email ), $formId ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql: table name from $wpdb->prefix plus fixed fragments; values go through the placeholders.
		);

		return $count > 0;
	}

	/**
	 * {@inheritdoc}
	 */
	public function findByOptOutToken( string $token ): ?OptIn {
		$wpdb = $this->wpdb;

		if ( ! self::isWellFormedToken( $token ) ) {
			return null;
		}

		$row = $wpdb->get_row(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb->prefix, no user input.
			$wpdb->prepare( "SELECT * FROM {$this->table} WHERE optout_token = %s", $token ),
			ARRAY_A
		);

		// Constant-time check on top of the indexed lookup; also guards
		// against case-insensitive collations matching a different case.
		if ( ! is_array( $row ) || ! hash_equals( (string) ( $row['optout_token'] ?? '' ), $token ) ) {
			$this->logger->debug(
				'OptIn not found by opt-out token',
				array(
					'plugin' => 'double-opt-in',
				)
			);
			return null;
		}

		return OptIn::fromArray( $row );
	}

	/**
	 * {@inheritdoc}
	 */
	public function ensureOptOutToken( int $optInId ): string {
		$wpdb = $this->wpdb;

		if ( $optInId <= 0 ) {
			return '';
		}

		// Only fills an empty column: if another request got there first,
		// this UPDATE matches nothing and the SELECT returns their token.
		$wpdb->query(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb->prefix, no user input.
				"UPDATE {$this->table} SET optout_token = %s WHERE id = %d AND optout_token = ''",
				self::generateToken(),
				$optInId
			)
		);

		$stored = $wpdb->get_var(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb->prefix, no user input.
			$wpdb->prepare( "SELECT optout_token FROM {$this->table} WHERE id = %d", $optInId )
		);

		return is_string( $stored ) ? $stored : '';
	}

	/**
	 * {@inheritdoc}
	 */
	public function clearOptOutToken( int $optInId ): bool {
		$wpdb = $this->wpdb;

		$result = $wpdb->update(
			$this->table,
			array( 'optout_token' => '' ),
			array( 'id' => $optInId )
		);

		if ( $result === false ) {
			$this->logger->error(
				'Failed to clear opt-out token',
				array(
					'plugin' => 'double-opt-in',
					'id'     => $optInId,
					'error'  => $wpdb->last_error,
				)
			);
			return false;
		}

		return true;
	}

	/**
	 * Number of records with an id up to the given one — with the opt-out
	 * token cut-over: records whose opt-out links may still be built from
	 * the confirmation hash (DOI-32 health check).
	 *
	 * Not part of OptOutTokenRepositoryInterface, so test doubles of that
	 * contract stay as they are.
	 *
	 * @since 5.16.0
	 *
	 * @param int $maxId Highest id to count (inclusive).
	 *
	 * @return int
	 */
	public function countUpToId( int $maxId ): int {
		$wpdb = $this->wpdb;

		if ( $maxId <= 0 ) {
			return 0;
		}

		$count = $wpdb->get_var(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb->prefix, no user input.
			$wpdb->prepare( "SELECT COUNT(*) FROM {$this->table} WHERE id <= %d", $maxId )
		);

		return (int) $count;
	}

	/**
	 * {@inheritdoc}
	 *
	 * Same condition and datetime format as the cleanup in CleanUp
	 * (RetentionPolicy::EXPIRED_WHERE and ::cutoffDateTime()).
	 *
	 * @since 5.16.0
	 */
	public function countOlderThan( int $timestamp, bool $confirmed ): int {
		$wpdb = $this->wpdb;

		$count = $wpdb->get_var(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- table name from $wpdb->prefix; the %s/%d placeholders sit in the class constant RetentionPolicy::EXPIRED_WHERE.
				"SELECT COUNT(*) FROM {$this->table} WHERE " . RetentionPolicy::EXPIRED_WHERE,
				RetentionPolicy::cutoffDateTime( $timestamp ),
				$confirmed ? 1 : 0
			)
		);

		return (int) $count;
	}

	/**
	 * 32 random bytes as 64 hex characters.
	 *
	 * @return string
	 */
	private static function generateToken(): string {
		return bin2hex( random_bytes( 32 ) );
	}

	/**
	 * @param string $token Candidate token.
	 *
	 * @return bool
	 */
	private static function isWellFormedToken( string $token ): bool {
		return (bool) preg_match( '/^[a-f0-9]{64}$/', $token );
	}

	/**
	 * Get the logger instance.
	 *
	 * @return LoggerInterface
	 */
	public function getLogger(): LoggerInterface {
		return $this->logger;
	}
}
