<?php
/**
 * Link to the two-factor page from the user's own profile.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\Admin;

use Level\LoginSecurity\TwoFactor\Policy;
use Level\LoginSecurity\TwoFactor\SetupLink;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Adds a "Two-factor authentication" section to Profile with a button to the
 * setup page. Shown only on the user's own profile, since the setup page always
 * acts on the logged-in user.
 */
class ProfileTwoFactorLink {

	/**
	 * Constructor.
	 *
	 * @param Policy    $policy Two-factor policy.
	 * @param SetupLink $setup  Setup page link.
	 */
	public function __construct(
		private readonly Policy $policy,
		private readonly SetupLink $setup
	) {}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'show_user_profile', array( $this, 'render' ) );
	}

	/**
	 * Print the section.
	 *
	 * @param \WP_User $user User whose profile is shown (the current user).
	 */
	public function render( $user ): void {
		if ( ! $user instanceof \WP_User || get_current_user_id() !== $user->ID ) {
			return;
		}

		$configured = $this->policy->is_configured( $user );
		?>
		<h2 id="lvl-ls-two-factor"><?php esc_html_e( 'Two-factor authentication', 'lvl-login-security' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Status', 'lvl-login-security' ); ?></th>
				<td>
					<p><?php echo esc_html( $this->policy->state( $user )->label() ); ?></p>
					<p>
						<a class="button" href="<?php echo esc_url( $this->setup->url() ); ?>">
							<?php
							echo esc_html(
								$configured
									? __( 'Edit two-factor authentication', 'lvl-login-security' )
									: __( 'Set up two-factor authentication', 'lvl-login-security' )
							);
							?>
						</a>
					</p>
				</td>
			</tr>
		</table>
		<?php
	}
}
