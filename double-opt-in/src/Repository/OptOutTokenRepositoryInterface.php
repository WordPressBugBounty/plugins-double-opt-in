<?php
/**
 * Opt-out token repository contract.
 *
 * @package Forge12\DoubleOptIn\Repository
 * @since   5.16.0
 */

declare(strict_types=1);

namespace Forge12\DoubleOptIn\Repository;

use Forge12\DoubleOptIn\Entity\OptIn;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Interface OptOutTokenRepositoryInterface
 *
 * @api
 *
 * Access to the opt-out token (DOI-32), the secret of the opt-out link,
 * kept apart from the confirmation hash. Separate from
 * {@see OptInRepositoryInterface} on purpose: that contract is implemented
 * by addon test stubs and third-party code, which must not break. Callers
 * check `instanceof OptOutTokenRepositoryInterface` (addons:
 * `interface_exists()` first) and keep the old behaviour otherwise.
 *
 * Tokens are 64 lowercase hex characters (32 random bytes). They are never
 * logged and never passed into events or webhooks.
 */
interface OptOutTokenRepositoryInterface {

	/**
	 * Find the record whose opt-out token equals the given one.
	 *
	 * Malformed or empty tokens return null without querying, so rows the
	 * backfill has not reached yet (empty token) can never match.
	 *
	 * @param string $token The token from the link.
	 *
	 * @return OptIn|null
	 */
	public function findByOptOutToken( string $token ): ?OptIn;

	/**
	 * Return the record's opt-out token, creating it first when the row has
	 * none yet. Atomic: concurrent callers all get the same stored token.
	 *
	 * @param int $optInId Record id.
	 *
	 * @return string The stored token, or '' when the row does not exist.
	 */
	public function ensureOptOutToken( int $optInId ): string;

	/**
	 * Blank the token (privacy eraser). A later ensureOptOutToken() call
	 * creates a fresh one.
	 *
	 * @param int $optInId Record id.
	 *
	 * @return bool False on a database error.
	 */
	public function clearOptOutToken( int $optInId ): bool;
}
