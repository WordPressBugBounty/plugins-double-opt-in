<?php
/**
 * OptIn Deleted Event
 *
 * @package Forge12\DoubleOptIn\Events\Lifecycle
 * @since   4.0.0
 */

namespace Forge12\DoubleOptIn\Events\Lifecycle;

use Forge12\DoubleOptIn\EventSystem\Event;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class OptInDeletedEvent
 *
 * @api
 *
 * Dispatched when an opt-in record is deleted.
 * Covered by the Addon API semver policy as of Core API 4.3.0.
 */
class OptInDeletedEvent extends Event {

	private string $hash;
	private string $email;
	private string $deletedBy;
	private int $rowsDeleted;
	private string $reason;

	/**
	 * Constructor.
	 *
	 * @param string $hash        The opt-in hash.
	 * @param string $email       The subscriber email.
	 * @param string $deletedBy   Who deleted it (user ID as string, or `system`).
	 * @param int    $rowsDeleted Number of rows deleted.
	 * @param string $reason      Why it was deleted (`manual`, `manual_rest`,
	 *                            `cron_expired_<status>`). Empty when unknown.
	 *                            Optional since 5.16.0.
	 */
	public function __construct(
		string $hash,
		string $email,
		string $deletedBy,
		int $rowsDeleted = 1,
		string $reason = ''
	) {
		parent::__construct();
		$this->hash        = $hash;
		$this->email       = $email;
		$this->deletedBy   = $deletedBy;
		$this->rowsDeleted = $rowsDeleted;
		$this->reason      = $reason;
	}

	/**
	 * {@inheritdoc}
	 */
	public static function getWordPressHookName(): string {
		return 'f12_cf7_doubleoptin_deleted';
	}

	public function getHash(): string {
		return $this->hash;
	}

	public function getEmail(): string {
		return $this->email;
	}

	public function getDeletedBy(): string {
		return $this->deletedBy;
	}

	public function getRowsDeleted(): int {
		return $this->rowsDeleted;
	}

	/**
	 * Why the opt-in was deleted (`manual`, `manual_rest`,
	 * `cron_expired_<status>`); empty string when the dispatcher did not say.
	 *
	 * @since 5.16.0
	 */
	public function getReason(): string {
		return $this->reason;
	}
}
