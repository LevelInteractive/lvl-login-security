/**
 * Entry point for the user's two-factor page.
 */
import { ApiClient } from '@lvl-login-security/api-client';
import { Toaster } from '@lvl-login-security/toaster';
import { ConfirmDialog } from '@lvl-login-security/confirm-dialog';
import { QrCode } from '@lvl-login-security/qr-code';
import { BackupCodesView } from '@lvl-login-security/backup-codes-view';
import { TwoFactorSetup } from '@lvl-login-security/two-factor-setup';

const MODULE_ID = '@lvl-login-security/two-factor';

/**
 * Data printed by WordPress through the script_module_data_{id} filter.
 *
 * @return {Object|null} Config.
 */
function readConfig() {
	const element = document.getElementById( `wp-script-module-data-${ MODULE_ID }` );
	return element ? JSON.parse( element.textContent ) : null;
}

const root = document.querySelector( '[data-lvl-ls-2fa]' );
const config = readConfig();

if ( root && config ) {
	const { i18n } = config;
	const toaster = new Toaster( root.querySelector( '[data-toaster]' ) );

	new TwoFactorSetup( {
		root,
		api: new ApiClient( config.restUrl, config.nonce, i18n.genericError ),
		toaster,
		dialog: new ConfirmDialog( root.querySelector( '[data-confirm-dialog]' ), i18n.cancel ),
		qrCode: new QrCode(),
		backupView: new BackupCodesView(
			root.querySelector( '[data-backup-view]' ),
			toaster,
			i18n,
			i18n.fileHeading.replace( '%1$s', config.siteName ).replace( '%2$s', config.username )
		),
		i18n,
	} ).bind();
}
