<?php
/**
 * Privacy Integration
 *
 * Integrates with WordPress Privacy Tools (Data Export + Data Erasure).
 *
 * @package Forge12\DoubleOptIn\Service
 * @since   3.2.0
 */

namespace Forge12\DoubleOptIn\Service;

use Forge12\DoubleOptIn\Entity\OptIn;
use Forge12\DoubleOptIn\Files\FileStorage;
use Forge12\DoubleOptIn\Repository\OptInMailStatusRepository;
use Forge12\DoubleOptIn\Repository\OptInRepositoryInterface;
use Forge12\DoubleOptIn\Repository\OptOutTokenRepositoryInterface;
use Forge12\Shared\LoggerInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class PrivacyIntegration
 *
 * Registers the plugin with WordPress Privacy Tools for GDPR compliance.
 */
class PrivacyIntegration {

	private LoggerInterface $logger;
	private OptInRepositoryInterface $repository;

	/**
	 * Delivery status of the confirmation mail (5.8.0). Optional so existing
	 * callers keep working.
	 *
	 * @var OptInMailStatusRepository|null
	 */
	private $mailStatus;

	/**
	 * Deletes the uploads of erased records (5.16.0).
	 *
	 * @var FileStorage
	 */
	private $fileStorage;

	public function __construct( LoggerInterface $logger, OptInRepositoryInterface $repository, ?OptInMailStatusRepository $mailStatus = null, ?FileStorage $fileStorage = null ) {
		$this->logger      = $logger;
		$this->repository  = $repository;
		$this->mailStatus  = $mailStatus;
		$this->fileStorage = $fileStorage ?? new FileStorage( $logger );
	}

	/**
	 * Register privacy hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'registerExporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'registerEraser' ) );

		$this->logger->debug(
			'Privacy integration hooks registered',
			array(
				'plugin' => 'double-opt-in',
			)
		);
	}

	/**
	 * Register the personal data exporter.
	 *
	 * @param array $exporters Existing exporters.
	 *
	 * @return array
	 */
	public function registerExporter( array $exporters ): array {
		$exporters['double-opt-in'] = array(
			'exporter_friendly_name' => __( 'Double Opt-In Records', 'double-opt-in' ),
			'callback'               => array( $this, 'exportPersonalData' ),
		);

		return $exporters;
	}

	/**
	 * Register the personal data eraser.
	 *
	 * @param array $erasers Existing erasers.
	 *
	 * @return array
	 */
	public function registerEraser( array $erasers ): array {
		$erasers['double-opt-in'] = array(
			'eraser_friendly_name' => __( 'Double Opt-In Records', 'double-opt-in' ),
			'callback'             => array( $this, 'erasePersonalData' ),
		);

		return $erasers;
	}

	/**
	 * Export personal data for a given email.
	 *
	 * @param string $email The email address.
	 * @param int    $page  The current page (pagination).
	 *
	 * @return array WordPress privacy export response.
	 */
	public function exportPersonalData( string $email, int $page = 1 ): array {
		$optIns = $this->repository->findByEmail( $email );
		$items  = array();

		$dateFormat = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );

		foreach ( $optIns as $optIn ) {
			$consentText = $optIn->getConsentText();
			$data        = array(
				array(
					'name'  => __( 'Email', 'double-opt-in' ),
					'value' => $optIn->getEmail(),
				),
				array(
					'name'  => __( 'Confirmed', 'double-opt-in' ),
					'value' => $optIn->isConfirmed()
						? __( 'Yes', 'double-opt-in' )
						: __( 'No', 'double-opt-in' ),
				),
				array(
					'name'  => __( 'Consent Text', 'double-opt-in' ),
					'value' => $consentText ? $consentText : __( '(not recorded)', 'double-opt-in' ),
				),
				array(
					'name'  => __( 'Registration Date', 'double-opt-in' ),
					'value' => $optIn->getCreateTime() > 0
						? wp_date( $dateFormat, $optIn->getCreateTime() )
						: '',
				),
				array(
					'name'  => __( 'Confirmation Date', 'double-opt-in' ),
					'value' => $optIn->getUpdateTime() > 0 && $optIn->isConfirmed()
						? wp_date( $dateFormat, $optIn->getUpdateTime() )
						: '',
				),
				array(
					'name'  => __( 'Opt-Out Date', 'double-opt-in' ),
					'value' => $optIn->getOptOutTime() > 0
						? wp_date( $dateFormat, $optIn->getOptOutTime() )
						: '',
				),
				array(
					'name'  => __( 'Registration IP', 'double-opt-in' ),
					'value' => $optIn->getIpRegister(),
				),
				array(
					'name'  => __( 'Confirmation IP', 'double-opt-in' ),
					'value' => $optIn->getIpConfirmation(),
				),
				array(
					'name'  => __( 'Opt-Out IP', 'double-opt-in' ),
					'value' => $optIn->getIpOptOut(),
				),
				array(
					'name'  => __( 'Form ID', 'double-opt-in' ),
					'value' => (string) $optIn->getFormId(),
				),
				// Part of the origin the record proves: form id 7 alone does not
				// say whether it was the CF7 or the Gravity Forms form (DOI-7).
				// Empty for records the 5.16 backfill could not attribute.
				array(
					'name'  => __( 'Integration', 'double-opt-in' ),
					'value' => $optIn->getIntegration(),
				),
			);

			if ( $this->mailStatus !== null ) {
				$mail = $this->mailStatus->find( $optIn->getId() );
				if ( $mail['status'] !== '' ) {
					// Same wording as the opt-in detail page, not the stored key.
					$value = $mail['status'] === 'failed'
						/* translators: %s: date and time of the attempt */
						? sprintf( __( 'Could not be sent (%s)', 'double-opt-in' ), $mail['at'] )
						/* translators: %s: date and time the mail was handed over */
						: sprintf( __( 'Handed to the mail server (%s)', 'double-opt-in' ), $mail['at'] );
					$data[] = array(
						'name'  => __( 'Confirmation mail', 'double-opt-in' ),
						'value' => $value . ( $mail['error'] !== '' ? ' — ' . $mail['error'] : '' ),
					);
				}
			}

			$items[] = array(
				'group_id'    => 'double-opt-in',
				'group_label' => __( 'Double Opt-In Records', 'double-opt-in' ),
				'item_id'     => 'doi-' . $optIn->getId(),
				'data'        => $data,
			);
		}

		$this->logger->info(
			'Personal data exported',
			array(
				'plugin' => 'double-opt-in',
				// No address in the log (rules/gdpr.md).
				'count'  => count( $items ),
			)
		);

		return array(
			'data' => $items,
			'done' => true,
		);
	}

	/**
	 * Erase personal data for a given email.
	 *
	 * Anonymizes PII (email, IP addresses, form content, form HTML, mail body)
	 * while retaining the consent record (timestamps, confirmed status, consent
	 * text, form ID) as proof of consent per GDPR Art. 7.
	 *
	 * @param string $email The email address.
	 * @param int    $page  The current page (pagination).
	 *
	 * @return array WordPress privacy eraser response.
	 */
	public function erasePersonalData( string $email, int $page = 1 ): array {
		$optIns   = $this->repository->findByEmail( $email );
		$retained = 0;
		$messages = array();

		foreach ( $optIns as $optIn ) {
			// Uploads go first: anonymizing empties the column that names
			// them. Deliberately not `f12_doi_optin_pre_delete` — the record
			// is retained, and add-ons treat that hook as a deletion.
			$this->fileStorage->deletePaths( FileStorage::pathsFromColumn( $optIn->getFiles() ) );

			$anonymized = $this->anonymizeOptIn( $optIn );

			try {
				$this->repository->save( $anonymized );
				// The opt-out token is a second key to the record (DOI-32);
				// save() never blanks it, so clear it explicitly.
				if ( $this->repository instanceof OptOutTokenRepositoryInterface ) {
					$this->repository->clearOptOutToken( $optIn->getId() );
				}
				// The mail error text can quote the address.
				if ( $this->mailStatus !== null ) {
					$this->mailStatus->clearError( $optIn->getId() );
				}
				++$retained;
			} catch ( \RuntimeException $e ) {
				$this->logger->error(
					'Failed to anonymize OptIn',
					array(
						'plugin' => 'double-opt-in',
						'id'     => $optIn->getId(),
						'error'  => $e->getMessage(),
					)
				);
			}
		}

		if ( $retained > 0 ) {
			$messages[] = sprintf(
				/* translators: %d: number of anonymized records */
				__( '%d opt-in record(s) anonymized. Consent proof retained per GDPR Art. 7.', 'double-opt-in' ),
				$retained
			);
		}

		$this->logger->info(
			'Personal data anonymized',
			array(
				'plugin'   => 'double-opt-in',
				// No address in the log (rules/gdpr.md).
				'retained' => $retained,
			)
		);

		return array(
			'items_removed'  => 0,
			'items_retained' => $retained,
			'messages'       => $messages,
			'done'           => true,
		);
	}

	/**
	 * Anonymize PII fields on an OptIn entity.
	 *
	 * Clears: email, IP addresses, form content, form HTML, mail body, opt-out token.
	 * Retains: ID, form ID, hash, timestamps, confirmed status, consent text, category.
	 *
	 * @param OptIn $optIn The original OptIn entity.
	 *
	 * @return OptIn The anonymized entity.
	 */
	private function anonymizeOptIn( OptIn $optIn ): OptIn {
		return $optIn
			->withEmail( 'anonymized-' . $optIn->getId() . '@deleted.invalid' )
			->withIpRegister( '0.0.0.0' )
			->withIpConfirmation( '0.0.0.0' )
			->withIpOptOut( '0.0.0.0' )
			->withContent( '' )
			->withForm( '' )
			->withMailOptIn( '' )
			->withFiles( '' )
			->withOptOutToken( '' );
	}
}
