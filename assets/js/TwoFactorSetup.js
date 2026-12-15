/**
 * The user's two-factor page: setting up a method, backup codes, remembered
 * devices and turning two-factor off. The page is rendered by PHP; after a
 * change it reloads so the status (and any dashboard restriction) is current.
 */
import { CodeForm } from '@lvl-login-security/code-form';

export class TwoFactorSetup {
	#root;
	#api;
	#toaster;
	#dialog;
	#qrCode;
	#backupView;
	#i18n;
	#forms = {};

	/**
	 * @param {Object}          deps
	 * @param {HTMLElement}     deps.root       Page root.
	 * @param {Object}          deps.api        ApiClient.
	 * @param {Object}          deps.toaster    Toaster.
	 * @param {Object}          deps.dialog     ConfirmDialog.
	 * @param {Object}          deps.qrCode     QrCode.
	 * @param {Object}          deps.backupView BackupCodesView.
	 * @param {Object}          deps.i18n       Translated strings.
	 */
	constructor( { root, api, toaster, dialog, qrCode, backupView, i18n } ) {
		this.#root = root;
		this.#api = api;
		this.#toaster = toaster;
		this.#dialog = dialog;
		this.#qrCode = qrCode;
		this.#backupView = backupView;
		this.#i18n = i18n;
	}

	bind() {
		for ( const form of this.#root.querySelectorAll( '[data-code-form]' ) ) {
			const method = form.dataset.codeForm;
			this.#forms[ method ] = new CodeForm( form );
			this.#forms[ method ].bind( ( code ) => this.#confirm( method, code ) );
		}

		this.#backupView.bind( () => this.#reload() );

		const actions = {
			'totp-start': () => this.#startTotp(),
			'email-start': () => this.#startEmail(),
			'email-resend': () => this.#sendEmail(),
			cancel: () => this.#closePanels(),
			'backup-regenerate': () => this.#regenerateBackupCodes(),
			'devices-forget': () => this.#forgetDevices(),
			disable: () => this.#disable(),
		};

		this.#root.addEventListener( 'click', ( event ) => {
			const button = event.target.closest( '[data-action]' );
			const action = actions[ button?.dataset.action ];

			if ( action ) {
				this.#run( button, action );
			}
		} );
	}

	async #startTotp() {
		const { secret, uri } = await this.#api.post( 'two-factor/totp' );

		this.#root.querySelector( '[data-totp-qr]' ).replaceChildren( this.#qrCode.render( uri, this.#i18n.qrLabel ) );
		this.#root.querySelector( '[data-totp-secret]' ).textContent = secret.match( /.{1,4}/g ).join( ' ' );
		this.#openPanel( 'totp' );
	}

	async #startEmail() {
		await this.#sendEmail();
		this.#openPanel( 'email' );
	}

	async #sendEmail() {
		await this.#api.post( 'two-factor/email' );
		this.#toaster.success( this.#i18n.emailSent );
	}

	async #confirm( method, code ) {
		try {
			const result = await this.#api.post( `two-factor/${ method }/confirm`, { code } );

			this.#closePanels();

			if ( result.backupCodes.length > 0 ) {
				this.#toaster.success( this.#i18n.enabled );
				this.#backupView.show( result.backupCodes );
			} else {
				this.#reload();
			}
		} catch ( error ) {
			this.#toaster.error( error.message );
			this.#forms[ method ].reset();
			this.#forms[ method ].focus();
		}
	}

	async #regenerateBackupCodes() {
		const confirmed = await this.#dialog.ask( {
			title: this.#i18n.regenerateTitle,
			body: this.#i18n.regenerateBody,
			confirmLabel: this.#i18n.regenerateConfirm,
		} );

		if ( confirmed ) {
			const result = await this.#api.post( 'two-factor/backup-codes' );
			this.#backupView.show( result.backupCodes );
		}
	}

	async #forgetDevices() {
		const confirmed = await this.#dialog.ask( {
			title: this.#i18n.forgetTitle,
			body: this.#i18n.forgetBody,
			confirmLabel: this.#i18n.forgetConfirm,
		} );

		if ( confirmed ) {
			await this.#api.delete( 'two-factor/devices' );
			this.#reload();
		}
	}

	async #disable() {
		const confirmed = await this.#dialog.ask( {
			title: this.#i18n.disableTitle,
			body: this.#i18n.disableBody,
			confirmLabel: this.#i18n.disableConfirm,
			danger: true,
		} );

		if ( confirmed ) {
			await this.#api.delete( 'two-factor' );
			this.#reload();
		}
	}

	#openPanel( method ) {
		this.#closePanels();

		const panel = this.#root.querySelector( `[data-${ method }-panel]` );
		panel.hidden = false;
		this.#forms[ method ].reset();
		this.#forms[ method ].focus();
	}

	#closePanels() {
		for ( const panel of this.#root.querySelectorAll( '[data-totp-panel], [data-email-panel]' ) ) {
			panel.hidden = true;
		}
	}

	/**
	 * Run a button's action, disabling it meanwhile and reporting errors.
	 *
	 * @param {HTMLButtonElement} button Button clicked.
	 * @param {function(): Promise<void>|void} action Action.
	 */
	async #run( button, action ) {
		button.disabled = true;

		try {
			await action();
		} catch ( error ) {
			this.#toaster.error( error.message );
		} finally {
			button.disabled = false;
		}
	}

	#reload() {
		window.location.reload();
	}
}
