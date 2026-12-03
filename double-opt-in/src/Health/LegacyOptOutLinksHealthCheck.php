<?php
/**
 * Records whose opt-out links may still use the confirmation hash.
 *
 * @package Forge12\DoubleOptIn\Health
 * @since   5.16.0
 */

declare(strict_types=1);

namespace Forge12\DoubleOptIn\Health;

use Forge12\DoubleOptIn\Service\OptOutTokenResolver;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Informational check for the DOI-32 transition rule.
 *
 * Mails sent before 5.16.0 carry opt-out links built from the confirmation
 * hash. They keep working for the records that existed at the update
 * (id <= cut-over) until the site switches them off with the filter
 * `f12_doi_accept_legacy_optout_hash`. There is no automatic switch-off:
 * withdrawing consent has to stay easy (Art. 7(3) GDPR). This check only
 * shows how many records are concerned, so the site owner can decide.
 *
 * Never fails: the state is intended, not broken.
 */
final class LegacyOptOutLinksHealthCheck implements HealthCheckInterface {

	public const CACHE_KEY = 'f12_doi_legacy_optout_links';

	private const CACHE_TTL = 12 * 3600;

	/**
	 * @var OptOutTokenResolver
	 */
	private $resolver;

	/**
	 * Counts records up to (and including) the given id.
	 *
	 * @var callable(int): int
	 */
	private $countUpTo;

	/**
	 * @param OptOutTokenResolver $resolver  Knows the cut-over and the filter.
	 * @param callable            $countUpTo Receives the cut-over id, returns the number of records.
	 */
	public function __construct( OptOutTokenResolver $resolver, callable $countUpTo ) {
		$this->resolver  = $resolver;
		$this->countUpTo = $countUpTo;
	}

	public function getId(): string {
		return 'f12_doi_legacy_optout_links';
	}

	public function getLabel(): string {
		return __( 'Opt-out links from before version 5.16', 'double-opt-in' );
	}

	public function getPackage(): string {
		return 'core';
	}

	public function run(): HealthCheckResult {
		if ( ! $this->resolver->acceptsLegacyHash() ) {
			return new HealthCheckResult(
				HealthCheckResult::STATUS_GOOD,
				__( 'Old opt-out links are switched off', 'double-opt-in' ),
				__( 'Opt-out links from mails sent before version 5.16 are no longer accepted. Only the opt-out links of newer mails work.', 'double-opt-in' ),
				'off'
			);
		}

		$count = $this->count();

		if ( $count === 0 ) {
			return new HealthCheckResult(
				HealthCheckResult::STATUS_GOOD,
				__( 'No records with old opt-out links', 'double-opt-in' ),
				__( 'Every opt-out link uses its own opt-out token, separate from the confirmation link.', 'double-opt-in' ),
				'0'
			);
		}

		return new HealthCheckResult(
			HealthCheckResult::STATUS_GOOD,
			sprintf(
				/* translators: %1$d: number of opt-in records */
				_n( '%1$d record with old opt-out links', '%1$d records with old opt-out links', $count, 'double-opt-in' ),
				$count
			),
			__( 'Mails sent before version 5.16 contain opt-out links that use the confirmation code. For these records they still work, so people can withdraw their consent with the mails they already have. They cannot be used to opt in again. Newer mails use a separate opt-out token. Developers can switch the old links off with the filter f12_doi_accept_legacy_optout_hash.', 'double-opt-in' ),
			(string) $count
		);
	}

	/**
	 * @return int
	 */
	private function count(): int {
		$cutover = $this->resolver->cutoverId();
		if ( $cutover <= 0 ) {
			return 0;
		}

		$cached = get_transient( self::CACHE_KEY );
		if ( is_array( $cached ) && (int) ( $cached['cutover'] ?? -1 ) === $cutover ) {
			return (int) ( $cached['count'] ?? 0 );
		}

		$count = max( 0, (int) call_user_func( $this->countUpTo, $cutover ) );
		set_transient(
			self::CACHE_KEY,
			array(
				'cutover' => $cutover,
				'count'   => $count,
			),
			self::CACHE_TTL
		);

		return $count;
	}
}
