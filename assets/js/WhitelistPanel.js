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
	#noteEditorTemplate;
	#form;
	#entries = new Map();

	/**
	 * @param {Object}        deps
	 * @param {HTMLElement}   deps.panel        Whitelist tab panel.
	 * @param {HTMLTemplateElement} deps.rowTemplate Row template.
	 * @param {HTMLTemplateElement} deps.noteEditorTemplate Inline note editor template.
	 * @param {ApiClient}     deps.api          REST client.
	 * @param {Formatter}     deps.formatter    Formatter.
	 * @param {Toaster}       deps.toaster      Notifications.
	 * @param {ConfirmDialog} deps.dialog       Confirmation dialog.
	 * @param {Object}        deps.i18n         Translated strings.
	 * @param {Function}      deps.onChange     Called after data changes.
	 * @param {Function}      deps.getCurrentIp Returns the admin's IP.
	 */
	constructor( { panel, rowTemplate, noteEditorTemplate, api, formatter, toaster, dialog, i18n, onChange, getCurrentIp } ) {
		this.#panel = panel;
		this.#rowTemplate = rowTemplate;
		this.#noteEditorTemplate = noteEditorTemplate;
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

			if ( ! row ) {
				return;
			}

			if ( event.target.closest( '[data-action="remove"]' ) ) {
				this.#remove( this.#entries.get( Number( row.dataset.id ) ) );
			} else if ( event.target.closest( '[data-action="edit-note"]' ) ) {
				this.#editNote( row );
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

	/**
	 * Swap the row's note for an inline editor. Enter saves, Escape cancels.
	 *
	 * @param {HTMLTableRowElement} row Whitelist row.
	 */
	#editNote( row ) {
		const entry = this.#entries.get( Number( row.dataset.id ) );
		const cell = row.querySelector( '[data-field="note"]' );

		if ( ! entry || cell.querySelector( 'form' ) ) {
			return;
		}

		const form = this.#noteEditorTemplate.content.firstElementChild.cloneNode( true );
		const input = form.elements.note;
		const editButton = row.querySelector( '[data-action="edit-note"]' );

		// Only one editor is open at a time, so the template's fixed id stays unique.
		this.#rows.querySelector( '.lvl-ls-note-editor [data-action="cancel-note"]' )?.click();

		const close = ( note ) => {
			cell.textContent = note || '—';
			editButton.hidden = false;
			editButton.focus();
		};

		input.value = entry.note;
		editButton.hidden = true;
		cell.replaceChildren( form );
		input.focus();
		input.select();

		form.querySelector( '[data-action="cancel-note"]' ).addEventListener( 'click', () => close( entry.note ) );
		form.addEventListener( 'keydown', ( event ) => {
			if ( event.key === 'Escape' ) {
				event.preventDefault();
				close( entry.note );
			}
		} );
		form.addEventListener( 'submit', async ( event ) => {
			event.preventDefault();

			const note = input.value.trim();

			if ( note === entry.note ) {
				close( entry.note );
				return;
			}

			form.setAttribute( 'aria-busy', 'true' );

			for ( const control of form.elements ) {
				control.disabled = true;
			}

			try {
				const updated = await this.#api.post( `whitelist/${ entry.id }`, { note } );
				this.#entries.set( updated.id, updated );
				close( updated.note );
				this.#toaster.success( this.#formatter.sprintf( this.#i18n.noteSaved, updated.ip_range ) );
			} catch ( error ) {
				this.#toaster.error( error.message );

				for ( const control of form.elements ) {
					control.disabled = false;
				}

				form.removeAttribute( 'aria-busy' );
				input.focus();
			}
		} );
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
