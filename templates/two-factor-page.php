<?php
/**
 * The user's own two-factor page. Rendered by Admin\TwoFactorPage::render().
 *
 * @package Level\LoginSecurity
 *
 * @var array{state: string, stateLabel: string, mustSetUpNow: bool, required: bool, graceDeadline: int|null, method: string, email: string, methods: array{totp: bool, email: bool, backupCodes: bool}, backupCodesLeft: int, rememberEnabled: bool, devices: int} $status
 */

declare(strict_types=1);

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

$lvl_ls_configured   = '' !== $status['method'];
$lvl_ls_show_totp    = $status['methods']['totp'] || 'totp' === $status['method'];
$lvl_ls_show_email   = ( $status['methods']['email'] || 'email' === $status['method'] ) && '' !== $status['email'];
$lvl_ls_method_names = array(
	'totp'  => __( 'authenticator app', 'lvl-login-security' ),
	'email' => __( 'email', 'lvl-login-security' ),
);
?>
<div class="wrap lvl-ls lvl-ls--narrow" data-lvl-ls-2fa>
	<header class="lvl-ls__header">
		<div class="lvl-ls__logo" aria-hidden="true">
			<span class="dashicons dashicons-lock"></span>
		</div>
		<div class="lvl-ls__heading">
			<h1 class="lvl-ls__title"><?php esc_html_e( 'Two-factor authentication', 'lvl-login-security' ); ?></h1>
			<p class="lvl-ls__subtitle"><?php esc_html_e( 'After your password, you\'ll enter a short code only you can get.', 'lvl-login-security' ); ?></p>
		</div>
	</header>

	<hr class="wp-header-end">

	<?php if ( $status['mustSetUpNow'] ) : ?>
		<div class="lvl-ls-alert lvl-ls-alert--warning" role="alert">
			<?php esc_html_e( 'Your account requires two-factor authentication. Set it up below to continue using the dashboard.', 'lvl-login-security' ); ?>
		</div>
	<?php elseif ( null !== $status['graceDeadline'] ) : ?>
		<div class="lvl-ls-alert lvl-ls-alert--warning">
			<?php
			echo esc_html(
				sprintf(
					/* translators: %s: date and time. */
					__( 'Your account requires two-factor authentication. Please set it up by %s.', 'lvl-login-security' ),
					wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $status['graceDeadline'] )
				)
			);
			?>
		</div>
	<?php endif; ?>

	<section class="lvl-ls-card">
		<div class="lvl-ls-card__header lvl-ls-card__header--toolbar">
			<h2 class="lvl-ls-card__title"><?php esc_html_e( 'Status', 'lvl-login-security' ); ?></h2>
			<span class="lvl-ls-badge <?php echo esc_attr( $lvl_ls_configured ? 'lvl-ls-badge--success' : ( $status['required'] ? 'lvl-ls-badge--failed-attempts' : '' ) ); ?>"><?php echo esc_html( $status['stateLabel'] ); ?></span>
		</div>
		<div class="lvl-ls-card__body">
			<p class="lvl-ls-card__text">
				<?php
				if ( $lvl_ls_configured ) {
					echo esc_html(
						sprintf(
							/* translators: %s: "authenticator app" or "email". */
							__( 'Two-factor is on. When you log in, you\'ll be asked for a code from your %s.', 'lvl-login-security' ),
							$lvl_ls_method_names[ $status['method'] ]
						)
					);
				} else {
					esc_html_e( 'Two-factor is off. Choose a method below to turn it on.', 'lvl-login-security' );
				}
				?>
			</p>
		</div>
	</section>

	<section class="lvl-ls-card">
		<div class="lvl-ls-card__header">
			<h2 class="lvl-ls-card__title"><?php esc_html_e( 'How you get your code', 'lvl-login-security' ); ?></h2>
			<p class="lvl-ls-card__description"><?php esc_html_e( 'Use one method at a time. Setting up another replaces the current one.', 'lvl-login-security' ); ?></p>
		</div>

		<?php if ( $lvl_ls_show_totp ) : ?>
			<div class="lvl-ls-method">
				<div class="lvl-ls-method__summary">
					<span class="lvl-ls-method__icon dashicons dashicons-smartphone" aria-hidden="true"></span>
					<div class="lvl-ls-method__text">
						<h3 class="lvl-ls-method__title">
							<?php esc_html_e( 'Authenticator app', 'lvl-login-security' ); ?>
							<?php if ( 'totp' === $status['method'] ) : ?>
								<span class="lvl-ls-badge lvl-ls-badge--success"><?php esc_html_e( 'In use', 'lvl-login-security' ); ?></span>
							<?php endif; ?>
						</h3>
						<p class="lvl-ls-field__help"><?php esc_html_e( 'Recommended. Works offline with Google Authenticator, Microsoft Authenticator, 1Password, Authy or any app that supports time-based codes.', 'lvl-login-security' ); ?></p>
					</div>
					<?php if ( $status['methods']['totp'] ) : ?>
						<button type="button" class="lvl-ls-button lvl-ls-button--<?php echo esc_attr( $lvl_ls_configured ? 'secondary' : 'primary' ); ?>" data-action="totp-start">
							<?php echo esc_html( 'totp' === $status['method'] ? __( 'Move to a new phone', 'lvl-login-security' ) : __( 'Set up', 'lvl-login-security' ) ); ?>
						</button>
					<?php endif; ?>
				</div>

				<div class="lvl-ls-setup" data-totp-panel hidden>
					<ol class="lvl-ls-setup__steps">
						<li>
							<p><?php esc_html_e( 'Open your authenticator app and scan this QR code.', 'lvl-login-security' ); ?></p>
							<div class="lvl-ls-qr" data-totp-qr></div>
							<details class="lvl-ls-setup__manual">
								<summary><?php esc_html_e( 'Can\'t scan it? Enter a setup key instead', 'lvl-login-security' ); ?></summary>
								<code class="lvl-ls-secret" data-totp-secret></code>
							</details>
						</li>
						<li>
							<p><?php esc_html_e( 'Enter the 6-digit code the app shows.', 'lvl-login-security' ); ?></p>
							<form class="lvl-ls-code-form" data-code-form="totp">
								<label class="screen-reader-text" for="lvl-ls-totp-code"><?php esc_html_e( 'Code from your app', 'lvl-login-security' ); ?></label>
								<input type="text" id="lvl-ls-totp-code" name="code" class="lvl-ls-input lvl-ls-code-form__input" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required>
								<button type="submit" class="lvl-ls-button lvl-ls-button--primary"><?php esc_html_e( 'Verify and turn on', 'lvl-login-security' ); ?></button>
								<button type="button" class="lvl-ls-button lvl-ls-button--secondary" data-action="cancel"><?php esc_html_e( 'Cancel', 'lvl-login-security' ); ?></button>
							</form>
						</li>
					</ol>
				</div>
			</div>
		<?php endif; ?>

		<?php if ( $lvl_ls_show_email ) : ?>
			<div class="lvl-ls-method">
				<div class="lvl-ls-method__summary">
					<span class="lvl-ls-method__icon dashicons dashicons-email" aria-hidden="true"></span>
					<div class="lvl-ls-method__text">
						<h3 class="lvl-ls-method__title">
							<?php esc_html_e( 'Email', 'lvl-login-security' ); ?>
							<?php if ( 'email' === $status['method'] ) : ?>
								<span class="lvl-ls-badge lvl-ls-badge--success"><?php esc_html_e( 'In use', 'lvl-login-security' ); ?></span>
							<?php endif; ?>
						</h3>
						<p class="lvl-ls-field__help">
							<?php
							echo esc_html(
								sprintf(
									/* translators: %s: email address. */
									__( 'We email a code to %s each time you log in.', 'lvl-login-security' ),
									$status['email']
								)
							);
							?>
						</p>
					</div>
					<?php if ( $status['methods']['email'] && 'email' !== $status['method'] ) : ?>
						<button type="button" class="lvl-ls-button lvl-ls-button--<?php echo esc_attr( $lvl_ls_configured ? 'secondary' : 'primary' ); ?>" data-action="email-start">
							<?php esc_html_e( 'Use email', 'lvl-login-security' ); ?>
						</button>
					<?php endif; ?>
				</div>

				<div class="lvl-ls-setup" data-email-panel hidden>
					<p><?php esc_html_e( 'We sent you a 6-digit code. Enter it to confirm your email works.', 'lvl-login-security' ); ?></p>
					<form class="lvl-ls-code-form" data-code-form="email">
						<label class="screen-reader-text" for="lvl-ls-email-code"><?php esc_html_e( 'Code from the email', 'lvl-login-security' ); ?></label>
						<input type="text" id="lvl-ls-email-code" name="code" class="lvl-ls-input lvl-ls-code-form__input" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required>
						<button type="submit" class="lvl-ls-button lvl-ls-button--primary"><?php esc_html_e( 'Verify and turn on', 'lvl-login-security' ); ?></button>
						<button type="button" class="lvl-ls-button lvl-ls-button--secondary" data-action="email-resend"><?php esc_html_e( 'Send again', 'lvl-login-security' ); ?></button>
						<button type="button" class="lvl-ls-button lvl-ls-button--secondary" data-action="cancel"><?php esc_html_e( 'Cancel', 'lvl-login-security' ); ?></button>
					</form>
				</div>
			</div>
		<?php endif; ?>
	</section>

	<section class="lvl-ls-card" data-backup-view hidden>
		<div class="lvl-ls-card__header">
			<h2 class="lvl-ls-card__title"><?php esc_html_e( 'Save your backup codes', 'lvl-login-security' ); ?></h2>
			<p class="lvl-ls-card__description"><?php esc_html_e( 'If you lose your phone or can\'t get email, each of these codes lets you log in once. Keep them somewhere safe, like a password manager. They won\'t be shown again.', 'lvl-login-security' ); ?></p>
		</div>
		<div class="lvl-ls-card__body">
			<ol class="lvl-ls-codes" data-backup-list></ol>
			<div class="lvl-ls-codes__actions">
				<button type="button" class="lvl-ls-button lvl-ls-button--secondary" data-action="backup-copy"><?php esc_html_e( 'Copy', 'lvl-login-security' ); ?></button>
				<button type="button" class="lvl-ls-button lvl-ls-button--secondary" data-action="backup-download"><?php esc_html_e( 'Download', 'lvl-login-security' ); ?></button>
				<button type="button" class="lvl-ls-button lvl-ls-button--primary" data-action="backup-done"><?php esc_html_e( 'I\'ve saved them', 'lvl-login-security' ); ?></button>
			</div>
		</div>
	</section>

	<?php if ( $lvl_ls_configured && ( $status['methods']['backupCodes'] || $status['backupCodesLeft'] > 0 ) ) : ?>
		<section class="lvl-ls-card" data-backup-summary>
			<div class="lvl-ls-card__header lvl-ls-card__header--toolbar">
				<div>
					<h2 class="lvl-ls-card__title"><?php esc_html_e( 'Backup codes', 'lvl-login-security' ); ?></h2>
					<p class="lvl-ls-card__description">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %d: number of unused backup codes. */
								_n( '%d unused code left. Each code works once.', '%d unused codes left. Each code works once.', $status['backupCodesLeft'], 'lvl-login-security' ),
								$status['backupCodesLeft']
							)
						);
						?>
					</p>
				</div>
				<?php if ( $status['methods']['backupCodes'] ) : ?>
					<button type="button" class="lvl-ls-button lvl-ls-button--secondary" data-action="backup-regenerate"><?php esc_html_e( 'Get new codes', 'lvl-login-security' ); ?></button>
				<?php endif; ?>
			</div>
		</section>
	<?php endif; ?>

	<?php if ( $lvl_ls_configured && ( $status['rememberEnabled'] || $status['devices'] > 0 ) ) : ?>
		<section class="lvl-ls-card">
			<div class="lvl-ls-card__header lvl-ls-card__header--toolbar">
				<div>
					<h2 class="lvl-ls-card__title"><?php esc_html_e( 'Remembered devices', 'lvl-login-security' ); ?></h2>
					<p class="lvl-ls-card__description">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %d: number of devices. */
								_n( '%d browser skips the code at login.', '%d browsers skip the code at login.', $status['devices'], 'lvl-login-security' ),
								$status['devices']
							)
						);
						?>
					</p>
				</div>
				<?php if ( $status['devices'] > 0 ) : ?>
					<button type="button" class="lvl-ls-button lvl-ls-button--secondary" data-action="devices-forget"><?php esc_html_e( 'Forget all', 'lvl-login-security' ); ?></button>
				<?php endif; ?>
			</div>
		</section>
	<?php endif; ?>

	<?php if ( $lvl_ls_configured && ! $status['required'] ) : ?>
		<section class="lvl-ls-card lvl-ls-card--danger">
			<div class="lvl-ls-card__header lvl-ls-card__header--toolbar">
				<div>
					<h2 class="lvl-ls-card__title"><?php esc_html_e( 'Turn off two-factor', 'lvl-login-security' ); ?></h2>
					<p class="lvl-ls-card__description"><?php esc_html_e( 'Removes your method, backup codes and remembered devices.', 'lvl-login-security' ); ?></p>
				</div>
				<button type="button" class="lvl-ls-button lvl-ls-button--danger" data-action="disable"><?php esc_html_e( 'Turn off', 'lvl-login-security' ); ?></button>
			</div>
		</section>
	<?php endif; ?>

	<div class="lvl-ls-toaster" role="status" aria-live="polite" data-toaster></div>

	<dialog class="lvl-ls-dialog" data-confirm-dialog>
		<form method="dialog" class="lvl-ls-dialog__inner">
			<h2 class="lvl-ls-dialog__title" data-dialog-title></h2>
			<p class="lvl-ls-dialog__body" data-dialog-body></p>
			<div class="lvl-ls-dialog__actions">
				<button type="submit" value="cancel" class="lvl-ls-button lvl-ls-button--secondary" data-dialog-cancel></button>
				<button type="submit" value="confirm" class="lvl-ls-button lvl-ls-button--primary" data-dialog-confirm></button>
			</div>
		</form>
	</dialog>
</div>
