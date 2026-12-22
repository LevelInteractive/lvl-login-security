<?php
/**
 * Admin page markup. Rendered by AdminPage::render().
 *
 * @package Level\LoginSecurity
 *
 * @var array<string, mixed> $settings
 * @var array{active: int, permanent: int, last_24h: int, whitelisted: int, current_ip: string, current_ip_whitelisted: bool} $stats
 * @var array<string, string|null> $ip_sources
 * @var array{value: int, unit: int} $duration
 * @var array{value: int, unit: int} $grace
 * @var string $two_factor_url
 */

declare(strict_types=1);

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

$source_labels = array(
	'REMOTE_ADDR'           => array(
		__( 'Direct connection (REMOTE_ADDR)', 'lvl-login-security' ),
		__( 'Recommended. Cannot be forged by the visitor.', 'lvl-login-security' ),
	),
	'HTTP_X_FORWARDED_FOR'  => array(
		__( 'X-Forwarded-For', 'lvl-login-security' ),
		__( 'Load balancers and most reverse proxies.', 'lvl-login-security' ),
	),
	'HTTP_X_REAL_IP'        => array(
		__( 'X-Real-IP', 'lvl-login-security' ),
		__( 'Nginx reverse proxies.', 'lvl-login-security' ),
	),
	'HTTP_CF_CONNECTING_IP' => array(
		__( 'CF-Connecting-IP', 'lvl-login-security' ),
		__( 'Sites behind Cloudflare.', 'lvl-login-security' ),
	),
	'HTTP_TRUE_CLIENT_IP'   => array(
		__( 'True-Client-IP', 'lvl-login-security' ),
		__( 'Akamai and Cloudflare Enterprise.', 'lvl-login-security' ),
	),
);

$stat_cards = array(
	'active'      => array( __( 'Active lockouts', 'lvl-login-security' ), 'dashicons-lock' ),
	'permanent'   => array( __( 'Permanent blocks', 'lvl-login-security' ), 'dashicons-dismiss' ),
	'last_24h'    => array( __( 'Lockouts in last 24h', 'lvl-login-security' ), 'dashicons-clock' ),
	'whitelisted' => array( __( 'Whitelisted IPs', 'lvl-login-security' ), 'dashicons-yes-alt' ),
);

$lockout_filters = array(
	'active'    => __( 'Active', 'lvl-login-security' ),
	'temporary' => __( 'Temporary', 'lvl-login-security' ),
	'permanent' => __( 'Permanent', 'lvl-login-security' ),
	'expired'   => __( 'Expired', 'lvl-login-security' ),
);

$duration_units = array(
	1    => __( 'minutes', 'lvl-login-security' ),
	60   => __( 'hours', 'lvl-login-security' ),
	1440 => __( 'days', 'lvl-login-security' ),
);

$method_labels = array(
	'two_factor_totp'         => array(
		__( 'Authenticator app', 'lvl-login-security' ),
		__( 'Codes from Google Authenticator, Microsoft Authenticator, 1Password and similar apps. The most secure option.', 'lvl-login-security' ),
	),
	'two_factor_email'        => array(
		__( 'Email', 'lvl-login-security' ),
		__( 'A code is emailed at each login. Needs reliable email delivery (SMTP).', 'lvl-login-security' ),
	),
	'two_factor_backup_codes' => array(
		__( 'Backup codes', 'lvl-login-security' ),
		__( 'Ten single-use codes for when the user can\'t get their usual code.', 'lvl-login-security' ),
	),
);

$after_grace_labels = array(
	'block_dashboard' => array(
		__( 'Keep them on the setup page', 'lvl-login-security' ),
		__( 'They can log in, but every dashboard page sends them to two-factor setup until it\'s done.', 'lvl-login-security' ),
	),
	'block_login'     => array(
		__( 'Block their login', 'lvl-login-security' ),
		__( 'They can\'t log in until an administrator unblocks them from the Users screen. After that they must set up two-factor before using the dashboard.', 'lvl-login-security' ),
	),
);

$grace_units = array(
	1  => __( 'hours', 'lvl-login-security' ),
	24 => __( 'days', 'lvl-login-security' ),
);

$tab_items = array(
	'lockouts'   => __( 'Lockouts', 'lvl-login-security' ),
	'whitelist'  => __( 'Whitelist', 'lvl-login-security' ),
	'settings'   => __( 'Settings', 'lvl-login-security' ),
	'two-factor' => __( 'Two-factor', 'lvl-login-security' ),
);
?>
<div class="wrap lvl-ls" data-lvl-ls-app>
	<header class="lvl-ls__header">
		<div class="lvl-ls__logo" aria-hidden="true">
			<span class="dashicons dashicons-shield-alt"></span>
		</div>
		<div class="lvl-ls__heading">
			<h1 class="lvl-ls__title"><?php esc_html_e( 'Level Login Security', 'lvl-login-security' ); ?></h1>
			<p class="lvl-ls__subtitle"><?php esc_html_e( 'Brute force protection for your login page.', 'lvl-login-security' ); ?></p>
		</div>
		<div class="lvl-ls__ip">
			<span class="lvl-ls__ip-label"><?php esc_html_e( 'Your IP', 'lvl-login-security' ); ?></span>
			<code class="lvl-ls__ip-value" data-current-ip><?php echo esc_html( $stats['current_ip'] ); ?></code>
			<span class="lvl-ls-badge lvl-ls-badge--success" data-ip-whitelisted <?php echo $stats['current_ip_whitelisted'] ? '' : 'hidden'; ?>>
				<?php esc_html_e( 'Whitelisted', 'lvl-login-security' ); ?>
			</span>
			<button type="button" class="lvl-ls-button lvl-ls-button--secondary lvl-ls-button--small" data-action="whitelist-self" <?php echo $stats['current_ip_whitelisted'] ? 'hidden' : ''; ?>>
				<?php esc_html_e( 'Whitelist my IP', 'lvl-login-security' ); ?>
			</button>
		</div>
	</header>

	<hr class="wp-header-end">

	<section class="lvl-ls-stats" aria-label="<?php esc_attr_e( 'Overview', 'lvl-login-security' ); ?>">
		<?php foreach ( $stat_cards as $key => [ $label, $icon ] ) : ?>
			<div class="lvl-ls-stat lvl-ls-stat--<?php echo esc_attr( str_replace( '_', '-', $key ) ); ?>">
				<span class="lvl-ls-stat__icon dashicons <?php echo esc_attr( $icon ); ?>" aria-hidden="true"></span>
				<span class="lvl-ls-stat__value" data-stat="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( number_format_i18n( $stats[ $key ] ) ); ?></span>
				<span class="lvl-ls-stat__label"><?php echo esc_html( $label ); ?></span>
			</div>
		<?php endforeach; ?>
	</section>

	<nav class="lvl-ls-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Login security sections', 'lvl-login-security' ); ?>">
		<?php foreach ( $tab_items as $tab_id => $tab_label ) : ?>
			<button
				type="button"
				role="tab"
				class="lvl-ls-tabs__tab"
				id="lvl-ls-tab-<?php echo esc_attr( $tab_id ); ?>"
				aria-controls="lvl-ls-panel-<?php echo esc_attr( $tab_id ); ?>"
				aria-selected="<?php echo 'lockouts' === $tab_id ? 'true' : 'false'; ?>"
				tabindex="<?php echo 'lockouts' === $tab_id ? '0' : '-1'; ?>"
				data-tab="<?php echo esc_attr( $tab_id ); ?>"
			><?php echo esc_html( $tab_label ); ?></button>
		<?php endforeach; ?>
	</nav>

	<?php /* ---------------------------------------------------------------- Lockouts */ ?>
	<section class="lvl-ls-panel" id="lvl-ls-panel-lockouts" role="tabpanel" aria-labelledby="lvl-ls-tab-lockouts" data-panel="lockouts">
		<div class="lvl-ls-layout">
			<div class="lvl-ls-card lvl-ls-layout__main">
				<div class="lvl-ls-card__header lvl-ls-card__header--toolbar">
					<div>
						<h2 class="lvl-ls-card__title"><?php esc_html_e( 'Lockouts', 'lvl-login-security' ); ?></h2>
						<p class="lvl-ls-card__description"><?php esc_html_e( 'IP addresses blocked from logging in.', 'lvl-login-security' ); ?></p>
					</div>
					<div class="lvl-ls-toolbar">
						<div class="lvl-ls-segmented" role="group" aria-label="<?php esc_attr_e( 'Filter lockouts', 'lvl-login-security' ); ?>" data-lockout-filter>
							<?php foreach ( $lockout_filters as $filter_status => $filter_label ) : ?>
								<button type="button" class="lvl-ls-segmented__option" data-status="<?php echo esc_attr( $filter_status ); ?>" aria-pressed="<?php echo 'active' === $filter_status ? 'true' : 'false'; ?>">
									<?php echo esc_html( $filter_label ); ?>
								</button>
							<?php endforeach; ?>
						</div>
						<label class="screen-reader-text" for="lvl-ls-lockout-search"><?php esc_html_e( 'Search lockouts', 'lvl-login-security' ); ?></label>
						<input type="search" id="lvl-ls-lockout-search" class="lvl-ls-input lvl-ls-input--search" placeholder="<?php esc_attr_e( 'Search IP, username or note', 'lvl-login-security' ); ?>" data-lockout-search>
					</div>
				</div>

				<div class="lvl-ls-table-wrap" data-lockout-table aria-busy="true">
					<table class="lvl-ls-table">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'IP address', 'lvl-login-security' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Username tried', 'lvl-login-security' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Reason', 'lvl-login-security' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Locked', 'lvl-login-security' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Expires', 'lvl-login-security' ); ?></th>
								<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'lvl-login-security' ); ?></span></th>
							</tr>
						</thead>
						<tbody data-lockout-rows></tbody>
					</table>
					<p class="lvl-ls-empty" data-lockout-empty hidden></p>
				</div>

				<footer class="lvl-ls-pagination" data-lockout-pagination hidden>
					<button type="button" class="lvl-ls-button lvl-ls-button--secondary lvl-ls-button--small" data-page="prev"><?php esc_html_e( 'Previous', 'lvl-login-security' ); ?></button>
					<span class="lvl-ls-pagination__label" data-page-label></span>
					<button type="button" class="lvl-ls-button lvl-ls-button--secondary lvl-ls-button--small" data-page="next"><?php esc_html_e( 'Next', 'lvl-login-security' ); ?></button>
				</footer>
			</div>

			<aside class="lvl-ls-layout__aside">
				<form class="lvl-ls-card" data-block-form novalidate>
					<div class="lvl-ls-card__header">
						<h2 class="lvl-ls-card__title"><?php esc_html_e( 'Block an IP permanently', 'lvl-login-security' ); ?></h2>
						<p class="lvl-ls-card__description"><?php esc_html_e( 'Stays blocked until you unlock it. Accepts single IPs or CIDR ranges.', 'lvl-login-security' ); ?></p>
					</div>
					<div class="lvl-ls-card__body">
						<div class="lvl-ls-field">
							<label class="lvl-ls-field__label" for="lvl-ls-block-ip"><?php esc_html_e( 'IP address or range', 'lvl-login-security' ); ?></label>
							<input type="text" id="lvl-ls-block-ip" name="ip" class="lvl-ls-input" placeholder="203.0.113.10" required maxlength="64" autocomplete="off" spellcheck="false">
						</div>
						<div class="lvl-ls-field">
							<label class="lvl-ls-field__label" for="lvl-ls-block-note"><?php esc_html_e( 'Note (optional)', 'lvl-login-security' ); ?></label>
							<input type="text" id="lvl-ls-block-note" name="note" class="lvl-ls-input" maxlength="255" autocomplete="off">
						</div>
						<button type="submit" class="lvl-ls-button lvl-ls-button--danger lvl-ls-button--block">
							<?php esc_html_e( 'Block permanently', 'lvl-login-security' ); ?>
						</button>
					</div>
				</form>
			</aside>
		</div>
	</section>

	<?php /* ---------------------------------------------------------------- Whitelist */ ?>
	<section class="lvl-ls-panel" id="lvl-ls-panel-whitelist" role="tabpanel" aria-labelledby="lvl-ls-tab-whitelist" data-panel="whitelist" hidden>
		<div class="lvl-ls-layout">
			<div class="lvl-ls-card lvl-ls-layout__main">
				<div class="lvl-ls-card__header">
					<h2 class="lvl-ls-card__title"><?php esc_html_e( 'Whitelist', 'lvl-login-security' ); ?></h2>
					<p class="lvl-ls-card__description"><?php esc_html_e( 'These IPs are never tracked or locked out.', 'lvl-login-security' ); ?></p>
				</div>
				<div class="lvl-ls-table-wrap" data-whitelist-table aria-busy="true">
					<table class="lvl-ls-table">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'IP address or range', 'lvl-login-security' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Note', 'lvl-login-security' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Added', 'lvl-login-security' ); ?></th>
								<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'lvl-login-security' ); ?></span></th>
							</tr>
						</thead>
						<tbody data-whitelist-rows></tbody>
					</table>
					<p class="lvl-ls-empty" data-whitelist-empty hidden></p>
				</div>
			</div>

			<aside class="lvl-ls-layout__aside">
				<form class="lvl-ls-card" data-whitelist-form novalidate>
					<div class="lvl-ls-card__header">
						<h2 class="lvl-ls-card__title"><?php esc_html_e( 'Add to whitelist', 'lvl-login-security' ); ?></h2>
						<p class="lvl-ls-card__description"><?php esc_html_e( 'Any active lockouts for the IP are lifted.', 'lvl-login-security' ); ?></p>
					</div>
					<div class="lvl-ls-card__body">
						<div class="lvl-ls-field">
							<label class="lvl-ls-field__label" for="lvl-ls-whitelist-ip"><?php esc_html_e( 'IP address or range', 'lvl-login-security' ); ?></label>
							<div class="lvl-ls-field__row">
								<input type="text" id="lvl-ls-whitelist-ip" name="ip" class="lvl-ls-input" placeholder="203.0.113.0/24" required maxlength="64" autocomplete="off" spellcheck="false">
								<button type="button" class="lvl-ls-button lvl-ls-button--secondary" data-action="use-my-ip"><?php esc_html_e( 'Use my IP', 'lvl-login-security' ); ?></button>
							</div>
						</div>
						<div class="lvl-ls-field">
							<label class="lvl-ls-field__label" for="lvl-ls-whitelist-note"><?php esc_html_e( 'Note (optional)', 'lvl-login-security' ); ?></label>
							<input type="text" id="lvl-ls-whitelist-note" name="note" class="lvl-ls-input" maxlength="255" placeholder="<?php esc_attr_e( 'e.g. Office network', 'lvl-login-security' ); ?>" autocomplete="off">
						</div>
						<button type="submit" class="lvl-ls-button lvl-ls-button--primary lvl-ls-button--block">
							<?php esc_html_e( 'Add to whitelist', 'lvl-login-security' ); ?>
						</button>
					</div>
				</form>
			</aside>
		</div>
	</section>

	<?php /* ---------------------------------------------------------------- Settings */ ?>
	<section class="lvl-ls-panel" id="lvl-ls-panel-settings" role="tabpanel" aria-labelledby="lvl-ls-tab-settings" data-panel="settings" hidden>
		<form class="lvl-ls-settings" data-settings-form novalidate>
			<div class="lvl-ls-card">
				<div class="lvl-ls-card__header">
					<h2 class="lvl-ls-card__title"><?php esc_html_e( 'Brute force protection', 'lvl-login-security' ); ?></h2>
					<p class="lvl-ls-card__description"><?php esc_html_e( 'Lock out an IP address after repeated failed logins.', 'lvl-login-security' ); ?></p>
				</div>
				<div class="lvl-ls-card__body lvl-ls-card__body--grid">
					<div class="lvl-ls-field">
						<label class="lvl-ls-field__label" for="lvl-ls-max-attempts"><?php esc_html_e( 'Failed logins allowed', 'lvl-login-security' ); ?></label>
						<input type="number" id="lvl-ls-max-attempts" name="max_attempts" class="lvl-ls-input lvl-ls-input--number" min="1" max="100" required value="<?php echo esc_attr( (string) $settings['max_attempts'] ); ?>">
						<p class="lvl-ls-field__help"><?php esc_html_e( 'The IP is locked out when it reaches this number.', 'lvl-login-security' ); ?></p>
					</div>
					<div class="lvl-ls-field">
						<label class="lvl-ls-field__label" for="lvl-ls-attempt-window"><?php esc_html_e( 'Within (minutes)', 'lvl-login-security' ); ?></label>
						<input type="number" id="lvl-ls-attempt-window" name="attempt_window" class="lvl-ls-input lvl-ls-input--number" min="1" max="1440" required value="<?php echo esc_attr( (string) $settings['attempt_window'] ); ?>">
						<p class="lvl-ls-field__help"><?php esc_html_e( 'Older failed logins stop counting. Up to 1,440 (one day).', 'lvl-login-security' ); ?></p>
					</div>
					<div class="lvl-ls-field">
						<label class="lvl-ls-field__label" for="lvl-ls-duration-value"><?php esc_html_e( 'Lockout duration', 'lvl-login-security' ); ?></label>
						<div class="lvl-ls-field__row">
							<input type="number" id="lvl-ls-duration-value" name="lockout_duration__value" class="lvl-ls-input lvl-ls-input--number" min="1" required value="<?php echo esc_attr( (string) $duration['value'] ); ?>">
							<label class="screen-reader-text" for="lvl-ls-duration-unit"><?php esc_html_e( 'Duration unit', 'lvl-login-security' ); ?></label>
							<select id="lvl-ls-duration-unit" name="lockout_duration__unit" class="lvl-ls-input lvl-ls-input--select">
								<?php foreach ( $duration_units as $minutes => $unit_label ) : ?>
									<option value="<?php echo esc_attr( (string) $minutes ); ?>" <?php selected( $duration['unit'], $minutes ); ?>><?php echo esc_html( $unit_label ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
						<p class="lvl-ls-field__help"><?php esc_html_e( 'How long a locked-out IP must wait. Any login attempt during the lockout restarts it. Up to one year.', 'lvl-login-security' ); ?></p>
					</div>
				</div>
			</div>

			<div class="lvl-ls-card">
				<div class="lvl-ls-card__header">
					<h2 class="lvl-ls-card__title"><?php esc_html_e( 'Unknown usernames', 'lvl-login-security' ); ?></h2>
					<p class="lvl-ls-card__description"><?php esc_html_e( 'Bots often guess usernames like "admin" that don\'t exist on your site.', 'lvl-login-security' ); ?></p>
				</div>
				<div class="lvl-ls-card__body">
					<label class="lvl-ls-toggle">
						<input type="checkbox" class="lvl-ls-toggle__input" name="block_unknown_users" value="1" <?php checked( $settings['block_unknown_users'] ); ?>>
						<span class="lvl-ls-toggle__track" aria-hidden="true"><span class="lvl-ls-toggle__thumb"></span></span>
						<span class="lvl-ls-toggle__text">
							<strong><?php esc_html_e( 'Immediately lock out IPs that try a username that doesn\'t exist', 'lvl-login-security' ); ?></strong>
							<span class="lvl-ls-field__help"><?php esc_html_e( 'People who mistype their username are locked out too, so whitelist trusted IPs first. Uses the lockout duration above.', 'lvl-login-security' ); ?></span>
						</span>
					</label>
				</div>
			</div>

			<div class="lvl-ls-card">
				<div class="lvl-ls-card__header">
					<h2 class="lvl-ls-card__title"><?php esc_html_e( 'XML-RPC', 'lvl-login-security' ); ?></h2>
					<p class="lvl-ls-card__description"><?php esc_html_e( 'XML-RPC accepts a password on every request and can\'t ask for a two-factor code, so attackers use it to get around both.', 'lvl-login-security' ); ?></p>
				</div>
				<div class="lvl-ls-card__body">
					<label class="lvl-ls-toggle">
						<input type="checkbox" class="lvl-ls-toggle__input" name="disable_xmlrpc" value="1" <?php checked( $settings['disable_xmlrpc'] ); ?>>
						<span class="lvl-ls-toggle__track" aria-hidden="true"><span class="lvl-ls-toggle__thumb"></span></span>
						<span class="lvl-ls-toggle__text">
							<strong><?php esc_html_e( 'Disable XML-RPC', 'lvl-login-security' ); ?></strong>
							<span class="lvl-ls-field__help"><?php esc_html_e( 'Also turns off pingbacks. Leave XML-RPC on only if the site uses Jetpack or another service that needs it.', 'lvl-login-security' ); ?></span>
						</span>
					</label>
				</div>
			</div>

			<div class="lvl-ls-card">
				<div class="lvl-ls-card__header">
					<h2 class="lvl-ls-card__title"><?php esc_html_e( 'User REST endpoints', 'lvl-login-security' ); ?></h2>
					<p class="lvl-ls-card__description"><?php esc_html_e( 'WordPress publicly lists authors at /wp-json/wp/v2/users, which gives attackers usernames to try.', 'lvl-login-security' ); ?></p>
				</div>
				<div class="lvl-ls-card__body">
					<label class="lvl-ls-toggle">
						<input type="checkbox" class="lvl-ls-toggle__input" name="disable_rest_users" value="1" <?php checked( $settings['disable_rest_users'] ); ?>>
						<span class="lvl-ls-toggle__track" aria-hidden="true"><span class="lvl-ls-toggle__thumb"></span></span>
						<span class="lvl-ls-toggle__text">
							<strong><?php esc_html_e( 'Disable user REST endpoints', 'lvl-login-security' ); ?></strong>
							<span class="lvl-ls-field__help"><?php esc_html_e( 'Logged-in users who can edit posts keep access, because the block editor needs it. Leave this off if a front end or app reads author details from the REST API.', 'lvl-login-security' ); ?></span>
						</span>
					</label>
				</div>
			</div>

			<div class="lvl-ls-card">
				<div class="lvl-ls-card__header">
					<h2 class="lvl-ls-card__title"><?php esc_html_e( 'IP address detection', 'lvl-login-security' ); ?></h2>
					<p class="lvl-ls-card__description"><?php esc_html_e( 'Where to read the visitor\'s IP from. Only choose a proxy header if your site is behind that proxy, because visitors can forge these headers otherwise.', 'lvl-login-security' ); ?></p>
				</div>
				<div class="lvl-ls-card__body">
					<fieldset class="lvl-ls-choices">
						<legend class="screen-reader-text"><?php esc_html_e( 'IP address source', 'lvl-login-security' ); ?></legend>
						<?php foreach ( $source_labels as $source => [ $source_label, $source_help ] ) : ?>
							<?php $detected = $ip_sources[ $source ] ?? null; ?>
							<label class="lvl-ls-choice">
								<input type="radio" class="lvl-ls-choice__input" name="ip_source" value="<?php echo esc_attr( $source ); ?>" <?php checked( $settings['ip_source'], $source ); ?>>
								<span class="lvl-ls-choice__body">
									<span class="lvl-ls-choice__title"><?php echo esc_html( $source_label ); ?></span>
									<span class="lvl-ls-choice__help"><?php echo esc_html( $source_help ); ?></span>
								</span>
								<?php if ( null !== $detected ) : ?>
									<code class="lvl-ls-choice__value"><?php echo esc_html( $detected ); ?></code>
								<?php else : ?>
									<span class="lvl-ls-choice__value lvl-ls-choice__value--missing"><?php esc_html_e( 'Not present', 'lvl-login-security' ); ?></span>
								<?php endif; ?>
							</label>
						<?php endforeach; ?>
					</fieldset>
				</div>
			</div>

			<div class="lvl-ls-settings__footer">
				<button type="submit" class="lvl-ls-button lvl-ls-button--primary"><?php esc_html_e( 'Save settings', 'lvl-login-security' ); ?></button>
			</div>
		</form>
	</section>

	<?php /* ---------------------------------------------------------------- Two-factor */ ?>
	<section class="lvl-ls-panel" id="lvl-ls-panel-two-factor" role="tabpanel" aria-labelledby="lvl-ls-tab-two-factor" data-panel="two-factor" hidden>
		<form class="lvl-ls-settings" data-settings-form novalidate>
			<div class="lvl-ls-card">
				<div class="lvl-ls-card__header">
					<h2 class="lvl-ls-card__title"><?php esc_html_e( 'Two-factor authentication', 'lvl-login-security' ); ?></h2>
					<p class="lvl-ls-card__description">
						<?php esc_html_e( 'After their password, users enter a one-time code. Each user sets it up under Users → Two-Factor.', 'lvl-login-security' ); ?>
						<a href="<?php echo esc_url( $two_factor_url ); ?>"><?php esc_html_e( 'Set up yours', 'lvl-login-security' ); ?></a>
					</p>
				</div>
				<div class="lvl-ls-card__body">
					<label class="lvl-ls-toggle">
						<input type="checkbox" class="lvl-ls-toggle__input" name="two_factor_required" value="1" <?php checked( $settings['two_factor_required'] ); ?>>
						<span class="lvl-ls-toggle__track" aria-hidden="true"><span class="lvl-ls-toggle__thumb"></span></span>
						<span class="lvl-ls-toggle__text">
							<strong><?php esc_html_e( 'Require two-factor authentication for editors and above', 'lvl-login-security' ); ?></strong>
							<span class="lvl-ls-field__help"><?php esc_html_e( 'Applies to anyone who can edit other people\'s posts: editors, administrators and similar roles such as shop managers. Other users can still turn it on for themselves.', 'lvl-login-security' ); ?></span>
						</span>
					</label>
				</div>
			</div>

			<div class="lvl-ls-card">
				<div class="lvl-ls-card__header">
					<h2 class="lvl-ls-card__title"><?php esc_html_e( 'Methods', 'lvl-login-security' ); ?></h2>
					<p class="lvl-ls-card__description"><?php esc_html_e( 'How users can receive their code. At least one of authenticator app or email stays on.', 'lvl-login-security' ); ?></p>
				</div>
				<div class="lvl-ls-card__body lvl-ls-stack">
					<?php foreach ( $method_labels as $method_key => [ $method_label, $method_help ] ) : ?>
						<label class="lvl-ls-toggle">
							<input type="checkbox" class="lvl-ls-toggle__input" name="<?php echo esc_attr( $method_key ); ?>" value="1" <?php checked( $settings[ $method_key ] ); ?>>
							<span class="lvl-ls-toggle__track" aria-hidden="true"><span class="lvl-ls-toggle__thumb"></span></span>
							<span class="lvl-ls-toggle__text">
								<strong><?php echo esc_html( $method_label ); ?></strong>
								<span class="lvl-ls-field__help"><?php echo esc_html( $method_help ); ?></span>
							</span>
						</label>
					<?php endforeach; ?>
				</div>
			</div>

			<div class="lvl-ls-card">
				<div class="lvl-ls-card__header">
					<h2 class="lvl-ls-card__title"><?php esc_html_e( 'Grace period', 'lvl-login-security' ); ?></h2>
					<p class="lvl-ls-card__description"><?php esc_html_e( 'How long users who need two-factor have to set it up, counted from their first login after it becomes required.', 'lvl-login-security' ); ?></p>
				</div>
				<div class="lvl-ls-card__body">
					<div class="lvl-ls-field">
						<label class="lvl-ls-field__label" for="lvl-ls-grace-value"><?php esc_html_e( 'Grace period', 'lvl-login-security' ); ?></label>
						<div class="lvl-ls-field__row lvl-ls-field__row--inline">
							<input type="number" id="lvl-ls-grace-value" name="two_factor_grace_period__value" class="lvl-ls-input lvl-ls-input--number" min="0" required value="<?php echo esc_attr( (string) $grace['value'] ); ?>">
							<label class="screen-reader-text" for="lvl-ls-grace-unit"><?php esc_html_e( 'Grace period unit', 'lvl-login-security' ); ?></label>
							<select id="lvl-ls-grace-unit" name="two_factor_grace_period__unit" class="lvl-ls-input lvl-ls-input--select">
								<?php foreach ( $grace_units as $hours => $unit_label ) : ?>
									<option value="<?php echo esc_attr( (string) $hours ); ?>" <?php selected( $grace['unit'], $hours ); ?>><?php echo esc_html( $unit_label ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
						<p class="lvl-ls-field__help"><?php esc_html_e( 'Up to one year. With 0, users are sent to setup at their next login (never blocked), so they always have a way to set it up.', 'lvl-login-security' ); ?></p>
					</div>

					<fieldset class="lvl-ls-choices">
						<legend class="lvl-ls-field__label"><?php esc_html_e( 'When the grace period ends without two-factor set up', 'lvl-login-security' ); ?></legend>
						<?php foreach ( $after_grace_labels as $after_grace => [ $after_label, $after_help ] ) : ?>
							<label class="lvl-ls-choice">
								<input type="radio" class="lvl-ls-choice__input" name="two_factor_after_grace" value="<?php echo esc_attr( $after_grace ); ?>" <?php checked( $settings['two_factor_after_grace'], $after_grace ); ?>>
								<span class="lvl-ls-choice__body">
									<span class="lvl-ls-choice__title"><?php echo esc_html( $after_label ); ?></span>
									<span class="lvl-ls-choice__help"><?php echo esc_html( $after_help ); ?></span>
								</span>
							</label>
						<?php endforeach; ?>
					</fieldset>
				</div>
			</div>

			<div class="lvl-ls-card">
				<div class="lvl-ls-card__header">
					<h2 class="lvl-ls-card__title"><?php esc_html_e( 'Remember this device', 'lvl-login-security' ); ?></h2>
					<p class="lvl-ls-card__description"><?php esc_html_e( 'Lets users skip the code on a browser they trust. Users can forget their devices from their two-factor page, and resetting a user\'s two-factor forgets theirs.', 'lvl-login-security' ); ?></p>
				</div>
				<div class="lvl-ls-card__body lvl-ls-card__body--grid">
					<label class="lvl-ls-toggle">
						<input type="checkbox" class="lvl-ls-toggle__input" name="two_factor_remember_device" value="1" <?php checked( $settings['two_factor_remember_device'] ); ?>>
						<span class="lvl-ls-toggle__track" aria-hidden="true"><span class="lvl-ls-toggle__thumb"></span></span>
						<span class="lvl-ls-toggle__text">
							<strong><?php esc_html_e( 'Offer "Remember this device"', 'lvl-login-security' ); ?></strong>
							<span class="lvl-ls-field__help"><?php esc_html_e( 'Shown as a checkbox on the code screen.', 'lvl-login-security' ); ?></span>
						</span>
					</label>
					<div class="lvl-ls-field">
						<label class="lvl-ls-field__label" for="lvl-ls-remember-days"><?php esc_html_e( 'Remember for (days)', 'lvl-login-security' ); ?></label>
						<input type="number" id="lvl-ls-remember-days" name="two_factor_remember_days" class="lvl-ls-input lvl-ls-input--number" min="1" max="365" required value="<?php echo esc_attr( (string) $settings['two_factor_remember_days'] ); ?>">
					</div>
				</div>
			</div>

			<div class="lvl-ls-settings__footer">
				<button type="submit" class="lvl-ls-button lvl-ls-button--primary"><?php esc_html_e( 'Save settings', 'lvl-login-security' ); ?></button>
			</div>
		</form>
	</section>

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

	<template data-template="lockout-row">
		<tr>
			<td><code class="lvl-ls-table__ip" data-field="ip"></code><span class="lvl-ls-table__note" data-field="note"></span></td>
			<td data-field="username"></td>
			<td><span class="lvl-ls-badge" data-field="reason"></span></td>
			<td data-field="created"></td>
			<td data-field="expires"></td>
			<td class="lvl-ls-table__actions">
				<button type="button" class="lvl-ls-icon-button" data-action="permanent" title="<?php esc_attr_e( 'Make permanent', 'lvl-login-security' ); ?>">
					<span class="dashicons dashicons-lock" aria-hidden="true"></span>
					<span class="screen-reader-text"><?php esc_html_e( 'Make permanent', 'lvl-login-security' ); ?></span>
				</button>
				<button type="button" class="lvl-ls-icon-button" data-action="whitelist" title="<?php esc_attr_e( 'Whitelist', 'lvl-login-security' ); ?>">
					<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
					<span class="screen-reader-text"><?php esc_html_e( 'Whitelist', 'lvl-login-security' ); ?></span>
				</button>
				<button type="button" class="lvl-ls-icon-button lvl-ls-icon-button--danger" data-action="unlock" title="<?php esc_attr_e( 'Unlock', 'lvl-login-security' ); ?>">
					<span class="dashicons dashicons-unlock" aria-hidden="true"></span>
					<span class="screen-reader-text"><?php esc_html_e( 'Unlock', 'lvl-login-security' ); ?></span>
				</button>
			</td>
		</tr>
	</template>

	<template data-template="whitelist-row">
		<tr>
			<td><code class="lvl-ls-table__ip" data-field="ip"></code></td>
			<td data-field="note"></td>
			<td data-field="created"></td>
			<td class="lvl-ls-table__actions">
				<button type="button" class="lvl-ls-icon-button" data-action="edit-note" title="<?php esc_attr_e( 'Edit note', 'lvl-login-security' ); ?>">
					<span class="dashicons dashicons-edit" aria-hidden="true"></span>
					<span class="screen-reader-text"><?php esc_html_e( 'Edit note', 'lvl-login-security' ); ?></span>
				</button>
				<button type="button" class="lvl-ls-icon-button lvl-ls-icon-button--danger" data-action="remove" title="<?php esc_attr_e( 'Remove', 'lvl-login-security' ); ?>">
					<span class="dashicons dashicons-trash" aria-hidden="true"></span>
					<span class="screen-reader-text"><?php esc_html_e( 'Remove', 'lvl-login-security' ); ?></span>
				</button>
			</td>
		</tr>
	</template>

	<template data-template="note-editor">
		<form class="lvl-ls-note-editor">
			<label class="screen-reader-text" for="lvl-ls-note-editor-input"><?php esc_html_e( 'Note', 'lvl-login-security' ); ?></label>
			<input type="text" id="lvl-ls-note-editor-input" name="note" class="lvl-ls-input lvl-ls-note-editor__input" maxlength="255" autocomplete="off">
			<button type="submit" class="lvl-ls-button lvl-ls-button--primary lvl-ls-button--small"><?php esc_html_e( 'Save', 'lvl-login-security' ); ?></button>
			<button type="button" class="lvl-ls-button lvl-ls-button--secondary lvl-ls-button--small" data-action="cancel-note"><?php esc_html_e( 'Cancel', 'lvl-login-security' ); ?></button>
		</form>
	</template>
</div>
