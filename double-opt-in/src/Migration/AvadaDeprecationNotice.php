<?php
/**
 * Avada Pro hint
 *
 * A plain, dismissible admin notice for sites that run Avada but do not
 * load the Avada addon: the Avada integration is part of Double Opt-In Pro.
 * The notice links to the Pro product page and does nothing else — no
 * licence-key field, no download, no request to a Forge12 server.
 *
 * Until Core 5.x this class also ran a claim flow for free "grandfather"
 * licences through a REST claim route. Since DOI-31 (2026-11-30) no new
 * grandfather licences are issued, and the route, the claim button and the
 * licence-server client are gone.
 *
 * Licences claimed before that stay valid: their key lives in the option
 * {@see self::OPTION_GRANDFATHER_LICENSE} and is read by addon-avada's
 * licence provider. Core only reads it to stay silent on such a site —
 * it never writes or deletes it, and neither do Uninstall or a migration.
 *
 * @package Forge12\DoubleOptIn\Migration
 * @since   4.99.0
 */

declare( strict_types=1 );

namespace Forge12\DoubleOptIn\Migration;

use Forge12\DoubleOptIn\Addon\AddonRegistry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class AvadaDeprecationNotice {

	/**
	 * Option holding a grandfather licence key claimed before 2026-10-01.
	 * Read-only for Core — see the class doc.
	 */
	public const OPTION_GRANDFATHER_LICENSE = 'f12_doi_avada_grandfather_license';

	/** Option recording that an admin dismissed the notice. */
	public const OPTION_DISMISSED = 'f12_doi_avada_deprecation_dismissed';

	/** Addon id addon-avada registers in the AddonRegistry. */
	private const ADDON_ID = 'avada';

	private const NONCE_ACTION = 'f12-doi-avada-dismiss';

	public static function register(): void {
		add_action( 'admin_notices', array( self::class, 'renderNotice' ) );
		add_action( 'wp_ajax_f12_doi_avada_dismiss', array( self::class, 'handleDismiss' ) );
	}

	/**
	 * Decide whether the notice should appear on this request.
	 */
	public static function shouldRender(): bool {
		return self::shouldRenderFor( self::isAvadaActive(), self::isAddonLoaded() );
	}

	/**
	 * Decision with the environment passed in (test seam).
	 *
	 * @param bool $avadaActive  Avada / Fusion Forms is running.
	 * @param bool $addonLoaded  addon-avada is loaded and available.
	 */
	public static function shouldRenderFor( bool $avadaActive, bool $addonLoaded ): bool {
		if ( ! $avadaActive || $addonLoaded ) {
			return false;
		}

		// A site with a grandfather licence needs the addon, not Pro.
		$stored = get_option( self::OPTION_GRANDFATHER_LICENSE, '' );
		if ( $stored !== '' && $stored !== false && $stored !== null ) {
			return false;
		}

		if ( get_option( self::OPTION_DISMISSED, false ) ) {
			return false;
		}

		return current_user_can( 'manage_options' );
	}

	public static function renderNotice(): void {
		if ( ! self::shouldRender() ) {
			return;
		}

		?>
		<div class="notice notice-info is-dismissible"
			id="f12-doi-avada-notice"
			data-nonce="<?php echo esc_attr( wp_create_nonce( self::NONCE_ACTION ) ); ?>">
			<p>
				<?php esc_html_e( 'The Avada integration is included in Double Opt-In Pro.', 'double-opt-in' ); ?>
				<a href="<?php echo esc_url( self::productUrl() ); ?>" target="_blank" rel="noopener">
					<?php esc_html_e( 'Learn more', 'double-opt-in' ); ?>
				</a>
			</p>
		</div>
		<script>
		(function () {
			const notice = document.getElementById('f12-doi-avada-notice');
			if (!notice) {
				return;
			}
			notice.addEventListener('click', function (event) {
				if (!event.target.closest || !event.target.closest('.notice-dismiss')) {
					return;
				}
				const body = new URLSearchParams();
				body.set('action', 'f12_doi_avada_dismiss');
				body.set('_wpnonce', notice.getAttribute('data-nonce'));
				fetch(<?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, { method: 'POST', body: body, credentials: 'same-origin' });
			});
		})();
		</script>
		<?php
	}

	public static function handleDismiss(): void {
		check_ajax_referer( self::NONCE_ACTION );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( '', 403 );
		}
		update_option( self::OPTION_DISMISSED, true );
		wp_send_json_success();
	}

	public static function isAvadaActive(): bool {
		// Same symbols addon-avada checks (AvadaAddon::isFusionAvailable()):
		// `Fusion_Forms` / `fusion_builder_init` do not exist in current
		// Fusion Builder, so the hint never showed.
		return class_exists( 'Fusion_Form_Builder' )
			|| function_exists( 'fusion_builder_map' )
			|| defined( 'FUSION_BUILDER_VERSION' );
	}

	/**
	 * Whether addon-avada is loaded and available (installed and licensed).
	 */
	private static function isAddonLoaded(): bool {
		if ( ! class_exists( AddonRegistry::class ) ) {
			return false;
		}

		return array_key_exists( self::ADDON_ID, AddonRegistry::getInstance()->available() );
	}

	/**
	 * Pro product page with the same tracking arguments as every other entry point.
	 */
	private static function productUrl(): string {
		$fn = '\\forge12\\contactform7\\CF7DoubleOptIn\\get_product_url';

		return function_exists( $fn )
			? (string) $fn( 'avada-notice' )
			: 'https://www.forge12.com/shop/contact-form-7-double-opt-in';
	}
}
