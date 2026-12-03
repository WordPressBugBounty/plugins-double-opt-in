<?php
/**
 * A subscription group: several forms presented as one subscription.
 *
 * @package Forge12\DoubleOptIn\Subscription
 * @since   5.12.0
 */

declare( strict_types=1 );

namespace Forge12\DoubleOptIn\Subscription;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Immutable value object. A group only changes how records are presented
 * and selected; the opt-in records themselves are never merged.
 *
 * A member names a form (`form_id`) and optionally one instance of it
 * (`form_ref`, e.g. an Elementor widget id). Without a reference the member
 * covers every record of that form, including records stored before
 * `form_ref` existed.
 *
 * Since 5.16.0 a member can also name its integration (`integration`, e.g.
 * `gravityforms`): Gravity Forms form 7 is not the CF7 form with post id 7
 * (DOI-7). The integration is compared only when both the member and the
 * record name one; a member or record without one matches by id, as before.
 */
final class SubscriptionGroup {

	/** @var string */
	private $key;

	/** @var string */
	private $label;

	/** @var array<int, array{form_id:int, form_ref:string, integration:string}> */
	private $members;

	/** @var bool */
	private $mergeInFrontend;

	/** @var bool */
	private $showDetails;

	/** @var array<string, mixed> */
	private $sharedConfig;

	/**
	 * @param string             $key             Stable identifier.
	 * @param string             $label           Name shown to visitors and admins.
	 * @param array<int, mixed>  $members         Members, each with `form_id` and optional `form_ref`.
	 * @param bool               $mergeInFrontend One row per address in the consent center.
	 * @param bool               $showDetails     Let visitors expand the single sign-ups.
	 * @param array<string, mixed> $sharedConfig  Double opt-in settings the members share, in the stored
	 *                                            (legacy) key format. Empty when the group shares none.
	 */
	public function __construct( string $key, string $label, array $members, bool $mergeInFrontend, bool $showDetails, array $sharedConfig = array() ) {
		$this->key             = $key;
		$this->label           = $label;
		$this->members         = self::normaliseMembers( $members );
		$this->mergeInFrontend = $mergeInFrontend;
		$this->showDetails     = $showDetails;
		$this->sharedConfig    = $sharedConfig;
	}

	/**
	 * Settings every member form takes from the group, see
	 * {@see \Forge12\DoubleOptIn\FormSettings\FormConfigInheritance}.
	 *
	 * @since 5.14.0
	 *
	 * @return array<string, mixed>
	 */
	public function getSharedConfig(): array {
		return $this->sharedConfig;
	}

	public function getKey(): string {
		return $this->key;
	}

	public function getLabel(): string {
		return $this->label;
	}

	/**
	 * @return array<int, array{form_id:int, form_ref:string, integration:string}>
	 *         `integration` since 5.16.0; empty for members stored before.
	 */
	public function getMembers(): array {
		return $this->members;
	}

	public function mergesInFrontend(): bool {
		return $this->mergeInFrontend;
	}

	public function showsDetails(): bool {
		return $this->showDetails;
	}

	/**
	 * Whether a record belongs to this group.
	 *
	 * @param int    $formId      The record's form id.
	 * @param string $formRef     The record's form instance reference, if any.
	 * @param string $integration The record's integration (since 5.16.0), if known.
	 *                            Compared only when the member names one too.
	 */
	public function matches( int $formId, string $formRef = '', string $integration = '' ): bool {
		$integration = self::cleanIntegration( $integration );

		foreach ( $this->members as $member ) {
			if ( $member['form_id'] !== $formId ) {
				continue;
			}
			if ( '' !== $member['integration'] && '' !== $integration && $member['integration'] !== $integration ) {
				continue;
			}
			if ( $member['form_ref'] === '' || $member['form_ref'] === $formRef ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * A WHERE fragment selecting this group's records, with `%d` / `%s`
	 * placeholders for `$wpdb->prepare()`.
	 *
	 * A member that names an integration (since 5.16.0) selects records of
	 * that integration plus records that name none (stored before the
	 * column existed and not attributable by the backfill).
	 *
	 * @param string $alias Optional table alias including the dot, e.g. `o.`.
	 *
	 * @return array{0:string, 1:array<int, int|string>} Fragment and its parameters.
	 */
	public function toSqlCondition( string $alias = '' ): array {
		if ( array() === $this->members ) {
			return array( '1 = 0', array() );
		}

		$parts  = array();
		$params = array();
		foreach ( $this->members as $member ) {
			$conditions = array( $alias . 'cf_form_id = %d' );
			$params[]   = $member['form_id'];

			if ( $member['form_ref'] !== '' ) {
				$conditions[] = $alias . 'form_ref = %s';
				$params[]     = $member['form_ref'];
			}

			if ( $member['integration'] !== '' ) {
				$conditions[] = '(' . $alias . 'integration = %s OR ' . $alias . "integration = '')";
				$params[]     = $member['integration'];
			}

			$parts[] = 1 === count( $conditions )
				? $conditions[0]
				: '(' . implode( ' AND ', $conditions ) . ')';
		}

		return array( '(' . implode( ' OR ', $parts ) . ')', $params );
	}

	/**
	 * An integration identifier as stored in the opt-in table
	 * (`sanitize_key()`, at most 32 characters like the column).
	 *
	 * @param string $integration Raw identifier.
	 */
	private static function cleanIntegration( string $integration ): string {
		return substr( sanitize_key( $integration ), 0, 32 );
	}

	/**
	 * @param array<int, mixed> $members Raw members.
	 *
	 * @return array<int, array{form_id:int, form_ref:string, integration:string}>
	 */
	private static function normaliseMembers( array $members ): array {
		$clean = array();
		foreach ( $members as $member ) {
			if ( ! is_array( $member ) ) {
				continue;
			}
			$formId = (int) ( $member['form_id'] ?? 0 );
			if ( $formId <= 0 ) {
				continue;
			}
			$clean[] = array(
				'form_id'     => $formId,
				'form_ref'    => (string) ( $member['form_ref'] ?? '' ),
				'integration' => self::cleanIntegration( is_string( $member['integration'] ?? null ) ? $member['integration'] : '' ),
			);
		}

		return $clean;
	}
}
