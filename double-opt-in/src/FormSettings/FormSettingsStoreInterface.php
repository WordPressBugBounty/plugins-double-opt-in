<?php
/**
 * Where the double opt-in settings of a form are kept.
 *
 * Forms of most integrations are posts (CF7, WPForms, Avada, the Elementor
 * page), and their settings live in post meta. An integration whose forms
 * are not posts — Gravity Forms keeps them in its own table — has form ids
 * that collide with post ids, so it must keep the settings somewhere else
 * (DOI-7, plan/gravity-forms-form-id-collision.md).
 *
 * The data is the stored (legacy, snake_case) settings array, the same one
 * `FormSettingsDTO::toArray()` produces and `CF7DoubleOptIn::getParameter()`
 * merges over its defaults.
 *
 * @package Forge12\DoubleOptIn\FormSettings
 * @since   5.16.0
 */

declare( strict_types=1 );

namespace Forge12\DoubleOptIn\FormSettings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface FormSettingsStoreInterface {

	/**
	 * The stored settings of a form, or an empty array when it has none.
	 *
	 * @param int $formId The form id in the integration's own id space.
	 *
	 * @return array<string, mixed>
	 */
	public function read( int $formId ): array;

	/**
	 * Store the settings of a form. Writing the value that is already
	 * stored counts as success.
	 *
	 * @param int                  $formId The form id in the integration's own id space.
	 * @param array<string, mixed> $data   The settings to store.
	 *
	 * @return bool False only when the settings could not be stored.
	 */
	public function write( int $formId, array $data ): bool;

	/**
	 * Remove the settings of a form. Removing nothing counts as success.
	 *
	 * @param int $formId The form id in the integration's own id space.
	 *
	 * @return bool
	 */
	public function delete( int $formId ): bool;
}
