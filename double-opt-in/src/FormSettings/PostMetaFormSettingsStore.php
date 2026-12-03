<?php
/**
 * The default settings store: post meta of the form's post.
 *
 * @package Forge12\DoubleOptIn\FormSettings
 * @since   5.16.0
 */

declare( strict_types=1 );

namespace Forge12\DoubleOptIn\FormSettings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keeps the settings under the post meta key `f12-cf7-doubleoptin`, as every
 * version before 5.16 did. Used for every integration whose forms are posts
 * and for every integration that does not provide a store of its own.
 */
final class PostMetaFormSettingsStore implements FormSettingsStoreInterface {

	/**
	 * {@inheritdoc}
	 */
	public function read( int $formId ): array {
		if ( $formId <= 0 ) {
			return array();
		}

		$data = get_post_meta( $formId, FormSettingsService::META_KEY, true );

		return is_array( $data ) ? $data : array();
	}

	/**
	 * {@inheritdoc}
	 */
	public function write( int $formId, array $data ): bool {
		if ( $formId <= 0 ) {
			return false;
		}

		$result = update_post_meta( $formId, FormSettingsService::META_KEY, $data );
		if ( false !== $result ) {
			return true;
		}

		// update_post_meta() also answers false when the value is unchanged,
		// which is not an error. Compare loosely: the stored copy went through
		// serialisation and back.
		$saved = get_post_meta( $formId, FormSettingsService::META_KEY, true );

		return $saved == $data; // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual
	}

	/**
	 * {@inheritdoc}
	 */
	public function delete( int $formId ): bool {
		if ( $formId <= 0 ) {
			return true;
		}

		delete_post_meta( $formId, FormSettingsService::META_KEY );

		return true;
	}
}
