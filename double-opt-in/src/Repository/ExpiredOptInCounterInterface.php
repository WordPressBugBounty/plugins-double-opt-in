<?php
/**
 * Counts the opt-ins the retention cleanup would delete.
 *
 * @package Forge12\DoubleOptIn\Repository
 * @since   5.16.0
 */

declare( strict_types=1 );

namespace Forge12\DoubleOptIn\Repository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Separate from OptInRepositoryInterface on purpose: adding a method there
 * would break every add-on (and test double) that implements it.
 */
interface ExpiredOptInCounterInterface {

	/**
	 * Number of rows matching RetentionPolicy::EXPIRED_WHERE for the cutoff.
	 *
	 * @param int  $timestamp Cutoff timestamp (see RetentionPolicy::cutoffForSettings()).
	 * @param bool $confirmed Confirmed (true) or unconfirmed (false) opt-ins.
	 */
	public function countOlderThan( int $timestamp, bool $confirmed ): int;
}
