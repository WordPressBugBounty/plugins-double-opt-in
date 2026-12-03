<?php
/**
 * Opt-out token resolver.
 *
 * @package Forge12\DoubleOptIn\Service
 * @since   5.16.0
 */

declare(strict_types=1);

namespace Forge12\DoubleOptIn\Service;

use Forge12\DoubleOptIn\Entity\OptIn;
use Forge12\DoubleOptIn\Repository\OptInRepositoryInterface;
use Forge12\DoubleOptIn\Repository\OptOutTokenRepositoryInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class OptOutTokenResolver
 *
 * @api
 *
 * The one place that decides which secret opens a consent action on the
 * public side (DOI-32, plan/optout-token-separation.md):
 *
 *  - The opt-out token (`optout_token`) opens every purpose.
 *  - The confirmation hash (old link, "Altlink") only withdraws consent
 *    (`optout`, `one_click`), only for records that existed before the
 *    5.16.0 update (`id <= f12_doi_optout_token_cutover_id`) and only while
 *    the filter `f12_doi_accept_legacy_optout_hash` returns true.
 *  - Re-opt-in never accepts the hash: giving consent again is the harmful
 *    direction.
 *
 * Tokens and old hashes must be 64 lowercase hex characters; the derivable
 * pre-4.0 base64 hashes never resolve. Every match is re-checked with
 * hash_equals() after loading.
 *
 * The token is never logged and never handed to events.
 */
final class OptOutTokenResolver {

	public const PURPOSE_OPTOUT    = 'optout';
	public const PURPOSE_ONE_CLICK = 'one_click';
	public const PURPOSE_REOPTIN   = 'reoptin';

	/**
	 * Highest record id that may still carry an opt-out link built from the
	 * confirmation hash. Written by OnUpdate 5.16.0; 0 on a fresh install.
	 */
	public const OPTION_CUTOVER = 'f12_doi_optout_token_cutover_id';

	public const FILTER_ACCEPT_LEGACY = 'f12_doi_accept_legacy_optout_hash';

	private const PURPOSES = array( self::PURPOSE_OPTOUT, self::PURPOSE_ONE_CLICK, self::PURPOSE_REOPTIN );

	private const LEGACY_PURPOSES = array( self::PURPOSE_OPTOUT, self::PURPOSE_ONE_CLICK );

	/**
	 * @var OptInRepositoryInterface
	 */
	private $repository;

	/**
	 * @param OptInRepositoryInterface $repository Core repository; token lookups need it to implement
	 *                                             OptOutTokenRepositoryInterface as well.
	 */
	public function __construct( OptInRepositoryInterface $repository ) {
		$this->repository = $repository;
	}

	/**
	 * Find the record a public link refers to.
	 *
	 * @param string $token   Value from the link (64 lowercase hex characters).
	 * @param string $purpose One of the PURPOSE_* constants.
	 *
	 * @return OptIn|null Null when the token is malformed, unknown, or not
	 *                    allowed for this purpose.
	 */
	public function resolve( string $token, string $purpose ): ?OptIn {
		if ( ! in_array( $purpose, self::PURPOSES, true ) ) {
			return null;
		}

		if ( self::isWellFormed( $token ) && $this->repository instanceof OptOutTokenRepositoryInterface ) {
			$byToken = $this->repository->findByOptOutToken( $token );
			if ( $byToken !== null && hash_equals( $byToken->getOptOutToken(), $token ) ) {
				return $byToken;
			}
		}

		if ( ! in_array( $purpose, self::LEGACY_PURPOSES, true ) ) {
			return null;
		}

		return $this->resolveLegacyHash( $token, $purpose );
	}

	/**
	 * Whether old links (confirmation hash) are still accepted at all.
	 *
	 * @param string $purpose Purpose passed on to the filter.
	 *
	 * @return bool
	 */
	public function acceptsLegacyHash( string $purpose = self::PURPOSE_OPTOUT ): bool {
		/**
		 * Accept opt-out links built from the confirmation hash for records
		 * created before the 5.16.0 update. Return false to switch old links
		 * off; re-opt-in never accepts them regardless of this filter.
		 *
		 * @since 5.16.0
		 *
		 * @param bool   $accept  Default true.
		 * @param string $purpose `optout` or `one_click`.
		 */
		return (bool) apply_filters( self::FILTER_ACCEPT_LEGACY, true, $purpose );
	}

	/**
	 * Highest record id with possible old links; 0 when there are none.
	 *
	 * @return int
	 */
	public function cutoverId(): int {
		return max( 0, (int) get_option( self::OPTION_CUTOVER, 0 ) );
	}

	/**
	 * @param string $hash    Candidate confirmation hash.
	 * @param string $purpose Already restricted to LEGACY_PURPOSES.
	 *
	 * @return OptIn|null
	 */
	private function resolveLegacyHash( string $hash, string $purpose ): ?OptIn {
		if ( ! self::isLegacyHashShape( $hash ) ) {
			return null;
		}

		$cutover = $this->cutoverId();
		if ( $cutover <= 0 || ! $this->acceptsLegacyHash( $purpose ) ) {
			return null;
		}

		$byHash = $this->repository->findByHash( $hash );
		if ( $byHash === null || ! hash_equals( $byHash->getHash(), $hash ) ) {
			return null;
		}

		$id = $byHash->getId();
		if ( $id <= 0 || $id > $cutover ) {
			return null;
		}

		return $byHash;
	}

	/**
	 * @param string $token Candidate.
	 *
	 * @return bool
	 */
	private static function isWellFormed( string $token ): bool {
		return (bool) preg_match( '/^[a-f0-9]{64}$/', $token );
	}

	/**
	 * Shape of a confirmation hash in an old link.
	 *
	 * Only the random 64-hex hash (since 4.0) qualifies. Records created
	 * before 4.0 carry `base64_encode( createtime . id . form_id )`, which can
	 * be computed from guessable data; accepting it would let anyone withdraw
	 * a stranger's consent. Those people withdraw through the e-mail form.
	 *
	 * @param string $hash Candidate.
	 *
	 * @return bool
	 */
	private static function isLegacyHashShape( string $hash ): bool {
		return self::isWellFormed( $hash );
	}
}
