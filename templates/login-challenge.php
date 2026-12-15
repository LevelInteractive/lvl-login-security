<?php
/**
 * Two-factor code form on wp-login.php. Rendered between login_header() and login_footer().
 *
 * @package Level\LoginSecurity
 *
 * @var array{action: string, method: string, token: string, instructions: string, remember_days: int, backup_left: int, switch_links: array<string, string>} $form
 */

declare(strict_types=1);

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

$lvl_ls_is_backup = 'backup' === $form['method'];
?>
<form name="lvl-ls-2fa" id="loginform" class="lvl-ls-2fa" action="<?php echo esc_url( $form['action'] ); ?>" method="post" autocomplete="off">
	<p class="lvl-ls-2fa__intro"><?php echo esc_html( $form['instructions'] ); ?></p>

	<p>
		<label for="lvl-ls-code"><?php echo esc_html( $lvl_ls_is_backup ? __( 'Backup code', 'lvl-login-security' ) : __( 'Code', 'lvl-login-security' ) ); ?></label>
		<input
			type="text"
			name="lvl_ls_code"
			id="lvl-ls-code"
			class="input lvl-ls-2fa__code"
			autocomplete="one-time-code"
			inputmode="<?php echo esc_attr( $lvl_ls_is_backup ? 'text' : 'numeric' ); ?>"
			autocapitalize="off"
			spellcheck="false"
			size="20"
			required
		>
	</p>

	<?php if ( $lvl_ls_is_backup ) : ?>
		<p class="lvl-ls-2fa__hint">
			<?php
			echo esc_html(
				sprintf(
					/* translators: %d: number of unused backup codes. */
					_n( 'You have %d backup code left.', 'You have %d backup codes left.', $form['backup_left'], 'lvl-login-security' ),
					$form['backup_left']
				)
			);
			?>
		</p>
	<?php endif; ?>

	<?php if ( $form['remember_days'] > 0 ) : ?>
		<p class="forgetmenot">
			<input name="lvl_ls_remember_device" type="checkbox" id="lvl-ls-remember-device" value="1">
			<label for="lvl-ls-remember-device">
				<?php
				echo esc_html(
					sprintf(
						/* translators: %d: number of days. */
						_n( 'Remember this device for %d day', 'Remember this device for %d days', $form['remember_days'], 'lvl-login-security' ),
						$form['remember_days']
					)
				);
				?>
			</label>
		</p>
	<?php endif; ?>

	<input type="hidden" name="lvl_ls_token" value="<?php echo esc_attr( $form['token'] ); ?>">
	<input type="hidden" name="method" value="<?php echo esc_attr( $form['method'] ); ?>">

	<p class="submit">
		<input type="submit" id="wp-submit" class="button button-primary button-large" value="<?php esc_attr_e( 'Verify', 'lvl-login-security' ); ?>">
	</p>

	<?php if ( 'email' === $form['method'] ) : ?>
		<p class="lvl-ls-2fa__resend">
			<button type="submit" name="lvl_ls_resend" value="1" class="button-link" formnovalidate><?php esc_html_e( 'Send a new code', 'lvl-login-security' ); ?></button>
		</p>
	<?php endif; ?>
</form>

<?php if ( array() !== $form['switch_links'] ) : ?>
	<p id="nav" class="lvl-ls-2fa__nav">
		<?php foreach ( $form['switch_links'] as $lvl_ls_url => $lvl_ls_label ) : ?>
			<a href="<?php echo esc_url( $lvl_ls_url ); ?>"><?php echo esc_html( $lvl_ls_label ); ?></a>
		<?php endforeach; ?>
	</p>
<?php endif; ?>
