<?php
/**
 * Keeps request-supplied page addresses on the own site.
 *
 * @package Forge12\DoubleOptIn\Service
 * @since   5.15.0
 */

declare( strict_types=1 );

namespace Forge12\DoubleOptIn\Service;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The address of the page a form was submitted on comes from the request
 * (CF7: the Referer header; CF7 itself only checks that it starts with
 * home_url(), which `https://example.com.evil.example/` passes). It ends up
 * in `[doubleoptin_form_url]` and, without a confirmation page, in the
 * confirmation link (DOI-35). Only absolute http(s) addresses on a host of
 * the own site (home_url(), site_url()) are kept; anything else falls back
 * to the permalink of the page the form sits on.
 */
final class SameSiteUrl {

	/**
	 * The address when it points to the own site, otherwise ''.
	 *
	 * @param mixed $url Address from the request.
	 */
	public static function filter( $url ): string {
		if ( ! is_string( $url ) || $url === '' || strpos( $url, '\\' ) !== false ) {
			return '';
		}

		$url = esc_url_raw( trim( $url ) );
		if ( $url === '' ) {
			return '';
		}

		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || empty( $parts['scheme'] ) ) {
			return '';
		}
		if ( ! in_array( strtolower( (string) $parts['scheme'] ), array( 'http', 'https' ), true ) ) {
			return '';
		}
		// A page address never carries user info; `own@evil` and `evil@own`
		// are read differently by different parsers.
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return '';
		}

		$host = strtolower( (string) $parts['host'] );

		return in_array( $host, self::allowedHosts(), true ) ? $url : '';
	}

	/**
	 * The address when it points to the own site, otherwise the permalink
	 * of the page the form sits on ('' without one).
	 *
	 * @param mixed $url    Address from the request.
	 * @param int   $postId Page the form was embedded in.
	 */
	public static function orPermalink( $url, int $postId ): string {
		$own = self::filter( $url );
		if ( $own !== '' ) {
			return $own;
		}
		if ( $postId <= 0 ) {
			return '';
		}

		$permalink = get_permalink( $postId );

		return is_string( $permalink ) ? $permalink : '';
	}

	/**
	 * @return string[] Lower-case host names of the own site.
	 */
	private static function allowedHosts(): array {
		$home  = wp_parse_url( home_url(), PHP_URL_HOST );
		$hosts = array( is_string( $home ) ? $home : '' );
		if ( function_exists( 'site_url' ) ) {
			$site    = wp_parse_url( site_url(), PHP_URL_HOST );
			$hosts[] = is_string( $site ) ? $site : '';
		}

		return array_values(
			array_filter(
				array_map(
					static function ( $host ): string {
						return is_string( $host ) ? strtolower( $host ) : '';
					},
					$hosts
				)
			)
		);
	}
}
