<?php
/**
 * Who needs two-factor and what happens when they haven't set it up.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\TwoFactor;

use Level\LoginSecurity\Settings\Settings;
use Level\LoginSecurity\Settings\SettingsSanitizer;
use Level\LoginSecurity\Support\Clock;
use Level\LoginSecurity\TwoFactor\Methods\TotpMethod;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Two-factor policy.
 *
 * Required for users with edit_others_posts (editors and above), changeable with
 * the lvl_login_security_2fa_capability filter. The grace period starts at a
 * user's first login (or dashboard visit) after two-factor becomes required for them.
 */
class Policy {

	/**
	 * Capability that makes two-factor required.
	 */
	public const CAPABILITY = 'edit_others_posts';

	/**
	 * Constructor.
	 *
	 * @param Settings   $settings Plugin settings.
	 * @param UserState  $state    User meta.
	 * @param TotpMethod $totp     Authenticator method.
	 * @param Clock      $clock    Time source.
	 */
	public function __construct(
		private readonly Settings $settings,
		private readonly UserState $state,
		private readonly TotpMethod $totp,
		private readonly Clock $clock
	) {}

	/**
	 * Whether the user has a two-factor method set up. An authenticator counts even
	 * when its secret no longer decrypts, so a key change fails closed.
	 *
	 * @param \WP_User $user User.
	 */
	public function is_configured( \WP_User $user ): bool {
		return match ( $this->state->method( $user->ID ) ) {
			'email' => '' !== (string) $user->user_email,
			'totp'  => $this->totp->is_configured( $user->ID ),
			default => false,
		};
	}

	/**
	 * Whether the policy requires two-factor for this user.
	 *
	 * @param \WP_User $user User.
	 */
	public function is_required( \WP_User $user ): bool {
		if ( ! $this->settings->two_factor_required() ) {
			return false;
		}

		/**
		 * Filters the capability that makes two-factor required.
		 *
		 * @param string $capability Default "edit_others_posts" (editors and above).
		 */
		$capability = (string) apply_filters( 'lvl_login_security_2fa_capability', self::CAPABILITY );

		return user_can( $user, $capability );
	}

	/**
	 * The user's current state.
	 *
	 * @param \WP_User $user User.
	 */
	public function state( \WP_User $user ): TwoFactorState {
		if ( $this->is_configured( $user ) ) {
			return TwoFactorState::Configured;
		}

		if ( ! $this->is_required( $user ) ) {
			return TwoFactorState::NotRequired;
		}

		// Unblocked users, and everyone when there is no grace period, can log in but must set up first.
		if ( $this->state->get( $user->ID, UserState::UNBLOCKED, false ) || 0 === $this->settings->two_factor_grace_seconds() ) {
			return TwoFactorState::SetupRequired;
		}

		$deadline = $this->grace_deadline( $user );

		if ( null === $deadline || $deadline > $this->clock->now() ) {
			return TwoFactorState::Grace;
		}

		return SettingsSanitizer::AFTER_GRACE_BLOCK_LOGIN === $this->settings->two_factor_after_grace()
			? TwoFactorState::Blocked
			: TwoFactorState::SetupRequired;
	}

	/**
	 * When the user's grace period ends, or null if it hasn't started.
	 *
	 * @param \WP_User $user User.
	 */
	public function grace_deadline( \WP_User $user ): ?int {
		$started = (int) $this->state->get( $user->ID, UserState::GRACE_STARTED, 0 );

		return $started > 0 ? $started + $this->settings->two_factor_grace_seconds() : null;
	}

	/**
	 * Start the grace period if two-factor is required, not set up, and the clock isn't running yet.
	 *
	 * @param \WP_User $user User.
	 */
	public function start_grace( \WP_User $user ): void {
		if ( $this->is_required( $user ) && ! $this->is_configured( $user ) && null === $this->grace_deadline( $user ) ) {
			$this->state->set( $user->ID, UserState::GRACE_STARTED, $this->clock->now() );
		}
	}

	/**
	 * Let a blocked user log in again; they must set up two-factor straight away.
	 *
	 * @param int $user_id User ID.
	 */
	public function unblock( int $user_id ): void {
		$this->state->set( $user_id, UserState::UNBLOCKED, true );

		/**
		 * Fires after a user blocked for missing the grace period is unblocked.
		 *
		 * @param int $user_id User ID.
		 */
		do_action( 'lvl_login_security_2fa_unblocked', $user_id );
	}
}
