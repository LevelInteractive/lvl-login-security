/**
 * Whitelist table and add form.
 */
export class WhitelistPanel {
	#panel;
	#api;
	#formatter;
	#toaster;
	#dialog;
	#i18n;
	#onChange;
	#getCurrentIp;

	#rows;
	#tableWrap;
	#empty;
	#rowTemplate;
	#form;
	#entries = new Map();

	/**
	 * @param {Object}        deps
	 * @param {HTMLElement}   deps.panel        Whitelist tab panel.
	 * @param {HTMLTemplateElement} deps.rowTemplate Row template.
	 * @param {ApiClient}     deps.api          REST client.
	 * @param {Formatter}     deps.formatter    Formatter.
	 * @param {Toaster}       deps.toaster      Notifications.
	 * @param {ConfirmDialog} deps.dialog       Confirmation dialog.
	 * @param {Object}        deps.i18n         Translated strings.
	 * @param {Function}      deps.onChange     Called after data changes.
	 * @param {Function}      deps.getCurrentIp Returns the admin's IP.
	 */
	constructor( { panel, rowTemplate, api, formatter, toaster, dialog, i18n, onChange, getCurrentIp } ) {
		this.#panel = panel;
		this.#rowTemplate = rowTemplate;
		this.#api = api;
		this.#formatter = formatter;
		this.#toaster = toaster;
		this.#dialog = dialog;
		this.#i18n = i18n;
		this.#onChange = onChange;
		this.#getCurrentIp = getCurrentIp;

		this.#rows = panel.querySelector( '[data-whitelist-rows]' );
		this.#tableWrap = panel.querySelector( '[data-whitelist-table]' );
		this.#empty = panel.querySelector( '[data-whitelist-empty]' );
		this.#form = panel.querySelector( '[data-whitelist-form]' );
	}

	bind() {
		this.#form.addEventListener( 'submit', ( event ) => {
			event.preventDefault();
			this.#submit();
		} );

		this.#form.querySelector( '[data-action="use-my-ip"]' ).addEventListener( 'click', () => {
			this.#form.elements.ip.value = this.#getCurrentIp();
			this.#form.elements.note.focus();
		} );

		this.#rows.addEventListener( 'click', ( event ) => {
			const row = event.target.closest( '[data-id]' );

			if ( event.target.closest( '[data-action="remove"]' ) && row ) {
				this.#remove( this.#entries.get( Number( row.dataset.id ) ) );
			}
		} );
	}

	async load() {
		this.#tableWrap.setAttribute( 'aria-busy', 'true' );

		try {
			const { items } = await this.#api.get( 'whitelist' );
			this.#render( items );
		} catch ( error ) {
			this.#toaster.error( error.message );
		} finally {
			this.#tableWrap.setAttribute( 'aria-busy', 'false' );
		}
	}

	/**
	 * Whitelist an IP or range.
	 *
	 * @param {string} ip   IP or CIDR range.
	 * @param {string} note Optional note.
	 * @return {Promise<boolean>} Whether it was added.
	 */
	async add( ip, note = '' ) {
		try {
			const entry = await this.#api.post( 'whitelist', { ip, note } );
			this.#toaster.success( this.#formatter.sprintf( this.#i18n.whitelisted, entry.ip_range ) );
			this.#onChange();
			return true;
		} catch ( error ) {
			this.#toaster.error( error.message );
			return false;
		}
	}

	#render( items ) {
		this.#entries = new Map( items.map( ( item ) => [ item.id, item ] ) );
		this.#rows.replaceChildren( ...items.map( ( item ) => this.#renderRow( item ) ) );
		this.#empty.hidden = items.length > 0;
		this.#empty.textContent = this.#i18n.noWhitelist;
	}

	#renderRow( item ) {
		const row = this.#rowTemplate.content.firstElementChild.cloneNode( true );
		const field = ( name ) => row.querySelector( `[data-field="${ name }"]` );

		row.dataset.id = String( item.id );
		field( 'ip' ).textContent = item.ip_range;
		field( 'note' ).textContent = item.note || '—';

		const created = field( 'created' );
		created.textContent = this.#formatter.relative( item.created_at );
		created.title = this.#formatter.dateTime( item.created_at );

		return row;
	}

	async #submit() {
		if ( ! this.#form.reportValidity() ) {
			return;
		}

		const submit = this.#form.querySelector( '[type="submit"]' );
		submit.disabled = true;

		const added = await this.add(
			this.#form.elements.ip.value.trim(),
			this.#form.elements.note.value.trim()
		);

		if ( added ) {
			this.#form.reset();
		}

		submit.disabled = false;
	}

	async #remove( entry ) {
		if ( ! entry ) {
			return;
		}

		const confirmed = await this.#dialog.ask( {
			title: this.#i18n.unwhitelistTitle,
			body: this.#formatter.sprintf( this.#i18n.unwhitelistBody, entry.ip_range ),
			confirmLabel: this.#i18n.unwhitelistConfirm,
			danger: true,
		} );

		if ( ! confirmed ) {
			return;
		}

		try {
			await this.#api.delete( `whitelist/${ entry.id }` );
			this.#toaster.success( this.#formatter.sprintf( this.#i18n.unwhitelisted, entry.ip_range ) );
			this.#onChange();
		} catch ( error ) {
			this.#toaster.error( error.message );
		}
	}
}
