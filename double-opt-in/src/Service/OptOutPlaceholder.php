<?php
/**
 * The spellings of the opt-out link placeholder, in one place.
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
 * Class OptOutPlaceholder
 *
 * Two spellings of the opt-out link are documented and in use:
 * `[doubleoptoutlink]` (editor block, help pages, form placeholder list)
 * and `[doubleoptin_optout_url]` (opt-out mail hint, opt-out guide, the
 * editor's opt-out preset). Every mail path replaces both through this
 * class, so a body written for one mail works in every other one
 * (ticket DOI-6: the second spelling reached recipients as text).
 */
final class OptOutPlaceholder {

	/**
	 * Every accepted spelling, exact match only.
	 *
	 * @var string[]
	 */
	public const TAGS = array( '[doubleoptoutlink]', '[doubleoptin_optout_url]' );

	/**
	 * Replace every spelling of the opt-out placeholder with the URL.
	 *
	 * @param string $text Mail body or subject.
	 * @param string $url  The opt-out URL (or a dummy for test mails).
	 *
	 * @return string
	 */
	public static function replace( string $text, string $url ): string {
		return str_replace( self::TAGS, $url, $text );
	}
}
