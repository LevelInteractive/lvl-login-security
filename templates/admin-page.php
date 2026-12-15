<?php
/**
 * Admin page markup. Rendered by AdminPage::render().
 *
 * @package Level\LoginSecurity
 *
 * @var array{max_attempts: int, attempt_window: int, lockout_duration: int, block_unknown_users: bool, ip_source: string} $settings
 * @var array{active: int, permanent: int, last_24h: int, whitelisted: int, current_ip: string, current_ip_whitelisted: bool} $stats
 * @var array<string, string|null> $ip_sources
 * @var array{value: int, unit: int} $duration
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

$tab_items = array(
	'lockouts'  => __( 'Lockouts', 'lvl-login-security' ),
	'whitelist' => __( 'Whitelist', 'lvl-login-security' ),
	'settings'  => __( 'Settings', 'lvl-login-security' ),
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
							<input type="number" id="lvl-ls-duration-value" name="lockout_duration_value" class="lvl-ls-input lvl-ls-input--number" min="1" required value="<?php echo esc_attr( (string) $duration['value'] ); ?>">
							<label class="screen-reader-text" for="lvl-ls-duration-unit"><?php esc_html_e( 'Duration unit', 'lvl-login-security' ); ?></label>
							<select id="lvl-ls-duration-unit" name="lockout_duration_unit" class="lvl-ls-input lvl-ls-input--select">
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
				<button type="button" class="lvl-ls-icon-button lvl-ls-icon-button--danger" data-action="remove" title="<?php esc_attr_e( 'Remove', 'lvl-login-security' ); ?>">
					<span class="dashicons dashicons-trash" aria-hidden="true"></span>
					<span class="screen-reader-text"><?php esc_html_e( 'Remove', 'lvl-login-security' ); ?></span>
				</button>
			</td>
		</tr>
	</template>
</div>
