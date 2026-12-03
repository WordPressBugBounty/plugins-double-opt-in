<?php
/**
 * Health Service Provider
 *
 * @package Forge12\DoubleOptIn\Providers
 * @since   5.3.0
 */

namespace Forge12\DoubleOptIn\Providers;

use Forge12\DoubleOptIn\Container\BootableProviderInterface;
use Forge12\DoubleOptIn\Container\Container;
use Forge12\DoubleOptIn\Health\DatabaseTableHealthCheck;
use Forge12\DoubleOptIn\Health\HealthCheckRegistry;
use Forge12\DoubleOptIn\Health\HealthRepairController;
use Forge12\DoubleOptIn\Health\LegacyMonolithCheck;
use Forge12\DoubleOptIn\Health\LegacyOptOutLinksHealthCheck;
use Forge12\DoubleOptIn\Repository\OptInRepository;
use Forge12\DoubleOptIn\Repository\OptInRepositoryInterface;
use Forge12\DoubleOptIn\Service\OptOutTokenResolver;
use Forge12\DoubleOptIn\Health\SiteHealthIntegration;
use Forge12\DoubleOptIn\Health\StaleConsentFieldCheck;
use Forge12\DoubleOptIn\Health\StaleProMarkersCheck;
use Forge12\DoubleOptIn\Health\AddonCompatibilityCheck;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class HealthServiceProvider
 *
 * Wires the health-check registry and its Site Health surfaces.
 *
 * Registration of *addon* checks happens through the
 * `f12_doi_health_checks` filter, which the registry applies lazily on
 * first read — so this provider does not need to run after addon boot,
 * and addons do not need a Core new enough to know about this API.
 *
 * Only the Core's own tables are registered here. They are the three
 * that `OnActivation.php` creates; if one of them is missing the plugin
 * is broken in a way that has, historically, only shown up as a silent
 * failure much later.
 */
class HealthServiceProvider implements BootableProviderInterface {

	/**
	 * {@inheritdoc}
	 */
	public function register( Container $container ): void {
		$container->singleton(
			HealthCheckRegistry::class,
			function () {
				return new HealthCheckRegistry();
			}
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function boot( Container $container ): void {
		$registry = $container->get( HealthCheckRegistry::class );

		// The table checks carry translated labels. boot() runs on
		// plugins_loaded; translating there triggers WordPress' "translation
		// loading … triggered too early" notice, which WordPress 7.2 raises
		// on every site and which, displayed, breaks the login (DOI-43).
		// Same pattern as FollowUpServiceProvider.
		add_action(
			'init',
			static function () use ( $registry ) {
				$optInsUrl = admin_url( 'admin.php?page=f12-doi-admin' );
				$tables    = array(
					'f12_doi_table_optin'      => array( 'f12_cf7_doubleoptin', __( 'Opt-in records', 'double-opt-in' ) ),
					'f12_doi_table_categories' => array( 'f12_cf7_doubleoptin_categories', __( 'Opt-in categories', 'double-opt-in' ) ),
					'f12_doi_table_audit_log'  => array( 'f12_cf7_doubleoptin_audit_log', __( 'Consent audit log', 'double-opt-in' ) ),
				);

				foreach ( $tables as $id => $table ) {
					$registry->register(
						new DatabaseTableHealthCheck(
							$id,
							'core',
							$table[0],
							$table[1],
							__( 'Open Double Opt-In', 'double-opt-in' ),
							$optInsUrl
						)
					);
				}
			},
			5
		);

		// Not a table check: this one asks whether the forms' consent
		// settings still match the forms. A stale acceptance field does
		// not break anything visibly — it quietly turns every opt-in of
		// that form into consent evidence nobody ever confirmed.
		$registry->register( new StaleConsentFieldCheck() );

		// The two checks around the Pro 3.x -> 4.x upgrade. They live in
		// free Core on purpose: both describe a site where Pro is broken
		// or absent, so a check shipped inside bundle-pro would be the one
		// thing not loaded when it is needed.
		$registry->register( new LegacyMonolithCheck() );
		$registry->register( new StaleProMarkersCheck() );

		// Add-ons that predate the 5.8 move of editing code out of Core.
		$registry->register( new AddonCompatibilityCheck() );

		// Old opt-out links (DOI-32). Through the filter, so the registry
		// builds it lazily; the check translates only in getLabel()/run(),
		// which the registry calls after init, never in its constructor.
		add_filter(
			'f12_doi_health_checks',
			static function ( $checks ) use ( $container ) {
				$checks = is_array( $checks ) ? $checks : array();
				if ( ! $container->has( OptInRepositoryInterface::class ) ) {
					return $checks;
				}
				$repository = $container->get( OptInRepositoryInterface::class );
				if ( $repository instanceof OptInRepository ) {
					$checks[] = new LegacyOptOutLinksHealthCheck(
						$container->get( OptOutTokenResolver::class ),
						array( $repository, 'countUpToId' )
					);
				}
				return $checks;
			}
		);

		( new HealthRepairController() )->register();

		( new SiteHealthIntegration( $registry ) )->register();
	}
}
