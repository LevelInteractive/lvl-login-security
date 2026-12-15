/**
 * Entry point for the Level Login Security admin screen.
 * Builds the objects, wires them together and loads the initial data.
 */
import { ApiClient } from '@lvl-login-security/api-client';
import { Formatter } from '@lvl-login-security/formatter';
import { Toaster } from '@lvl-login-security/toaster';
import { ConfirmDialog } from '@lvl-login-security/confirm-dialog';
import { Tabs } from '@lvl-login-security/tabs';
import { StatsPanel } from '@lvl-login-security/stats-panel';
import { SettingsPanel } from '@lvl-login-security/settings-panel';
import { LockoutsPanel } from '@lvl-login-security/lockouts-panel';
import { WhitelistPanel } from '@lvl-login-security/whitelist-panel';

const MODULE_ID = '@lvl-login-security/admin';

/**
 * Data printed by WordPress through the script_module_data_{id} filter.
 *
 * @return {Object|null} Config.
 */
function readConfig() {
	const element = document.getElementById( `wp-script-module-data-${ MODULE_ID }` );
	return element ? JSON.parse( element.textContent ) : null;
}

const root = document.querySelector( '[data-lvl-ls-app]' );
const config = readConfig();

if ( root && config ) {
	const { i18n } = config;
	const api = new ApiClient( config.restUrl, config.nonce, i18n.genericError );
	const formatter = new Formatter( document.documentElement.lang || undefined );
	const toaster = new Toaster( root.querySelector( '[data-toaster]' ) );
	const dialog = new ConfirmDialog( root.querySelector( '[data-confirm-dialog]' ), i18n.cancel );
	const stats = new StatsPanel( root, api, formatter );

	let lockouts;
	let whitelist;

	// Actions on one panel can change the others (e.g. whitelisting lifts lockouts).
	const refreshAll = () => {
		stats.refresh().catch( ( error ) => toaster.error( error.message ) );
		lockouts.load();
		whitelist.load();
	};

	const shared = { api, formatter, toaster, dialog, i18n, onChange: refreshAll };

	lockouts = new LockoutsPanel( {
		...shared,
		panel: root.querySelector( '[data-panel="lockouts"]' ),
		rowTemplate: root.querySelector( '[data-template="lockout-row"]' ),
	} );

	whitelist = new WhitelistPanel( {
		...shared,
		panel: root.querySelector( '[data-panel="whitelist"]' ),
		rowTemplate: root.querySelector( '[data-template="whitelist-row"]' ),
		noteEditorTemplate: root.querySelector( '[data-template="note-editor"]' ),
		getCurrentIp: () => stats.currentIp,
	} );

	new Tabs( root ).bind();
	for ( const form of root.querySelectorAll( '[data-settings-form]' ) ) {
		new SettingsPanel( form, api, toaster, i18n ).bind();
	}

	lockouts.bind();
	whitelist.bind();

	root.querySelector( '[data-action="whitelist-self"]' ).addEventListener( 'click', () => {
		whitelist.add( stats.currentIp, '' );
	} );

	lockouts.load();
	whitelist.load();
}
