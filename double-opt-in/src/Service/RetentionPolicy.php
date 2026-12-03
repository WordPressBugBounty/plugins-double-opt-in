<?php
/**
 * Retention policy: cutoff for the automatic opt-in cleanup.
 *
 * @package Forge12\DoubleOptIn\Service
 * @since   5.16.0
 */

declare( strict_types=1 );

namespace Forge12\DoubleOptIn\Service;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The single place that turns the retention settings (`delete`,
 * `delete_period`, `delete_unconfirmed`, `delete_unconfirmed_period`)
 * into a cutoff, and that names the row condition the cleanup applies.
 *
 * Used by the daily cleanup (CleanUp) and by the read-only preview in the
 * settings screen, so the number shown to the admin is computed exactly
 * like the rows the next run deletes.
 */
final class RetentionPolicy {

	/**
	 * Periods the cleanup accepts; anything else aborts the run.
	 */
	public const PERIODS = array( 'days', 'weeks', 'months', 'years' );

	/**
	 * Row condition of the cleanup. Placeholders: cutoff datetime (%s),
	 * confirmation status (%d, 1 = confirmed, 0 = unconfirmed).
	 */
	public const EXPIRED_WHERE = 'createtime < %s AND doubleoptin = %d';

	/**
	 * Configured amount for confirmed or unconfirmed opt-ins (0 = disabled).
	 *
	 * @param array<string, mixed> $settings  Plugin settings.
	 * @param bool                 $confirmed Confirmed (true) or unconfirmed (false) opt-ins.
	 */
	public static function amount( array $settings, bool $confirmed ): int {
		$key = $confirmed ? 'delete' : 'delete_unconfirmed';

		return isset( $settings[ $key ] ) ? (int) $settings[ $key ] : 0;
	}

	/**
	 * Configured period for confirmed or unconfirmed opt-ins.
	 *
	 * The confirmed period is trimmed, the unconfirmed one is not — that is
	 * how CleanUp read the two settings before this class existed, and the
	 * extraction does not change it.
	 *
	 * @param array<string, mixed> $settings  Plugin settings.
	 * @param bool                 $confirmed Confirmed (true) or unconfirmed (false) opt-ins.
	 */
	public static function period( array $settings, bool $confirmed ): string {
		if ( $confirmed ) {
			return isset( $settings['delete_period'] ) ? trim( (string) $settings['delete_period'] ) : '';
		}

		return isset( $settings['delete_unconfirmed_period'] ) ? (string) $settings['delete_unconfirmed_period'] : '';
	}

	/**
	 * Whether the period is one the cleanup accepts.
	 *
	 * @param string $period Period name.
	 */
	public static function isValidPeriod( string $period ): bool {
		return in_array( $period, self::PERIODS, true );
	}

	/**
	 * Cutoff timestamp: rows created before it are due for deletion.
	 *
	 * No native return type: `int|false` is a PHP 8.0 union type.
	 *
	 * @param int      $amount Amount of periods.
	 * @param string   $period One of self::PERIODS.
	 * @param int|null $now    Reference time; null = now.
	 *
	 * @return int|false
	 */
	public static function cutoffTimestamp( int $amount, string $period, ?int $now = null ) {
		$relative = sprintf( '-%d %s', $amount, $period );

		return null === $now ? strtotime( $relative ) : strtotime( $relative, $now );
	}

	/**
	 * Cutoff for the scheduled run, or null when that run deletes nothing
	 * for this status (disabled, invalid period, uncomputable date).
	 *
	 * Mirrors the guards of CleanUp::removeConfirmedOptins() and
	 * CleanUp::removeUnconfirmedOptins() without force mode.
	 *
	 * @param array<string, mixed> $settings  Plugin settings.
	 * @param bool                 $confirmed Confirmed (true) or unconfirmed (false) opt-ins.
	 * @param int|null             $now       Reference time; null = now.
	 */
	public static function cutoffForSettings( array $settings, bool $confirmed, ?int $now = null ): ?int {
		$amount = self::amount( $settings, $confirmed );
		if ( $amount <= 0 ) {
			return null;
		}

		$period = self::period( $settings, $confirmed );
		if ( ! self::isValidPeriod( $period ) ) {
			return null;
		}

		$timestamp = self::cutoffTimestamp( $amount, $period, $now );

		return false === $timestamp ? null : $timestamp;
	}

	/**
	 * Cutoff as the datetime string the row condition compares against.
	 *
	 * @param int $timestamp Cutoff timestamp.
	 */
	public static function cutoffDateTime( int $timestamp ): string {
		return gmdate( 'Y-m-d H:i:s', $timestamp );
	}
}
