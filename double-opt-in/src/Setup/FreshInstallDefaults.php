<?php
/**
 * Settings that only a brand-new installation starts with.
 *
 * Confirmed opt-ins are the consent proof. A new site therefore starts with
 * automatic deletion of confirmed records switched off (`delete` = 0); the
 * operator sets a retention period on purpose. The code default in
 * CF7DoubleOptIn::injectDefaultSettings() stays at 12 months, because
 * existing sites that never saved the setting run on that default today and
 * must keep their behaviour (decision 2026-12-02,
 * plan/loeschfrist-standard-neuinstallation.md).
 *
 * Called from onUpdate() before it writes anything: OnUpdate.php runs when
 * the plugin file is included, before the activation hook, so at activation
 * time the version option and the opt-in table already exist even on a new
 * site. onUpdate() also reaches every path (single and network activation,
 * new sub-sites, WP-CLI), always in the scope of the current blog.
 *
 * @package Forge12\DoubleOptIn\Setup
 * @since   5.16.0
 */

declare( strict_types=1 );

namespace Forge12\DoubleOptIn\Setup;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FreshInstallDefaults {

	public const OPTION = 'f12-doi-settings';

	/**
	 * Settings stored for a new installation only.
	 *
	 * @return array<string, int>
	 */
	public static function defaults(): array {
		return array(
			'delete' => 0,
		);
	}

	/**
	 * A site is new only when none of the traces of an earlier installation
	 * exist. Any one of them keeps the current behaviour.
	 *
	 * @param mixed $storedVersion    Value of the stored plugin version option
	 *                                (false when it was never written; onUpdate()
	 *                                pins it on every load, uninstall keeps it).
	 * @param bool  $settingsExist    Whether f12-doi-settings exists at all.
	 * @param bool  $optInTableExists Whether the opt-in table already exists.
	 */
	public static function isFreshInstall( $storedVersion, bool $settingsExist, bool $optInTableExists ): bool {
		if ( false !== $storedVersion && null !== $storedVersion && '' !== $storedVersion ) {
			return false;
		}

		return ! $settingsExist && ! $optInTableExists;
	}

	/**
	 * Store the new-installation settings when this is a new installation.
	 *
	 * Never touches an existing option: add_option() writes only when the
	 * option is missing.
	 *
	 * @param mixed $storedVersion    See isFreshInstall().
	 * @param bool  $optInTableExists See isFreshInstall().
	 * @return bool True when the defaults were stored now.
	 */
	public static function apply( $storedVersion, bool $optInTableExists ): bool {
		$settingsExist = null !== get_option( self::OPTION, null );

		if ( ! self::isFreshInstall( $storedVersion, $settingsExist, $optInTableExists ) ) {
			return false;
		}

		return (bool) add_option( self::OPTION, self::defaults() );
	}
}
