<?php
/**
 * Translations for the React admin SPA, per text domain.
 *
 * @package Forge12\DoubleOptIn\Admin
 * @since   5.16.0
 */

declare( strict_types=1 );

namespace Forge12\DoubleOptIn\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds the `wp.i18n.setLocaleData()` calls that run before the admin
 * bundle: one for core's "double-opt-in" domain and one for every add-on
 * that registered its own domain.
 *
 * Why not wp_set_script_translations(): it keys its JSON by the md5 of
 * each source file, which fits neither the single core IIFE nor add-on
 * chunks loaded per import(). Why not get_translations_for_domain():
 * under WP 6.5+ its ->entries is empty even when __() resolves. So the
 * .mo of the current locale is read directly.
 *
 * ## Add-on contract (since 5.16.0)
 *
 * ```php
 * add_filter( 'f12_doi_admin_spa_text_domains', static function ( $domains ) {
 *     $domains['double-opt-in-brevo'] = plugin_dir_path( __FILE__ ) . 'languages';
 *     return $domains;
 * } );
 * ```
 *
 * - Key: the text domain, `^[a-z0-9-]+$`. "double-opt-in" is reserved.
 * - Value: absolute path of the directory holding
 *   `<domain>-<locale>.mo`. It must exist and lie inside WP_PLUGIN_DIR;
 *   anything else is ignored silently.
 * - The add-on's JS keeps calling `__( 'Text', 'double-opt-in-brevo' )`
 *   via the `wp.i18n` global — no JED files, no build step.
 * - Register the filter before `admin_enqueue_scripts` (e.g. in boot()).
 */
final class SpaTranslations {

	public const FILTER      = 'f12_doi_admin_spa_text_domains';
	public const CORE_DOMAIN = 'double-opt-in';

	/**
	 * Reads one .mo file.
	 *
	 * @var callable(string):?array{plural_forms: string, entries: array<int, array{context: string, singular: string, translations: string[]}>}
	 */
	private $moReader;

	/** @var string */
	private $pluginRoot;

	/**
	 * @param string        $pluginRoot Directory every add-on languages
	 *                                  path must lie in (WP_PLUGIN_DIR).
	 * @param callable|null $moReader   Test seam; defaults to WP's MO class.
	 */
	public function __construct( string $pluginRoot, ?callable $moReader = null ) {
		$this->pluginRoot = $pluginRoot;
		$this->moReader   = $moReader ?? array( self::class, 'readMo' );
	}

	/**
	 * Inline scripts for the given locale, core first.
	 *
	 * @param string $coreLanguagesDir Core's own languages directory.
	 *
	 * @return string[]
	 */
	public function scripts( string $locale, string $coreLanguagesDir ): array {
		// English is the source language; a locale is part of a filename.
		if ( $locale === 'en_US' || $locale === 'en' || ! preg_match( '/^[A-Za-z0-9_@-]{2,40}$/', $locale ) ) {
			return array();
		}

		$scripts = array();
		foreach ( $this->domains( $coreLanguagesDir ) as $domain => $dir ) {
			$moFile = rtrim( $dir, '/\\' ) . '/' . $domain . '-' . $locale . '.mo';
			if ( ! is_readable( $moFile ) ) {
				continue;
			}
			$data = $this->localeData( $moFile, $domain, $locale );
			if ( $data === null ) {
				continue;
			}
			$scripts[] = 'wp.i18n.setLocaleData( '
				. self::json( $data ) . ', '
				. self::json( $domain ) . ' );';
		}

		return $scripts;
	}

	/**
	 * Core's domain plus every valid add-on registration.
	 *
	 * @return array<string, string> Domain => languages directory.
	 */
	public function domains( string $coreLanguagesDir ): array {
		$domains = array( self::CORE_DOMAIN => $coreLanguagesDir );

		/**
		 * Text domains whose translations the admin SPA should receive.
		 *
		 * @param array<string, string> $domains Domain => absolute path of
		 *                                       its languages directory.
		 *
		 * @since 5.16.0
		 */
		$registered = function_exists( 'apply_filters' ) ? apply_filters( self::FILTER, array() ) : array();
		if ( ! is_array( $registered ) ) {
			return $domains;
		}

		foreach ( $registered as $domain => $dir ) {
			if ( ! is_string( $domain ) || ! is_string( $dir ) ) {
				continue;
			}
			if ( $domain === self::CORE_DOMAIN || ! preg_match( '/^[a-z0-9-]+$/', $domain ) ) {
				continue;
			}
			$real = $this->insidePluginRoot( $dir );
			if ( $real !== null ) {
				$domains[ $domain ] = $real;
			}
		}

		return $domains;
	}

	/**
	 * JED locale data of one .mo, or null when it holds nothing.
	 *
	 * @return array<string, mixed>|null
	 */
	public function localeData( string $moFile, string $domain, string $locale ): ?array {
		$mo = ( $this->moReader )( $moFile );
		if ( ! is_array( $mo ) || empty( $mo['entries'] ) ) {
			return null;
		}

		$data = array(
			'' => array(
				'domain'       => $domain,
				'lang'         => $locale,
				'plural-forms' => $mo['plural_forms'] !== '' ? $mo['plural_forms'] : 'nplurals=2; plural=(n != 1);',
			),
		);

		foreach ( $mo['entries'] as $entry ) {
			// Jed prefixes context entries with "<context>\4".
			$key          = $entry['context'] !== '' ? $entry['context'] . "\4" . $entry['singular'] : $entry['singular'];
			$data[ $key ] = array_values( $entry['translations'] );
		}

		return $data;
	}

	/**
	 * Default reader: WordPress' POMO MO class.
	 *
	 * @return array{plural_forms: string, entries: array<int, array{context: string, singular: string, translations: string[]}>}|null
	 */
	public static function readMo( string $file ): ?array {
		if ( ! class_exists( '\\MO' ) ) {
			if ( ! defined( 'WPINC' ) || ! is_readable( ABSPATH . WPINC . '/pomo/mo.php' ) ) {
				return null;
			}
			require_once ABSPATH . WPINC . '/pomo/mo.php';
		}

		$mo = new \MO();
		if ( ! $mo->import_from_file( $file ) || empty( $mo->entries ) ) {
			return null;
		}

		$entries = array();
		foreach ( $mo->entries as $entry ) {
			$entries[] = array(
				'context'      => (string) $entry->context,
				'singular'     => (string) $entry->singular,
				'translations' => array_map( 'strval', (array) $entry->translations ),
			);
		}

		return array(
			'plural_forms' => (string) ( $mo->headers['Plural-Forms'] ?? '' ),
			'entries'      => $entries,
		);
	}

	/**
	 * Resolved directory when it exists strictly below the plugin root.
	 */
	private function insidePluginRoot( string $dir ): ?string {
		$root = realpath( $this->pluginRoot );
		$real = realpath( $dir );
		if ( $root === false || $real === false || ! is_dir( $real ) ) {
			return null;
		}

		$root = rtrim( str_replace( '\\', '/', $root ), '/' ) . '/';
		$norm = str_replace( '\\', '/', $real );

		return strpos( $norm . '/', $root ) === 0 && $norm . '/' !== $root ? $real : null;
	}

	/**
	 * JSON safe inside an inline <script>.
	 *
	 * @param mixed $value
	 */
	private static function json( $value ): string {
		$flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE;
		$json  = function_exists( 'wp_json_encode' ) ? wp_json_encode( $value, $flags ) : json_encode( $value, $flags );
		return is_string( $json ) ? $json : '{}';
	}
}
