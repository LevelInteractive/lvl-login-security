/**
 * A settings form saved over REST. Only the fields in this form are sent, so
 * several forms can save different parts of the same settings.
 *
 * Field conventions:
 * - checkbox            → boolean
 * - number              → number
 * - radio / select      → selected value
 * - "key__value" + "key__unit" → key = value × unit (e.g. 2 hours → 120 minutes)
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

	/**
	 * @return {Object} Settings keyed by name.
	 */
	#values() {
		const values = {};
		const durations = {};

		for ( const field of this.#form.elements ) {
			const name = field.name;

			if ( ! name ) {
				continue;
			}

			const [ key, part ] = name.split( '__' );

			if ( part ) {
				durations[ key ] ??= { value: 0, unit: 1 };
				durations[ key ][ part ] = Number( field.value );
			} else if ( field.type === 'checkbox' ) {
				values[ key ] = field.checked;
			} else if ( field.type === 'radio' ) {
				if ( field.checked ) {
					values[ key ] = field.value;
				}
			} else if ( field.type === 'number' ) {
				values[ key ] = Number( field.value );
			} else {
				values[ key ] = field.value;
			}
		}

		for ( const [ key, { value, unit } ] of Object.entries( durations ) ) {
			values[ key ] = value * unit;
		}

		return values;
	}

	async #save() {
		if ( ! this.#form.reportValidity() ) {
			return;
		}

		const submit = this.#form.querySelector( '[type="submit"]' );
		submit.disabled = true;

		try {
			await this.#api.post( 'settings', this.#values() );
			this.#toaster.success( this.#i18n.settingsSaved );
		} catch ( error ) {
			this.#toaster.error( error.message );
		} finally {
			submit.disabled = false;
		}
	}
}
