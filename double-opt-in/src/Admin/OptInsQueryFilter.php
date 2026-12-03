<?php
/**
 * Extension point for the admin opt-in list query.
 *
 * @package Forge12\DoubleOptIn\Admin
 */

declare( strict_types=1 );

namespace Forge12\DoubleOptIn\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs `f12_doi_rest_optins_query` and keeps only what is safe to prepare.
 *
 * Contract for add-ons (since 5.16.0):
 *
 *     add_filter( 'f12_doi_rest_optins_query', function ( array $where, array $params, WP_REST_Request $request ) {
 *         $where[]  = 'cf_form_id = %d';
 *         $params[] = 12;
 *         return array( 'where' => $where, 'params' => $params );
 *     }, 10, 3 );
 *
 * - `$where` is the list of SQL conditions the Core built (joined with AND),
 *   `$params` the values for their placeholders, in order.
 * - The filter may only append. Core conditions and values must come back
 *   unchanged and first, so a filter can narrow the list but never widen it.
 * - Appended conditions carry values only as `%s`/`%d`/`%f` placeholders;
 *   quotes, `;` and SQL comments are refused. The Core runs `prepare()`.
 * - The placeholders of the appended conditions must match the appended values.
 * - Each appended condition is put in brackets and must have balanced
 *   brackets itself, so `a OR 1 = 1` can never widen the Core's conditions.
 *
 * Anything else (wrong shape, non-scalar value, mismatch) discards the
 * whole filter result and the list is queried as without the filter.
 */
final class OptInsQueryFilter {

	public const HOOK = 'f12_doi_rest_optins_query';

	/**
	 * @param string[]          $where   Core conditions.
	 * @param array<int, mixed> $params  Values for the Core conditions.
	 * @param \WP_REST_Request  $request Current request.
	 * @return array{0: string[], 1: array<int, mixed>} Where and params to prepare.
	 */
	public static function apply( array $where, array $params, \WP_REST_Request $request ): array {
		$result = apply_filters( 'f12_doi_rest_optins_query', $where, $params, $request );

		$accepted = self::validate( $where, $params, $result );
		if ( null === $accepted ) {
			return array( $where, $params );
		}

		return $accepted;
	}

	/**
	 * @param string[]          $where  Core conditions.
	 * @param array<int, mixed> $params Core values.
	 * @param mixed             $result Filter return value.
	 * @return array{0: string[], 1: array<int, mixed>}|null Null when the result is refused.
	 */
	public static function validate( array $where, array $params, $result ): ?array {
		if ( ! is_array( $result ) || ! isset( $result['where'], $result['params'] )
			|| ! is_array( $result['where'] ) || ! is_array( $result['params'] ) ) {
			return null;
		}

		$newWhere  = array_values( $result['where'] );
		$newParams = array_values( $result['params'] );
		$coreWhere = array_values( $where );
		$coreParam = array_values( $params );

		// Append-only: the Core part must come back unchanged.
		if ( count( $newWhere ) < count( $coreWhere ) || count( $newParams ) < count( $coreParam )
			|| array_slice( $newWhere, 0, count( $coreWhere ) ) !== $coreWhere
			|| array_slice( $newParams, 0, count( $coreParam ) ) !== $coreParam ) {
			return null;
		}

		$addedWhere  = array_slice( $newWhere, count( $coreWhere ) );
		$addedParams = array_slice( $newParams, count( $coreParam ) );

		$placeholders = 0;
		foreach ( $addedWhere as $fragment ) {
			if ( ! is_string( $fragment ) || '' === trim( $fragment ) ) {
				return null;
			}
			// Values belong in placeholders, not in the SQL text. The one
			// literal allowed is the empty string after "= ", which
			// SubscriptionGroup::toSqlCondition() emits for records without
			// an integration; it carries no value that could be injected.
			$checked = preg_replace( "/= ''(?=[\\s)]|$)/", '= _empty_', $fragment );
			if ( preg_match( '/[\'"`;\\\\#]|--|\/\*/', (string) $checked ) ) {
				return null;
			}
			// A fragment is appended in brackets, so it can only narrow the
			// list; unbalanced brackets could escape them ("1=1) OR (1=1").
			if ( ! self::bracketsBalanced( $fragment ) ) {
				return null;
			}
			$placeholders += self::countPlaceholders( $fragment );
			if ( $placeholders < 0 ) {
				return null;
			}
		}

		foreach ( $addedParams as $value ) {
			if ( ! is_int( $value ) && ! is_float( $value ) && ! is_string( $value ) ) {
				return null;
			}
		}

		if ( count( $addedParams ) !== $placeholders ) {
			return null;
		}

		$wrapped = array_map(
			static function ( string $fragment ): string {
				return '(' . $fragment . ')';
			},
			$addedWhere
		);

		return array( array_merge( $coreWhere, $wrapped ), $newParams );
	}

	/**
	 * Whether every closing bracket has an opening one before it and all are closed.
	 */
	private static function bracketsBalanced( string $fragment ): bool {
		$depth  = 0;
		$length = strlen( $fragment );
		for ( $i = 0; $i < $length; $i++ ) {
			if ( '(' === $fragment[ $i ] ) {
				++$depth;
			} elseif ( ')' === $fragment[ $i ] ) {
				--$depth;
				if ( $depth < 0 ) {
					return false;
				}
			}
		}

		return 0 === $depth;
	}

	/**
	 * Counts `%s`, `%d`, `%f` (also `%F`). Returns -1 for any other `%`
	 * sequence, which `prepare()` would not treat as a placeholder; `%%`
	 * is a literal percent sign.
	 */
	private static function countPlaceholders( string $fragment ): int {
		$stripped = str_replace( '%%', '', $fragment );
		$all      = substr_count( $stripped, '%' );
		$valid    = preg_match_all( '/%[sdfF]/', $stripped );

		return ( false === $valid || $valid !== $all ) ? -1 : $valid;
	}
}
