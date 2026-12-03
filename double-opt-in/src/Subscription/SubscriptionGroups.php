<?php
/**
 * Entry point for consumers that need subscription groups.
 *
 * @package Forge12\DoubleOptIn\Subscription
 * @since   5.12.0
 */

declare( strict_types=1 );

namespace Forge12\DoubleOptIn\Subscription;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class SubscriptionGroups {

	/**
	 * The active resolver. An add-on supplies its own through the
	 * `f12_doi_subscription_group_resolver` filter; anything that is not a
	 * resolver is ignored so a faulty add-on cannot break a consumer.
	 */
	public static function resolver(): SubscriptionGroupResolverInterface {
		$resolver = apply_filters( 'f12_doi_subscription_group_resolver', new NullSubscriptionGroupResolver() );

		return $resolver instanceof SubscriptionGroupResolverInterface
			? $resolver
			: new NullSubscriptionGroupResolver();
	}

	/**
	 * The group a record belongs to, told apart by integration where the
	 * resolver can (DOI-7: Gravity Forms form 7 is not CF7 form 7).
	 *
	 * A resolver without {@see IntegrationAwareGroupResolverInterface} (an
	 * add-on from before 5.16) is asked by id, exactly as before.
	 *
	 * @since 5.16.0
	 *
	 * @param string $integration The record's integration identifier, '' when unknown.
	 * @param int    $formId      The record's form id.
	 * @param string $formRef     The record's form instance reference, if any.
	 */
	public static function groupForFormOf( string $integration, int $formId, string $formRef = '' ): ?SubscriptionGroup {
		$resolver    = self::resolver();
		$integration = sanitize_key( $integration );

		if ( '' !== $integration && $resolver instanceof IntegrationAwareGroupResolverInterface ) {
			return $resolver->groupForFormOf( $integration, $formId, $formRef );
		}

		return $resolver->groupForForm( $formId, $formRef );
	}

	/**
	 * Whether an add-on currently provides groups. Consumers use this to
	 * hide group controls instead of showing empty ones.
	 */
	public static function isAvailable(): bool {
		return ! ( self::resolver() instanceof NullSubscriptionGroupResolver );
	}
}
