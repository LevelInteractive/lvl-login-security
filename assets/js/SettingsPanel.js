/**
 * Settings form, saved over REST.
 */
export class SettingsPanel {
	#form;
	#api;
	#toaster;
	#i18n;

	/**
	 * @param {HTMLFormElement} form    Settings form.
	 * @param {ApiClient}       api     REST client.
	 * @param {Toaster}         toaster Notifications.
	 * @param {Object}          i18n    Translated strings.
	 */
	constructor( form, api, toaster, i18n ) {
		this.#form = form;
		this.#api = api;
		this.#toaster = toaster;
		this.#i18n = i18n;
	}

	bind() {
		this.#form.addEventListener( 'submit', ( event ) => {
			event.preventDefault();
			this.#save();
		} );
	}

	async #save() {
		if ( ! this.#form.reportValidity() ) {
			return;
		}

		const data = new FormData( this.#form );
		const submit = this.#form.querySelector( '[type="submit"]' );

		submit.disabled = true;

		try {
			await this.#api.post( 'settings', {
				max_attempts: Number( data.get( 'max_attempts' ) ),
				attempt_window: Number( data.get( 'attempt_window' ) ),
				lockout_duration:
					Number( data.get( 'lockout_duration_value' ) ) *
					Number( data.get( 'lockout_duration_unit' ) ),
				block_unknown_users: data.get( 'block_unknown_users' ) === '1',
				ip_source: data.get( 'ip_source' ),
			} );

			this.#toaster.success( this.#i18n.settingsSaved );
		} catch ( error ) {
			this.#toaster.error( error.message );
		} finally {
			submit.disabled = false;
		}
	}
}
