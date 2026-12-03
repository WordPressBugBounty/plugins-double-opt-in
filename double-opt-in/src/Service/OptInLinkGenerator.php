<?php
/**
 * OptIn Link Generator Service
 *
 * @package Forge12\DoubleOptIn\Service
 * @since   4.0.0
 */

namespace Forge12\DoubleOptIn\Service;

use Forge12\DoubleOptIn\Container\Container;
use Forge12\DoubleOptIn\Entity\OptIn;
use Forge12\DoubleOptIn\Repository\OptInRepositoryInterface;
use Forge12\DoubleOptIn\Repository\OptOutTokenRepositoryInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class OptInLinkGenerator
 *
 * Generates various links related to OptIn operations.
 *
 * Since 5.16.0 the opt-out link carries the record's own opt-out token, not
 * the confirmation hash (DOI-32). Everything else (confirmation and admin
 * links, [doubleoptinhash]) keeps the hash.
 */
class OptInLinkGenerator {

	/**
	 * Explicit token repository; null means "ask the container lazily".
	 *
	 * @var OptOutTokenRepositoryInterface|null
	 */
	private $tokens;

	/**
	 * Use this repository instead of the container's.
	 *
	 * A setter, not a constructor argument: add-ons construct this class
	 * without arguments, and the container's autowiring cannot resolve an
	 * optional interface parameter (it would throw on an unbound interface).
	 *
	 * @since 5.16.0
	 *
	 * @param OptOutTokenRepositoryInterface $tokens Token repository.
	 *
	 * @return $this
	 */
	public function useTokenRepository( OptOutTokenRepositoryInterface $tokens ): self {
		$this->tokens = $tokens;
		return $this;
	}

	/**
	 * Generate the opt-in confirmation link.
	 *
	 * @param OptIn $optIn     The OptIn entity.
	 * @param array $parameter Optional parameters (page, formUrl).
	 *
	 * @return string The confirmation URL.
	 */
	public function generateOptInLink( OptIn $optIn, array $parameter = array() ): string {
		if ( empty( $optIn->getHash() ) ) {
			return '';
		}

		$pageId = $parameter['page'] ?? -1;

		if ( $pageId > 0 ) {
			$url = get_permalink( $pageId );
		} elseif ( ! empty( $parameter['formUrl'] ) ) {
			$url = $parameter['formUrl'];
		} else {
			$url = home_url();
		}

		return add_query_arg( 'optin', $optIn->getHash(), $url );
	}

	/**
	 * Generate the opt-out link.
	 *
	 * @param OptIn $optIn The OptIn entity.
	 *
	 * @return string The opt-out URL.
	 */
	public function generateOptOutLink( OptIn $optIn ): string {
		$token = $this->optOutTokenFor( $optIn );
		if ( $token === '' ) {
			// No token obtainable (repository without token support, column
			// not created yet): the old hash link, which the resolver still
			// accepts for records up to the cut-over.
			$token = $optIn->getHash();
		}
		if ( $token === '' ) {
			return '';
		}

		$settings = \forge12\contactform7\CF7DoubleOptIn\CF7DoubleOptIn::getInstance()->getSettings();
		$pageId   = $settings['optout_page'] ?? -1;

		if ( $pageId > 0 ) {
			$url = get_permalink( $pageId );
		} else {
			$url = home_url();
		}

		return add_query_arg( 'optout', $token, $url );
	}

	/**
	 * The record's opt-out token; creates it when the row has none yet
	 * (backfill not done). Never log the result.
	 *
	 * @since 5.16.0
	 *
	 * @param OptIn $optIn The OptIn entity.
	 *
	 * @return string The token, or '' when none can be obtained.
	 */
	public function optOutTokenFor( OptIn $optIn ): string {
		$token = $optIn->getOptOutToken();
		if ( $token !== '' || $optIn->getId() <= 0 ) {
			return $token;
		}

		$tokens = $this->tokenRepository();

		return $tokens !== null ? $tokens->ensureOptOutToken( $optIn->getId() ) : '';
	}

	/**
	 * @return OptOutTokenRepositoryInterface|null
	 */
	private function tokenRepository(): ?OptOutTokenRepositoryInterface {
		if ( $this->tokens !== null ) {
			return $this->tokens;
		}

		try {
			$container = Container::getInstance();
			if ( ! $container->has( OptInRepositoryInterface::class ) ) {
				return null;
			}
			$repository = $container->get( OptInRepositoryInterface::class );
		} catch ( \Throwable $e ) {
			return null;
		}

		return $repository instanceof OptOutTokenRepositoryInterface ? $repository : null;
	}

	/**
	 * Generate the admin view link.
	 *
	 * @param OptIn $optIn The OptIn entity.
	 *
	 * @return string The admin view URL.
	 */
	public function generateAdminViewLink( OptIn $optIn ): string {
		if ( empty( $optIn->getHash() ) ) {
			return '';
		}

		return admin_url( 'admin.php?page=f12-cf7-doubleoptin_optin_view&hash=' . $optIn->getHash() );
	}

	/**
	 * Generate the admin delete link with nonce.
	 *
	 * @param OptIn $optIn The OptIn entity.
	 *
	 * @return string The admin delete URL with nonce.
	 */
	public function generateAdminDeleteLink( OptIn $optIn ): string {
		if ( empty( $optIn->getHash() ) ) {
			return '';
		}

		return wp_nonce_url(
			admin_url( 'admin.php?page=f12-cf7-doubleoptin_optins&option=delete&hash=' . $optIn->getHash() ),
			'doi-delete-optin-' . $optIn->getHash()
		);
	}

	/**
	 * Generate the export link.
	 *
	 * @param OptIn $optIn The OptIn entity.
	 *
	 * @return string The export URL.
	 */
	public function generateExportLink( OptIn $optIn ): string {
		if ( empty( $optIn->getHash() ) ) {
			return '';
		}

		return wp_nonce_url(
			admin_url( 'admin.php?page=f12-cf7-doubleoptin_optins&option=export&hash=' . $optIn->getHash() ),
			'doi-export-optin-' . $optIn->getHash()
		);
	}

	/**
	 * Add placeholder values to text.
	 *
	 * Replaces [doubleoptinlink], [doubleoptoutlink] etc. in text.
	 *
	 * @param string $text      The text with placeholders.
	 * @param OptIn  $optIn     The OptIn entity.
	 * @param array  $parameter Optional parameters.
	 *
	 * @return string The text with replaced placeholders.
	 */
	public function replacePlaceholders( string $text, OptIn $optIn, array $parameter = array() ): string {
		$replacements = array(
			'[doubleoptinlink]'   => $this->generateOptInLink( $optIn, $parameter ),
			'[doubleoptinhash]'   => $optIn->getHash(),
			'[doubleoptin_email]' => $optIn->getEmail(),
		);

		$text = str_replace(
			array_keys( $replacements ),
			array_values( $replacements ),
			$text
		);

		// Every spelling of the opt-out link, not only the short one (DOI-6).
		return OptOutPlaceholder::replace( $text, $this->generateOptOutLink( $optIn ) );
	}
}
