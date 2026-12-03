<?php
/**
 * Optional for form integrations: keep the form settings in an own store.
 *
 * Only for integrations whose forms are not posts. Their form ids live in a
 * different id space and collide with post ids, so the default post-meta
 * store would put their settings on a foreign post (DOI-7). Integrations
 * without this interface keep using post meta, exactly as before.
 *
 * Implemented on the integration class an add-on registers with the
 * FormIntegrationRegistry; the core finds the store by the integration's
 * identifier. Add-ons that must run on older cores gate the implementation
 * with `interface_exists()`.
 *
 * @package Forge12\DoubleOptIn\Integration
 * @since   5.16.0
 */

declare( strict_types=1 );

namespace Forge12\DoubleOptIn\Integration;

use Forge12\DoubleOptIn\FormSettings\FormSettingsStoreInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface ProvidesFormSettingsStoreInterface {

	/**
	 * The store that holds the double opt-in settings of this integration's forms.
	 *
	 * @return FormSettingsStoreInterface
	 */
	public function getFormSettingsStore(): FormSettingsStoreInterface;
}
