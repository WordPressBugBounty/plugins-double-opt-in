<?php
/**
 * Additional contract for a group resolver that tells integrations apart.
 *
 * @package Forge12\DoubleOptIn\Subscription
 * @since   5.16.0
 */

declare( strict_types=1 );

namespace Forge12\DoubleOptIn\Subscription;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @api
 *
 * Gravity Forms form 7 and the CF7 form with post id 7 are two different
 * forms (DOI-7). A resolver that knows the integration of its members
 * implements this interface in addition to
 * {@see SubscriptionGroupResolverInterface}.
 *
 * The base interface stays unchanged on purpose: adding a parameter to
 * `groupForForm()` would break every resolver an add-on already ships.
 * Consumers ask through {@see SubscriptionGroups::groupForFormOf()}, which
 * falls back to `groupForForm()` for resolvers without this interface.
 */
interface IntegrationAwareGroupResolverInterface extends SubscriptionGroupResolverInterface {

	/**
	 * The group a record belongs to, or null when it is in none.
	 *
	 * The integration is compared only when both the member and the record
	 * name one; an empty integration matches by id, like `groupForForm()`.
	 *
	 * @param string $integration The record's integration identifier, '' when unknown.
	 * @param int    $formId      The record's form id.
	 * @param string $formRef     The record's form instance reference, if any.
	 */
	public function groupForFormOf( string $integration, int $formId, string $formRef = '' ): ?SubscriptionGroup;
}
